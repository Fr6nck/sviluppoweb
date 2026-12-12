<?php
declare(strict_types=1);

namespace App\Mail;

/**
 * An e-mail described as blocks (title, notice, paragraph, data table, buttons, note) and rendered
 * twice: plain text and HTML. The HTML uses tables and inline styles because that is what Gmail
 * and Outlook understand; the colours and the type are the site's, with system fonts as fallback.
 */
final class Content
{
    private const INK = '#0f0f0f', BONE = '#e8e4d9', PAPER = '#f7f4ec', CLAY = '#8f4326', MUTED = '#55524a', LINE = '#d3cdbd';
    private const SERIF = "'Cormorant Garamond',Cormorant,Georgia,'Times New Roman',serif";
    private const SANS = "Manrope,-apple-system,'Segoe UI',Helvetica,Arial,sans-serif";

    /** @var list<array{0: string, 1: mixed, 2?: mixed}> */
    private array $blocks = [];

    public function title(string $text): self
    {
        $this->blocks[] = ['title', $text];
        return $this;
    }

    /** @param 'info'|'warning' $kind */
    public function notice(string $text, string $kind = 'info'): self
    {
        $this->blocks[] = ['notice', $text, $kind];
        return $this;
    }

    public function paragraph(string $text): self
    {
        $this->blocks[] = ['paragraph', $text];
        return $this;
    }

    /** @param array<string, string|int|null> $rows label => value; empty values are left out */
    public function data(array $rows): self
    {
        $rows = array_filter($rows, static fn ($value): bool => $value !== null && $value !== '');
        if ($rows) {
            $this->blocks[] = ['data', array_map('strval', $rows)];
        }
        return $this;
    }

    /** @param list<array{0: string, 1: string}> $buttons [label, url]; the first one is the main action */
    public function buttons(array $buttons): self
    {
        $this->blocks[] = ['buttons', $buttons];
        return $this;
    }

    public function note(string $text): self
    {
        $this->blocks[] = ['note', $text];
        return $this;
    }

    /** @param array{name: string, logo: string, signature: string, footer: list<string>} $frame */
    public function text(array $frame): string
    {
        $out = [];
        foreach ($this->blocks as $block) {
            switch ($block[0]) {
                case 'title':
                    $out[] = mb_strtoupper($block[1]);
                    break;
                case 'notice':
                    $out[] = '*** ' . $block[1] . ' ***';
                    break;
                case 'data':
                    $lines = [];
                    foreach ($block[1] as $label => $value) {
                        $lines[] = $label . ': ' . str_replace("\n", "\n  ", $value);
                    }
                    $out[] = implode("\n", $lines);
                    break;
                case 'buttons':
                    $out[] = implode("\n", array_map(static fn (array $b): string => $b[0] . ":\n" . $b[1], $block[1]));
                    break;
                default:
                    $out[] = $block[1];
            }
        }
        $out[] = $frame['signature'];
        $out[] = "--\n" . implode("\n", $frame['footer']);
        return implode("\n\n", $out) . "\n";
    }

