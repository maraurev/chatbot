<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadField;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    private function filtered(Request $request)
    {
        return Lead::with('contact')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->q, function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")
                        ->orWhere('interest', 'like', "%{$term}%")
                        ->orWhere('summary', 'like', "%{$term}%")
                        ->orWhereHas('contact', fn ($c) => $c->where('phone', 'like', "%{$term}%"));
                });
            })
            ->when($request->desde, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->hasta, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest();
    }

    public function index(Request $request)
    {
        return view('leads.index', [
            'leads' => $this->filtered($request)->paginate(20)->withQueryString(),
            'fields' => LeadField::where('active', true)->orderBy('sort')->get(),
        ]);
    }

    public function show(Lead $lead)
    {
        $lead->load('contact.conversation.messages');

        return view('leads.show', [
            'lead' => $lead,
            'fields' => LeadField::orderBy('sort')->get(),
        ]);
    }

    public function update(Request $request, Lead $lead)
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'interest' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(Lead::STATUSES))],
            'notes' => ['nullable', 'string'],
            'summary' => ['nullable', 'string'],
            'data' => ['nullable', 'array'],
        ]);

        $validated['data'] = array_filter($validated['data'] ?? [], fn ($v) => $v !== null && $v !== '');
        $lead->update($validated);

        return back()->with('ok', 'Lead actualizado.');
    }

        /** Cambia solo el estado desde la tabla de leads (AJAX). */
    public function updateStatus(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Lead::STATUSES))],
        ]);
        $lead->update($data);

        return response()->json(['ok' => true, 'label' => $lead->statusLabel()]);
    }

    public function destroy(Lead $lead)
    {
        $lead->delete();
        return redirect()->route('leads.index')->with('ok', 'Lead eliminado.');
    }

    /** Exporta los leads filtrados a CSV (se abre en Excel). */
    public function export(Request $request)
    {
        $fields = LeadField::orderBy('sort')->get();
        $leads = $this->filtered($request)->get();

        return response()->streamDownload(function () use ($leads, $fields) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea tildes
            fputcsv($out, array_merge(
                ['ID', 'Fecha', 'Teléfono', 'Nombre', 'Interés', 'Estado'],
                $fields->pluck('label')->all(),
                ['Resumen', 'Notas']
            ), ';');

            foreach ($leads as $l) {
                $row = [$l->id, $l->created_at->format('Y-m-d H:i'), $l->contact?->phone, $l->name, $l->interest, $l->statusLabel()];
                foreach ($fields as $f) {
                    $row[] = $l->data[$f->key] ?? '';
                }
                $row[] = $l->summary;
                $row[] = $l->notes;
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, 'leads-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
