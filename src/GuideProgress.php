<?php

namespace ErnestDefoe\Stepwise;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Flarum\Post\Post;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's place in one guide (`guide_progress`).
 *
 * @property int $id
 * @property int $user_id
 * @property int $post_id
 * @property int $position
 * @property list<int> $done
 * @property int $step
 * @property string $fingerprint
 * @property Carbon $started_at
 * @property Carbon|null $completed_at
 * @property Carbon $updated_at
 * @property-read Post|null $post
 */
class GuideProgress extends AbstractModel
{
    protected $table = 'guide_progress';

    public const CREATED_AT = null;

    public $timestamps = true;

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'post_id' => 'integer',
        'position' => 'integer',
        'step' => 'integer',
        'done' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
