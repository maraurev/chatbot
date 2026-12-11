<?php

namespace App\Http\Controllers;

use App\Models\CatalogItem;
use App\Models\Conversation;
use App\Models\Lead;
use Illuminate\Http\Request;

/** Búsqueda rápida (Ctrl + K): leads, conversaciones e ítems del catálogo que el usuario puede ver. */
class SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $user = $request->user();
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $like = '%' . $q . '%';
        $results = collect();

        if ($user->canAccess('leads')) {
            Lead::visibleTo($user)->with('contact', 'line')
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('interest', 'like', $like)
                    ->orWhereHas('contact', fn ($c) => $c->where('phone', 'like', $like)->orWhere('name', 'like', $like)))
                ->latest()->limit(6)->get()
                ->each(fn ($l) => $results->push([
                    'type' => 'Lead', 'title' => $l->name ?: ($l->contact?->phone ?? "Lead #{$l->id}"),
                    'subtitle' => collect([$l->interest, $l->line?->name, $l->statusLabel()])->filter()->implode(' · '),
                    'url' => route('leads.show', $l),
                ]));
        }

        if ($user->canAccess('conversations')) {
            Conversation::visibleTo($user)->with('contact', 'line')
                ->whereHas('contact', fn ($c) => $c->where('phone', 'like', $like)->orWhere('name', 'like', $like))
                ->orderByDesc('last_message_at')->limit(5)->get()
                ->each(fn ($c) => $results->push([
                    'type' => 'Chat', 'title' => $c->contact->name ?: $c->contact->phone,
                    'subtitle' => collect([$c->contact->phone, $c->line?->name])->filter()->implode(' · '),
                    'url' => route('conversations.show', $c),
                ]));
        }

        if ($user->canAccess('catalog')) {
            CatalogItem::where('search_text', 'like', '%' . CatalogItem::normalize($q) . '%')->orderBy('name')->limit(5)->get()
                ->each(fn ($i) => $results->push([
                    'type' => 'Catálogo', 'title' => $i->name,
                    'subtitle' => collect([$i->category, $i->priceText()])->filter()->implode(' · '),
                    'url' => route('catalog.index', ['editar' => $i->id]),
                ]));
        }

        return response()->json(['results' => $results->values()]);
    }
}
