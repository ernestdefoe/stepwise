<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

use Flarum\Post\Post;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;
use Flarum\Tags\Tag;

/**
 * `filter[tag]=<slug>`: guides in discussions with this tag. Registered only
 * while Tags is enabled (extend.php, Extend\Conditional), so nothing here loads
 * a Tags class otherwise. A tag the reader may not see matches nothing.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class TagFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'tag';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        /** @var DatabaseSearchState $state */
        $tagId = Tag::whereVisibleTo($state->getActor())->where('slug', mb_substr($this->asString($value), 0, 100))->value('id');

        $posts = Post::query()->select('posts.id')
            ->join('discussion_tag', 'discussion_tag.discussion_id', '=', 'posts.discussion_id')
            ->where('discussion_tag.tag_id', (int) $tagId);

        $state->getQuery()->whereIn('guide_cards.post_id', $posts, 'and', $negate);
    }
}
