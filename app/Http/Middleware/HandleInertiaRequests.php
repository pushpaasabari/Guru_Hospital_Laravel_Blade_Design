<?php

namespace App\Http\Middleware;

use App\Models\EmailSecuritySetting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $emailSetting = $user ? EmailSecuritySetting::current() : null;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'doctor_reg_no' => $user->doctor_reg_no,
                    'department' => $user->department,
                    'is_admin' => $user->isAdmin(),
                    'can_edit' => $user->canEditAdmissions(),
                    'can_approve' => $user->canApproveDocuments(),
                    'can_view_audit' => $user->canViewAuditLogs(),
                    'can_generate_pdf' => $user->canGeneratePdfs(),
                    'password_change_enabled' => (bool) $user->password_change_enabled,
                    'can_change_password' => $user->canChangeOwnPassword($emailSetting),
                ] : null,
            ],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
