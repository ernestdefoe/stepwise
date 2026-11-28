<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

/**
 * A LIKE pattern for "starts with": the typed text, then `%`. Never a leading wildcard.
 *
 * Terms never contain `%`, `_` or `\` (Words splits on them, Items::key drops them), so
 * they are dropped from what was typed rather than escaped: SQLite has no default
 * escape character, and a backslash escape would not work there.
 */
final class Like
{
    public static function prefix(string $text): string
    {
        return str_replace(['%', '_', '\\'], '', $text).'%';
    }
}
