<?php

namespace App\Http\Requests\WorkScheduleController;

use App\Enums\UserRoleEnum;
use App\Models\Appointment;
use App\Models\WorkSchedule;
use App\Repositories\Interfaces\SchedulingRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class StoreWorkScheduleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'effective_from_date' => [
                'required',
                'date_format:Y-m-d',
                'after:' . now()->format('Y-m-d'),
            ],
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*.weekday_id' => ['required', 'integer', 'between:1,7', 'exists:week_days,id', 'distinct'],
            'days.*.start_time' => ['required', 'date_format:H:i'],
            'days.*.end_time' => ['required', 'date_format:H:i'],
        ];
    }
    public function messages(): array
    {
        return [
            'effective_from_date.after' => 'The effective from date field must be after today',
        ];
    }
    private function handleGeneralValidation(Validator $validator, $user, SchedulingRepositoryInterface $schedulingRepository): void
    {
        $lastAppointmentDatetime = Appointment::max('datetime');

        if ($lastAppointmentDatetime && $this->has('effective_from_date')) {
            $lastAppointmentDatetime = Carbon::parse($lastAppointmentDatetime)->toDateString();
            if ($lastAppointmentDatetime > $this->input('effective_from_date'))
                $validator->errors()->add(
                    'effective_from_date',
                    "The effective from date must be after the last made appointment date (after $lastAppointmentDatetime)"
                );
        }

        $lastWorkSchedule = $user->role === UserRoleEnum::ADMIN ?
            WorkSchedule::query()->forMedicalCenter()
                ->whereNull('effective_to_date')
                ->first() :
            $schedulingRepository->findLastDoctorWorkSchedule(false, $user->doctor->id);
        if ($lastWorkSchedule && $this->has('effective_from_date')) {
            if (is_valid_date($this->input('effective_from_date')))
                if (
                    date_ymd($this->input('effective_from_date')) <=
                    date_ymd($lastWorkSchedule->effective_from_date)
                ) {
                    $lastScheduleDate = $lastWorkSchedule->effective_from_date->toDateString();
                    $validator->errors()->add(
                        'effective_from_date',
                        "The effective from date must start after the last schedule date (after $lastScheduleDate)"
                    );
                }
        }

        foreach ($this->daysInput() as $index => $day) {
            // The next 6 lines are Defensive Checks
            if (!is_string($day['start_time'] ?? null) || !is_string($day['end_time'] ?? null))
                continue;
            $startTime = \DateTime::createFromFormat('H:i', $day['start_time']);
            $endTime = \DateTime::createFromFormat('H:i', $day['end_time']);
            if (!$startTime || !$endTime)
                continue;

            if ($endTime <= $startTime)
                $validator->errors()->add("days.$index.end_time", 'The end time must be after the start time');
        }

    }
    private function handleAdminValidation(Validator $validator, SchedulingRepositoryInterface $schedulingRepository): void
    {
        if (!$this->has('effective_from_date') || !is_valid_date($this->input('effective_from_date')))
            return;

        // per weekday: the earliest start and latest end among the doctors' current and coming schedules
        $doctorsDays = $schedulingRepository->getDoctorsNotExpiredWorkSchedulesContainOrAfterDate(
            date_ymd($this->input('effective_from_date'))
        )->keyBy('weekday_id');

        foreach ($this->daysInput() as $index => $day) {
            // form-data sends numbers as strings, so check the value rather than the PHP type
            if (
                !isset($day['start_time'], $day['end_time'], $day['weekday_id']) ||
                !is_valid_time($day['start_time']) ||
                !is_valid_time($day['end_time']) ||
                filter_var($day['weekday_id'], FILTER_VALIDATE_INT) === false
            )
                continue;

            $doctorsDay = $doctorsDays->get((int) $day['weekday_id']);
            if (!$doctorsDay)
                continue;

            // compare as "H:i" strings: the center must cover the doctors' hours
            $doctorsStart = Carbon::parse($doctorsDay->start_time)->format('H:i');
            $doctorsEnd = Carbon::parse($doctorsDay->end_time)->format('H:i');

            if (Carbon::parse($day['start_time'])->format('H:i') > $doctorsStart)
                $validator->errors()->add("days.$index.start_time", 'The start time of this day must be before or '
                    . "equal to $doctorsStart because there is a doctor works at this time");
            if (Carbon::parse($day['end_time'])->format('H:i') < $doctorsEnd)
                $validator->errors()->add("days.$index.end_time", 'The end time of this day must be after or '
                    . "equal to $doctorsEnd because there is a doctor works at this time");
        }
    }
    private function handleDoctorValidation(Validator $validator, SchedulingRepositoryInterface $schedulingRepository): void
    {
        $oldestActiveCenterWorkSchedule = $schedulingRepository->findOldestMedicalCenterWorkSchedule(true, false);
        if (!$oldestActiveCenterWorkSchedule) {
            $validator->errors()->add('effective_from_date', 'The medical center has no active work schedule yet');
            return;
        }
        if (!$this->has('effective_from_date'))
            return;
        if (!is_valid_date($this->input('effective_from_date')))
            return;

        if (
            date_ymd($this->input('effective_from_date')) <
            date_ymd($oldestActiveCenterWorkSchedule->effective_from_date)
        ) {
            $oldestActiveCenterWorkSchedule = $oldestActiveCenterWorkSchedule->effective_from_date->toDateString();
            $validator->errors()->add(
                'effective_from_date',
                "The effective from date must start after or on the oldest active schedule date ($oldestActiveCenterWorkSchedule)"
            );
        }
    }
    /** The days sent, skipping anything that isn't a day (the rules report it). */
    private function daysInput(): array
    {
        $days = $this->input('days', []);

        return is_array($days) ? array_filter($days, 'is_array') : [];
    }
    public function withValidator(Validator $validator): void
    {
        $schedulingRepository = app(SchedulingRepositoryInterface::class);
        $validator->after(function (Validator $validator) use ($schedulingRepository) {

            $user = Auth::user();

            $this->handleGeneralValidation($validator, $user, $schedulingRepository);

            if ($user->role === UserRoleEnum::DOCTOR)
                $this->handleDoctorValidation($validator, $schedulingRepository);
            else if ($user->role === UserRoleEnum::ADMIN)
                $this->handleAdminValidation($validator, $schedulingRepository);
        });
    }
}
