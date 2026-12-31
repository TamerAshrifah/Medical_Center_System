<?php

namespace App\Repositories;

use App\Models\Admin;
use App\Models\Doctor;
use App\Models\Unavailability;
use App\Repositories\Interfaces\UnavailabilityRepositoryInterface;
use Carbon\Carbon;

class UnavailabilityRepository extends Repository implements UnavailabilityRepositoryInterface
{
    // whereHasMorph: the unavailabilities of a deleted doctor are not listed anymore
    public function paginateDoctorsUnavailabilities(bool $withPassed = false, int $perPage = 10)
    {
        return Unavailability::query()
            ->whereHasMorph('maker', Doctor::class)
            ->with(with_user('maker'))
            ->orderBy('created_at', 'desc')
            ->orderByDesc('id')
            ->when(!$withPassed, fn($q) => $q->where('to_date', '>=', Carbon::today()))
            ->paginate($perPage);
    }

    public function paginateDoctorUnavailabilities(bool $withPassed, int $perPage, int $doctorId)
    {
        return Unavailability::query()
            ->whereHasMorph('maker', Doctor::class, fn($q) => $q->whereKey($doctorId))
            ->with(with_user('maker'))
            ->orderBy('created_at', 'desc')
            ->orderByDesc('id')
            ->when(!$withPassed, fn($q) => $q->where('to_date', '>=', Carbon::today()))
            ->paginate($perPage);
    }

    public function paginateMedicalUnavailabilities(bool $withPassed = false, int $perPage = 10)
    {
        return Unavailability::query()
            ->whereHasMorph('maker', Admin::class)
            ->with(with_user('maker'))
            ->when(!$withPassed, fn($q) => $q->where('to_date', '>=', Carbon::today()))
            ->orderBy('created_at', 'desc')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function isMedicalCenterUnavailability(string $dateOfDay): Unavailability|null
    {
        return Unavailability::query()
            ->forMedicalCenter()
            ->where('from_date', '<=', $dateOfDay)
            ->where('to_date', '>=', $dateOfDay)
            ->first();
    }

    public function isDoctorUnavailability(string $dateOfDay, int $doctorId): Unavailability|null
    {
        return Unavailability::query()
            ->forDoctor($doctorId)
            ->where('from_date', '<=', $dateOfDay)
            ->where('to_date', '>=', $dateOfDay)
            ->first();
    }

    public function isThereConflictWithAnotherUnavailabilityForDoctor(string $startDate, string $endDate, int $doctorId): bool
    {
        return Unavailability::query()
            ->forDoctor($doctorId)
            ->whereDate('from_date', '<=', $endDate)
            ->whereDate('to_date', '>=', $startDate)
            ->exists();
    }

    public function isThereConflictWithAnotherUnavailabilityForMedicalCenter(string $startDate, string $endDate): bool
    {
        return Unavailability::query()
            ->forMedicalCenter()
            ->whereDate('from_date', '<=', $endDate)
            ->whereDate('to_date', '>=', $startDate)
            ->exists();
    }

}
