<?php

namespace ErnestDefoe\Stepwise\Search\Filter;

use ErnestDefoe\Stepwise\GuideCard;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;
use Illuminate\Database\Query\JoinClause;

/**
 * `filter[started]=1`: guides the reader has begun and not finished, the most
 * recently followed first: the library's "Continue where you left off".
 * `filter[-started]=1` is every guide the reader has not got going. Only ever
 * the reader's own progress; a guest has none.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class StartedFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'started';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        /** @var DatabaseSearchState $state */
        $actor = $state->getActor();
        $query = $state->getQuery();

        // A guest has started nothing: `started` matches nothing, `-started` everything.
        if ($actor->isGuest()) {
            if (! $negate) {
                $query->whereIn('guide_cards.id', []);
            }

            return;
        }

        if ($negate) {
            $query->whereNotIn('guide_cards.id', GuideCard::query()->select('guide_cards.id')
                ->join('guide_progress', fn (JoinClause $join) => $this->join($join, $actor->id))
                ->whereNull('guide_progress.completed_at'));

            return;
        }

        $query->join('guide_progress', fn (JoinClause $join) => $this->join($join, $actor->id))
            ->whereNull('guide_progress.completed_at')
            ->orderByDesc('guide_progress.updated_at');
    }

    private function join(JoinClause $join, int $userId): void
    {
        $join->on('guide_progress.post_id', '=', 'guide_cards.post_id')
            ->on('guide_progress.position', '=', 'guide_cards.position')
            ->where('guide_progress.user_id', '=', $userId);
    }
}
