<?php

namespace ErnestDefoe\Stepwise\Console;

use ErnestDefoe\Stepwise\Formatter\Blocks;
use ErnestDefoe\Stepwise\GuideCard;
use ErnestDefoe\Stepwise\Index\Indexer;
use Flarum\Console\AbstractCommand;
use Flarum\Post\CommentPost;

/**
 * Rebuilds the library index from the posts themselves, a chunk at a time.
 * For repairs only: posts are indexed as they are written and edited.
 *
 * Reads posts in id order and checks each in PHP, so there is no LIKE scan.
 * A post that holds a guide is re-synced; a post that has cards but no longer
 * holds a guide is re-synced to none; cards whose post is gone are removed.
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
            $carded = array_flip(GuideCard::query()->whereIn('post_id', $posts->pluck('id')->all())->distinct()->pluck('post_id')->all());

            foreach ($posts as $post) {
                $xml = (string) $post->getRawOriginal('content');
                if (Blocks::has($xml) || isset($carded[$post->id])) {
                    $count += count($this->indexer->sync((int) $post->id, $xml));
                }
            }
        });

        // Cards whose post was deleted without an event (a direct database delete). Each pass
        // deletes what it read, so the next pass asks again from the start (no offset to skip).
        while ($orphans = GuideCard::query()->whereDoesntHave('post')->distinct()->limit(500)->pluck('post_id')->all()) {
            foreach ($orphans as $postId) {
                $this->indexer->forget((int) $postId);
            }
        }

        $this->info("Indexed $count guides.");

        return 0;
    }
}
