<?php

namespace App\Services\Security;

class DotDashCodec
{
    /**
     * Encode a lowercase hex string into Dot-Dash binary language (0 => '.', 1 => '-').
     */
    public static function encodeHex(string $hex): string
    {
        $clean = strtolower(trim($hex));
        if ($clean === '' || ! ctype_xdigit($clean) || (strlen($clean) % 2) !== 0) {
            return '';
        }

        $out = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $nibble = hexdec($clean[$i]);
            for ($bit = 3; $bit >= 0; $bit--) {
                $out .= (($nibble >> $bit) & 1) === 1 ? '-' : '.';
            }
        }

        return $out;
    }

    /**
     * Decode a Dot-Dash string ('.' => 0, '-' => 1) back to lowercase hex.
     * Returns null if malformed.
     */
    public static function decodeToHex(string $dotDash): ?string
    {
        $clean = trim($dotDash);
        $len = strlen($clean);
        if ($len === 0 || ($len % 8) !== 0) {
            return null;
        }

        $hex = '';
        for ($i = 0; $i < $len; $i += 4) {
            $nibble = 0;
            for ($j = 0; $j < 4; $j++) {
                $ch = $clean[$i + $j];
                if ($ch === '.') {
                    $bit = 0;
                } elseif ($ch === '-') {
                    $bit = 1;
                } else {
                    return null;
                }
                $nibble = ($nibble << 1) | $bit;
            }
            $hex .= dechex($nibble);
        }

        return $hex;
    }
}
