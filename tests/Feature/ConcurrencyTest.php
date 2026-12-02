<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\InventoryLot;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Warehouse;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    protected function tearDown(): void
    {
        // This test rebuilds MySQL outside RefreshDatabase; the next test must rebuild it too.
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_concurrent_sales_cannot_consume_same_stock_and_duplicate_submit_posts_once(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Row locking requires MySQL integration run.');
        }
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $farmer = Party::create(['name' => 'Farmer', 'type' => 'farmer']);
        $customer = Party::create(['name' => 'Customer', 'type' => 'customer']);
        $product = Product::create(['name' => 'Timun']);
        $grade = ProductGrade::create(['product_id' => $product->id, 'name' => 'Utama']);
        $base = ['operational_date' => today()->toDateString(), 'status' => 'final'];
        $item = ['product_grade_id' => $grade->id, 'quantity' => '100', 'price' => '5000', 'price_reason' => 'Disepakati'];
        app(Warehouse::class)->submit($owner, 'purchase', $base + ['idempotency_key' => (string) Str::uuid(), 'party_id' => $farmer->id, 'weights' => [['product_id' => $product->id, 'gross' => '100', 'tare' => '0']], 'items' => [$item]]);
        $sale = $base + ['idempotency_key' => (string) Str::uuid(), 'party_id' => $customer->id, 'items' => [$item]];
        $run = function (array $payload) use ($owner) {
            $p = new Process([PHP_BINARY, base_path('scripts/concurrency-worker.php')], base_path(), null, json_encode(['user_id' => $owner->id, 'type' => 'sale', 'input' => $payload]));
            $p->start();

            return $p;
        };
        $a = $run($sale);
        $b = $run($sale);
        $a->wait();
        $b->wait();
        $this->assertTrue($a->isSuccessful(), $a->getErrorOutput());
        $this->assertTrue($b->isSuccessful(), $b->getErrorOutput());
        $ra = json_decode($a->getOutput(), true);
        $rb = json_decode($b->getOutput(), true);
        $this->assertTrue($ra['ok']);
        $this->assertSame($ra['id'], $rb['id']);
        $this->assertSame(1, Document::where('type', 'sale')->count());
        $sale['idempotency_key'] = (string) Str::uuid();
        $c = $run($sale);
        $c->wait();
        $this->assertFalse(json_decode($c->getOutput(), true)['ok']);
        $this->assertSame('0.000', InventoryLot::first()->remaining_quantity);
        app(Warehouse::class)->submit($owner, 'purchase', $base + ['idempotency_key' => (string) Str::uuid(), 'party_id' => $farmer->id, 'weights' => [['product_id' => $product->id, 'gross' => '100', 'tare' => '0']], 'items' => [$item]]);
        $sale['idempotency_key'] = (string) Str::uuid();
        $a = $run($sale);
        $sale['idempotency_key'] = (string) Str::uuid();
        $b = $run($sale);
        $a->wait();
        $b->wait();
        $outcomes = [json_decode($a->getOutput(), true)['ok'], json_decode($b->getOutput(), true)['ok']];
        sort($outcomes);
        $this->assertSame([false, true], $outcomes);
        $this->assertSame(2, Document::where('type','sale')->count());
    }
}
