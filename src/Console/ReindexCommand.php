<?php

namespace ErnestDefoe\Stepwise\Console;

use ErnestDefoe\Stepwise\Formatter\Blocks;
use ErnestDefoe\Stepwise\Index\Indexer;
use Flarum\Console\AbstractCommand;
use Flarum\Post\CommentPost;

/**
 * Rebuilds the library index from the posts themselves, a chunk at a time.
 * For repairs only: posts are indexed as they are written and edited.
 * Reads posts in id order and checks each in PHP, so there is no LIKE scan.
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

        $this->info("Indexed $count guides.");

        return 0;
    }
}
