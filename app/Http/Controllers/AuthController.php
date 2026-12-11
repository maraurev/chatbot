<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::validate($credentials)) {
            return back()->withErrors(['email' => 'Correo o contraseña incorrectos.'])->onlyInput('email');
        }

        $user = User::where('email', $credentials['email'])->first();
        if (! $user->active) {
            return back()->withErrors(['email' => 'Tu usuario está bloqueado. Contacta al administrador.'])->onlyInput('email');
        }

        // Con doble factor, la contraseña sola no basta: falta el código de la app
        if ($user->hasTwoFactor()) {
            $request->session()->put('two_factor', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'at' => now()->timestamp]);

            return redirect()->route('two-factor.challenge');
        }

        return $this->complete($request, $user, $request->boolean('remember'));
    }

    public function showTwoFactor(Request $request)
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactor');
    }

    public function verifyTwoFactor(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Escribe el código.']);
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'Pasó demasiado tiempo. Vuelve a ingresar tu contraseña.']);
        }

        if (! $user->verifyTwoFactor($request->input('code'))) {
            return back()->withErrors(['code' => 'El código no es válido o ya se usó. Revisa la hora de tu celular e intenta con el siguiente.']);
        }

        $remember = (bool) $request->session()->pull('two_factor.remember');
        $request->session()->forget('two_factor');

        return $this->complete($request, $user, $remember);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    private function complete(Request $request, User $user, bool $remember)
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('auth_epoch', $user->session_epoch);
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('dashboard'));
    }

    /** Usuario que ya puso su contraseña y debe dar el código (válido 10 minutos). */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('two_factor');
        if (! $pending || now()->timestamp - ($pending['at'] ?? 0) > 600) {
            return null;
        }
        $user = User::find($pending['id']);

        return $user && $user->active && $user->hasTwoFactor() ? $user : null;
    }
}
