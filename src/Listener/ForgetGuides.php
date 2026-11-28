<?php

namespace ErnestDefoe\Stepwise\Listener;

use ErnestDefoe\Stepwise\Index\Indexer;
use ErnestDefoe\Stepwise\Photos\Photos;
use Flarum\Post\Event\Deleted;

/** A deleted post takes its guides and the photos only it showed. The foreign keys cascade too; this covers a database that ignores them. */
class ForgetGuides
{
    public function __construct(private readonly Indexer $indexer, private readonly Photos $photos)
    {
    }

    public function handle(Deleted $event): void
    {
        $id = (int) $event->post->id;
        $this->indexer->forget($id);
        $this->photos->release($id);
    }
}
