<?php

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $throttleKey = strtolower($credentials['login']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'message' => "Too many login attempts. Try again in {$seconds} seconds.",
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $user = User::query()
            ->with('role.permissions')
            ->where('username', $credentials['login'])
            ->orWhere('email', $credentials['login'])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            $this->auditLogger->record(
                eventType: 'auth.login_failed',
                auditable: $user,
                newValues: ['login' => $credentials['login']],
                actorUserId: $user?->id,
                request: $request,
            );

            throw ValidationException::withMessages([
                'login' => ['Invalid credentials.'],
            ]);
        }

        if (! $user->is_active) {
            $this->auditLogger->record(
                eventType: 'auth.login_blocked_inactive',
                auditable: $user,
                actorUserId: $user->id,
                request: $request,
            );

            return response()->json([
                'message' => 'Your account is inactive. Contact an administrator.',
            ], Response::HTTP_FORBIDDEN);
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill(['last_login_at' => now('UTC')])->save();

        $token = null;
        $forceTokenMode = $request->header('X-Auth-Mode') === 'token';
        if (! $forceTokenMode && EnsureFrontendRequestsAreStateful::fromFrontend($request)) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        } else {
            $token = $user->createToken('hrms-api')->plainTextToken;
        }

        $this->auditLogger->record(
            eventType: 'auth.login_succeeded',
            auditable: $user,
            actorUserId: $user->id,
            request: $request,
        );

        return response()->json([
            'user' => $this->formatUserPayload($user),
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->auditLogger->record(
            eventType: 'auth.logout',
            auditable: $user,
            actorUserId: $user->id,
            request: $request,
        );

        if ($request->user()?->currentAccessToken() && method_exists($request->user()->currentAccessToken(), 'delete')) {
            $request->user()->currentAccessToken()->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load('role.permissions', 'employee.department', 'employee.designation');

        return response()->json([
            'user' => $this->formatUserPayload($user),
            'app' => [
                'company_name' => config('hrms.company.name'),
                'company_tagline' => config('hrms.company.tagline'),
                'branch_name' => config('hrms.branch_name', 'Dubai Operations'),
                'region' => config('hrms.region', 'uae'),
                'timezone' => config('hrms.timezone'),
                'currency' => config('hrms.currency'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUserPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'role' => $user->role ? [
                'id' => $user->role->id,
                'name' => $user->role->name,
                'label' => $user->role->label,
            ] : null,
            'permissions' => $user->permissionCodes(),
            'employee' => $user->employee ? [
                'id' => $user->employee->id,
                'employee_code' => $user->employee->employee_code,
                'full_name' => $user->employee->full_name,
                'department' => $user->employee->department?->name,
                'designation' => $user->employee->designation?->title,
            ] : null,
        ];
    }
}
