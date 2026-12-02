<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\Backup;
use App\Services\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;

class SettingsController extends Controller
{
    public function index()
    {
        Gate::authorize('manage');

        return view('warehouse.settings', ['settings' => DB::table('settings')->pluck('value', 'key'), 'audit' => DB::table('audit_logs')->latest('id')->paginate(15)]);
    }

    public function save(Request $r)
    {
        Gate::authorize('manage');
        $data = $r->validate(['warehouse_name' => 'required|string|max:150', 'warehouse_address' => 'nullable|string|max:500', 'paper_width' => 'required|in:58,80']);
        DB::transaction(function () use ($r, $data) {
            $before = DB::table('settings')->pluck('value', 'key')->all();
            foreach ($data as $key => $value) {
                DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value ?? '']);
            }
            app(Warehouse::class)->audit($r->user()->id, 'settings.save', 'settings', null, $before, $data);
        });

        return back()->with('success', 'Pengaturan tersimpan.');
    }

    public function testPrint(Request $r)
    {
        Gate::authorize('manage');
        $r->validate(['width' => 'nullable|in:58,80']);

        return view('print.test', ['width' => $r->input('width', DB::table('settings')->where('key', 'paper_width')->value('value')), 'settings' => DB::table('settings')->pluck('value', 'key')]);
    }

    public function backup(Request $r, Backup $service)
    {
        Gate::authorize('manage');
        $path = $service->create();
        app(Warehouse::class)->audit($r->user()->id, 'backup.created', 'backup', null, null, ['file' => basename($path)]);

        return response()->download($path, null, ['Cache-Control' => 'no-store']);
    }

    public function legacy()
    {
        Gate::authorize('manage');
        $rows = DB::table('barang_masuk as b')->join('suppliers as s', 's.id', '=', 'b.supplier_id')->select('b.*', 's.nama_supplier')->latest('b.id')->paginate(20);

        return view('warehouse.legacy', compact('rows'));
    }

    public function evidence(Request $r, Document $document)
    {
        Gate::authorize('update', $document);
        $r->validate(['evidence' => ['required', File::types(['jpg', 'jpeg', 'png', 'pdf'])->max(5120)]]);
        $path = $r->file('evidence')->store('evidence', 'local');
        $before = $document->evidence_path;
        $document->update(['evidence_path' => $path]);
        app(Warehouse::class)->audit($r->user()->id, 'document.evidence', 'document', $document->id, ['path' => $before], ['path' => $path]);

        return back()->with('success', 'Bukti tersimpan secara privat.');
    }

    public function downloadEvidence(Document $document)
    {
        Gate::authorize('view', $document);
        abort_unless($document->evidence_path && Storage::disk('local')->exists($document->evidence_path), 404);

        return Storage::disk('local')->download($document->evidence_path);
    }
}
