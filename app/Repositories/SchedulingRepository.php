<?php

namespace App\Repositories;

use App\Enums\WorkScheduleTypeEnum;
use App\Models\Admin;
use App\Models\Doctor;
use App\Models\WorkSchedule;
use App\Repositories\Interfaces\SchedulingRepositoryInterface;
use App\Repositories\Interfaces\UnavailabilityRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class SchedulingRepository extends Repository implements SchedulingRepositoryInterface
{
    public function __construct(
        protected UnavailabilityRepositoryInterface $unavailabilityRepository,
    ) {
    }

    public function paginateDoctorsWorkSchedules(bool $withExpired = false, bool $withUnactiveDoctors = false, int $perPage = 10)
    {
        return WorkSchedule::query()
            // Always requires an existing (not deleted) doctor; the active-only filter stays optional
            ->whereHasMorph('maker', Doctor::class, fn($q) => $q->when(!$withUnactiveDoctors, fn($q2) => $q2->active()))
            ->with([
                'maker:id,user_id,is_active',
                'maker.user:id,first_name,last_name',
            ])
            ->orderBy('created_at', 'desc')
            ->orderByDesc('id')
            ->when(!$withExpired, function ($q) {
                $q->where(function ($q2) {
                    $q2->where('effective_to_date', '>=', Carbon::today())
                        ->orWhereNull('effective_to_date');
                });
            })
            ->paginate($perPage);
    }
    public function paginateDoctorWorkSchedules(int $doctorId, bool $withExpired = false, int $perPage = 10)
    {
        // whereHasMorph: the schedules of a deleted doctor are not listed
        return WorkSchedule::query()
            ->whereHasMorph('maker', Doctor::class, fn($q) => $q->whereKey($doctorId))
            ->with(with_user('maker'))
            ->when(!$withExpired, function ($q) {
                $q->where(function ($q2) {
                    $q2->where('effective_to_date', '>=', Carbon::today())
                        ->orWhereNull('effective_to_date');
                });
            })
            ->orderBy('created_at', 'desc')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
    public function paginateMedicalCenterWorkSchedules(bool $withExpired = false, int $perPage = 10)
    {
        return WorkSchedule::query()
            ->whereHasMorph('maker', Admin::class)
            ->with(with_user('maker'))
            ->when(!$withExpired, function ($q) {
                $q->where(function ($q2) {
                    $q2->where('effective_to_date', '>=', Carbon::today())
                        ->orWhereNull('effective_to_date');
                });
            })
            ->orderBy('created_at', 'desc')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
    public function allMedicalCenterWorkSchedules(bool $withExpired = false, bool $withMaker = false, bool $withDayWorkTimes = false)
    {
        return WorkSchedule::query()
            ->whereHasMorph('maker', Admin::class)
            ->when(!$withExpired, function ($q) {
                $q->where(function ($q2) {
                    $q2->where('effective_to_date', '>=', Carbon::today())
                        ->orWhereNull('effective_to_date');
                });
            })
            ->when($withMaker, fn($q) => $q->with('maker'))
            ->when($withDayWorkTimes, fn($q) => $q->with('dayWorkTimes'))
            ->orderBy('effective_from_date')
            ->orderBy('id')
            ->get();
    }
    public function findOldestMedicalCenterWorkSchedule(bool $considerExpiration = true, $failIfNotExists = true): WorkSchedule|null
    {
        $today = Carbon::today();
        $query = WorkSchedule::query()
            ->forMedicalCenter()
            ->when(
                $considerExpiration,
                fn($q) => $q->where(
                    fn($active) => $active->whereNull('effective_to_date')
                        ->orWhere('effective_to_date', '>=', $today)
                )
            )
            ->orderBy('effective_from_date')
            ->orderBy('id');

        return $failIfNotExists ?
            $query->firstOrFail() :
            $query->first();
    }
    public function getDoctorsNotExpiredWorkSchedulesContainOrAfterDate(string $addedScheduleEffectiveFromDate)
    {
        return WorkSchedule::query()
            ->selectRaw('day_work_times.weekday_id, min(time(day_work_times.start_time)) as start_time, max(time(day_work_times.end_time)) as end_time')
            ->join('day_work_times', 'work_schedules.id', '=', 'day_work_times.work_schedule_id')
            ->whereHasMorph('maker', Doctor::class)
            ->where(function ($q) use ($addedScheduleEffectiveFromDate) {
                $q->where('work_schedules.effective_to_date', '>=', $addedScheduleEffectiveFromDate)
                    ->orWhereNull('work_schedules.effective_to_date');
            })
            ->groupBy('day_work_times.weekday_id')
            ->get();
    }
    public function findLastDoctorWorkSchedule($failIfNotExists, int $doctorId): WorkSchedule|null
    {
        $query = WorkSchedule::query()
            ->forDoctor($doctorId)
            ->WhereNull('effective_to_date');

        return $failIfNotExists ? $query->firstOrFail() : $query->first();
    }
    public function updateLastWorkScheduleExpireDate(string $effectiveToDate, WorkScheduleTypeEnum $type, int $makerId): bool
    {
        $workSchedule = ($type == WorkScheduleTypeEnum::MEDICAL_CENTER) ?
            // Find last medical center work schedule 
            WorkSchedule::query()->forMedicalCenter()
                ->whereNull('effective_to_date')
                ->first() :
            $this->findLastDoctorWorkSchedule(false, $makerId);

        if (!$workSchedule)
            return true;

        return $workSchedule->update([
            'effective_to_date' => $effectiveToDate
        ]) > 0;
    }
    public function allAvailableTimesToBook(string $dateOfDay, int $doctorId, bool $failIfScheduleNotExists = true)
    {
        $d = date_ymd($dateOfDay);
        if (
            $this->unavailabilityRepository->isMedicalCenterUnavailability($d) ||
            $this->unavailabilityRepository->isDoctorUnavailability($d, $doctorId)
        )
            return Collection::empty();

        $query = WorkSchedule::query()
            ->with(['dayWorkTimes'])
            ->forDoctor($doctorId)
            ->where(function ($query) use ($dateOfDay) {
                $query->where(function ($query) use ($dateOfDay) {
                    $query->where('effective_from_date', '<=', $dateOfDay)
                        ->where('effective_to_date', '>=', $dateOfDay);
                })
                    ->orWhere(function ($query) use ($dateOfDay) {
                        $query->where('effective_from_date', '<=', $dateOfDay)
                            ->whereNull('effective_to_date');
                    });
            })
            ->orderByRaw('effective_to_date is null asc')
            ->orderByDesc('effective_from_date')
            ->orderByDesc('id');

        if ($failIfScheduleNotExists)
            return $query->firstOrFail()->dayWorkTimes;

        $returned = $query->first();
        return $returned ?
            $returned->dayWorkTimes :
            Collection::empty();
    }
}
