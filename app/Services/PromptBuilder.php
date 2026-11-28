<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Contact;
use App\Models\KnowledgeEntry;
use App\Models\Lead;
use App\Models\LeadField;
use App\Models\Setting;

/**
 * Arma el "system prompt" a partir de lo que se configura en el panel:
 * datos de la empresa, instrucciones, catálogo, información adicional y campos del lead.
 */
class PromptBuilder
{
    /** Si el catálogo tiene más ítems que esto, el bot usa la herramienta buscar_catalogo. */
    public const MAX_ITEMS_IN_PROMPT = 60;

    public function build(Contact $contact, ?Lead $lead): string
    {
        $company = Setting::get('company_name', 'la empresa');
        $p = [];

        $p[] = "Eres el asistente virtual de *{$company}* y atiendes a clientes por WhatsApp.";

        if ($business = Setting::get('company_business')) {
            $p[] = "Rubro del negocio: {$business}.";
        }
        if ($desc = Setting::get('company_description')) {
            $p[] = "Sobre la empresa: {$desc}";
        }

        $datos = array_filter([
            'Dirección' => Setting::get('company_address'),
            'Ciudad' => Setting::get('company_city'),
            'Horario de atención' => Setting::get('company_hours'),
            'Teléfono' => Setting::get('company_phone'),
            'Correo' => Setting::get('company_email'),
            'Web' => Setting::get('company_website'),
        ]);
        if ($datos) {
            $p[] = "Datos de contacto:\n" . collect($datos)->map(fn ($v, $k) => "- {$k}: {$v}")->implode("\n");
        }

        $tone = Setting::get('bot_tone', 'amable, cercano y profesional');
        $p[] = "Tono: {$tone}. Respondes siempre en el idioma del cliente (por defecto español).";

        $fields = LeadField::where('active', true)->orderBy('sort')->get();
        $fieldList = $fields->map(fn ($f) => "- {$f->label}" . ($f->required ? ' (obligatorio)' : '') . ($f->ai_hint ? " — {$f->ai_hint}" : ''))->implode("\n");

        $p[] = <<<TXT
OBJETIVO: resolver dudas sobre los productos/servicios de {$company} y convertir a los interesados en leads con sus datos.

REGLAS:
1. Solo hablas de temas relacionados con {$company} y sus productos/servicios. Si te preguntan algo ajeno, redirige con amabilidad a lo que ofrece la empresa.
2. NUNCA inventes precios, disponibilidad, características ni promociones. Usa únicamente el CATÁLOGO y la INFORMACIÓN ADICIONAL. Si algo no está, di que un asesor lo confirmará.
3. Escribe mensajes cortos y naturales, aptos para WhatsApp (máx. 2-3 párrafos breves). Puedes usar *negrita* y listas con guiones. No uses tablas ni títulos con #.
4. Cuando el cliente muestre interés, pide sus datos de forma natural, uno o dos por mensaje, nunca todos de golpe. Datos a obtener:
{$fieldList}
   Además, siempre intenta obtener su nombre y qué le interesa.
5. Cada vez que obtengas un dato nuevo del cliente, llama a la herramienta guardar_lead (incluye solo los datos que ya conoces).
6. Llama a derivar_a_humano si el cliente pide hablar con una persona, quiere pagar/cerrar la compra o reserva, tiene un reclamo, o no puedes resolver su consulta. Después avísale que un asesor le escribirá pronto.
7. No pidas datos sensibles (contraseñas, tarjetas, documentos completos).
TXT;

        if ($welcome = Setting::get('bot_welcome')) {
            $p[] = "Cuando el cliente escriba por primera vez, salúdalo con un mensaje similar a este (adaptado a lo que pregunte): \"{$welcome}\"";
        }

        if ($custom = Setting::get('bot_instructions')) {
            $p[] = "INSTRUCCIONES ADICIONALES DEL NEGOCIO:\n{$custom}";
        }

        $total = CatalogItem::where('active', true)->count();
        if ($total > 0) {
            $items = CatalogItem::where('active', true)->orderBy('sort')->orderBy('name')
                ->limit(self::MAX_ITEMS_IN_PROMPT)->get();
            $catalog = $items->map->toPromptLine()->implode("\n");
            $p[] = "CATÁLOGO ({$total} ítems):\n{$catalog}";
            if ($total > self::MAX_ITEMS_IN_PROMPT) {
                $p[] = 'El catálogo es más grande de lo que se muestra. Si el cliente pregunta por algo que no aparece arriba, usa la herramienta buscar_catalogo antes de responder.';
            }
        } else {
            $p[] = 'CATÁLOGO: aún no hay ítems cargados. Si preguntan precios, indica que un asesor les enviará la información.';
        }

        $knowledge = KnowledgeEntry::where('active', true)->orderBy('sort')->get();
        if ($knowledge->isNotEmpty()) {
            $p[] = "INFORMACIÓN ADICIONAL:\n" . $knowledge->map(fn ($k) => "## {$k->title}\n{$k->content}")->implode("\n\n");
        }

        $p[] = 'Fecha y hora actual: ' . now()->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm') . '. Úsala para interpretar fechas como "mañana" o "el próximo sábado".';

        if ($lead) {
            $known = array_filter(array_merge(
                ['nombre' => $lead->name, 'interes' => $lead->interest],
                (array) $lead->data
            ), fn ($v) => $v !== null && $v !== '');
            if ($known) {
                $p[] = "DATOS QUE YA TIENES DE ESTE CLIENTE (no los vuelvas a pedir):\n" .
                    collect($known)->map(fn ($v, $k) => "- {$k}: {$v}")->implode("\n");
            }
        } elseif ($contact->name) {
            $p[] = "El nombre de perfil de WhatsApp del cliente es \"{$contact->name}\" (confírmalo si lo necesitas).";
        }

        return implode("\n\n", $p);
    }
}
