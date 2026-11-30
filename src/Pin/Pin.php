<?php

namespace Ernestdefoe\Festoon\Pin;

use Flarum\Database\AbstractModel;

/**
 * A discussion Festoon claimed for an occasion.
 *
 * @property int $discussion_id
 * @property string $look_id
 * @property bool $released
 * @property \Carbon\Carbon $created_at
 */
class Pin extends AbstractModel
{
    protected $table = 'festoon_pins';

    protected $primaryKey = 'discussion_id';

    public $incrementing = false;

    protected $casts = ['discussion_id' => 'integer', 'released' => 'boolean', 'created_at' => 'datetime'];
}
