<?php
declare(strict_types=1);

namespace App\Booking;

use App\Http\Request;

/**
 * Billing data asked when the guest pays online. It is stored with the booking and shown to the
 * owner; it is never sent to the payment provider.
 */
final class Billing
{
    public const FIELDS = ['bill_address' => 160, 'bill_postcode' => 16, 'bill_city' => 80, 'bill_country' => 80,
        'bill_tax_code' => 30, 'bill_company_name' => 160, 'bill_vat' => 30, 'bill_sdi' => 10];

    /** @return array{0: array<string, string>, 1: array<string, string>} values, error keys per field */
    public static function parse(Request $request): array
    {
        $v = [];
        foreach (self::FIELDS as $field => $max) {
            $v[$field] = preg_replace('/\s+/u', ' ', $request->str($field, $max)) ?? '';
        }
        $v['bill_company'] = $request->str('bill_company') === '1' ? '1' : '';
        $errors = [];
        foreach (['bill_address' => 4, 'bill_postcode' => 3, 'bill_city' => 2, 'bill_country' => 2] as $field => $min) {
            if (mb_strlen($v[$field]) < $min) {
                $errors[$field] = $field;
            }
        }
        $italy = (bool) preg_match('/^(it|ita|italia|italy)$/i', $v['bill_country']);
        $code = strtoupper(str_replace(' ', '', $v['bill_tax_code']));
        if ($code !== '') {
            $v['bill_tax_code'] = $code;
            // An Italian code is checked with its check digit; a foreign one only for a sane shape.
            $looksItalian = $italy || preg_match('/^[A-Z]{6}\d{2}[A-Z]\d{2}[A-Z]\d{3}[A-Z]$/', $code);
            if ($looksItalian ? !(self::codiceFiscale($code) || self::partitaIva($code)) : !preg_match('/^[A-Z0-9.\/-]{4,30}$/', $code)) {
                $errors['bill_tax_code'] = 'bill_tax_code';
            }
        }
        if ($v['bill_company'] === '1') {
            if (mb_strlen($v['bill_company_name']) < 2) {
                $errors['bill_company_name'] = 'bill_company_name';
            }
            $vat = strtoupper(str_replace([' ', '.', '-'], '', $v['bill_vat']));
            $v['bill_vat'] = $vat;
            $prefix = preg_match('/^[A-Z]{2}/', $vat) ? substr($vat, 0, 2) : '';
            $ok = $prefix === 'IT' || ($prefix === '' && $italy)
                ? self::partitaIva($prefix === 'IT' ? substr($vat, 2) : $vat)
                : (bool) preg_match('/^[A-Z0-9]{4,15}$/', $vat);
            if (!$ok) {
                $errors['bill_vat'] = 'bill_vat';
            }
            $v['bill_sdi'] = strtoupper($v['bill_sdi']);
            if ($v['bill_sdi'] !== '' && !preg_match('/^[A-Z0-9]{6,7}$/', $v['bill_sdi'])) {
                $errors['bill_sdi'] = 'bill_sdi';
            }
        } else {
            // Hidden fields a browser may still send are not kept.
            $v['bill_company_name'] = $v['bill_vat'] = $v['bill_sdi'] = '';
        }
        return [$v, $errors];
    }

    /** Partita IVA: 11 digits, the last one a check digit (Luhn). */
    public static function partitaIva(string $value): bool
    {
        if (!preg_match('/^\d{11}$/', $value) || $value === '00000000000') {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 11; $i++) {
            $digit = (int) $value[$i];
            if ($i % 2 === 1) {
                $digit = $digit * 2 > 9 ? $digit * 2 - 9 : $digit * 2;
            }
            $sum += $digit;
        }
        return $sum % 10 === 0;
    }

    /** Codice fiscale of a person: 16 characters, the last one a check letter. */
    public static function codiceFiscale(string $value): bool
    {
        if (!preg_match('/^[A-Z0-9]{15}[A-Z]$/', $value)) {
            return false;
        }
        $odd = ['0' => 1, '1' => 0, '2' => 5, '3' => 7, '4' => 9, '5' => 13, '6' => 15, '7' => 17, '8' => 19, '9' => 21,
            'A' => 1, 'B' => 0, 'C' => 5, 'D' => 7, 'E' => 9, 'F' => 13, 'G' => 15, 'H' => 17, 'I' => 19, 'J' => 21, 'K' => 2, 'L' => 4, 'M' => 18,
            'N' => 20, 'O' => 11, 'P' => 3, 'Q' => 6, 'R' => 8, 'S' => 12, 'T' => 14, 'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23];
        $sum = 0;
        for ($i = 0; $i < 15; $i++) {
            $c = $value[$i];
            // Positions are counted from 1: the first character is "odd".
            $sum += $i % 2 === 0 ? $odd[$c] : (ctype_digit($c) ? (int) $c : ord($c) - 65);
        }
        return chr(65 + $sum % 26) === $value[15];
    }
}
