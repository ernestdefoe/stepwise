<?php

namespace ErnestDefoe\Stepwise;

use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\Post\Post;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 *
 * Who may see a card is its post's visibility, through Flarum's visibility scopes
 * (Access\ScopeGuideCardVisibility, registered in extend.php): `whereVisibleTo($actor)`.
 */
class GuideCard extends AbstractModel
{
    use ScopeVisibilityTrait;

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
}
