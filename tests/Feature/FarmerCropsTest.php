<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\FarmerCrop;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\FarmerCrops;
use App\Services\Ledger;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FarmerCropsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private ProductGrade $grade;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->farmer = Party::create(['type' => 'farmer', 'name' => 'Petani panen']);
        $product = Product::create(['name' => 'Tomat panen']);
        $this->grade = ProductGrade::create(['product_id' => $product->id, 'name' => 'A']);
    }

    private function crop(array $overrides = []): FarmerCrop
    {
        return app(FarmerCrops::class)->save($this->owner, array_replace([
            'party_id' => $this->farmer->id, 'product_id' => $this->grade->product_id,
            'name' => 'Kebun timur November', 'location' => 'Desa kebun',
            'area_m2' => '1000', 'planted_on' => '2026-09-01',
            'first_harvest_on' => '2026-11-28', 'last_harvest_on' => '2026-12-12',
            'harvest_interval_days' => 7, 'expected_harvests' => 3, 'expected_kg' => '300',
            'status' => 'growing', 'condition' => 'healthy',
        ], $overrides));
    }

    private function purchase(FarmerCrop $crop, int $pick = 1, array $overrides = []): Document
    {
        return app(Warehouse::class)->submit($this->owner, 'purchase', array_replace([
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(),
            'status' => 'final', 'party_id' => $this->farmer->id,
            'weights' => [['product_id' => $this->grade->product_id, 'gross' => '100', 'tare' => '0']],
            'items' => [['product_grade_id' => $this->grade->id, 'quantity' => '100', 'price' => '5000',
                'price_reason' => 'Kesepakatan panen', 'farmer_crop_id' => $crop->id, 'harvest_number' => $pick]],
        ], $overrides));
    }

    public function test_purchase_snapshots_pick_and_preserves_balanced_accounting(): void
    {
        $crop = $this->crop();
        $doc = $this->purchase($crop);
        $this->assertSame($crop->id, $doc->items->first()->farmer_crop_id);
        $this->assertSame(1, $doc->items->first()->harvest_number);
        $summary = app(FarmerCrops::class)->summary($crop);
        $this->assertSame('100.000', $summary['quantity']);
        $this->assertSame('500000.00', $summary['value']);
        $this->assertSame('500000.00', app(Ledger::class)->outstanding($doc));
        $this->assertSame('500000.00', app(Ledger::class)->balance('INVENTORY'));
        $this->assertSame(2, app(FarmerCrops::class)->nextHarvest($crop->id));
    }

    public function test_mixed_grades_count_as_one_pick_and_supply_excludes_delivered_weight(): void
    {
        $crop = $this->crop();
        $second = ProductGrade::create(['product_id' => $this->grade->product_id, 'name' => 'B']);
        $this->purchase($crop, overrides: ['items' => [
            ['product_grade_id' => $this->grade->id, 'quantity' => '60', 'price' => '5000', 'price_reason' => 'Panen', 'farmer_crop_id' => $crop->id, 'harvest_number' => 1],
            ['product_grade_id' => $second->id, 'quantity' => '40', 'price' => '3000', 'price_reason' => 'Panen', 'farmer_crop_id' => $crop->id, 'harvest_number' => 1],
        ]]);
        $summary = app(FarmerCrops::class)->summary($crop);
        $this->assertCount(1, $summary['picks']);
        $this->assertSame('420000.00', $summary['value']);
        $supply = app(FarmerCrops::class)->supply('2026-11-28', 30);
        $this->assertEqualsWithDelta(200, $supply[$this->grade->product_id]['expected_kg'], .001);
    }

    public function test_another_farmers_crop_rolls_back_the_whole_purchase(): void
    {
        $other = Party::create(['name' => 'Petani lain', 'type' => 'farmer']);
        $crop = $this->crop(['party_id' => $other->id]);
        try {
            $this->purchase($crop);
            $this->fail('Wrong farmer accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('form.items.0.farmer_crop_id', $error->errors());
        }
        $this->assertSame(0, Document::count());
        $this->assertSame(0, DB::table('inventory_lots')->count());
    }

    public function test_receipts_automatically_track_farmers_with_and_without_existing_records(): void
    {
        $crop = $this->crop();
        $input = ['items' => [['product_grade_id' => $this->grade->id, 'quantity' => '100', 'price' => '5000', 'price_reason' => 'Panen']]];
        $doc = $this->purchase($crop, overrides: $input);
        $this->assertSame($crop->id, $doc->items->first()->farmer_crop_id);
        $this->assertSame(1, $doc->items->first()->harvest_number);
        $other = Party::create(['name' => 'Pemasok pasar', 'type' => 'farmer']);
        $doc = $this->purchase($crop, overrides: $input + ['party_id' => $other->id]);
        $this->assertNotSame($crop->id, $doc->items->first()->farmer_crop_id);
        $this->assertSame(1, $doc->items->first()->harvest_number);
    }

    public function test_wrong_product_and_missing_pick_are_rejected(): void
    {
        $product = Product::create(['name' => 'Cabai panen']);
        $crop = $this->crop(['product_id' => $product->id]);
        $this->expectException(ValidationException::class);
        $this->purchase($crop);
    }

    public function test_drafts_and_reversed_purchases_are_excluded_from_yield(): void
    {
        $crop = $this->crop();
        $draft = $this->purchase($crop, overrides: ['status' => 'draft']);
        $this->assertSame('0.000', app(FarmerCrops::class)->summary($crop)['quantity']);
        $final = $this->purchase($crop);
        app(Warehouse::class)->submit($this->owner, 'reversal', [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(),
            'status' => 'final', 'reference_id' => $final->id, 'notes' => 'Salah catat panen',
        ]);
        $this->assertSame('0.000', app(FarmerCrops::class)->summary($crop)['quantity']);
        $this->assertSame(1, app(FarmerCrops::class)->nextHarvest($crop->id));
    }

    public function test_finished_crops_stop_projecting_and_reject_new_inbound(): void
    {
        $crop = $this->crop(['status' => 'finished', 'finished_on' => '2026-11-28']);
        $this->assertArrayNotHasKey($this->grade->product_id, app(FarmerCrops::class)->supply('2026-11-28', 90));
        $this->expectException(ValidationException::class);
        $this->purchase($crop);
    }

    public function test_recorded_crop_cannot_be_moved_to_another_farmer(): void
    {
        $crop = $this->crop();
        $this->purchase($crop);
        $other = Party::create(['name' => 'Petani pengganti', 'type' => 'farmer']);
        $this->expectException(ValidationException::class);
        app(FarmerCrops::class)->save($this->owner, array_replace($crop->getAttributes(), [
            'party_id' => $other->id, 'planted_on' => $crop->planted_on->toDateString(),
            'first_harvest_on' => $crop->first_harvest_on->toDateString(), 'last_harvest_on' => $crop->last_harvest_on->toDateString(),
        ]), $crop);
    }

    public function test_completed_harvest_profiles_inform_the_next_crops_pick_distribution(): void
    {
        $old = $this->crop(['expected_harvests' => 2, 'expected_kg' => '400']);
        $this->purchase($old);
        $this->purchase($old, 2, [
            'weights' => [['product_id' => $this->grade->product_id, 'gross' => '300', 'tare' => '0']],
            'items' => [['product_grade_id' => $this->grade->id, 'quantity' => '300', 'price' => '5000',
                'price_reason' => 'Panen kedua', 'farmer_crop_id' => $old->id, 'harvest_number' => 2]],
        ]);
        app(FarmerCrops::class)->save($this->owner, array_replace($old->getAttributes(), [
            'status' => 'finished', 'finished_on' => '2026-11-28', 'planted_on' => '2026-09-01',
            'first_harvest_on' => '2026-11-28', 'last_harvest_on' => '2026-12-12',
        ]), $old);
        $this->crop(['first_harvest_on' => '2026-12-05', 'last_harvest_on' => '2026-12-12', 'expected_harvests' => 2, 'expected_kg' => '400']);
        $supply = app(FarmerCrops::class)->supply('2026-11-28', 7);
        $this->assertEqualsWithDelta(100, $supply[$this->grade->product_id]['expected_kg'], .01);
        $this->assertSame(1, $supply[$this->grade->product_id]['profile_cycles']);
    }

    public function test_existing_season_can_be_closed_after_its_master_records_are_deactivated(): void
    {
        $crop = $this->crop();
        $this->farmer->update(['active' => false]);
        $this->grade->product->update(['active' => false]);
        $this->get(route('crops.edit', $crop))->assertRedirect(route('crops.show', $crop));
        $this->get(route('crops.show', $crop))->assertOk()->assertSee('Petani panen')->assertSee('Tomat panen');
        $closed = app(FarmerCrops::class)->save($this->owner, array_replace($crop->getAttributes(), [
            'planted_on' => '2026-09-01', 'first_harvest_on' => '2026-11-28', 'last_harvest_on' => '2026-12-12',
            'status' => 'finished', 'finished_on' => '2026-11-28',
        ]), $crop);
        $this->assertSame('finished', $closed->status);
        $this->assertArrayNotHasKey($this->grade->product_id, app(FarmerCrops::class)->supply('2026-11-28', 90));
        $this->expectException(ValidationException::class);
        $this->crop();
    }
}
