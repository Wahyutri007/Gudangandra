<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Livewire\TransactionForm;
use App\Models\Document;
use App\Models\Party;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SimpleEmployeePayTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $employee;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->employee = Party::create(['type' => 'employee', 'name' => 'Karyawan gaji ringkas', 'active' => true]);
        $this->cash = DB::table('cash_accounts')->where('kind', 'cash')->value('id');
        $this->tx('opening', ['operational_date' => '2026-11-25', 'account_code' => 'CASH', 'amount' => '500000']);
    }

    private function tx(string $type, array $data = []): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(),
            'status' => 'final', 'party_id' => $this->employee->id, 'cash_account_id' => $this->cash,
        ]);
    }

    private function balance(string $code): string
    {
        return app(Ledger::class)->balance($code, in_array($code, ['AP_PAYROLL', 'AR_EMPLOYEE']) ? $this->employee->id : null);
    }

    public static function moneyForms(): array
    {
        return array_map(fn ($type) => [$type], ['customer_receipt', 'farmer_payment', 'expense', 'advance', 'farmer_repayment', 'payroll', 'payroll_payment', 'employee_advance', 'employee_repayment']);
    }

    #[DataProvider('moneyForms')]
    public function test_operational_forms_have_no_account_picker(string $type): void
    {
        $this->get(route('transactions.create', $type))->assertOk()
            ->assertDontSee('wire:model="form.cash_account_id"', false)
            ->assertDontSee('Penimbangan, sortir, dan rincian transaksi.');
    }

    public function test_several_days_of_saved_pay_can_be_taken_partly_then_in_full(): void
    {
        foreach (['2026-11-26', '2026-11-27', '2026-11-28'] as $date) {
            Livewire::test(EasyEntry::class, ['type' => 'payroll'])
                ->call('chooseParty', $this->employee->id)->set('form.operational_date', $date)
                ->set('form.amount', '50000')->assertSet('paymentChoice', 'later')
                ->call('save', 'final')->assertHasNoErrors();
        }
        $this->assertSame('-150000.00', $this->balance('AP_PAYROLL'));
        $this->assertSame('500000.00', $this->balance('CASH'));
        Livewire::test(EasyEntry::class, ['type' => 'payroll_payment'])->call('chooseParty', $this->employee->id)
            ->assertSet('form.amount', '150000.00')->set('form.amount', '60000')
            ->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('-90000.00', $this->balance('AP_PAYROLL'));
        $amounts = DB::table('payment_allocations')->orderBy('id')->pluck('amount')->map(fn ($amount) => (float) $amount)->all();
        $this->assertSame([50000.0, 10000.0], $amounts);
        Livewire::test(EasyEntry::class, ['type' => 'payroll_payment'])->call('chooseParty', $this->employee->id)
            ->assertSet('form.amount', '90000.00')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('0.00', $this->balance('AP_PAYROLL'));
        $this->assertSame('350000.00', $this->balance('CASH'));
        $this->assertSame('150000.00', $this->balance('OPEX'));
    }

    public function test_direct_pay_with_an_agreed_loan_deduction_preserves_separate_balances(): void
    {
        $this->tx('employee_advance', ['amount' => '30000']);
        $form = Livewire::test(EasyEntry::class, ['type' => 'payroll'])->call('chooseParty', $this->employee->id)
            ->set('form.amount', '80000')->set('form.deduction', '10000')->set('paymentChoice', 'now');
        $form->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('0.00', $this->balance('AP_PAYROLL'));
        $this->assertSame('20000.00', $this->balance('AR_EMPLOYEE'));
        $this->assertSame('400000.00', $this->balance('CASH'));
        $this->assertSame('80000.00', $this->balance('OPEX'));
        $this->assertDatabaseHas('documents', ['type' => 'payroll', 'paid' => '70000', 'deduction' => '10000']);
        $form->call('save', 'final')->assertHasNoErrors();
        $this->assertSame(1, Document::where('type', 'payroll')->count());
    }

    public function test_partial_direct_pay_and_drafts_keep_the_remaining_right(): void
    {
        $form = Livewire::test(EasyEntry::class, ['type' => 'payroll'])->call('chooseParty', $this->employee->id)
            ->set('form.amount', '100000')->set('paymentChoice', 'part')->set('form.paid', '25000');
        $form->call('save', 'draft')->assertHasNoErrors();
        $this->assertSame('0.00', $this->balance('OPEX'));
        $draft = Document::where('type', 'payroll')->firstOrFail();
        Livewire::test(EasyEntry::class, ['type' => 'payroll', 'documentId' => $draft->id])
            ->assertSet('paymentChoice', 'part')->assertSet('form.paid', '25000')
            ->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('-75000.00', $this->balance('AP_PAYROLL'));
        $this->assertSame('475000.00', $this->balance('CASH'));
        $this->assertSame(1, Document::where('type', 'payroll')->count());
    }

    public function test_employee_cannot_take_another_persons_wage_or_more_than_the_saved_amount(): void
    {
        $this->tx('payroll', ['amount' => '50000', 'notes' => 'Gaji tercatat']);
        $other = Party::create(['type' => 'employee', 'name' => 'Karyawan lain', 'active' => true]);
        Livewire::test(EasyEntry::class, ['type' => 'payroll_payment'])->call('chooseParty', $other->id)
            ->assertSet('form.amount', '0.00')->set('form.amount', '10000')->call('save', 'final')->assertHasErrors('form.amount');
        Livewire::test(EasyEntry::class, ['type' => 'payroll_payment'])->call('chooseParty', $this->employee->id)
            ->set('form.amount', '50001')->call('save', 'final')->assertHasErrors('form.amount');
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->assertSame('-50000.00', $this->balance('AP_PAYROLL'));
    }

    public function test_hidden_account_is_resolved_to_warehouse_cash_in_both_forms(): void
    {
        $bank = DB::table('cash_accounts')->insertGetId(['name' => 'Rekening lama', 'kind' => 'bank', 'active' => true]);
        $category = DB::table('categories')->insertGetId(['name' => 'Keperluan uji', 'type' => 'expense', 'active' => true]);
        Livewire::test(EasyEntry::class, ['type' => 'expense'])->set('form.cash_account_id', $bank)
            ->set('form.amount', '10000')->set('form.category_id', $category)
            ->call('save', 'final')->assertHasNoErrors();
        Livewire::test(TransactionForm::class, ['type' => 'employee_advance'])->set('form.party_id', $this->employee->id)
            ->set('form.cash_account_id', $bank)->set('form.amount', '10000')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame(0, Document::whereIn('type', ['expense', 'employee_advance'])->where('cash_account_id', $bank)->count());
        $this->assertSame('480000.00', $this->balance('CASH'));
    }

    public function test_payroll_still_enforces_cash_loan_and_role_limits(): void
    {
        Livewire::test(EasyEntry::class, ['type' => 'payroll'])->call('chooseParty', $this->employee->id)
            ->set('form.amount', '600000')->set('paymentChoice', 'now')->call('save', 'final')->assertHasErrors('form.cash_account_id');
        Livewire::test(EasyEntry::class, ['type' => 'payroll'])->call('chooseParty', $this->employee->id)
            ->set('form.amount', '100000')->set('form.deduction', '1')->call('save', 'final')->assertHasErrors('form.deduction');
        $warehouse = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($warehouse)->get(route('transactions.create', 'payroll'))->assertForbidden();
        $this->assertSame(0, Document::where('type', 'payroll')->count());
    }

    public function test_old_detailed_draft_keeps_its_partial_payment_on_the_simple_form(): void
    {
        $draft = $this->tx('payroll', ['status' => 'draft', 'amount' => '70000', 'paid' => '20000', 'notes' => 'Gaji lama']);
        $this->get(route('documents.edit', $draft))->assertOk()->assertSee('Pembayaran gaji')->assertDontSee('Kas / rekening');
        Livewire::test(EasyEntry::class, ['type' => 'payroll', 'documentId' => $draft->id])
            ->assertSet('paymentChoice', 'part')->assertSet('form.paid', '20000')
            ->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('-50000.00', $this->balance('AP_PAYROLL'));
        $this->assertSame('480000.00', $this->balance('CASH'));
    }

    public function test_old_wage_balance_and_employee_loan_are_settled_separately(): void
    {
        $this->tx('opening', ['account_code' => 'AP_PAYROLL', 'amount' => '100000']);
        Livewire::test(EasyEntry::class, ['type' => 'employee_advance'])->call('chooseParty', $this->employee->id)
            ->set('form.amount', '10000')->call('save', 'final')->assertHasNoErrors();
        Livewire::test(EasyEntry::class, ['type' => 'employee_repayment'])->call('chooseParty', $this->employee->id)
            ->assertSet('form.amount', '10000.00')->set('form.amount', '4000')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('-100000.00', $this->balance('AP_PAYROLL'));
        $this->assertSame('6000.00', $this->balance('AR_EMPLOYEE'));
        Livewire::test(EasyEntry::class, ['type' => 'payroll_payment'])->call('chooseParty', $this->employee->id)
            ->assertSet('form.amount', '100000.00')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('0.00', $this->balance('AP_PAYROLL'));
        $this->assertSame('6000.00', $this->balance('AR_EMPLOYEE'));
        $this->get(route('master.index', 'employees'))->assertOk()->assertSee('Gaji belum diambil')->assertSee('6.000,00');
        $this->get(route('parties.show', $this->employee))->assertOk()->assertSee('Gaji belum diambil')->assertSee('Sisa kasbon karyawan');
    }
}
