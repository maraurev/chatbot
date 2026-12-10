<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/** "Mi perfil": cada usuario cambia su nombre, correo y contraseña. */
class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return Inertia::render('Profile/Edit', ['user' => $request->user()->only('name', 'email')]);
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
