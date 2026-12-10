<?php

namespace App\Http\Controllers;

/** Páginas públicas de la plataforma que pide Meta para publicar las apps (privacidad y eliminación de datos). */
class LegalController extends Controller
{
    public function privacy()
    {
        return view('legal.privacy', ['platform' => config('andeanbot')]);
    }
}
