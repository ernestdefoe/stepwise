<?php

namespace ErnestDefoe\Stepwise;

/**
 * A title's words for the library search: lowercased, letters and digits only.
 * A search matches guides with a word STARTING with each word typed ("dry pat"
 * finds "Patch a hole in drywall"), so it never needs a leading wildcard.
 */
final class Words
{
    public const MAX_WORDS = 40;
    public const MAX_TYPED = 6;

    /** @return list<string> */
    public static function split(string $text, int $limit = self::MAX_WORDS): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_map(fn ($word) => mb_substr($word, 0, 120), $words))), 0, $limit);
    }
}
