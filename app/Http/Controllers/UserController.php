<?php

namespace App\Http\Controllers;

use App\Models\EmailSecuritySetting;
use App\Models\PasswordChangeOtp;
use App\Models\User;
use App\Services\AuditService;
use App\Support\SecurityInputSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    private const ALLOWED_ROLES = [
        'super_admin',
        'administrator',
        'doctor',
        'nursing_staff',
        'ot_staff',
        'mrd_staff',
        'auditor',
    ];

    public function index(Request $request): Response
    {
        $currentUser = $this->ensureAdmin($request);

        $users = User::orderBy('name')->get();
        $emailSecurity = EmailSecuritySetting::current()->toSafeArray();
        $canManageSuperAdmin = $currentUser->isSuperAdmin();

        return Inertia::render('Users/Index', compact('users', 'emailSecurity', 'canManageSuperAdmin'));
    }

    public function create(Request $request): Response
    {
        $currentUser = $this->ensureAdmin($request);

        $requestedRole = strtolower(SecurityInputSanitizer::cleanText($request->query('role', '')));
        $allowedForActor = $this->allowedRolesForActor($currentUser);
        $defaultRole = in_array($requestedRole, $allowedForActor, true)
            ? $requestedRole
            : 'administrator';

        $emailSecurity = EmailSecuritySetting::current()->toSafeArray();
        $canManageSuperAdmin = $currentUser->isSuperAdmin();

        return Inertia::render('Users/Create', compact('defaultRole', 'emailSecurity', 'canManageSuperAdmin'));
    }

    public function store(Request $request): RedirectResponse
    {
        $currentUser = $this->ensureAdmin($request);

        $validated = $this->sanitizeAndValidateProfile($request, requirePassword: true, currentUser: $currentUser);
        $validated['password'] = Hash::make($validated['password']);
        $validated['is_active'] = true;

        $newUser = User::create($validated);

        AuditService::log(
            'user.created',
            'User',
            $newUser->id,
            "User {$newUser->name} ({$newUser->email}, Role: {$newUser->role}) created by {$currentUser->name}"
        );

        return redirect()->route('users.index')
            ->with('status', "User '{$newUser->name}' created successfully.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $currentUser = $this->ensureAdmin($request);

        if ($user->isSuperAdmin() && !$currentUser->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can modify a Super Admin account.');
        }

        $validated = $this->sanitizeAndValidateProfile($request, editingUser: $user, currentUser: $currentUser);

        if ($user->id === $currentUser->id && $validated['role'] !== $currentUser->role) {
            return back()->withErrors([
                'role' => 'You cannot remove your own Administrator role.',
            ]);
        }

        $oldEmail = $user->email;
        $emailChanged = mb_strtolower($oldEmail, 'UTF-8') !== mb_strtolower($validated['email'], 'UTF-8');

        $user->fill($validated);
        $user->save();

        if ($emailChanged) {
            PasswordChangeOtp::query()
                ->where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);
        }

        $detail = $emailChanged
            ? "User {$user->name} updated by {$currentUser->name} (email changed: {$oldEmail} -> {$user->email})"
            : "User {$user->name} ({$user->email}) details updated by {$currentUser->name}";

        AuditService::log('user.updated', 'User', $user->id, $detail);

        return redirect()->route('users.index')
            ->with('status', "User '{$user->name}' updated successfully.");
    }

    /**
     * Sanitize and validate staff user profile inputs before storing to database.
     *
     * @return array<string, mixed>
     */
    private function sanitizeAndValidateProfile(
        Request $request,
        bool $requirePassword = false,
        ?User $editingUser = null,
        ?User $currentUser = null
    ): array {
        $role = strtolower(SecurityInputSanitizer::cleanText($request->input('role')));
        $actor = $currentUser ?? $request->user();

        if ($role === User::ROLE_SUPER_ADMIN && (!$actor || !$actor->isSuperAdmin())) {
            abort(403, 'Only a Super Admin can assign the Super Admin role.');
        }

        $isAdminLevelRole = in_array($role, [User::ROLE_SUPER_ADMIN, User::ROLE_ADMINISTRATOR], true);

        $merged = [
            'name' => SecurityInputSanitizer::cleanText($request->input('name')),
            'email' => SecurityInputSanitizer::sanitizeEmail($request->input('email')),
            'role' => $role,
            'doctor_reg_no' => SecurityInputSanitizer::cleanNullableText($request->input('doctor_reg_no')),
            'department' => SecurityInputSanitizer::cleanNullableText($request->input('department')),
            'password_change_enabled' => $request->has('password_change_enabled')
                ? $request->boolean('password_change_enabled')
                : ($editingUser ? (bool) $editingUser->password_change_enabled : $isAdminLevelRole),
        ];

        if ($requirePassword) {
            $merged['password'] = SecurityInputSanitizer::sanitizeSecret($request->input('password')) ?? '';
        }

        $request->merge($merged);

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:150',
                Rule::unique('users', 'email')->ignore($editingUser?->id),
            ],
            'role' => ['required', Rule::in($this->allowedRolesForActor($actor))],
            'doctor_reg_no' => ['nullable', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:100'],
            'password_change_enabled' => ['required', 'boolean'],
        ];

        if ($requirePassword) {
            $rules['password'] = ['required', 'string', 'min:8', 'max:128'];
        }

        return $request->validate($rules);
    }

    /**
     * @return list<string>
     */
    private function allowedRolesForActor(?User $actor): array
    {
        if ($actor && $actor->isSuperAdmin()) {
            return self::ALLOWED_ROLES;
        }

        return array_values(array_filter(
            self::ALLOWED_ROLES,
            fn (string $role) => $role !== User::ROLE_SUPER_ADMIN
        ));
    }

    private function ensureAdmin(Request $request): User
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            abort(403, 'Unauthorized access to user management.');
        }

        return $user;
    }

    public function togglePasswordPermission(Request $request, User $user): RedirectResponse
    {
        $currentUser = $this->ensureAdmin($request);

        if ($user->isSuperAdmin() && !$currentUser->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can manage Super Admin accounts.');
        }

        $user->password_change_enabled = !$user->password_change_enabled;
        $user->save();

        AuditService::log(
            'user.password_permission_toggled',
            'User',
            $user->id,
            "Password change permission for {$user->name} set to " . ($user->password_change_enabled ? 'Activated' : 'Revoked') . " by {$currentUser->name}"
        );

        return back()->with(
            'status',
            "Password change permission " . ($user->password_change_enabled ? 'activated' : 'revoked') . " for '{$user->name}'."
        );
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $currentUser = $this->ensureAdmin($request);

        if ($user->isSuperAdmin() && !$currentUser->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can deactivate or activate a Super Admin account.');
        }

        if ($user->id === $currentUser->id) {
            return redirect()->route('users.index')
                ->with('error', 'You cannot deactivate your own account.');
        }

        $user->is_active = !$user->is_active;
        $user->save();

        AuditService::log(
            'user.status_toggled',
            'User',
            $user->id,
            "User {$user->name} status changed to " . ($user->is_active ? 'Active' : 'Inactive') . " by {$currentUser->name}"
        );

        return redirect()->route('users.index')
            ->with('status', "User '{$user->name}' " . ($user->is_active ? 'activated' : 'deactivated') . " successfully.");
    }
}

