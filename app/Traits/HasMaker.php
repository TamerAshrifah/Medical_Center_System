<?php

namespace App\Traits;

use App\Models\Admin;
use App\Models\Doctor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * For the records that belong either to a doctor or to the whole medical center
 * (Unavailability, WorkSchedule).
 *
 * `maker` is a polymorphic relation over `maker_type` and `maker_id`:
 *   'doctor' => the Doctor the record is for;
 *   'admin'  => the Admin who made it for the medical center.
 * (The short type names come from the morph map in AppServiceProvider.)
 *
 * The `type` attribute (doctor / medical_center) is derived from `maker_type`, it isn't stored.
 */
trait HasMaker
{
    /**
     * The enum that names the two kinds of this record, e.g. WorkScheduleTypeEnum::class.
     */
    abstract protected function typeEnum(): string;

    public function initializeHasMaker(): void
    {
        $this->mergeCasts(['maker_id' => 'integer']);
    }

    public function maker(): MorphTo
    {
        return $this->morphTo();
    }

    public function isForDoctor(): bool
    {
        return $this->maker_type === Relation::getMorphAlias(Doctor::class);
    }

    protected function type(): Attribute
    {
        return Attribute::get(fn() => match ($this->maker_type) {
            Relation::getMorphAlias(Doctor::class) => $this->typeEnum()::DOCTOR,
            Relation::getMorphAlias(Admin::class) => $this->typeEnum()::MEDICAL_CENTER,
            default => null,
        });
    }

    /**
     * All the doctors' records.
     */
    public function scopeForDoctors(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('maker_type'), Relation::getMorphAlias(Doctor::class));
    }

    /**
     * The records of one doctor.
     */
    public function scopeForDoctor(Builder $query, int $doctorId): Builder
    {
        return $query
            ->where($this->qualifyColumn('maker_type'), Relation::getMorphAlias(Doctor::class))
            ->where($this->qualifyColumn('maker_id'), $doctorId);
    }

    /**
     * The medical center's records.
     */
    public function scopeForMedicalCenter(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('maker_type'), Relation::getMorphAlias(Admin::class));
    }
}
