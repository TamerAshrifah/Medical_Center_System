<?php

namespace App\Services;

use App\DTOs\DayWorkTime\DayWorkTimeDTO;
use App\DTOs\WorkScheduleDTO\WorkScheduleDTO;
use App\Enums\WorkScheduleTypeEnum;
use App\GeneralClasses\Response;
use App\Models\Admin;
use App\Models\DayWorkTime;
use App\Models\Doctor;
use App\Models\WeekDay;
use App\Models\WorkSchedule;
use App\Repositories\Interfaces\SchedulingRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use Carbon\Carbon;
use DB;

class SchedulingService extends Service
{
    public function __construct(
        protected SchedulingRepositoryInterface $schedulingRepository,
        protected UserRepositoryInterface $userRepository,
    ) {
        parent::__construct();
    }
    public function allWeekDays()
    {
        return ok(null, WeekDay::all());
    }
    public function paginateDoctorsWorkSchedules(bool $withExpired, bool $withUnactiveDoctors): Response
    {
        $records = $this->schedulingRepository->paginateDoctorsWorkSchedules($withExpired, $withUnactiveDoctors, $this->perPage);
        return ok($this->paginationMessage($records), $records->items());
    }
    public function paginateMedicalCenterWorkSchedules(bool $withExpired = false): Response
    {
        $records = $this->schedulingRepository->paginateMedicalCenterWorkSchedules($withExpired, $this->perPage);
        return ok($this->paginationMessage($records), $records->items());
    }
    public function paginateDoctorWorkSchedules(int $doctorId, bool $withExpired = false): Response
    {
        $records = $this->schedulingRepository->paginateDoctorWorkSchedules($doctorId, $withExpired, $this->perPage);

        return ok($this->paginationMessage($records), $records->items());
    }
    /**
     * Splits a doctor's schedule along the medical center's schedules that are in effect on or after its
     * start date, keeping only the days and hours that fall within the center's working hours.
     *
     * @return array<int, array{effective_from_date: string, days: DayWorkTimeDTO[]}>
     */
    private function doctorScheduleSegments(WorkScheduleDTO $dto, array $dayWorkTimeDTOs): array
    {
        $startDate = date_ymd($dto->effective_from_date);
        $segments = [];

        foreach ($this->schedulingRepository->allMedicalCenterWorkSchedules(false, false, true) as $center) {
            // a center schedule that ends before the doctor's one starts doesn't apply to it
            if ($center->effective_to_date && date_ymd($center->effective_to_date) < $startDate)
                continue;

            $centerDays = $center->dayWorkTimes->keyBy('weekday_id');
            $days = [];
            foreach ($dayWorkTimeDTOs as $dayDTO) {
                $centerDay = $centerDays->get($dayDTO->weekday_id);
                if (!$centerDay)
                    continue;

                // "H:i" strings compare correctly as times
                $day = DayWorkTimeDTO::copy($dayDTO);
                $day->start_time = max(Carbon::parse($dayDTO->start_time)->format('H:i'), $centerDay->start_time->format('H:i'));
                $day->end_time = min(Carbon::parse($dayDTO->end_time)->format('H:i'), $centerDay->end_time->format('H:i'));
                if ($day->start_time < $day->end_time) // otherwise it's entirely outside the center's hours
                    $days[] = $day;
            }

            $segments[] = [
                'effective_from_date' => max($startDate, date_ymd($center->effective_from_date)),
                'days' => $days,
            ];
        }

        return $segments;
    }

    private function handleDoctorWorkScheduleCreation($workScheduleDTO, array $segments, Doctor $doctor)
    {
        foreach ($segments as $segment) {
            $isUpdated = $this->schedulingRepository->updateLastWorkScheduleExpireDate(
                Carbon::parse($segment['effective_from_date'])->subDay()->toDateString(),
                $workScheduleDTO->type,
                $doctor->id
            );
            if (!$isUpdated)
                throw new \Exception('Failed to update last work schedule, please try again');

            $workSchedule = $doctor->workSchedules()->create(WorkScheduleDTO::fromRequest([
                'effective_from_date' => $segment['effective_from_date'],
                'type' => $workScheduleDTO->type
            ])->toArray());
            if (!$workSchedule)
                throw new \Exception('Failed to create work schedule, please try again');

            foreach ($segment['days'] as $dayWorkTimeDTO) {
                $dayWorkTimeDTO->work_schedule_id = $workSchedule->id;
                $createdRecord = DayWorkTime::create($dayWorkTimeDTO->toArray());
                if (!$createdRecord)
                    throw new \Exception('Failed to create work schedule, please try again');
            }
        }
    }
    private function handleCenterWorkScheduleCreation($workScheduleDTO, $dayWorkTimeDTOs, Admin $admin)
    {
        $isUpdated = $this->schedulingRepository->updateLastWorkScheduleExpireDate(
            Carbon::parse($workScheduleDTO->effective_from_date)->subDay()->toDateString(),
            $workScheduleDTO->type,
            $admin->id
        );
        if (!$isUpdated)
            throw new \Exception('Failed to update last work schedule, please try again');

        $workSchedule = $admin->workSchedules()->create($workScheduleDTO->toArray());
        if (!$workSchedule)
            throw new \Exception('Failed to create work schedule, please try again');

        foreach ($dayWorkTimeDTOs as $dayWorkTimeDTO) {
            $dayWorkTimeDTO->work_schedule_id = $workSchedule->id;
            $createdRecord = DayWorkTime::create($dayWorkTimeDTO->toArray());
            if (!$createdRecord)
                throw new \Exception('Failed to create work schedule, please try again');
        }
    }
    public function createWorkSchedule(
        WorkScheduleDTO $dto,
        array $dayWorkTimeDTOs,
        int $makerId,
    ): Response {
        foreach ($dayWorkTimeDTOs as $item)
            if (!$item instanceof DayWorkTimeDTO)
                return fail('Back-End Error: Invalid data type in day work times array', 500);

        // $makerId is a doctor id or an admin id (not a user id); the schedule type says which one
        $isDoctor = $dto->type == WorkScheduleTypeEnum::DOCTOR;
        $maker = $isDoctor ? Doctor::findOrFail($makerId) : Admin::findOrFail($makerId);

        $segments = [];
        if ($isDoctor) {
            $segments = $this->doctorScheduleSegments($dto, $dayWorkTimeDTOs);
            // saving it would only replace the current schedule with an empty one
            if (!array_filter(array_column($segments, 'days')))
                return fail('None of the given days and times are within the medical center\'s work schedule', 422);
        }

        DB::transaction(function () use ($dto, $dayWorkTimeDTOs, $maker, $isDoctor, $segments) {
            if ($isDoctor)
                $this->handleDoctorWorkScheduleCreation($dto, $segments, $maker);
            else
                $this->handleCenterWorkScheduleCreation($dto, $dayWorkTimeDTOs, $maker);
        });

        return ok(
            $isDoctor
            ? 'The schedule has been successfully created. Please note that if there were any conflicts between the ' .
            'added schedule and the existing medical center schedules, it has been adjusted to align with the center\'s work schedules, ' .
            'and also the added schedule might have been split into several schedules to align. Please check your schedule list'
            : 'Work schedule created successfully',
            null,
            201
        );
    }
    public function findWorkSchedule(int $id, $failIfNotExists = true): Response
    {
        return ok(null, $failIfNotExists ? WorkSchedule::findOrFail($id) : WorkSchedule::find($id));
    }

}