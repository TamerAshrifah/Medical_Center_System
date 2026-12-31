<?php

namespace App\Models;

use App\Enums\WorkScheduleTypeEnum;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasStandardTimestamps;
use App\Traits\HasMaker;

class WorkSchedule extends Model
{
    use HasStandardTimestamps, HasMaker;

    protected $guarded = [
        "id",
    ];
    protected function casts(): array
    {
        return [
            'effective_from_date' => 'datetime:Y-m-d',
            'effective_to_date' => 'datetime:Y-m-d',
        ];
    }
    public function dayWorkTimes()
    {
        return $this->hasMany(DayWorkTime::class, 'work_schedule_id');
    }

    protected function typeEnum(): string
    {
        return WorkScheduleTypeEnum::class;
    }

}
