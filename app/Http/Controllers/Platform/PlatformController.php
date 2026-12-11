<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AiUsage;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\BusinessPresets;
use App\Tenancy\Tenancy;
use App\Tenancy\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Panel de AndeanBot: empresas clientes, su consumo de IA y su estado. */
class PlatformController extends Controller
{
    public function showLogin()
    {
        return Inertia::render('Platform/Login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required']]);
        if (! Auth::guard('platform')->attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Correo o contraseña incorrectos.'])->onlyInput('email');
        }
        $request->session()->regenerate();
        Auth::guard('platform')->user()->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended('/admin');
    }

    public function logout(Request $request)
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }

    public function index(Tenancy $tenancy)
    {
        $month = now()->startOfMonth()->toDateString();
        $tenants = Tenant::orderBy('name')->get()->map(function (Tenant $t) use ($tenancy, $month) {
            $stats = null;
            try {
                $stats = $tenancy->run($t, fn () => [
                    'users' => User::where('active', true)->count(),
                    'lines' => WhatsAppLine::count(),
                    'leads' => Lead::count(),
                    'leadsMonth' => Lead::where('created_at', '>=', $month)->count(),
                    'tokens' => (int) AiUsage::where('date', '>=', $month)->sum('total_tokens'),
                    'requests' => (int) AiUsage::where('date', '>=', $month)->sum('requests'),
                    'lastMessage' => Message::max('created_at'),
                ]);
            } catch (\Throwable $e) {
                $stats = ['error' => 'No se pudo leer su base de datos'];
            }
            if (! empty($stats['lastMessage'])) {
                $stats['lastMessage'] = \Illuminate\Support\Carbon::parse($stats['lastMessage'])->diffForHumans();
            }

            return [
                'id' => $t->id, 'slug' => $t->slug, 'name' => $t->name, 'status' => $t->status,
                'url' => $t->url('/'), 'domain' => $t->domain(), 'contact' => $t->contact_email,
                'created' => $t->created_at->format('d/m/Y'), 'stats' => $stats,
            ];
        });

        return Inertia::render('Platform/Index', [
            'tenants' => $tenants,
            'presets' => collect(BusinessPresets::all())->map(fn ($p, $k) => ['value' => $k, 'label' => $p['label']])->values(),
            'domain' => config('tenancy.central_domain'),
            'created' => session('created'),
        ]);
    }

    public function store(Request $request, TenantManager $manager)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])$/', Rule::notIn(config('tenancy.reserved')), Rule::unique('central.tenants', 'slug')],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:255'],
            'preset' => ['nullable', Rule::in(array_keys(BusinessPresets::all()))],
            'samples' => ['boolean'],
        ], [
            'slug.regex' => 'Solo minúsculas, números y guiones (sin espacios ni tildes).',
            'slug.unique' => 'Ese subdominio ya está en uso.',
            'slug.not_in' => 'Ese subdominio está reservado.',
        ]);

        try {
            $result = $manager->create($data['slug'], [
                'company' => $data['name'], 'admin_name' => $data['admin_name'], 'admin_email' => $data['admin_email'],
                'preset' => $data['preset'] ?? null, 'samples' => $request->boolean('samples'),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'No se pudo crear la empresa: ' . $e->getMessage());
        }

        return back()->with('ok', "Empresa «{$data['name']}» creada.")->with('created', [
            'name' => $data['name'], 'url' => $result['tenant']->url('/login'),
            'email' => $data['admin_email'], 'password' => $result['password'],
        ]);
    }

    public function toggle(Tenant $tenant)
    {
        $tenant->update(['status' => $tenant->isActive() ? 'suspended' : 'active']);

        return back()->with('ok', $tenant->isActive()
            ? "«{$tenant->name}» está activa otra vez."
            : "«{$tenant->name}» quedó suspendida: su panel y su bot dejan de funcionar hasta que la reactives.");
    }
}
