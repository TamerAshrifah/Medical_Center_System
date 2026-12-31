<?php

namespace App\Traits;

use App\Models\Unavailability;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * The other side of HasMaker, for the models that unavailabilities and work schedules
 * belong to (Doctor, and Admin for the medical center's ones).
 */
trait IsMaker
{
    public function unavailabilities(): MorphMany
    {
        return $this->morphMany(Unavailability::class, 'maker');
    }

    public function workSchedules(): MorphMany
    {
        return $this->morphMany(WorkSchedule::class, 'maker');
    }
}
