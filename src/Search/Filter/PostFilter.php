<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * `filter[post]=12,15`: the guides in these posts, so the cards on a page ask
 * for their reader's progress in one request.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class PostFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public const MAX_POSTS = 50;

    public function getFilterKey(): string
    {
        return 'post';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        /** @var DatabaseSearchState $state */
        $ids = array_slice(array_values(array_filter(array_map('intval', $this->asStringArray($value)), fn ($id) => $id > 0)), 0, self::MAX_POSTS);

        $state->getQuery()->whereIn('guide_cards.post_id', $ids ?: [0], 'and', $negate);
    }
}
