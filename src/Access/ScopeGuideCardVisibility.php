<?php

namespace ErnestDefoe\Stepwise\Access;

use Flarum\Post\Post;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * A guide is visible exactly when its post is: `Post::whereVisibleTo()` already
 * folds in the discussion's visibility (private discussions, restricted tags,
 * hidden and unapproved posts). The index never stores or trusts visibility.
 */
class ScopeGuideCardVisibility
{
    /** @param Builder<\ErnestDefoe\Stepwise\GuideCard> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        $query->whereIn('guide_cards.post_id', Post::whereVisibleTo($actor)->where('posts.type', 'comment')->select('posts.id'));
    }
}
