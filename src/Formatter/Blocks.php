<?php

namespace ErnestDefoe\Stepwise\Formatter;

use ErnestDefoe\Stepwise\Guide;

/**
 * Finds the guide blocks in a post's parsed XML and reads their text.
 *
 * Shared by the renderer, the index and the JSON-LD, so the card a reader
 * sees, the library and what a search engine reads come from one reading of
 * one text.
 */
final class Blocks
{
    /** Guides read from one post: each is an index row on save and a parse on every render. */
    public const MAX_GUIDES = 10;

    /** Cheap enough to run on every post: most posts end here. */
    public static function has(string $xml): bool
    {
        return str_contains($xml, '<'.Configure::TAG.'>') || str_contains($xml, '<'.Configure::TAG.' ');
    }

    public static function load(string $xml): ?\DOMDocument
    {
        $dom = new \DOMDocument();

        // s9e's XML is well-formed by construction; anything else is not ours to fix.
        return @$dom->loadXML($xml, LIBXML_NONET) ? $dom : null;
    }

    /** @return list<\DOMElement> */
    public static function elements(\DOMDocument $dom): array
    {
        $found = [];
        foreach ($dom->getElementsByTagName(Configure::TAG) as $element) {
            if (count($found) >= self::MAX_GUIDES) {
                break;
            }
            $found[] = $element;
        }

        return $found;
    }

    /**
     * The text between the block's start and end markers.
     *
     * 🚨 Scribe's copy is HTML, so `&` arrives as `&amp;` and is decoded once;
     * the BBCode's copy is the author's own text and must NOT be: a guide that
     * says "&lt;" means those four characters.
     */
    public static function body(\DOMElement $element): string
    {
        $text = '';
        $html = false;

        foreach ($element->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->nodeName === 's') {
                $html = str_starts_with(ltrim($node->textContent), '<');
                continue;
            }

            if ($node instanceof \DOMElement && $node->nodeName === 'e') {
                continue;
            }

            $text .= $node->textContent;
        }

        if ($html) {
            // `ignoreTags` leaves any element pasted inside as raw markup: a <br> is a line, anything else goes.
            $text = strip_tags((string) preg_replace('/<br\s*\/?>|<\/p>|<\/li>/i', "\n", $text));
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $text;
    }

    /** @return list<Guide> */
    public static function guides(string $xml): array
    {
        if (! self::has($xml) || ! ($dom = self::load($xml))) {
            return [];
        }

        $guides = [];
        foreach (self::elements($dom) as $element) {
            $guide = Guide::parse(self::body($element));
            if (! $guide->isEmpty()) {
                $guides[] = $guide;
            }
        }

        return $guides;
    }
}
