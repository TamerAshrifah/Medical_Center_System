<?php

namespace App\Http\Middleware;

use App\Enums\UserRoleEnum;
use App\Models\PatientComplaint;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ShowPatientComplaintMiddleware
{
    /**
     * Patients can only see their own complaints ({id} is the complaint's id).
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (
            $user->role == UserRoleEnum::PATIENT &&
            $user->patient->id != PatientComplaint::where('id', $request->route('id'))->valueOrFail('patient_id')
        )
            return error_response('Patients can\'t see other patients\' complaints');

        return $next($request);
    }
}
