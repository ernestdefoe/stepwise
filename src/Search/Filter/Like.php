<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

/** A LIKE pattern for "starts with": the typed text escaped, then `%`. Never a leading wildcard. */
final class Like
{
    public static function prefix(string $text): string
    {
        return addcslashes($text, '\\%_').'%';
    }
}
