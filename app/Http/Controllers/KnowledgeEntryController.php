<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeEntry;
use App\Services\PromptBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class KnowledgeEntryController extends Controller
{
    public function index()
    {
        $entries = KnowledgeEntry::orderBy('sort')->orderBy('title')->get();

        return Inertia::render('Knowledge/Index', [
            'entries' => $entries->map->only('id', 'title', 'content', 'active', 'sort'),
            'chars' => $entries->where('active', true)->sum(fn ($e) => mb_strlen($e->title . $e->content)),
            'inlineLimit' => PromptBuilder::INLINE_KNOWLEDGE_CHARS,
        ]);
    }

    public function store(Request $request)
    {
        KnowledgeEntry::create($this->validated($request));
        return back()->with('ok', 'Información guardada.');
    }

    public function update(Request $request, KnowledgeEntry $entry)
    {
        $entry->update($this->validated($request));
        return back()->with('ok', 'Información actualizada.');
    }

    public function destroy(KnowledgeEntry $entry)
    {
        $entry->delete();
        return back()->with('ok', 'Eliminado.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'sort' => ['nullable', 'integer'],
        ]);
        $data['active'] = $request->boolean('active');
        $data['sort'] = $data['sort'] ?? 0;
        return $data;
    }
}
