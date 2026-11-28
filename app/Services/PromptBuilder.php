<?php

namespace App\Services;

use App\Models\BotProfile;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Setting;

/**
 * Arma el "system prompt" a partir de los datos de la empresa (globales)
 * y del perfil de bot asignado a la línea (tono, instrucciones, campos, catálogo, información).
 */
class PromptBuilder
{
    /** Si el catálogo del perfil tiene más ítems que esto, el bot usa la herramienta buscar_catalogo. */
    public const MAX_ITEMS_IN_PROMPT = 60;

    public function build(Contact $contact, ?Lead $lead, BotProfile $profile): string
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

        $tone = $profile->tone ?: 'amable, cercano y profesional';
        $p[] = "Tono: {$tone}. Respondes siempre en el idioma del cliente (por defecto español).";

        $fields = $profile->activeFields()->get();
        $fieldList = $fields->isEmpty()
            ? '   (sin datos adicionales)'
            : $fields->map(fn ($f) => "- {$f->label}" . ($f->required ? ' (obligatorio)' : '') . ($f->ai_hint ? " — {$f->ai_hint}" : ''))->implode("\n");

        $usesCatalog = $profile->catalog_mode !== 'none';
        $sourceRule = $usesCatalog
            ? 'NUNCA inventes precios, disponibilidad, características ni promociones. Usa únicamente el CATÁLOGO y la INFORMACIÓN ADICIONAL. Si algo no está, di que un asesor lo confirmará.'
            : 'No des precios ni cotizaciones: esta línea no atiende ventas. Si el cliente quiere comprar o cotizar, indícale amablemente que un asesor de ventas lo contactará.';

        $p[] = <<<TXT
OBJETIVO: atender las consultas de los clientes de {$company} según las instrucciones de esta línea y registrar sus datos.

REGLAS:
1. Solo hablas de temas relacionados con {$company} y sus productos/servicios. Si te preguntan algo ajeno, redirige con amabilidad.
2. {$sourceRule}
3. Escribe mensajes cortos y naturales, aptos para WhatsApp (máx. 2-3 párrafos breves). Puedes usar *negrita* y listas con guiones. No uses tablas ni títulos con #.
4. Pide los datos del cliente de forma natural, uno o dos por mensaje, nunca todos de golpe. Datos a obtener:
{$fieldList}
   Además, siempre intenta obtener su nombre y el motivo de su consulta o lo que le interesa.
5. Cada vez que obtengas un dato nuevo del cliente, llama a la herramienta guardar_lead (incluye solo los datos que ya conoces).
6. Llama a derivar_a_humano si el cliente pide hablar con una persona, quiere pagar/cerrar, tiene un reclamo que no puedes resolver, o no puedes ayudarlo. Después avísale que un asesor le escribirá pronto.
7. No pidas datos sensibles (contraseñas, tarjetas, documentos completos).
8. El cliente puede enviarte notas de voz e imágenes: te llegan transcritas o descritas entre corchetes. Respóndelas con naturalidad, como si las hubieras escuchado o visto.
TXT;

        if ($profile->welcome) {
            $p[] = "Cuando el cliente escriba por primera vez, salúdalo con un mensaje similar a este (adaptado a lo que pregunte): \"{$profile->welcome}\"";
        }

        if ($profile->instructions) {
            $p[] = "INSTRUCCIONES DE ESTA LÍNEA:\n{$profile->instructions}";
        }

        if ($usesCatalog) {
            $total = $profile->catalogQuery()->count();
            if ($total > 0) {
                $items = $profile->catalogQuery()->orderBy('sort')->orderBy('name')->limit(self::MAX_ITEMS_IN_PROMPT)->get();
                $p[] = "CATÁLOGO ({$total} ítems):\n" . $items->map->toPromptLine()->implode("\n");
                if ($total > self::MAX_ITEMS_IN_PROMPT) {
                    $p[] = 'El catálogo es más grande de lo que se muestra. Si el cliente pregunta por algo que no aparece arriba, usa la herramienta buscar_catalogo antes de responder.';
                }
            } else {
                $p[] = 'CATÁLOGO: aún no hay ítems cargados. Si preguntan precios, indica que un asesor les enviará la información.';
            }
        }

        $files = $profile->filesQuery()->limit(40)->get();
        if ($files->isNotEmpty()) {
            $p[] = "ARCHIVOS QUE PUEDES ENVIAR (con la herramienta enviar_archivo, solo cuando el cliente los pida o le sean claramente útiles; máximo 3 por respuesta):\n"
                . $files->map->toPromptLine()->implode("\n");
        }

        $knowledge = $profile->knowledgeQuery()->orderBy('sort')->get();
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
