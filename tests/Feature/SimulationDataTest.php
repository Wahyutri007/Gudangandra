<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\FarmerCrop;
use App\Models\User;
use App\Services\SimulationData;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimulationDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_generator_refuses_operational_mode_before_writing_data(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        try {
            app(SimulationData::class)->seed($owner, 8);
            $this->fail('Operational mode accepted simulation writes.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('simulasi', $error->getMessage());
        }
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_seed_creates_consistent_traceable_records_and_can_resume_without_duplicates(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        config(['warehouse.simulation' => true]);
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $service = app(SimulationData::class);
        $summary = $service->seed($owner, 8);
        $this->assertSame(12, $summary['products']);
        $this->assertSame(24, $summary['grades']);
        $this->assertSame(24, $summary['farmers']);
        $this->assertDatabaseCount('price_histories', 8 * 24 * 2);
        $this->assertSame(0, DB::table('documents')->where('notes', 'not like', '%SIMULASI%')->count());
        $this->assertSame(0, DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')->where('d.type', 'purchase')->whereNull('i.harvest_number')->count());
        $this->assertGreaterThan(0, FarmerCrop::where('status', 'finished')->count());
        $this->assertGreaterThan(0, FarmerCrop::where('status', 'harvesting')->count());
        $this->assertSame(0, DB::table('inventory_lots')->where('remaining_quantity', '<', 0)->count());
        $totals = DB::table('journal_lines')->selectRaw('SUM(debit) as debit, SUM(credit) as credit')->first();
        $this->assertSame(0, bccomp((string) $totals->debit, (string) $totals->credit, 2));
        $this->assertSame($summary['documents'], $service->seed($owner, 8)['documents']);
        $archive = $service->export(storage_path('framework/testing/simulation-export'));
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($archive));
        $this->assertFalse($zip->locateName('users.csv'));
        $this->assertFalse($zip->locateName('sessions.csv'));
        $this->assertNotFalse($zip->locateName('categories.csv'));
        $this->assertNotFalse($zip->locateName('ledger_accounts.csv'));
        $this->assertNotFalse($zip->locateName('forecast_runs.csv'));
        $this->assertSame('SIMULASI', json_decode($zip->getFromName('manifest.json'), true)['type']);
        $this->assertStringContainsString('SIMULASI', $zip->getFromName('documents.csv'));
        $zip->close();
        DB::table('settings')->updateOrInsert(['key' => 'warehouse_name'], ['value' => 'Nama diubah']);
        $document = Document::firstOrFail();
        $document->update(['notes' => 'Catatan biasa']);
        $this->actingAs($owner)->get(route('documents.print', $document))->assertOk()->assertSee('SIMULASI');
    }

    public function test_resume_continues_after_a_committed_checkpoint_without_repeating_prices(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        config(['warehouse.simulation' => true]);
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $service = app(SimulationData::class);
        try {
            $service->seed($owner, 31, static function (): void {
                throw new \RuntimeException('Simulated interruption');
            });
            $this->fail('Interruption not reached.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated interruption', $error->getMessage());
        }
        $this->assertDatabaseCount('price_histories', 30 * 24 * 2);
        $this->travel(1)->days();
        $service->seed($owner, 31);
        $this->assertDatabaseCount('price_histories', 31 * 24 * 2);
        $this->assertSame('2026-11-28', DB::table('price_histories')->max('effective_date'));
    }

    public function test_resolved_database_url_cannot_bypass_the_simulation_guard(): void
    {
        config(['warehouse.simulation' => true, 'database.connections.guard_probe' => [
            'driver' => 'mysql', 'database' => 'gudangandra_simulation',
            'url' => 'mysql://example:example@simulation-guard.invalid/gudangandra',
        ]]);
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('guard_probe');
        try {
            SimulationData::assertIsolatedConnection();
            $this->fail('Resolved operational database accepted.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('simulasi', $error->getMessage());
        } finally {
            DB::setDefaultConnection($original);
            DB::purge('guard_probe');
        }
    }

    public function test_printed_reports_keep_simulation_provenance_when_the_warehouse_name_changes(): void
    {
        config(['warehouse.simulation' => true]);
        $html = view('print.report', ['settings' => ['warehouse_name' => 'Nama diubah', 'warehouse_address' => 'Alamat diubah'],
            'mode' => 'stock', 'f' => ['from' => '2026-11-28', 'to' => '2026-11-28'], 'data' => []])->render();
        $this->assertStringContainsString('SIMULASI', $html);
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        DB::table('settings')->updateOrInsert(['key' => 'warehouse_name'], ['value' => 'Nama diubah']);
        $this->actingAs($owner)->get('/laporan/ekspor/csv?from='.today()->toDateString().'&to='.today()->toDateString())->assertOk()->assertDownload()
            ->assertHeader('Content-Disposition', 'attachment; filename=SIMULASI-gudang-andra-financial-'.today()->toDateString().'-'.today()->toDateString().'.csv');
    }

    public function test_simulation_is_labelled_and_external_sources_are_not_mixed_into_it(): void
    {
        config(['warehouse.simulation' => true]);
        Http::fake();
        $this->artisan('warehouse:forecast-sources')->assertSuccessful();
        Http::assertNothingSent();
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->get('/login')->assertOk()->assertSee('SIMULASI');
        $this->actingAs($owner)->get('/prediksi')->assertOk()->assertSee('SIMULASI')->assertSee('Payakumbuh');
    }

    public function test_simulation_download_is_hidden_in_operational_mode_and_protected_by_report_permissions(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner)->get('/simulasi/unduh')->assertNotFound();
        config(['warehouse.simulation' => true]);
        $warehouse = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($warehouse)->get('/simulasi/unduh')->assertForbidden();
    }
}
