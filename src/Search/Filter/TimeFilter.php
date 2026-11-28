<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * `filter[time]=3600`: guides that take at most this many seconds, written or
 * added up from their groups. A guide with no time given is left out.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class TimeFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'time';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        /** @var DatabaseSearchState $state */
        $seconds = max(0, $this->asInt($value));
        $query = $state->getQuery();

        $negate
            ? $query->where(fn ($q) => $q->where('guide_cards.total_seconds', '>', $seconds)->orWhereNull('guide_cards.total_seconds'))
            : $query->where('guide_cards.total_seconds', '<=', $seconds);
    }
}
