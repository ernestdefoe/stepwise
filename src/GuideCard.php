<?php

namespace ErnestDefoe\Stepwise;

use Flarum\Database\AbstractModel;
use Flarum\Post\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One guide in the library index (`guide_cards`). Rebuilt from its post by
 * Index\Indexer; never edited on its own.
 *
 * @property int $id
 * @property int $post_id
 * @property int $position
 * @property string $title
 * @property string|null $image
 * @property int|null $difficulty
 * @property int|null $total_seconds
 * @property int|null $cost_minor
 * @property string|null $yields
 * @property int $step_count
 * @property int $group_count
 * @property int|null $based_on_post_id
 * @property-read Post|null $post
 */
class GuideCard extends AbstractModel
{
    protected $table = 'guide_cards';

    public $timestamps = false;

    protected $casts = [
        'id' => 'integer',
        'post_id' => 'integer',
        'position' => 'integer',
        'difficulty' => 'integer',
        'total_seconds' => 'integer',
        'cost_minor' => 'integer',
        'step_count' => 'integer',
        'group_count' => 'integer',
        'based_on_post_id' => 'integer',
    ];

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** @return HasMany<GuideTerm, $this> */
    public function terms(): HasMany
    {
        return $this->hasMany(GuideTerm::class, 'card_id');
    }

    /**
     * Guides this person may see: visibility is the post's own, decided now.
     * `Post::whereVisibleTo()` already folds in the discussion's (private
     * discussions, restricted tags, hidden and unapproved posts).
     *
     * @param Builder<self> $query
     */
    public function scopeVisibleTo(Builder $query, \Flarum\User\User $actor): void
    {
        $query->whereIn('guide_cards.post_id', Post::whereVisibleTo($actor)->where('posts.type', 'comment')->select('posts.id'));
    }
}
