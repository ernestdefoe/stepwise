<?php

namespace ErnestDefoe\Stepwise;

/**
 * What a tools or materials line is "about", for matching across guides:
 * "250 g lightweight spackle" and "1 tub lightweight spackle" both need
 * `lightweight spackle`.
 *
 * Only the amount at the start is dropped (numbers, fractions, a range and a
 * short unit), then case and spacing are evened out. Nothing is singularised:
 * that rule is different in every language, so merging "battery" and
 * "batteries" is a job for a person, not for this.
 */
final class Items
{
    public const MAX_KEY = 120;

    /** Units written after an amount. Syntax shared by most languages that use these abbreviations. */
    private const UNITS = 'mm|cm|m|km|in|inch|inches|ft|feet|yd|g|kg|mg|lb|lbs|oz|ml|cl|dl|l|tsp|tbsp|cup|cups|pcs|pc|x|pack|packs|roll|rolls|sheet|sheets|pair|pairs|tub|tubs|can|cans|bag|bags|box|boxes';

    public static function key(string $line): string
    {
        $text = mb_strtolower(trim($line));

        // "1 1/2", "2–3", "0.5", "½", "3x" at the start, then an optional unit word.
        $text = (string) preg_replace('/^(?:\d+(?:[.,]\d+)?|\d+\s*\/\s*\d+|[¼½¾⅓⅔⅛])(?:\s*(?:-|–|to)\s*(?:\d+(?:[.,]\d+)?))?(?:\s+\d+\s*\/\s*\d+)?\s*(?:(?:'.self::UNITS.')\b\.?)?\s*(?:of\s+)?/u', '', $text);
        $text = (string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $text);
        // `%`, `_` and `\` are LIKE wildcards in some databases and never part of an item's name.
        $text = trim((string) preg_replace('/[\s,;:%_\\\\]+/u', ' ', $text), " \t-–.");

        return mb_substr($text, 0, self::MAX_KEY);
    }
}
