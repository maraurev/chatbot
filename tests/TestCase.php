<?php

namespace Tests;

use App\Models\Contact;
use App\Models\ContactMembership;
use App\Models\ContactType;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Pone a un contacto en una pestaña (por defecto Clientes), como si lo hubiera guardado una persona. */
    protected function markAs(Contact $contact, ?string $rating = null, ?string $notes = null, ?ContactType $type = null, array $data = []): ContactMembership
    {
        return ContactMembership::create([
            'contact_type_id' => ($type ?? ContactType::clients())->id,
            'contact_id' => $contact->id,
            'rating' => $rating,
            'notes' => $notes,
            'data' => $data ?: null,
            'since' => now(),
        ]);
    }

    /** Datos de la ficha de un contacto en una pestaña (por defecto Clientes). */
    protected function fichaData(Contact $contact, ?ContactType $type = null): array
    {
        return (array) ContactMembership::where('contact_id', $contact->id)
            ->where('contact_type_id', ($type ?? ContactType::clients())->id)->value('data');
    }
}
