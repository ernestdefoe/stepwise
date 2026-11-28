<?php

namespace ErnestDefoe\Stepwise\Console;

use ErnestDefoe\Stepwise\Formatter\Blocks;
use ErnestDefoe\Stepwise\Index\Indexer;
use ErnestDefoe\Stepwise\GuideCard;
use Flarum\Console\AbstractCommand;
use Flarum\Post\CommentPost;

/**
 * Rebuilds the library index from the posts themselves, a chunk at a time.
 * For repairs only: posts are indexed as they are written and edited.
 * Reads posts in id order and checks each in PHP, so there is no LIKE scan;
 * a post that no longer holds a guide is re-synced to none, and cards whose
 * post is gone are removed.
 */
class ReindexCommand extends AbstractCommand
{
    public function __construct(private readonly Indexer $indexer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('stepwise:reindex')->setDescription('Rebuild the guide library index from the posts.');
    }

    protected function fire(): int
    {
        $count = 0;

        CommentPost::query()->where('type', CommentPost::$type)->select(['id', 'content'])->chunkById(500, function ($posts) use (&$count) {
            foreach ($posts as $post) {
                $xml = (string) $post->getRawOriginal('content');
                if (Blocks::has($xml)) {
                    $count += count($this->indexer->sync((int) $post->id, $xml));
                }
            }
        });

        // Posts that had a guide and lost it (edited while the extension was off) are cleared too.
        foreach (GuideCard::query()->distinct()->pluck('post_id')->chunk(500) as $ids) {
            $stale = $ids->diff(CommentPost::query()->whereIn('id', $ids->all())->pluck('id'));
            foreach ($stale as $id) {
                $this->indexer->forget((int) $id);
            }
        }

        $this->info("Indexed $count guides.");

        return 0;
    }
}
