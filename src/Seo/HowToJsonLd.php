<?php

namespace ErnestDefoe\Stepwise\Seo;

use ErnestDefoe\Stepwise\Formatter\Blocks;
use ErnestDefoe\Stepwise\Formatter\Labels;
use Flarum\Frontend\Document;
use Flarum\Http\RequestUtil;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * schema.org HowTo data for a discussion whose first post holds a guide.
 *
 * 🚨 Only the HowTo, never the page: FoF SEO already describes the discussion
 * and the trail, and two answers to one question confuse search engines. If
 * something else on the page already published a HowTo, we stand down.
 *
 * Only the FIRST guide in the FIRST post counts: one main HowTo per page.
 *
 * No query on a discussion page whose first post is in the page and has no
 * card; otherwise two (the first post, and its author, eager loaded); nothing
 * on any other page.
 */
class HowToJsonLd
{
    public function __construct(private readonly Labels $labels, private readonly Schema $schema, private readonly LoggerInterface $log)
    {
    }

    public function __invoke(Document $document, ServerRequestInterface $request): void
    {
        if ($request->getAttribute('routeName') !== 'discussion') {
            return;
        }

        $parameters = (array) $request->getAttribute('routeParameters');
        $id = (int) explode('-', (string) ($parameters['id'] ?? ''), 2)[0];

        if ($id <= 0 || $this->alreadyThere($document) || $this->firstPostHasNoCard($document)) {
            return;
        }

        try {
            $this->write($document, $request, $id);
        } catch (\Throwable $e) {
            // Structured data is a nicety: it never costs a visitor the page. Logged so a broken guide can be found.
            $this->log->warning('[stepwise] HowTo data skipped for discussion '.$id.': '.$e->getMessage());
        }
    }

    private function write(Document $document, ServerRequestInterface $request, int $id): void
    {
        /** @var CommentPost|null $post */
        $post = Post::whereVisibleTo(RequestUtil::getActor($request))
            ->where('discussion_id', $id)
            ->where('number', 1)
            ->where('type', CommentPost::$type)
            ->with('user')
            ->first();

        $guide = $post ? (Blocks::guides((string) $post->getParsedContentAttribute())[0] ?? null) : null;
        if (! $post || ! $guide) {
            return;
        }

        $data = $this->schema->howTo($guide, [
            'name' => (string) ($document->title ?? ''),
            'author' => $post->user?->display_name,
            'published' => $post->created_at?->toAtomString(),
            'url' => (string) ($document->canonicalUrl ?? ''),
            'currency' => $this->labels->currency(),
        ]);

        // JSON_HEX_TAG: a step that says "</script>" cannot end the block early.
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

        if ($json !== false) {
            $document->head[] = '<script type="application/ld+json">'.$json.'</script>';
        }
    }

    private function alreadyThere(Document $document): bool
    {
        foreach ($document->head as $tag) {
            if (is_string($tag) && preg_match('/"@type"\s*:\s*"HowTo"/', $tag)) {
                return true;
            }
        }

        return false;
    }

    /** The usual page already carries the first post, rendered: no card in it means no guide, and no query. */
    private function firstPostHasNoCard(Document $document): bool
    {
        $api = $document->payload['apiDocument'] ?? null;
        $included = is_object($api) && isset($api->included) && is_array($api->included) ? $api->included : [];

        foreach ($included as $resource) {
            if (is_object($resource) && ($resource->type ?? null) === 'posts' && (int) ($resource->attributes->number ?? 0) === 1) {
                $html = $resource->attributes->contentHtml ?? null;

                return is_string($html) && ! str_contains($html, 'class="Guide"');
            }
        }

        return false;
    }
}
