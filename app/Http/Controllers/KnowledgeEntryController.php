<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeEntry;
use Illuminate\Http\Request;

class KnowledgeEntryController extends Controller
{
    public function index()
    {
        return view('knowledge.index', ['entries' => KnowledgeEntry::orderBy('sort')->orderBy('title')->get()]);
    }

    public function create()
    {
        return view('knowledge.form', ['entry' => new KnowledgeEntry(['active' => true])]);
    }

    public function store(Request $request)
    {
        KnowledgeEntry::create($this->validated($request));
        return redirect()->route('knowledge.index')->with('ok', 'Información guardada.');
    }

    public function edit(KnowledgeEntry $entry)
    {
        return view('knowledge.form', compact('entry'));
    }

    public function update(Request $request, KnowledgeEntry $entry)
    {
        $entry->update($this->validated($request));
        return redirect()->route('knowledge.index')->with('ok', 'Información actualizada.');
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
