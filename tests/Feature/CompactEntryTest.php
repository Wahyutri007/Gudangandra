<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Models\Party;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompactEntryTest extends TestCase
{
    use RefreshDatabase;

    public static function moneyActivities(): array
    {
        return [
            'terima uang' => ['customer_receipt', 'Simpan uang diterima'],
            'bayar petani' => ['farmer_payment', 'Simpan pembayaran petani'],
            'kasbon' => ['advance', 'Simpan kasbon'],
            'pelunasan kasbon' => ['farmer_repayment', 'Simpan pelunasan'],
            'pengeluaran' => ['expense', 'Simpan pengeluaran'],
        ];
    }

    #[DataProvider('moneyActivities')]
    public function test_money_can_be_filled_and_saved_without_next_steps(string $type, string $saveLabel): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]));

        Livewire::test(EasyEntry::class, ['type' => $type])
            ->assertSee('Jumlah uang (Rp)')
            ->assertSee($saveLabel)
            ->assertDontSee('Urutan pencatatan')
            ->call('save', 'final')->assertHasErrors();

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_selecting_a_name_removes_the_resolved_name_error(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]));
        $farmer = Party::create(['name' => 'Petani ringkas', 'type' => 'farmer', 'active' => true]);

        Livewire::test(EasyEntry::class, ['type' => 'advance'])
            ->call('save', 'final')->assertHasErrors('form.party_id')
            ->call('chooseParty', $farmer->id)->assertHasNoErrors('form.party_id');
    }
}
