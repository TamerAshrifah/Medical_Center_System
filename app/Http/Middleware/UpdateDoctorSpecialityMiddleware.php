<?php

namespace App\Http\Middleware;

use App\Repositories\Interfaces\DoctorSpecialityRepositoryInterface;
use App\Enums\UserRoleEnum;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class UpdateDoctorSpecialityMiddleware
{
    public function __construct(
        protected DoctorSpecialityRepositoryInterface $doctorSpecialityRepository,
    ) {
    }

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // admins are allowed too (as they are to delete), only doctors are limited to their own
        $user = Auth::user();
        if (
            $user->role == UserRoleEnum::DOCTOR &&
            $user->doctor->id != $this->doctorSpecialityRepository->find($request->route('id'))->doctor_id
        )
            return error_response('Doctors can only edit their own specialities');

        return $next($request);
    }
}
