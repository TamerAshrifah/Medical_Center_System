<?php

namespace App\Http\Requests\UnavailabilityController;

use App\Enums\UnavailabilityReasonTypeEnum;
use App\Enums\UnavailabilityTypeEnum;
use App\Enums\UserRoleEnum;
use App\Models\Doctor;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class StoreUnavailabilityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $userRole = Auth::user()->role;
        return $userRole == UserRoleEnum::ADMIN || $userRole == UserRoleEnum::DOCTOR;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . Carbon::today()],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'reason_type' => ['required', new Enum(UnavailabilityReasonTypeEnum::class)],
            'justification' => ['nullable', 'string', 'max:16000'],
            // only needed when the admin's id is also a doctor's id, see unavailabilityType()
            'type' => ['sometimes', new Enum(UnavailabilityTypeEnum::class)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $user = Auth::user();
            $makerId = (int) $this->route('maker_id');
            $type = is_string($this->input('type')) ? UnavailabilityTypeEnum::tryFrom($this->input('type')) : null;

            if ($user->role === UserRoleEnum::ADMIN) {
                $isOwnId = $user->admin->id === $makerId;
                if ($type === UnavailabilityTypeEnum::MEDICAL_CENTER && !$isOwnId)
                    $validator->errors()->add('type', 'For a medical center unavailability, use your own admin id');
                // never guess: the wrong guess cancels every appointment in the center
                else if (!$this->has('type') && $isOwnId && Doctor::whereKey($makerId)->exists())
                    $validator->errors()->add('type', "The id $makerId is both yours and a doctor's, send the type: medical_center or doctor");
            } else if ($type === UnavailabilityTypeEnum::MEDICAL_CENTER)
                $validator->errors()->add('type', 'Only admins can make medical center unavailabilities');
        });
    }

    /**
     * Whose unavailability is requested: the "type" sent, otherwise the admin's own id means the
     * medical center and any other id means that doctor.
     */
    public function unavailabilityType(): UnavailabilityTypeEnum
    {
        $user = Auth::user();

        return UnavailabilityTypeEnum::tryFrom((string) $this->validated('type')) ?? (
            $user->role === UserRoleEnum::ADMIN && $user->admin->id === (int) $this->route('maker_id')
            ? UnavailabilityTypeEnum::MEDICAL_CENTER
            : UnavailabilityTypeEnum::DOCTOR
        );
    }
}
