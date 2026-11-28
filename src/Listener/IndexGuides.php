<?php

namespace ErnestDefoe\Stepwise\Listener;

use ErnestDefoe\Stepwise\Formatter\Blocks;
use ErnestDefoe\Stepwise\Index\Indexer;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Revised;

/**
 * A post's guides are (re)indexed when it is written or edited.
 *
 * Hiding a post or a discussion changes nothing here: who may SEE a guide is
 * decided when it is read (Access\ScopeGuideCardVisibility), so the index never has
 * to agree with a permission.
 *
 * 🚨 Returns nothing, ever. Laravel's dispatcher stops at a listener that
 * returns false, so a `has() && index()` arrow function would silence every
 * extension after this one for each post without a guide (Recipes 1.1.1).
 */
class IndexGuides
{
    public function __construct(private readonly Indexer $indexer)
    {
    }

    public function handle(Posted|Revised $event): void
    {
        $post = $event->post;
        $xml = (string) $post->getParsedContentAttribute();

        // No guide before or after the save: no rows to replace, no query at all.
        if (! Blocks::has($xml) && ($event instanceof Posted || ! Blocks::has($event->oldContent))) {
            return;
        }

        $this->indexer->sync((int) $post->id, $xml);
    }
}
