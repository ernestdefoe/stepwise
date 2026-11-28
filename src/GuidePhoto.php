<?php

namespace ErnestDefoe\Stepwise;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * An uploaded guide photo (`guide_photos`): its file name on the
 * `ernestdefoe-stepwise` disk, who uploaded it, and the post that first showed it.
 *
 * @property int $id
 * @property string $name
 * @property int|null $user_id
 * @property int|null $post_id
 * @property Carbon $created_at
 * @property string|null $url  set by Photos::store() for the API response
 */
class GuidePhoto extends AbstractModel
{
    protected $table = 'guide_photos';

    public const UPDATED_AT = null;

    public $timestamps = true;

    protected $casts = ['id' => 'integer', 'user_id' => 'integer', 'post_id' => 'integer', 'created_at' => 'datetime'];
}
