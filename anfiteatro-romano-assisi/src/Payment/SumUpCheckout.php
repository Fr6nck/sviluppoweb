<?php
declare(strict_types=1);

namespace App\Payment;

/** SumUp Hosted Checkout through its REST API (checkouts with hosted_checkout enabled). */
final class SumUpCheckout implements HostedCheckout
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $merchantCode,
        private readonly string $base = 'https://api.sumup.com',
    ) {
    }

    public function name(): string
    {
        return 'SumUp';
    }

    public function create(string $reference, int $cents, string $currency, string $description, string $returnUrl, string $webhookUrl): array
    {
        $data = $this->call('POST', '/v0.1/checkouts', [
            'checkout_reference' => $reference,
            'amount' => round($cents / 100, 2),
            'currency' => $currency,
            'merchant_code' => $this->merchantCode,
            'description' => $description,
            'redirect_url' => $returnUrl,   // where the guest comes back
            'return_url' => $webhookUrl,    // where SumUp notifies a status change
            'hosted_checkout' => ['enabled' => true],
        ]);
        $id = (string) ($data['id'] ?? '');
        $url = (string) ($data['hosted_checkout_url'] ?? '');
        if ($id === '' || !preg_match('#^https?://#', $url)) {
            throw new PaymentException('SumUp: risposta senza indirizzo della pagina di pagamento.');
        }
        return ['id' => $id, 'url' => $url];
    }

    public function status(string $id): array
    {
        $data = $this->call('GET', '/v0.1/checkouts/' . rawurlencode($id));
        $status = match (strtoupper((string) ($data['status'] ?? ''))) {
            'PAID' => 'paid',
            'FAILED', 'EXPIRED' => 'failed',
            default => 'pending',
        };
        return ['status' => $status, 'cents' => (int) round((float) ($data['amount'] ?? 0) * 100), 'currency' => strtoupper((string) ($data['currency'] ?? ''))];
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        $curl = curl_init($this->base . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'Accept: application/json', 'Content-Type: application/json'],
        ] + ($body !== null ? [CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)] : []));
        $response = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($response === false) {
            throw new PaymentException('SumUp non raggiungibile: ' . $error);
        }
        $data = json_decode((string) $response, true);
        if ($code < 200 || $code >= 300 || !is_array($data)) {
            // The provider's own words help to fix a wrong key or merchant code. The key is never part of them.
            $why = is_array($data) ? (string) ($data['message'] ?? $data['error_message'] ?? $data['detail'] ?? '') : '';
            throw new PaymentException("SumUp ha risposto $code" . ($why !== '' ? ': ' . mb_substr($why, 0, 200) : ''));
        }
        return $data;
    }
}
