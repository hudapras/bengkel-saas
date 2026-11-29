<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AuditLogger;
use App\Services\AuthService;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class AuthWebController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly UserManagementService $userService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $user = $this->authService->verifyCredentials(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        if ($user->default_branch_id) {
            $request->session()->put('active_branch_id', $user->default_branch_id);
        }

        if ($user->isSuperAdmin()) {
            return redirect()->intended(route('platform.dashboard'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $this->authService->logLogout($user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah berhasil keluar.');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', 'Tautan atur ulang kata sandi telah dikirim (periksa log email pada mode pengembangan).')
            : back()->withErrors(['email' => 'Kami tidak dapat menemukan pengguna dengan alamat email tersebut.']);
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                // Cabut seluruh token API aktif setelah reset password untuk mencegah sesi usang tetap hidup
                $user->tokens()->delete();

                $this->auditLogger->log(
                    action: 'auth.password_reset_completed',
                    module: 'auth',
                    entity: $user,
                    tenantId: $user->tenant_id,
                    actor: $user,
                );
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Kata sandi berhasil diatur ulang. Silakan masuk.')
            : back()->withErrors(['email' => 'Token atur ulang kata sandi tidak valid atau telah kedaluwarsa.']);
    }

    public function showInvitation(string $token): View
    {
        $invitation = UserInvitation::withoutTenantScope()
            ->with(['tenant', 'role'])
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();

        return view('auth.accept-invitation', [
            'invitation' => $invitation,
            'token' => $token,
        ]);
    }

    public function acceptInvitation(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $user = $this->userService->acceptInvitation($token, $validated['password']);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Selamat datang! Akun Anda kini telah aktif.');
    }

    public function accountSettings(Request $request): View
    {
        return view('account.settings', [
            'user' => $request->user()->load(['roles', 'branches']),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $old = $user->only(['name', 'phone']);
        $user->update($validated);
        $this->auditLogger->log('account.profile_updated', 'auth', $user, oldValues: $old, newValues: $validated);

        return back()->with('status', 'Profil akun berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $this->authService->changePassword($request->user(), $validated['password']);

        return back()->with('status', 'Kata sandi berhasil diperbarui.');
    }
}
