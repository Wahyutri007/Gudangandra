<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_bottom_navigation_marks_the_current_work_area_after_navigation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]));
        foreach (['dashboard' => 'Beranda', 'favorites' => 'Favorit', 'menu' => 'Menu'] as $route => $label) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
            $links = (new \DOMXPath($dom))->query('//nav[@aria-label="Navigasi cepat"]/a[@aria-current="page"]');
            $this->assertCount(1, $links, $label);
            $this->assertSame($label, trim($links->item(0)->textContent));
        }
    }

    public function test_home_keeps_primary_work_and_reports_available_without_exposing_finance_to_warehouse_staff(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee('Hari ini')->assertSee('Uang tersedia')->assertSee('Penjualan')
            ->assertDontSee('Sisa gudang hari ini')->assertSee('Transaksi terbaru')
            ->assertSee(route('transactions.create', 'purchase'), false)
            ->assertSee(route('transactions.create', 'sale'), false);
        $this->actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]))
            ->get(route('dashboard'))->assertOk()->assertSee('Sayur masuk')->assertSee('Kirim sayur')
            ->assertDontSee('Sisa gudang hari ini')->assertDontSee('Uang tersedia')->assertDontSee('Pembeli belum bayar');
    }

    public function test_home_chart_is_available_without_opening_a_disclosure(): void
    {
        $html = $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]))
            ->get(route('dashboard'))->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $charts = (new \DOMXPath($dom))->query('//canvas[@data-business-chart and not(ancestor::details[not(@open)])]');
        $this->assertCount(1, $charts, 'The home chart must be visible without an extra step.');

        $this->actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]))
            ->get(route('dashboard'))->assertOk()->assertDontSee('data-business-chart', false);
    }

    public function test_home_uses_favorites_and_plain_labels_without_a_stock_summary(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]))
            ->get(route('dashboard'))->assertOk()->assertSee('Menu favorit')->assertSee('Uang tersedia')
            ->assertSee('Pembeli belum bayar')->assertDontSee('Sisa gudang hari ini');
    }

    public function test_unfinished_work_links_to_each_permitted_transaction_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        foreach (['expense', 'return', 'harvest'] as $type) {
            Document::create([
                'type' => $type, 'status' => 'draft', 'operational_date' => today(),
                'user_id' => $admin->id, 'idempotency_key' => (string) Str::uuid(),
                'number' => 'DRAFT-'.$type, 'request_hash' => str_repeat('a', 64), 'payload' => [],
            ]);
        }
        foreach (['admin' => ['expense', 'return', 'harvest'], 'cashier' => ['return', 'harvest']] as $role => $types) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]));
            $html = $this->get(route('dashboard'))->assertOk()->getContent();
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
            $links = (new \DOMXPath($dom))->query('//div[contains(@class,"pos-draft-note")]//a');
            $urls = array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($links));
            $this->assertEqualsCanonicalizing(array_map(fn ($type) => route('transactions.index', $type), $types), $urls);
            foreach ($urls as $url) {
                $this->get($url)->assertOk();
            }
        }
    }
}
