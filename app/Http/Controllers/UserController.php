<?php

namespace App\Http\Controllers;

use App\Models\EmailSecuritySetting;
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
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!$user->isAdmin()) {
            abort(403, 'Unauthorized access to user management.');
        }

        $users = User::orderBy('name')->get();
        $emailSecurity = EmailSecuritySetting::current()->toSafeArray();

        return Inertia::render('Users/Index', compact('users', 'emailSecurity'));
    }

    public function store(Request $request): RedirectResponse
    {
        $currentUser = $request->user();
        if (!$currentUser->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $request->merge([
            'name' => SecurityInputSanitizer::cleanText($request->input('name')),
            'email' => SecurityInputSanitizer::sanitizeEmail($request->input('email')),
            'password' => SecurityInputSanitizer::sanitizeSecret($request->input('password')) ?? '',
            'role' => strtolower(SecurityInputSanitizer::cleanText($request->input('role'))),
            'doctor_reg_no' => SecurityInputSanitizer::cleanNullableText($request->input('doctor_reg_no')),
            'department' => SecurityInputSanitizer::cleanNullableText($request->input('department')),
            'password_change_enabled' => $request->has('password_change_enabled')
                ? $request->boolean('password_change_enabled')
                : ($request->input('role') === 'administrator'),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'role' => ['required', Rule::in(['administrator', 'doctor', 'nursing_staff', 'ot_staff', 'mrd_staff', 'auditor'])],
            'doctor_reg_no' => ['nullable', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:100'],
            'password_change_enabled' => ['required', 'boolean'],
        ]);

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

    public function togglePasswordPermission(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (!$currentUser->isAdmin()) {
            abort(403, 'Unauthorized action.');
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
        $currentUser = $request->user();
        if (!$currentUser->isAdmin()) {
            abort(403, 'Unauthorized action.');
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

