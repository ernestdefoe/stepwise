<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

use ErnestDefoe\Stepwise\GuideTerm;
use ErnestDefoe\Stepwise\Words;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * `filter[title]=…`: guides with a title word starting with each word typed
 * ("dry pat" finds "Patch a hole in drywall"), on the word index in
 * `guide_terms`, so there is never a leading wildcard.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class TitleFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'title';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        /** @var DatabaseSearchState $state */
        $words = Words::split(mb_substr($this->asString($value), 0, 100), Words::MAX_TYPED);

        $apply = function ($query) use ($words) {
            foreach ($words as $word) {
                $query->whereIn('guide_cards.id', GuideTerm::query()->select('card_id')
                    ->where('kind', GuideTerm::WORD)
                    ->where('term', 'like', Like::prefix($word)));
            }
        };

        $negate ? $state->getQuery()->whereNot($apply) : $apply($state->getQuery());
    }
}
