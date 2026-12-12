<?php

namespace App\Http\Controllers;

use Inertia\Inertia;

/** Páginas públicas de la plataforma que pide Meta para publicar las apps (privacidad y eliminación de datos). */
class LegalController extends Controller
{
    public function privacy()
    {
        return Inertia::render('Legal/Privacy', [
            'platform' => config('andeanbot'),
            'updated' => '12 de diciembre de 2026', // cambiar al modificar el texto de la política
        ]);
    }
}
