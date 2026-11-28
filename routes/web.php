<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogItemController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KnowledgeEntryController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadFieldController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BusinessTemplateController;

// Webhook de WhatsApp (público, lo llama Meta)
Route::get('/webhook/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhook/whatsapp', [WhatsAppWebhookController::class, 'receive']);

// Login
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Panel
Route::middleware(['auth', 'active'])->group(function () {
    // Para todos los usuarios
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/mi-perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/mi-perfil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/mi-perfil/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::middleware('module:leads')->group(function () {
        Route::get('/leads/exportar', [LeadController::class, 'export'])->name('leads.export');
        Route::resource('leads', LeadController::class)->only(['index', 'show', 'update', 'destroy']);
        Route::patch('/leads/{lead}/estado', [LeadController::class, 'updateStatus'])->name('leads.status');
    });

    Route::middleware('module:conversations')->group(function () {
        Route::get('/conversaciones', [ConversationController::class, 'index'])->name('conversations.index');
        Route::get('/conversaciones/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
        Route::post('/conversaciones/{conversation}/responder', [ConversationController::class, 'reply'])->name('conversations.reply');
        Route::post('/conversaciones/{conversation}/bot', [ConversationController::class, 'toggleBot'])->name('conversations.toggle');
    });

    Route::middleware('module:catalog')->group(function () {
        Route::resource('catalogo', CatalogItemController::class)->except(['show'])
            ->parameters(['catalogo' => 'item'])->names('catalog');
    });

    Route::middleware('module:knowledge')->group(function () {
        Route::resource('informacion', KnowledgeEntryController::class)->except(['show'])
            ->parameters(['informacion' => 'entry'])->names('knowledge');
    });

    Route::middleware('module:fields')->group(function () {
        Route::get('/campos-lead', [LeadFieldController::class, 'index'])->name('fields.index');
        Route::post('/campos-lead', [LeadFieldController::class, 'store'])->name('fields.store');
        Route::put('/campos-lead/{field}', [LeadFieldController::class, 'update'])->name('fields.update');
        Route::delete('/campos-lead/{field}', [LeadFieldController::class, 'destroy'])->name('fields.destroy');
    });

    Route::middleware('module:settings')->group(function () {
        Route::post('/configuracion-modelos', [SettingsController::class, 'models'])->name('settings.models');
        Route::get('/configuracion', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('/configuracion/{section}', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('/configuracion-plantilla', [SettingsController::class, 'applyPreset'])->name('settings.preset');
                Route::post('/plantillas', [BusinessTemplateController::class, 'store'])->name('templates.store');
        Route::post('/plantillas/importar', [BusinessTemplateController::class, 'import'])->name('templates.import');
        Route::put('/plantillas/{template}', [BusinessTemplateController::class, 'update'])->name('templates.update');
        Route::delete('/plantillas/{template}', [BusinessTemplateController::class, 'destroy'])->name('templates.destroy');
        Route::post('/plantillas/{template}/aplicar', [BusinessTemplateController::class, 'apply'])->name('templates.apply');
        Route::get('/plantillas/{template}/exportar', [BusinessTemplateController::class, 'export'])->name('templates.export');
    });

    Route::middleware('module:simulator')->group(function () {
        Route::get('/simulador', [SimulatorController::class, 'index'])->name('simulator.index');
        Route::post('/simulador/enviar', [SimulatorController::class, 'send'])->name('simulator.send');
        Route::post('/simulador/reiniciar', [SimulatorController::class, 'reset'])->name('simulator.reset');
    });

    Route::middleware('module:users')->group(function () {
        Route::resource('usuarios', UserController::class)->except(['show'])
            ->parameters(['usuarios' => 'user'])->names('users');
    });
});
