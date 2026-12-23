<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Points of a form submission with this option in the status field are created with this status.
 */
class FormDefinitionToMapPointStatus extends Model
{
    protected $fillable = [
        'form_definition_to_map_point_id',
        'option_value',
        'map_point_status_id',
    ];

    /**
     * @return BelongsTo<FormDefinitionToMapPoint, $this>
     */
    public function mapping(): BelongsTo
    {
        return $this->belongsTo(FormDefinitionToMapPoint::class, 'form_definition_to_map_point_id');
    }

    /**
     * @return BelongsTo<MapPointStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(MapPointStatus::class, 'map_point_status_id');
    }
}
