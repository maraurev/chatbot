<?php

namespace App\Http\Controllers;

use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/** "Mi perfil": cada usuario cambia su nombre, correo, contraseña y su doble factor. */
class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();
        $pending = $request->session()->get('two_factor_setup');

        return Inertia::render('Profile/Edit', [
            'user' => $user->only('name', 'email'),
            'twoFactor' => [
                'enabled' => (bool) $user->hasTwoFactor(),
                'since' => $user->two_factor_confirmed_at?->locale('es')->isoFormat('D [de] MMMM [de] YYYY'),
                'codesLeft' => count((array) $user->two_factor_recovery_codes),
                // Mientras lo activa: clave nueva aún sin confirmar
                'pending' => $pending && ! $user->hasTwoFactor() ? [
                    'secret' => trim(chunk_split($pending, 4, ' ')),
                    'uri' => Totp::uri(config('andeanbot.name'), $user->email, $pending),
                ] : null,
            ],
            // Se muestran una sola vez, justo después de generarlos
            'recoveryCodes' => $request->session()->get('recovery_codes'),
        ]);
    }

    public function twoFactorStart(Request $request)
    {
        if ($request->user()->hasTwoFactor()) {
            return back();
        }
        $request->session()->put('two_factor_setup', Totp::generateSecret());

        return back();
    }

    public function twoFactorCancel(Request $request)
    {
        $request->session()->forget('two_factor_setup');

        return back();
    }

    public function twoFactorConfirm(Request $request)
    {
        $request->validate(['code' => ['required', 'string']], ['code.required' => 'Escribe el código que muestra la app.']);
        $user = $request->user();
        $secret = $request->session()->get('two_factor_setup');
        $step = $secret ? Totp::verify($secret, $request->input('code')) : null;

        if ($step === null) {
            return back()->withErrors(['code' => 'El código no coincide. Revisa que la hora de tu celular sea automática y prueba con el código nuevo.']);
        }

        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        $codes = $user->newRecoveryCodes();
        $request->session()->forget('two_factor_setup');

        return back()->with('recovery_codes', $codes)->with('ok', 'Doble factor activado. Guarda tus códigos de recuperación.');
    }

    public function twoFactorCodes(Request $request)
    {
        $request->validateWithBag('twoFactor', ['password' => ['required', 'current_password']], ['password.current_password' => 'La contraseña no es correcta.']);
        $codes = $request->user()->newRecoveryCodes();

        return back()->with('recovery_codes', $codes)->with('ok', 'Códigos de recuperación nuevos. Los anteriores ya no sirven.');
    }

    public function twoFactorDisable(Request $request)
    {
        $request->validateWithBag('twoFactor', ['password' => ['required', 'current_password']], ['password.current_password' => 'La contraseña no es correcta.']);
        $request->user()->disableTwoFactor();

        return back()->with('ok', 'Doble factor desactivado.');
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => [Rule::requiredIf($request->input('email') !== $user->email), 'nullable', 'current_password'],
        ], [
            'current_password.required' => 'Para cambiar tu correo confirma tu contraseña actual.',
            'current_password.current_password' => 'La contraseña actual no es correcta.',
        ]);

        $user->update(['name' => $data['name'], 'email' => $data['email']]);

        return back()->with('ok', 'Perfil actualizado. Si cambiaste tu correo, úsalo la próxima vez que ingreses.');
    }

    public function password(Request $request)
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'current_password.current_password' => 'La contraseña actual no es correcta.',
        ]);

        $request->user()->update(['password' => $data['password']]);

        return back()->with('ok', 'Contraseña actualizada.');
    }
}
