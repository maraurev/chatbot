<?php

namespace App\Http\Controllers;

use App\Models\Setting;

/** Páginas públicas que pide Meta para publicar la app (política de privacidad y eliminación de datos). */
class LegalController extends Controller
{
    public function privacy()
    {
        return view('legal.privacy', [
            'company' => Setting::get('company_name', 'La empresa'),
            'email' => Setting::get('company_email'),
            'phone' => Setting::get('company_phone'),
            'address' => trim(Setting::get('company_address', '') . ' ' . Setting::get('company_city', '')),
            'website' => Setting::get('company_website'),
        ]);
    }
}
