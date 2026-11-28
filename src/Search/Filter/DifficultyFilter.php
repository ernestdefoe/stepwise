<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * `filter[difficulty]=2` or `=1,2`: guides at these levels (1 easy … 4 expert).
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class DifficultyFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'difficulty';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        /** @var DatabaseSearchState $state */
        $levels = array_values(array_intersect(array_map('intval', $this->asStringArray($value)), [1, 2, 3, 4]));

        $state->getQuery()->whereIn('guide_cards.difficulty', $levels ?: [0], 'and', $negate);
    }
}
