<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

use ErnestDefoe\Stepwise\GuideTerm;
use ErnestDefoe\Stepwise\Items;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * `filter[needs]=drywall saw`: guides whose tools or materials include an item
 * starting with what was typed, read the way the index reads items (Items::key).
 * Several items, separated by commas, must all be needed.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class NeedsFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public const MAX_ITEMS = 5;

    public function getFilterKey(): string
    {
        return 'needs';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        /** @var DatabaseSearchState $state */
        $keys = array_slice(array_filter(array_map(fn ($item) => Items::key((string) $item), explode(',', mb_substr($this->asString($value), 0, 300)))), 0, self::MAX_ITEMS);

        $apply = function ($query) use ($keys) {
            foreach ($keys as $key) {
                $query->whereIn('guide_cards.id', GuideTerm::query()->select('card_id')
                    ->whereIn('kind', [GuideTerm::TOOL, GuideTerm::MATERIAL])
                    ->where('term', 'like', Like::prefix($key)));
            }
        };

        $negate ? $state->getQuery()->whereNot($apply) : $apply($state->getQuery());
    }
}
