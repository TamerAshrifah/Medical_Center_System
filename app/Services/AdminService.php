<?php

namespace App\Services;

use App\Enums\UserRoleEnum;
use App\GeneralClasses\Response;
use App\Jobs\MonthlyReportJob;
use App\Models\Admin;
use App\Models\MonthlyReport;
use App\Models\User;
use App\Repositories\Interfaces\AdminRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Traits\AssignsUserRole;
use DB;
use Illuminate\Support\Facades\Auth;

class AdminService extends Service
{
    use AssignsUserRole;

    public function __construct(
        protected AdminRepositoryInterface $adminRepository,
        protected UserRepositoryInterface $userRepository,
    ) {
        parent::__construct();
    }
    public function search(string $searchWord): Response
    {
        return ok(null, $this->adminRepository->search($searchWord));
    }

    public function add(int $added_by_admin_id, int $user_id): Response
    {
        $user = User::findOrFail($user_id);
        if ($response = $this->failIfUserHasRole($user))
            return $response;

        $addedAdmin = $this->assignRole(
            $user,
            UserRoleEnum::ADMIN,
            fn() => Admin::create([
                'user_id' => $user_id,
                'added_by_admin_id' => $added_by_admin_id,
            ])
        );

        return ok('Admin added successfully', $addedAdmin, 201);
    }

    public function unactive(int $id): Response
    {
        $admin = Admin::findOrFail($id);
        if ($admin->user_id == Auth::id())
            return fail('You can\'t unactivate your own account', 409);

        // revoking the tokens signs the admin out right away
        DB::transaction(function () use ($admin) {
            $admin->update(['is_active' => false]);
            $admin->user?->tokens()->delete();
        });
        return ok('Admin was unactivated successfully');
    }
    public function activate(int $id): Response
    {
        Admin::findOrFail($id)->update(['is_active' => true]);
        return ok('Admin was activated successfully');
    }

    public function createMonthlyReport(string $dateOfMonth, int $idOfRequesterAdmin): Response
    {
        MonthlyReportJob::dispatch($dateOfMonth, $idOfRequesterAdmin);

        return ok('Monthly report is being generated, you will be notified when it is ready');
    }
    public function paginateMonthlyReports()
    {
        $records = MonthlyReport::query()
            ->with(with_user('madeByAdmin'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage);

        return ok($this->paginationMessage($records), $records->items());
    }

}