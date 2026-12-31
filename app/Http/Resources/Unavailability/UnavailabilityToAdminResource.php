<?php

namespace App\Http\Resources\Unavailability;

use App\Traits\FormatsMaker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Traits\FormatsTimestamps;

class UnavailabilityToAdminResource extends JsonResource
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
            'from_date' => $this->from_date->format('Y-m-d'),
            'to_date' => $this->to_date->format('Y-m-d'),
            'reason_type' => $this->reason_type,
            'justification' => $this->justification,
            'type' => $this->type,
            ...$this->makerFields(),
            ...$this->timestamps(),
        ];
    }
}
