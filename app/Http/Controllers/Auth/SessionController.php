<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['bail', 'required', 'string', 'email', 'max:255'],
            'password' => ['bail', 'required', 'string', 'regex:/\A[^\x00]{1,72}\z/'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.string' => 'Masukkan alamat email yang valid.',
            'email.email' => 'Masukkan alamat email yang valid.',
            'email.max' => 'Email tidak boleh melebihi 255 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.string' => 'Kata sandi tidak valid.',
            'password.regex' => 'Kata sandi tidak valid.',
        ]);

        $credentials['email'] = Str::lower($credentials['email']);
        $key = 'mars:login:'.hash('sha256', $credentials['email'].'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
            ]);
        }

        if (! Auth::guard('web')->attempt($credentials + ['account_status' => 'active'])) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            $this->audit(null, 'auth.login_failed', 'login');

            throw ValidationException::withMessages([
                'email' => 'Email atau kata sandi salah.',
            ]);
        }

        RateLimiter::clear($key);
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit($user->id, 'auth.login', (string) $user->id);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->audit($request->user()?->id, 'auth.logout', (string) ($request->user()?->id ?? 'session'));
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }

    private function audit(?int $actorId, string $action, string $subjectId): void
    {
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId, 'action' => $action, 'subject_type' => 'session', 'subject_id' => $subjectId,
            'request_id' => substr((string) request()->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode(['result' => str_ends_with($action, 'failed') ? 'failed' : 'success'], JSON_THROW_ON_ERROR),
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
