<?php
// Fake SumUp API + hosted page for the payment tests (router for php -S).
//   FAKE_SUMUP_DIR=<dir> php -S 127.0.0.1:<port> tests/fake-sumup.php
// Checkouts live in <dir>/checkouts.json: the tests change "status" and "amount" there to play
// the part of a guest who pays. A file <dir>/down makes the API answer 503.
$dir = (string) getenv('FAKE_SUMUP_DIR');
$file = "$dir/checkouts.json";
$all = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$json = static function (int $code, array $data): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
};
if (preg_match('#^/pay/([a-f0-9-]+)$#', $path, $m) && isset($all[$m[1]])) {
    echo '<!doctype html><html lang="en"><title>Fake SumUp</title><h1>Fake SumUp checkout</h1><p id="amount">' . $all[$m[1]]['amount'] . ' ' . $all[$m[1]]['currency']
        . '</p><a id="back" href="' . htmlspecialchars($all[$m[1]]['redirect_url']) . '">Back to the merchant</a></html>';
    return;
}
if (is_file("$dir/down")) {
    $json(503, ['message' => 'Service unavailable']);
    return;
}
if (!in_array($_SERVER['HTTP_AUTHORIZATION'] ?? '', ['Bearer test-key', 'Bearer live-key'], true)) {
    $json(401, ['message' => 'Unauthorized']);
    return;
}
if ($path === '/v0.1/checkouts' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = (string) file_get_contents('php://input');
    $body = json_decode($raw, true) ?: [];
    $id = sprintf('%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(6)));
    $all[$id] = ['id' => $id, 'status' => 'PENDING', 'amount' => $body['amount'], 'currency' => $body['currency'], 'reference' => $body['checkout_reference'],
        'redirect_url' => $body['redirect_url'], 'return_url' => $body['return_url'], 'raw' => $raw];
    file_put_contents($file, json_encode($all), LOCK_EX);
    $json(201, ['id' => $id, 'status' => 'PENDING', 'hosted_checkout_url' => 'http://' . $_SERVER['HTTP_HOST'] . '/pay/' . $id]);
    return;
}
if (preg_match('#^/v0.1/checkouts/([a-f0-9-]+)$#', $path, $m) && isset($all[$m[1]])) {
    $json(200, array_intersect_key($all[$m[1]], array_flip(['id', 'status', 'amount', 'currency'])));
    return;
}
$json(404, ['message' => 'Not found']);
