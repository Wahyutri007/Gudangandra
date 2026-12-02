<?php

namespace Tests\Feature;

use App\Livewire\DailyPriceSettings;
use App\Models\Product;
use App\Models\User;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GradePricePickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_and_grade_filters_keep_other_unsaved_grade_prices(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]));
        $tomato = Product::create(['name' => 'Tomat grade picker', 'active' => true]);
        $first = $tomato->grades()->create(['name' => 'A', 'active' => true]);
        $second = $tomato->grades()->create(['name' => 'B', 'active' => true]);
        $cabbage = Product::create(['name' => 'Kol grade picker', 'active' => true]);
        $third = $cabbage->grades()->create(['name' => 'Utama', 'active' => true]);
        $board = Livewire::test(DailyPriceSettings::class, ['standalone' => true])
            ->assertSee('Pilih sayur')->assertSee('Pilih kualitas')
            ->assertSet('selectedProduct', (string) $cabbage->id)
            ->assertDontSee('Harga beli Tomat grade picker A', false)
            ->set('selectedProduct', $tomato->id)->set('selectedGrade', $first->id)
            ->set('prices.'.$first->id.'.buy', '5000')
            ->set('selectedGrade', $second->id)->assertSet('prices.'.$first->id.'.buy', '5000')
            ->assertDontSee('Harga beli Tomat grade picker A', false)
            ->set('prices.'.$second->id.'.buy', '4000')
            ->set('selectedProduct', $cabbage->id)->assertSet('selectedGrade', '')
            ->set('prices.'.$third->id.'.sell', '3000')->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('price_histories', 3);
        $this->assertSame('5000.00', bcadd(app(Warehouse::class)->price($first->id, '2026-11-28', 'buy'), '0', 2));
        $this->assertSame('4000.00', bcadd(app(Warehouse::class)->price($second->id, '2026-11-28', 'buy'), '0', 2));
        $board->set('selectedProduct', $tomato->id)->set('selectedGrade', $third->id)
            ->assertHasErrors('selectedGrade');
    }
}
