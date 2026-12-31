<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ChatController;
use App\Models\ClinicalWorkflowPriority;
use App\Models\EmailSecuritySetting;
use App\Models\PersonalTask;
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
                    'is_super_admin' => $user->isSuperAdmin(),
                    'is_admin' => $user->isAdmin(),
                    'can_edit' => $user->canEditAdmissions(),
                    'can_approve' => $user->canApproveDocuments(),
                    'can_view_audit' => $user->canViewAuditLogs(),
                    'can_generate_pdf' => $user->canGeneratePdfs(),
                    'can_view_recruitment' => $user->canViewRecruitment(),
                    'can_manage_recruitment' => $user->canManageRecruitment(),
                    'can_assess_medical_fitness' => $user->canAssessMedicalFitness(),
                    'password_change_enabled' => (bool) $user->password_change_enabled,
                    'can_change_password' => $user->canChangeOwnPassword($emailSetting),
                    'unread_chat_count' => ChatController::totalUnreadCountForUser((int) $user->id),
                    'pending_tasks_count' => PersonalTask::pendingCountForUser((int) $user->id),
                ] : null,
            ],
            'workflowPriorities' => fn () => ClinicalWorkflowPriority::cachedMap(),
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'error' => fn () => $request->session()->get('error'),
                'forgot_email' => fn () => $request->session()->get('forgot_email'),
                'forgot_otp_sent' => fn () => (bool) $request->session()->get('forgot_otp_sent'),
                'forgot_cooldown' => fn () => $request->session()->get('forgot_cooldown'),
                'birth_whatsapp_prompt' => fn () => $request->session()->get('birth_whatsapp_prompt'),
            ],
        ];
    }
}
