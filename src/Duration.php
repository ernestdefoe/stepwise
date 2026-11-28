<?php

namespace ErnestDefoe\Stepwise;

/**
 * A length of time written the short way: `25m`, `1h30m`, `1h 30m`, `90s`,
 * `2d`, or a bare number, which means minutes.
 *
 * The letters are syntax, not prose: like `[guide]` itself they are the same in
 * every language, and what a reader SEES is built from the forum's
 * translations (Formatter\Labels::duration()).
 */
final class Duration
{
    /** A step timer: twelve hours. A longer "timer" is a typo. */
    public const TIMER_MAX = 43200;

    /** A guide's or a group's estimate: thirty days covers a cure, a proof or a build. */
    public const ESTIMATE_MAX = 2592000;

    public static function parse(string $text, int $max = self::TIMER_MAX): ?int
    {
        $text = strtolower(trim($text));

        if ($text === '') {
            return null;
        }

        if (preg_match('/^\d{1,5}$/D', $text)) {
            return self::clamp((int) $text * 60, $max);
        }

        if (! preg_match('/^(?:(\d{1,2})\s*d)?\s*(?:(\d{1,3})\s*h)?\s*(?:(\d{1,4})\s*m(?:in)?)?\s*(?:(\d{1,5})\s*s)?$/D', $text, $m)) {
            return null;
        }

        $seconds = (int) ($m[1] ?? 0) * 86400 + (int) ($m[2] ?? 0) * 3600 + (int) ($m[3] ?? 0) * 60 + (int) ($m[4] ?? 0);

        return self::clamp($seconds, $max);
    }

    /** ISO 8601, which is what schema.org's totalTime expects. */
    public static function iso(int $seconds): string
    {
        $d = intdiv($seconds, 86400);
        $h = intdiv($seconds % 86400, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        $time = ($h ? $h.'H' : '').($m ? $m.'M' : '').($s ? $s.'S' : '');

        if ($time === '') {
            return $d ? 'P'.$d.'D' : 'PT0S';
        }

        return 'P'.($d ? $d.'D' : '').'T'.$time;
    }

    private static function clamp(int $seconds, int $max): ?int
    {
        return $seconds > 0 && $seconds <= $max ? $seconds : null;
    }
}
