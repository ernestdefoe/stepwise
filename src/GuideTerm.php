<?php

namespace ErnestDefoe\Stepwise;

use Flarum\Database\AbstractModel;

/**
 * A word, item or photo name a guide is found by (`guide_terms`; see its migration).
 *
 * @property int $id
 * @property int $card_id
 * @property string $kind
 * @property string $term
 * @property string|null $label
 */
class GuideTerm extends AbstractModel
{
    public const WORD = 'word';
    public const TOOL = 'tool';
    public const MATERIAL = 'material';
    public const PHOTO = 'photo';

    protected $table = 'guide_terms';

    public $timestamps = false;

    protected $casts = ['id' => 'integer', 'card_id' => 'integer'];
}
