<?php

namespace App\Repositories\Interfaces;

interface MedicalRecordAccessRepositoryInterface extends RepositoryInterface
{
    public function paginatePatientMedicalRecordAccesses(int $perPage, bool $withUnactive, int $patientId);
    public function paginateDoctorMedicalRecordAccesses(int $perPage, bool $withUnactive, int $doctorId);
    public function paginateVisitMedicalRecordAccesses(int $perPage, bool $withUnactive, int $visitId);
    public function exists(int $visitId, int $patientId, int $canAccessedByDoctorId): bool;
    public function hasAccess(int $visitId, int $doctorId): bool;

}
