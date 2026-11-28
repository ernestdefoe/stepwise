<?php

namespace ErnestDefoe\Stepwise\Listener;

use ErnestDefoe\Stepwise\Index\Indexer;
use Flarum\Post\Event\Deleted;

/**
 * A deleted post takes its guides with it. The foreign keys cascade too; this covers a database
 * that ignores them. Photos only it showed are deleted by the daily prune, not in this request.
 */
class ForgetGuides
{
    public function __construct(private readonly Indexer $indexer)
    {
    }

    public function handle(Deleted $event): void
    {
        $this->indexer->forget((int) $event->post->id);
    }
}