    /** @param array{name: string, logo: string, signature: string, footer: list<string>} $frame */
    public function html(array $frame, string $lang, string $subject): string
    {
        $sans = self::SANS;
        $rows = '';
        foreach ($this->blocks as $block) {
            $rows .= '<tr><td style="padding:0 0 22px 0;">' . $this->block($block) . '</td></tr>';
        }
        $footer = implode('<br>', array_map('e', $frame['footer']));
        // The media query is the only thing not inline: clients that drop it still get a readable layout.
        return '<!DOCTYPE html><html lang="' . e($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="light"><title>' . e($subject) . '</title>'
            . '<style>@media (max-width:520px){.pad{padding:28px 22px !important}.row td{display:block !important;width:100% !important;padding-left:0 !important}'
            . '.row .k{padding-bottom:2px !important;border-bottom:0 !important}.btn,.btn a{display:block !important;width:auto !important;text-align:center !important}'
            . '.btncell{display:block !important;padding:0 0 10px 0 !important}}</style></head>'
            . '<body style="margin:0;padding:0;background:' . self::BONE . ';">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . self::BONE . ';"><tr><td role="main" align="center" style="padding:28px 12px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">'
            . '<tr><td style="padding:0 6px 18px 6px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
            . '<td style="padding-right:12px;"><img src="' . e($frame['logo']) . '" width="44" height="44" alt="" style="display:block;border:0;border-radius:10px;"></td>'
            . '<td style="font:600 15px/1.3 ' . $sans . ';color:' . self::INK . ';letter-spacing:.02em;">' . e($frame['name']) . '</td></tr></table></td></tr>'
            . '<tr><td class="pad" style="background:' . self::PAPER . ';border-radius:22px;padding:40px 40px 18px 40px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $rows
            . '<tr><td style="padding:0 0 22px 0;font:400 16px/1.6 ' . $sans . ';color:' . self::INK . ';">' . nl2br(e($frame['signature'])) . '</td></tr>'
            . '</table></td></tr>'
            . '<tr><td style="padding:20px 6px 0 6px;font:400 13px/1.6 ' . $sans . ';color:' . self::MUTED . ';">' . $footer . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    private function block(array $block): string
    {
        $sans = self::SANS;
        $text = 'font:400 16px/1.6 ' . $sans . ';color:' . self::INK . ';';
        switch ($block[0]) {
            case 'title':
                return '<h1 style="margin:0;font:500 38px/1.05 ' . self::SERIF . ';color:' . self::INK . ';letter-spacing:-.01em;">' . e($block[1]) . '</h1>';
            case 'notice':
                $warning = $block[2] === 'warning';
                return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="padding:14px 18px;border-radius:14px;'
                    . 'font:600 15px/1.5 ' . $sans . ';' . ($warning ? 'background:' . self::CLAY . ';color:#ffffff;' : 'background:' . self::INK . ';color:' . self::BONE . ';') . '">'
                    . nl2br(e($block[1])) . '</td></tr></table>';
            case 'data':
                $rows = '';
                foreach ($block[1] as $label => $value) {
                    $rows .= '<tr class="row"><td class="k" width="38%" valign="top" style="padding:11px 0;border-bottom:1px solid ' . self::LINE . ';font:600 13px/1.5 ' . $sans . ';color:' . self::MUTED . ';">' . e($label) . '</td>'
                        . '<td valign="top" style="padding:11px 0 11px 14px;border-bottom:1px solid ' . self::LINE . ';' . $text . '">' . nl2br(e($value)) . '</td></tr>';
                }
                return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid ' . self::LINE . ';">' . $rows . '</table>';
            case 'buttons':
                $cells = '';
                foreach ($block[1] as $i => [$label, $url]) {
                    $main = $i === 0;
                    $cells .= '<td class="btncell" style="padding:0 10px 10px 0;"><table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn"><tr>'
                        . '<td align="center" style="border-radius:999px;' . ($main ? 'background:' . self::INK . ';' : 'border:1px solid ' . self::INK . ';') . '">'
                        . '<a href="' . e($url) . '" style="display:inline-block;padding:13px 24px;font:700 13px/1.2 ' . $sans . ';letter-spacing:.08em;text-transform:uppercase;text-decoration:none;'
                        . 'color:' . ($main ? self::BONE : self::INK) . ';">' . e($label) . '</a></td></tr></table></td>';
                }
                return '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>' . $cells . '</tr></table>';
            case 'note':
                return '<p style="margin:0;font:400 14px/1.6 ' . $sans . ';color:' . self::MUTED . ';">' . nl2br(e($block[1])) . '</p>';
            default:
                return '<p style="margin:0;' . $text . '">' . nl2br(e($block[1])) . '</p>';
        }
    }
}
