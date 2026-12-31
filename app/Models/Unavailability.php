<?php

namespace App\Models;

use App\Enums\UnavailabilityReasonTypeEnum;
use App\Enums\UnavailabilityTypeEnum;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasStandardTimestamps;
use App\Traits\HasMaker;

class Unavailability extends Model
{
    use HasStandardTimestamps, HasMaker;

    protected $guarded = [
        "id",
    ];
    protected function casts(): array
    {
        return [
            'from_date' => 'datetime:Y-m-d',
            'to_date' => 'datetime:Y-m-d',
            'reason_type' => UnavailabilityReasonTypeEnum::class,
        ];
    }

    protected function typeEnum(): string
    {
        return UnavailabilityTypeEnum::class;
    }

}
