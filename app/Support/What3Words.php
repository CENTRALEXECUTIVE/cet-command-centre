<?php

namespace App\Support;

/**
 * what3words in an address (directors, 10 Dec 2026): customers can paste their
 * ///three.word.address into the "exact address" box. We never call the paid
 * what3words API: we just spot the words, give the driver a free w3w.co link that
 * opens the exact 3 m square, and strip them out of anything sent to Google/Waze.
 */
class What3Words
{
    private const PATTERN = '~/{3}\s*([a-z]+)\.([a-z]+)\.([a-z]+)~iu';

    /** "filled.count.soap" when the text holds a ///what3words address, else null. */
    public static function find(?string $text): ?string
    {
        return preg_match(self::PATTERN, (string) $text, $m) ? mb_strtolower($m[1].'.'.$m[2].'.'.$m[3]) : null;
    }

    /** The free link that opens the what3words square (app or web). */
    public static function url(?string $text): ?string
    {
        $w = self::find($text);

        return $w ? 'https://w3w.co/'.$w : null;
    }

    /** The text without the ///what3words part (for geocoding and Waze searches). */
    public static function strip(?string $text): string
    {
        $out = preg_replace(self::PATTERN, '', (string) $text);

        return trim(preg_replace(['~\s+,~', '~,\s*,~', '~^\s*[,\-–]\s*~', '~\s{2,}~'], [',', ',', '', ' '], (string) $out), ' ,');
    }
}
