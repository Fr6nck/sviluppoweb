<?php
declare(strict_types=1);

namespace App\Mail;

/**
 * Turns a MailMessage into headers and body: text/plain alone, multipart/alternative when there is
 * an HTML version, multipart/mixed when there are attachments. Text parts are quoted-printable,
 * attachments base64.
 */
final class Mime
{
    /** @return array{headers: array<string, string>, body: string} */
    public static function build(MailMessage $m, string $host): array
    {
        $headers = [
            // Message-ID and Date on every message: several providers refuse or flag mail without them.
            'Date' => date('r'),
            'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . self::clean($host) . '>',
            'From' => self::address($m->fromAddress, $m->fromName),
            'To' => implode(', ', array_map([self::class, 'clean'], $m->to)),
            'Subject' => self::word($m->subject),
            'MIME-Version' => '1.0',
        ];
        if ($m->replyTo !== null) {
            $headers['Reply-To'] = self::clean($m->replyTo);
        }

        $text = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . self::qp($m->text);
        $content = $text;
        $type = null;
        if ($m->html !== '') {
            $boundary = 'alt-' . bin2hex(random_bytes(10));
            $type = "multipart/alternative; boundary=\"$boundary\"";
            $content = "--$boundary\r\n$text\r\n--$boundary\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . self::qp($m->html)
                . "\r\n--$boundary--\r\n";
        }
        if ($m->attachments) {
            $boundary = 'mix-' . bin2hex(random_bytes(10));
            $inner = ($type !== null ? "Content-Type: $type\r\n\r\n" : '') . $content;
            $content = "--$boundary\r\n$inner";
            foreach ($m->attachments as $file) {
                $name = self::clean($file['name']);
                $content .= "\r\n--$boundary\r\nContent-Type: {$file['type']}; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n"
                    . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n" . rtrim(chunk_split(base64_encode($file['data']), 76, "\r\n"));
            }
            $content .= "\r\n--$boundary--\r\n";
            $type = "multipart/mixed; boundary=\"$boundary\"";
        }
        if ($type === null) {
            $headers['Content-Type'] = 'text/plain; charset=UTF-8';
            $headers['Content-Transfer-Encoding'] = 'quoted-printable';
            $content = self::qp($m->text);
        } else {
            $headers['Content-Type'] = $type;
        }
        return ['headers' => $headers, 'body' => $content];
    }

    /** The whole message as it travels (and as the "log" transport saves it). */
    public static function raw(MailMessage $m, string $host): string
    {
        $built = self::build($m, $host);
        $out = '';
        foreach ($built['headers'] as $name => $value) {
            $out .= "$name: $value\r\n";
        }
        return $out . "\r\n" . $built['body'];
    }

    public static function address(string $address, string $name = ''): string
    {
        $address = self::clean($address);
        return $name === '' ? $address : self::word($name) . " <$address>";
    }

    /** A header value can never contain a line break: that is how header injection works. */
    public static function clean(string $value): string
    {
        return trim(preg_replace('/[\r\n\0]+/', ' ', $value) ?? '');
    }

    /** RFC 2047 for names and subjects with accents. */
    private static function word(string $value): string
    {
        $value = self::clean($value);
        if (preg_match('/^[\x20-\x7e]*$/', $value) && !preg_match('/[",<>@:;\\\\]/', $value)) {
            return $value;
        }
        $parts = [];
        // 39 bytes of UTF-8 per encoded word keeps every header line under 76 characters.
        foreach (mb_str_split($value, 12, 'UTF-8') as $chunk) {
            $parts[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
        }
        return implode("\r\n ", $parts);
    }

    private static function qp(string $text): string
    {
        return quoted_printable_encode(str_replace(["\r\n", "\r", "\n"], ["\n", "\n", "\r\n"], $text));
    }
}
