<?php

namespace App\Http\Resources\WorkSchedule;

use App\Traits\FormatsMaker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Traits\FormatsTimestamps;

class WorkScheduleToAdminResource extends JsonResource
{
    use FormatsTimestamps, FormatsMaker;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'effective_from_date' => $this->effective_from_date->format('Y-m-d'),
            'effective_to_date' => $this->effective_to_date ?
                $this->effective_to_date->format('Y-m-d') : null,
            'type' => $this->type,
            ...$this->makerFields(),
            ...$this->timestamps(),
        ];
    }
}
