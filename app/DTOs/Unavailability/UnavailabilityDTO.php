<?php

namespace App\DTOs\Unavailability;

use App\Enums\UnavailabilityReasonTypeEnum;
use App\Enums\UnavailabilityTypeEnum;
use App\Traits\ArrayableDto;
use Illuminate\Support\Arr;

readonly class UnavailabilityDTO
{
    use ArrayableDto {
        // Renaming the trait's toArray() method in this file
        // to avoid conflict with our own toArray() method.
        toArray as private allProperties;
    }

    public function __construct(
        public string $from_date,
        public string $to_date,
        public UnavailabilityTypeEnum $type,
        public UnavailabilityReasonTypeEnum $reason_type,
        public ?string $justification,
    ) {
    }
    public static function fromRequest(array $request): self
    {
        return new self(
            from_date: $request['from_date'],
            to_date: $request['to_date'],
            type: $request['type'],
            reason_type: $request['reason_type'],
            justification: isset($request['justification']) ? $request['justification'] : null,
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
