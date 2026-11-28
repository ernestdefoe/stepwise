<?php

namespace ErnestDefoe\Stepwise\Search;

use ErnestDefoe\Stepwise\GuideCard;
use Flarum\Search\Database\AbstractSearcher;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/** The library: guides in posts this reader may see (Access\ScopeGuideCardVisibility). */
class GuideSearcher extends AbstractSearcher
{
    /** @return Builder<GuideCard> */
    public function getQuery(User $actor): Builder
    {
        return GuideCard::query()->select('guide_cards.*')->whereVisibleTo($actor);
    }
}
