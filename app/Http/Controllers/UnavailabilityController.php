<?php

namespace App\Http\Controllers;

use App\DTOs\Unavailability\UnavailabilityDTO;
use App\Enums\UnavailabilityReasonTypeEnum;
use App\Enums\UserRoleEnum;
use App\Http\Requests\UnavailabilityController\StoreUnavailabilityRequest;
use App\Http\Resources\Unavailability\UnavailabilityToAdminResource;
use App\Http\Resources\Unavailability\UnavailabilityToDoctorResource;
use App\Services\UnavailabilityService;
use App\Traits\RespondsWithRoleResource;

/**
 * @group Unavailability APIs
 */
class UnavailabilityController extends Controller
{
    use RespondsWithRoleResource;

    public function __construct(
        protected UnavailabilityService $unavailabilityService,
    ) {
    }

    /**
     * This private method is GRAVE important, it looks like it's not being used in this class, 
     * but it's used by the RespondsWithRoleResource trait to determine which Resource class to 
     * use for the current user's role; So, DON'T DELETE IT OR CHANGE ITS NAME! otherwise 
     * the trait will break and the API responses will be wrong!
     */
    private function resource($recordOrCollection, bool $isCollection)
    {
        return $this->resourceForRole([
            UserRoleEnum::ADMIN->value => UnavailabilityToAdminResource::class,
            UserRoleEnum::DOCTOR->value => UnavailabilityToDoctorResource::class,
            'default' => UnavailabilityToDoctorResource::class,
        ], $recordOrCollection, $isCollection);
    }

    /**
     * Create an unavailability
     * 
     * ###For: Mobile(Doctor), Web
     * Only admins and doctors are allowed to use this API.
     * Creating a new unavailability by a doctor or admin, the doctor can create his own unavailability, 
     * and the admin can create unavailability for medical center.
     * @urlParam maker_id integer required The ID number, Doctor App assigns the ID of the doctor (The doctor_id 
     * not the user_id of the doctor!!). For the Web App, if the admin is creating an unavailability for the 
     * Medical Center, then the app assigns the ID of the admin (The admin_id not the user_id of the admin!!), 
     * and for if the admin is creating an unavailability for a doctor, then the app assigns the ID of that doctor 
     * (The doctor_id not the user_id of the doctor!!).
     * @bodyParam type string Needed only when the admin's id is also a doctor's id (otherwise it is refused with 422):
     * medical_center or doctor. Example: medical_center
     */
    public function store(StoreUnavailabilityRequest $request, int $maker_id)
    {
        $validatedData = array_merge($request->validated(), [
            'type' => $request->unavailabilityType(),
        ]);

        $cases = UnavailabilityReasonTypeEnum::cases();
        foreach ($cases as $case)
            if ($case->value == $validatedData['reason_type']) {
                $validatedData['reason_type'] = $case;
                break;
            }

        $response = $this->unavailabilityService->create(
            UnavailabilityDTO::fromRequest($validatedData),
            $maker_id
        );

        return $this->respondWithResource($response);
    }



    /**
     * Paginate unavailabilities of all doctors
     * 
     * ###For: Web
     * Only admins are allowed to use this API.
     * @urlParam with_passed integer required Boolean value means does the user want all of unavailabilities to be showen even with the ones from the past?
     */
    public function paginateDoctorsUnavailabilities(bool $with_passed)
    {
        $response = $this->unavailabilityService->paginateDoctorsUnavailabilities($with_passed);
        return $this->respondWithResource($response, true);
    }

    /**
     * Paginate unavailabilities of a specified doctor
     * 
     * ###For: Web, Mobile(Doctor)
     * Only admins and doctors are allowed to use this API.
     * @urlParam with_passed integer required Boolean value means does the user want all of unavailabilities to be showen even with the ones from the past?
     * @urlParam doctor_id integer required The ID of the doctor to view his unavailabilities 
     */
    public function paginateDoctorUnavailabilities(bool $with_passed, int $doctor_id)
    {
        $response = $this->unavailabilityService->paginateDoctorUnavailabilities($with_passed, $doctor_id);
        return $this->respondWithResource($response, true);
    }

    /**
     * Paginate unavailabilities of the medical center
     * 
     * ###For: Web
     * Only admins are allowed to use this API. 
     * @urlParam with_passed integer required Boolean value means does the admin want all of unavailabilities to be showen even with the ones from the past?
     */
    public function paginateMedicalUnavailabilities(bool $with_passed)
    {
        $response = $this->unavailabilityService->paginateMedicalUnavailabilities($with_passed);
        return $this->respondWithResource($response, true);
    }

}
