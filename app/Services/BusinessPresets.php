<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\KnowledgeEntry;
use App\Models\LeadField;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Plantillas de rubro: configuran de un clic los campos del lead, el tono,
 * las instrucciones y (opcionalmente) datos de ejemplo.
 */
class BusinessPresets
{
    public static function all(): array
    {
        return [
            'alquiler_maquinaria' => [
                'label' => 'Alquiler de maquinaria',
                'settings' => [
                    'company_business' => 'Alquiler de maquinaria pesada y equipos para construcción',
                    'bot_tone' => 'profesional, directo y servicial',
                    'bot_instructions' => "- Pregunta para qué tipo de trabajo necesita la máquina para recomendar la adecuada.\n- Aclara si el precio incluye operador y combustible según el catálogo.\n- Para cotizaciones formales, deriva a un asesor una vez tengas ubicación de la obra, fechas y equipo.",
                    'bot_welcome' => '¡Hola! 👷 Soy el asistente virtual. ¿Qué equipo necesitas y para qué trabajo?',
                ],
                'fields' => [
                    ['key' => 'empresa_cliente', 'label' => 'Empresa / RUC', 'type' => 'string', 'ai_hint' => 'Razón social o RUC si factura como empresa', 'required' => false],
                    ['key' => 'ubicacion_obra', 'label' => 'Ubicación de la obra', 'type' => 'string', 'ai_hint' => 'Distrito o ciudad donde se usará el equipo', 'required' => true],
                    ['key' => 'fecha_inicio', 'label' => 'Fecha de inicio', 'type' => 'date', 'ai_hint' => null, 'required' => true],
                    ['key' => 'duracion', 'label' => 'Duración del alquiler', 'type' => 'string', 'ai_hint' => 'Ej. 5 días, 2 semanas, 100 horas', 'required' => true],
                    ['key' => 'con_operador', 'label' => '¿Con operador?', 'type' => 'string', 'ai_hint' => 'sí / no', 'required' => false],
                ],
                'items' => [
                    ['name' => 'Excavadora CAT 320', 'category' => 'Excavadoras', 'price' => 1800, 'price_unit' => 'por día', 'description' => 'Excavadora hidráulica de 20 t, ideal para movimiento de tierras.', 'specs' => ['Incluye operador' => 'Sí', 'Combustible' => 'No incluido']],
                    ['name' => 'Retroexcavadora JCB 3CX', 'category' => 'Retroexcavadoras', 'price' => 150, 'price_unit' => 'por hora', 'description' => 'Versátil para zanjas y carguío. Mínimo 4 horas.', 'specs' => ['Incluye operador' => 'Sí']],
                    ['name' => 'Rodillo compactador 10 t', 'category' => 'Compactación', 'price' => 1200, 'price_unit' => 'por día', 'description' => 'Rodillo liso vibratorio.', 'specs' => []],
                ],
                'knowledge' => [
                    ['title' => 'Condiciones de alquiler', 'content' => 'Se requiere adelanto del 50%. El traslado (cama baja) se cotiza aparte según distancia.'],
                ],
            ],

            'paquetes_turisticos' => [
                'label' => 'Paquetes turísticos',
                'settings' => [
                    'company_business' => 'Agencia de viajes y operador de paquetes turísticos',
                    'bot_tone' => 'cálido, entusiasta y cercano',
                    'bot_instructions' => "- Recomienda paquetes según el número de días, presupuesto e intereses del viajero.\n- Menciona qué incluye y qué no incluye cada paquete.\n- Para reservar, deriva a un asesor cuando tengas fecha, número de pasajeros y paquete elegido.",
                    'bot_welcome' => '¡Hola! 🌄 Soy tu asistente de viajes. ¿Qué destino o experiencia te gustaría vivir?',
                ],
                'fields' => [
                    ['key' => 'fecha_viaje', 'label' => 'Fecha de viaje', 'type' => 'date', 'ai_hint' => 'Fecha aproximada de llegada o inicio del tour', 'required' => true],
                    ['key' => 'pasajeros', 'label' => 'Número de pasajeros', 'type' => 'number', 'ai_hint' => null, 'required' => true],
                    ['key' => 'pais_origen', 'label' => 'País de origen', 'type' => 'string', 'ai_hint' => 'Influye en tarifas de nacional/extranjero', 'required' => false],
                    ['key' => 'presupuesto', 'label' => 'Presupuesto aproximado', 'type' => 'string', 'ai_hint' => 'Por persona o total', 'required' => false],
                    ['key' => 'correo', 'label' => 'Correo electrónico', 'type' => 'string', 'ai_hint' => 'Para enviar la cotización', 'required' => false],
                ],
                'items' => [
                    ['name' => 'Machu Picchu Full Day', 'category' => 'Tours', 'price' => 950, 'price_unit' => 'por persona', 'description' => 'Tren ida y vuelta, bus de subida y bajada, entrada y guía.', 'specs' => ['Duración' => '1 día', 'No incluye' => 'Almuerzo']],
                    ['name' => 'Valle Sagrado VIP', 'category' => 'Tours', 'price' => 180, 'price_unit' => 'por persona', 'description' => 'Pisac, Ollantaytambo y Chinchero con almuerzo buffet.', 'specs' => ['Duración' => '1 día']],
                    ['name' => 'Cusco Mágico 4D/3N', 'category' => 'Paquetes', 'price' => 1650, 'price_unit' => 'por persona', 'description' => 'City tour, Valle Sagrado y Machu Picchu con hotel 3*.', 'specs' => ['Duración' => '4 días / 3 noches']],
                ],
                'knowledge' => [
                    ['title' => 'Reservas y pagos', 'content' => 'Reserva con 30% de adelanto. Aceptamos transferencia, Yape/Plin y tarjeta.'],
                ],
            ],

            'venta_productos' => [
                'label' => 'Venta de productos',
                'settings' => [
                    'company_business' => 'Venta de productos (tienda)',
                    'bot_tone' => 'amable, claro y resolutivo',
                    'bot_instructions' => "- Pregunta para qué usará el producto para recomendar la mejor opción.\n- Ofrece como máximo 2 o 3 alternativas a la vez.\n- Cuando el cliente quiera comprar, deriva a un asesor con el producto elegido.",
                    'bot_welcome' => '¡Hola! 👋 ¿En qué producto estás interesado?',
                ],
                'fields' => [
                    ['key' => 'uso', 'label' => 'Uso que le dará', 'type' => 'string', 'ai_hint' => 'Ej. trabajo, estudios, diseño, gaming', 'required' => false],
                    ['key' => 'presupuesto', 'label' => 'Presupuesto', 'type' => 'string', 'ai_hint' => null, 'required' => true],
                    ['key' => 'ciudad', 'label' => 'Ciudad / distrito', 'type' => 'string', 'ai_hint' => 'Para coordinar entrega o recojo', 'required' => false],
                    ['key' => 'forma_pago', 'label' => 'Forma de pago', 'type' => 'string', 'ai_hint' => null, 'required' => false],
                ],
                'items' => [
                    ['name' => 'Laptop Lenovo IdeaPad 3 Ryzen 5', 'category' => 'Laptops', 'price' => 2199, 'price_unit' => null, 'description' => '15.6", 16 GB RAM, 512 GB SSD.', 'specs' => ['Garantía' => '1 año']],
                    ['name' => 'Laptop ASUS TUF Gaming i5 RTX 3050', 'category' => 'Laptops', 'price' => 3499, 'price_unit' => null, 'description' => '15.6" 144 Hz, 16 GB RAM, 512 GB SSD.', 'specs' => ['Garantía' => '1 año']],
                ],
                'knowledge' => [
                    ['title' => 'Envíos', 'content' => 'Envío gratis dentro de la ciudad. A provincias por agencia, el costo lo asume el cliente.'],
                ],
            ],
        ];
    }

    public static function apply(string $key, bool $withSamples): void
    {
        $preset = self::all()[$key] ?? null;
        if (! $preset) {
            return;
        }

        DB::transaction(function () use ($preset, $withSamples) {
            Setting::setMany($preset['settings']);

            LeadField::query()->delete();
            foreach ($preset['fields'] as $i => $f) {
                LeadField::create($f + ['sort' => $i, 'active' => true]);
            }

            if ($withSamples) {
                foreach ($preset['items'] as $i => $item) {
                    CatalogItem::create($item + ['currency' => 'PEN', 'active' => true, 'sort' => $i, 'availability' => 'Disponible']);
                }
                foreach ($preset['knowledge'] as $i => $k) {
                    KnowledgeEntry::create($k + ['active' => true, 'sort' => $i]);
                }
            }
        });
    }
}
