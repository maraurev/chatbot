<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BotProfileController;
use App\Http\Controllers\BusinessTemplateController;
use App\Http\Controllers\CatalogFileController;
use App\Http\Controllers\CatalogItemController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KnowledgeEntryController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LineController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\Platform\PlatformController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Webhook de WhatsApp (público, lo llama Meta). Una sola URL para todas las líneas.
Route::get('/webhook/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhook/whatsapp', [WhatsAppWebhookController::class, 'receive']);

// Páginas públicas que pide Meta para publicar la app
Route::get('/privacidad', [LegalController::class, 'privacy'])->name('privacy');

// Login
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/login/verificar', [AuthController::class, 'showTwoFactor'])->name('two-factor.challenge');
    Route::post('/login/verificar', [AuthController::class, 'verifyTwoFactor'])->middleware('throttle:5,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Panel
Route::middleware(['auth', 'active'])->group(function () {
    // Para todos los usuarios
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/buscar', SearchController::class)->name('search');
    Route::get('/mi-perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/mi-perfil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/mi-perfil/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('/mi-perfil/doble-factor', [ProfileController::class, 'twoFactorStart'])->name('two-factor.start');
    Route::delete('/mi-perfil/doble-factor/activacion', [ProfileController::class, 'twoFactorCancel'])->name('two-factor.cancel');
    Route::post('/mi-perfil/doble-factor/confirmar', [ProfileController::class, 'twoFactorConfirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
    Route::post('/mi-perfil/doble-factor/codigos', [ProfileController::class, 'twoFactorCodes'])->name('two-factor.codes');
    Route::delete('/mi-perfil/doble-factor', [ProfileController::class, 'twoFactorDisable'])->name('two-factor.disable');

    // Archivos de las conversaciones (privados: solo quien puede ver la conversación)
    Route::get('/media/{message}', [MediaController::class, 'show'])->name('media.show');

    Route::middleware('module:leads')->group(function () {
        Route::get('/leads/exportar', [LeadController::class, 'export'])->name('leads.export');
        Route::resource('leads', LeadController::class)->only(['index', 'show', 'update']);
        Route::patch('/leads/{lead}/estado', [LeadController::class, 'updateStatus'])->name('leads.status');
        Route::post('/leads/{lead}/tomar', [LeadController::class, 'take'])->name('leads.take');
        Route::post('/leads/{lead}/asignar', [LeadController::class, 'assign'])->name('leads.assign');
        // Eliminar un lead elimina también su conversación (van amarrados)
        Route::delete('/leads/{lead}', [\App\Http\Controllers\ConversationDeletionController::class, 'destroyLead'])->name('leads.destroy');

        // Clientes recurrentes (los marca una persona después de atenderlos)
        Route::get('/clientes', [\App\Http\Controllers\ClientController::class, 'index'])->name('clients.index');
        Route::get('/clientes/exportar', [\App\Http\Controllers\ClientController::class, 'export'])->name('clients.export');
        // Ficha del cliente: columnas propias (solo admin), edición manual y detección con IA
        Route::post('/clientes/columnas', [\App\Http\Controllers\ClientFieldController::class, 'store'])->name('client-fields.store');
        // Pestañas (Clientes, Proveedores…), cada una con su tabla (solo admin)
        Route::post('/clientes/pestanas', [\App\Http\Controllers\ContactTypeController::class, 'store'])->name('contact-types.store');
        Route::put('/clientes/pestanas/{type}', [\App\Http\Controllers\ContactTypeController::class, 'update'])->name('contact-types.update');
        Route::post('/clientes/pestanas/{type}/mover', [\App\Http\Controllers\ContactTypeController::class, 'move'])->name('contact-types.move');
        Route::delete('/clientes/pestanas/{type}', [\App\Http\Controllers\ContactTypeController::class, 'destroy'])->name('contact-types.destroy');
        Route::put('/clientes/columnas/{field}', [\App\Http\Controllers\ClientFieldController::class, 'update'])->name('client-fields.update');
        Route::post('/clientes/columnas/{field}/mover', [\App\Http\Controllers\ClientFieldController::class, 'move'])->name('client-fields.move');
        Route::delete('/clientes/columnas/{field}', [\App\Http\Controllers\ClientFieldController::class, 'destroy'])->name('client-fields.destroy');
        Route::put('/clientes/{contact}/datos', [\App\Http\Controllers\ClientController::class, 'updateData'])->name('clients.data');
        Route::post('/clientes/{contact}/detectar', [\App\Http\Controllers\ClientController::class, 'detect'])->name('clients.detect');
        Route::get('/clientes/{contact}', [\App\Http\Controllers\ClientController::class, 'show'])->name('clients.show');
    });

    // Guardar / editar / quitar cliente: desde Leads o desde Conversaciones
    Route::middleware('module:leads,conversations')->group(function () {
        Route::post('/contactos/{contact}/cliente', [\App\Http\Controllers\ClientController::class, 'store'])->name('clients.store');
        Route::delete('/contactos/{contact}/cliente', [\App\Http\Controllers\ClientController::class, 'destroy'])->name('clients.destroy');
        Route::post('/contactos/{contact}/mover', [\App\Http\Controllers\ClientController::class, 'move'])->name('clients.move');
    });

    Route::middleware('module:conversations')->group(function () {
        Route::get('/conversaciones', [ConversationController::class, 'index'])->name('conversations.index');
        // Historial de eliminadas (antes de {conversation} para que no choque la ruta)
        Route::get('/conversaciones/eliminadas', [\App\Http\Controllers\ConversationDeletionController::class, 'index'])->name('conversations.deleted');
        Route::delete('/conversaciones/{conversation}', [\App\Http\Controllers\ConversationDeletionController::class, 'destroy'])->name('conversations.destroy');
        Route::get('/conversaciones/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
        Route::post('/conversaciones/{conversation}/responder', [ConversationController::class, 'reply'])->name('conversations.reply');
        Route::post('/conversaciones/{conversation}/bot', [ConversationController::class, 'toggleBot'])->name('conversations.toggle');
        Route::post('/conversaciones/{conversation}/tomar', [ConversationController::class, 'take'])->name('conversations.take');
        Route::post('/conversaciones/{conversation}/asignar', [ConversationController::class, 'assign'])->name('conversations.assign');
    });

    Route::middleware('module:catalog')->group(function () {
        Route::post('/catalogo/lote', [CatalogItemController::class, 'bulk'])->name('catalog.bulk');
        Route::resource('catalogo', CatalogItemController::class)->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['catalogo' => 'item'])->names('catalog');
        Route::post('/categorias', [\App\Http\Controllers\CategoryController::class, 'store'])->name('categories.store');
        Route::put('/categorias/{category}', [\App\Http\Controllers\CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categorias/{category}', [\App\Http\Controllers\CategoryController::class, 'destroy'])->name('categories.destroy');
        Route::post('/etiquetas', [CatalogItemController::class, 'storeTag'])->name('tags.store');
        Route::put('/etiquetas/{tag}', [CatalogItemController::class, 'updateTag'])->name('tags.update');
        Route::delete('/etiquetas/{tag}', [CatalogItemController::class, 'destroyTag'])->name('tags.destroy');

        // Archivos que el bot puede enviar (por ítem o generales)
        Route::post('/catalogo/{item}/archivos', [CatalogFileController::class, 'store'])->name('catalog.files.store');
        Route::post('/catalogo-archivos', [CatalogFileController::class, 'storeGeneral'])->name('catalog.files.general');
        Route::get('/catalogo-archivos/{file}', [MediaController::class, 'catalogFile'])->name('catalog.files.show');
        Route::put('/catalogo-archivos/{file}', [CatalogFileController::class, 'update'])->name('catalog.files.update');
        Route::delete('/catalogo-archivos/{file}', [CatalogFileController::class, 'destroy'])->name('catalog.files.destroy');
    });

    Route::middleware('module:knowledge')->group(function () {
        Route::resource('informacion', KnowledgeEntryController::class)->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['informacion' => 'entry'])->names('knowledge');
    });

    // Perfiles de bot (+ sus campos del lead) y plantillas
    Route::middleware('module:profiles')->group(function () {
        Route::get('/perfiles', [BotProfileController::class, 'index'])->name('profiles.index');
        Route::post('/perfiles', [BotProfileController::class, 'store'])->name('profiles.store');
        Route::get('/perfiles/{profile}', [BotProfileController::class, 'edit'])->name('profiles.edit');
        Route::put('/perfiles/{profile}', [BotProfileController::class, 'update'])->name('profiles.update');
        Route::delete('/perfiles/{profile}', [BotProfileController::class, 'destroy'])->name('profiles.destroy');
        Route::post('/perfiles/{profile}/duplicar', [BotProfileController::class, 'duplicate'])->name('profiles.duplicate');
        Route::post('/perfiles/{profile}/aplicar-plantilla', [BotProfileController::class, 'applyTemplate'])->name('profiles.apply');

        Route::post('/perfiles/{profile}/campos', [BotProfileController::class, 'storeField'])->name('profiles.fields.store');
        Route::put('/perfiles/{profile}/campos/{field}', [BotProfileController::class, 'updateField'])->name('profiles.fields.update');
        Route::delete('/perfiles/{profile}/campos/{field}', [BotProfileController::class, 'destroyField'])->name('profiles.fields.destroy');

        Route::post('/plantillas', [BusinessTemplateController::class, 'store'])->name('templates.store');
        Route::post('/plantillas/importar', [BusinessTemplateController::class, 'import'])->name('templates.import');
        Route::put('/plantillas/{template}', [BusinessTemplateController::class, 'update'])->name('templates.update');
        Route::delete('/plantillas/{template}', [BusinessTemplateController::class, 'destroy'])->name('templates.destroy');
        Route::get('/plantillas/{template}/exportar', [BusinessTemplateController::class, 'export'])->name('templates.export');
    });

    Route::middleware('module:settings')->group(function () {
        Route::post('/configuracion-modelos', [SettingsController::class, 'models'])->name('settings.models');
        Route::get('/configuracion', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('/configuracion/{section}', [SettingsController::class, 'update'])->name('settings.update');

        // Números personales: el bot no los atiende (solo administradores)
        Route::get('/numeros-personales', [\App\Http\Controllers\PersonalNumberController::class, 'index'])->name('personal.index');
        Route::post('/numeros-personales', [\App\Http\Controllers\PersonalNumberController::class, 'store'])->name('personal.store');
        Route::put('/numeros-personales/{contact}', [\App\Http\Controllers\PersonalNumberController::class, 'update'])->name('personal.update');
        Route::delete('/numeros-personales/{contact}', [\App\Http\Controllers\PersonalNumberController::class, 'destroy'])->name('personal.destroy');
        Route::post('/conversaciones/{conversation}/personal', [\App\Http\Controllers\PersonalNumberController::class, 'fromConversation'])->name('personal.conversation');
    });

    Route::middleware('module:simulator')->group(function () {
        Route::get('/simulador', [SimulatorController::class, 'index'])->name('simulator.index');
        Route::post('/simulador/enviar', [SimulatorController::class, 'send'])->name('simulator.send');
        Route::post('/simulador/reiniciar', [SimulatorController::class, 'reset'])->name('simulator.reset');
    });

    // Solo administradores
    Route::middleware('module:lines')->group(function () {
        Route::resource('lineas', LineController::class)->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['lineas' => 'line'])->names('lines');
    });

    Route::middleware('module:users')->group(function () {
        Route::post('/usuarios/{user}/desconectar', [UserController::class, 'disconnect'])->name('users.disconnect');
        Route::post('/usuarios/{user}/bloqueo', [UserController::class, 'block'])->name('users.block');
        Route::delete('/usuarios/{user}/doble-factor', [UserController::class, 'resetTwoFactor'])->name('users.two-factor');
        Route::resource('usuarios', UserController::class)->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['usuarios' => 'user'])->names('users');
    });
});

// Panel de AndeanBot (solo con la multiempresa activa, en el dominio principal)
Route::prefix('admin')->name('platform.')->middleware(\App\Http\Middleware\EnsureCentral::class)->group(function () {
    Route::middleware('guest:platform')->group(function () {
        Route::get('/login', [PlatformController::class, 'showLogin'])->name('login');
        Route::post('/login', [PlatformController::class, 'login'])->middleware('throttle:10,1');
    });
    Route::middleware('auth:platform')->group(function () {
        Route::get('/', [PlatformController::class, 'index'])->name('index');
        Route::post('/empresas', [PlatformController::class, 'store'])->name('tenants.store');
        Route::post('/empresas/{tenant}/estado', [PlatformController::class, 'toggle'])->name('tenants.toggle');
        Route::post('/logout', [PlatformController::class, 'logout'])->name('logout');
    });
});
