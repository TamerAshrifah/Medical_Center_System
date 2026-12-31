<?php

namespace App\Services;

use App\DTOs\Unavailability\UnavailabilityDTO;
use App\Enums\UnavailabilityTypeEnum;
use App\GeneralClasses\Response;
use App\Mail\DoctorApologizeToPatientsMail;
use App\Mail\MedicalCenterApologizeToDoctorsMail;
use App\Mail\MedicalCenterApologizeToPatientsMail;
use App\Models\Admin;
use App\Models\Doctor;
use App\Repositories\Interfaces\AppointmentRepositoryInterface;
use App\Repositories\Interfaces\DoctorRepositoryInterface;
use App\Repositories\Interfaces\UnavailabilityRepositoryInterface;
use Illuminate\Support\Facades\Mail;
use DB;

class UnavailabilityService extends Service
{
    public function __construct(
        protected UnavailabilityRepositoryInterface $unavailabilityRepository,
        protected DoctorRepositoryInterface $doctorRepository,
        protected AppointmentRepositoryInterface $appointmentRepository,
    ) {
        parent::__construct();
    }

    public function paginateDoctorsUnavailabilities(bool $withPassed): Response
    {
        $records = $this->unavailabilityRepository->paginateDoctorsUnavailabilities($withPassed, $this->perPage);
        return ok($this->paginationMessage($records), $records->items());
    }
    public function paginateDoctorUnavailabilities(bool $withPassed, $doctorId): Response
    {
        $records = $this->unavailabilityRepository->paginateDoctorUnavailabilities($withPassed, $this->perPage, $doctorId);
        return ok($this->paginationMessage($records), $records->items());
    }
    public function paginateMedicalUnavailabilities(bool $withPassed = false): Response
    {
        $records = $this->unavailabilityRepository->paginateMedicalUnavailabilities($withPassed, $this->perPage);

        return ok($this->paginationMessage($records), $records->items());
    }
    private function sendEmailsByDoctor($emailsToApologizeToByDoctor, $unavailabilityStartDate, $unavailabilityEndDate, $makerId)
    {
        $doctorFullName = $this->doctorRepository->fullname($makerId);
        foreach ($emailsToApologizeToByDoctor as $email)
            Mail::to($email)->queue(new DoctorApologizeToPatientsMail(
                $unavailabilityStartDate,
                $unavailabilityEndDate,
                $doctorFullName
            ));
    }
    private function sendEmailsByMedicalCenter($emailsToApologizeTo, $unavailabilityStartDate, $unavailabilityEndDate)
    {
        foreach ($emailsToApologizeTo as $email)
            Mail::to($email)->queue(new MedicalCenterApologizeToPatientsMail($unavailabilityStartDate, $unavailabilityEndDate));
        $doctorsEmailsToApologizeTo = $this->doctorRepository->allDoctorsEmails();
        foreach ($doctorsEmailsToApologizeTo as $email)
            Mail::to($email)->queue(new MedicalCenterApologizeToDoctorsMail($unavailabilityStartDate, $unavailabilityEndDate));
    }
    public function create(UnavailabilityDTO $dto, int $makerId): Response
    {
        $unavailabilityStartDate = date_ymd($dto->from_date);
        $unavailabilityEndDate = date_ymd($dto->to_date);

        // The maker has no foreign key, so make sure it exists before anything is read or saved
        $maker = $dto->type == UnavailabilityTypeEnum::DOCTOR
            ? Doctor::findOrFail($makerId)
            : Admin::findOrFail($makerId);

        if ($dto->type == UnavailabilityTypeEnum::DOCTOR) {
            if ($this->unavailabilityRepository->isThereConflictWithAnotherUnavailabilityForDoctor($unavailabilityStartDate, $unavailabilityEndDate, $makerId)) {
                return fail(
                    'Sorry, unavailability date range has conflicts with other exist unavailabilities, please make sure not to be conflicts and try again',
                    409
                );
            }
            $emailsToApologizeTo = $this->appointmentRepository->allDoctorPendingAppointmentsEmailsInDateRange($unavailabilityStartDate, $unavailabilityEndDate, $makerId);
        } else {
            if ($this->unavailabilityRepository->isThereConflictWithAnotherUnavailabilityForMedicalCenter($unavailabilityStartDate, $unavailabilityEndDate)) {
                return fail(
                    'Sorry, unavailability date range has conflicts with other exist unavailabilities, please make sure not to be conflicts and try again',
                    409
                );
            }
            $emailsToApologizeTo = $this->appointmentRepository->allPendingAppointmentsEmailsInDateRange($unavailabilityStartDate, $unavailabilityEndDate);
        }

        DB::transaction(function () use ($dto, $maker, $makerId, $unavailabilityStartDate, $unavailabilityEndDate) {
            $maker->unavailabilities()->create($dto->toArray());

            if ($dto->type == UnavailabilityTypeEnum::DOCTOR)
                $this->appointmentRepository->cancelByDoctorAllDoctorPendingAppointmentsEmailsInDateRange($unavailabilityStartDate, $unavailabilityEndDate, $makerId);
            else
                $this->appointmentRepository->cancelByMedicalCenterAllPendingAppointmentsEmailsInDateRange($unavailabilityStartDate, $unavailabilityEndDate);
        });

        if ($dto->type == UnavailabilityTypeEnum::DOCTOR)
            $this->sendEmailsByDoctor($emailsToApologizeTo, $unavailabilityStartDate, $unavailabilityEndDate, $makerId);
        else
            $this->sendEmailsByMedicalCenter($emailsToApologizeTo, $unavailabilityStartDate, $unavailabilityEndDate);

        return ok('Unavailability made successfully', null, 201);
    }

}