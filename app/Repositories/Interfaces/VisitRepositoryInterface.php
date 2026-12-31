<?php

namespace App\Repositories\Interfaces;

use App\Models\Visit;

interface VisitRepositoryInterface extends RepositoryInterface
{
    public function paginate(int $perPage = 10);
    public function paginatePatientVisits(int $perPage, int $patientId);
    public function paginateDoctorVisits(int $perPage, int $doctorId);
    public function find($failIfNotExists, bool $withAppointment, int $id): Visit|null;

}
