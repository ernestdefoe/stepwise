<?php

namespace ErnestDefoe\Stepwise\Formatter;

use ErnestDefoe\Stepwise\Guide;
use Flarum\Http\UrlGenerator;
use Psr\Http\Message\ServerRequestInterface;
use s9e\TextFormatter\Renderer;

/**
 * Turns each guide block into its card, just before the post is rendered.
 *
 * The block's raw text is replaced by the child tags Configure templated, with
 * the reader's own labels. The XML in the database is never touched, so this
 * is a view, not a rewrite.
 *
 * Costs nothing on a post without a guide: one `str_contains`.
 */
class Render
{
    /*
     * 🚨 Required, not `?UrlGenerator $url = null`: Laravel's container fills an
     * optional class parameter with its default, so a nullable here is null on
     * every real forum.
     */
    public function __construct(private readonly Labels $labels, private readonly UrlGenerator $url)
    {
    }

    public function __invoke(Renderer $renderer, mixed $context, string $xml, ?ServerRequestInterface $request = null): string
    {
        if (! Blocks::has($xml) || ! ($dom = Blocks::load($xml))) {
            return $xml;
        }

        foreach (Blocks::elements($dom) as $element) {
            $guide = Guide::parse(Blocks::body($element));

            // Nothing recognisable: leave the source showing rather than an empty card.
            if (! $guide->isEmpty()) {
                (new Card($dom, $element, $this->labels))->build($guide, $this->basedOnUrl($guide));
            }
        }

        $root = $dom->documentElement;

        return $root ? (string) $dom->saveXML($root) : $xml;
    }

    private function basedOnUrl(Guide $guide): ?string
    {
        return $guide->basedOn === null ? null : $this->url->to('forum')->route('stepwise.from', ['id' => $guide->basedOn]);
    }
}
