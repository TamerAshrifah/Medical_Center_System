<?php

namespace App\Http\Resources\WorkSchedule;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkScheduleToDoctorResource extends JsonResource
{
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
        ];
    }
}
