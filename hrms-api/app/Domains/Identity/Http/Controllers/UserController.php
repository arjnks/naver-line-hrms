<?php

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Identity\Models\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(Request $request): JsonResponse
    {
        $query = User::query()
            ->with(['role:id,name,label', 'employee:id,employee_code,full_name'])
            ->orderByDesc('id');

        if ($search = $request->string('search')->trim()->value()) {
            $needle = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($needle) {
                $q->whereRaw('LOWER(username) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$needle])
                    ->orWhereRaw("LOWER(COALESCE(email, '')) LIKE ?", [$needle]);
            });
        }

        if ($roleId = $request->integer('role_id')) {
            $query->where('role_id', $roleId);
        }

        if ($request->has('is_active') && $request->input('is_active') !== '') {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json($query->paginate(min($request->integer('per_page', 15), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[a-zA-Z0-9._-]+$/', 'unique:users,username'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id', 'unique:users,employee_id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $user = User::query()->create([
            'username' => $validated['username'],
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role_id' => $validated['role_id'],
            'employee_id' => $validated['employee_id'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $user->load('role:id,name,label');

        $this->auditLogger->record(
            eventType: 'user.created',
            auditable: $user,
            newValues: [
                'username' => $user->username,
                'name' => $user->name,
                'email' => $user->email,
                'role_id' => $user->role_id,
                'role_name' => $user->role?->name,
                'is_active' => $user->is_active,
            ],
            request: $request,
        );

        return response()->json(['data' => $user], Response::HTTP_CREATED);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['sometimes', 'string', 'min:3', 'max:80', 'regex:/^[a-zA-Z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user->id)],
            'name' => ['sometimes', 'string', 'max:150'],
            'email' => ['sometimes', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'role_id' => ['sometimes', 'integer', 'exists:roles,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id', Rule::unique('users', 'employee_id')->ignore($user->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($user->id === $request->user()->id && array_key_exists('is_active', $validated) && ! $validated['is_active']) {
            return response()->json([
                'message' => 'You cannot deactivate your own currently active account.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($user->id === $request->user()->id && array_key_exists('role_id', $validated)) {
            $adminRoleId = Role::query()->where('name', Role::ADMIN)->value('id');
            if ((int) $validated['role_id'] !== (int) $adminRoleId) {
                return response()->json([
                    'message' => 'You cannot remove your own Admin role.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $oldValues = $user->only(['username', 'name', 'email', 'role_id', 'employee_id', 'is_active']);
        $user->update($validated);
        $newValues = $user->only(['username', 'name', 'email', 'role_id', 'employee_id', 'is_active']);

        if (! ($validated['is_active'] ?? true)) {
            $user->tokens()->delete();
        }

        $eventType = ($oldValues['role_id'] !== $newValues['role_id']) ? 'user.role_changed' : 'user.updated';

        $this->auditLogger->record(
            eventType: $eventType,
            auditable: $user,
            oldValues: $oldValues,
            newValues: $newValues,
            request: $request,
        );

        return response()->json(['data' => $user->fresh('role:id,name,label')]);
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        $user->tokens()->delete();

        $this->auditLogger->record(
            eventType: 'user.password_reset',
            auditable: $user,
            newValues: ['username' => $user->username],
            request: $request,
        );

        return response()->json(['message' => 'Password reset successfully.']);
    }
}
