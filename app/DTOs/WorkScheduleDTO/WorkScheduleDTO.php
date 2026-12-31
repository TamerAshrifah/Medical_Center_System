<?php

namespace App\DTOs\WorkScheduleDTO;

use App\Enums\WorkScheduleTypeEnum;
use App\Traits\ArrayableDto;
use Illuminate\Support\Arr;

readonly class WorkScheduleDTO
{
    use ArrayableDto {
        // Renaming the trait's toArray() method in this file
        // to avoid conflict with our own toArray() method.
        toArray as private allProperties;
    }

    public function __construct(
        public string $effective_from_date,
        public WorkScheduleTypeEnum $type,
    ) {
    }
    public static function fromRequest(array $request): self
    {
        return new self(
            effective_from_date: $request['effective_from_date'],
            type: $request['type'],
        );
    }

    /**
     * Every property except "type", which isn't a column: it follows from the maker the record
     * is created through (see HasMaker).
     */
    public function toArray(): array
    {
        return Arr::except($this->allProperties(), 'type');
    }
}
