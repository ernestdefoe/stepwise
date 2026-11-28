<?php

namespace ErnestDefoe\Stepwise;

/**
 * A cost estimate, in the forum's one currency, stored in minor units (cents).
 *
 * Written as a plain number ("15", "12.50", "$12", "12,50 €"): any symbol is
 * dropped, because the currency is the forum's setting, not the author's.
 */
final class Money
{
    /** A million in major units: a guide costing more is a typo. */
    public const MAX_MINOR = 100000000;

    public static function parse(string $text): ?int
    {
        if (! preg_match('/^\s*[^\d\s]{0,3}\s*(\d{1,7})(?:[.,](\d{1,2}))?\s*[^\d\s]{0,3}\s*$/u', $text, $m)) {
            return null;
        }

        $minor = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');

        return $minor >= 0 && $minor <= self::MAX_MINOR ? $minor : null;
    }

    /** "15" or "12.50": what the server writes when it cannot format a currency itself. */
    public static function plain(int $minor): string
    {
        return $minor % 100 === 0 ? (string) intdiv($minor, 100) : number_format($minor / 100, 2, '.', '');
    }
}
