<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Models\Document;
use App\Models\InventoryLot;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Backup;
use App\Services\Catalog;
use App\Services\Collections;
use App\Services\Ledger;
use App\Services\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class EasyWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Party $farmer;
    private Party $customer;
    private Product $tomato;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 12:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role'=>'owner', 'active'=>true]);
        $this->actingAs($this->owner);
        app(Catalog::class)->prepare($this->owner);
        $this->tomato = Product::where('name', 'Tomat')->firstOrFail();
        $this->farmer = Party::create(['name'=>'Petani uji', 'type'=>'farmer', 'active'=>true]);
        $this->customer = Party::create(['name'=>'Pembeli uji', 'type'=>'customer', 'active'=>true]);
    }

    private function goods(string $type, string $quantity, string $price, string $payment = 'later')
    {
        return Livewire::test(EasyEntry::class, ['type'=>$type])
            ->call('chooseParty', $type === 'purchase' ? $this->farmer->id : $this->customer->id)
            ->call('selectProduct', $this->tomato->id)
            ->set('form.items.0.quantity', $quantity)->set('form.items.0.price', $price)
            ->set('paymentChoice', $payment);
    }

    public function test_simple_receive_ship_and_installment_keep_stock_cash_and_debts_correct(): void
    {
        $this->goods('purchase','10','5000')->call('save','final')->assertHasNoErrors()->assertRedirect();
        $purchase = Document::where('type','purchase')->firstOrFail();
        $this->assertSame('10.000', InventoryLot::first()->remaining_quantity);
        $this->assertSame('50000.00', app(Ledger::class)->outstanding($purchase));
        $this->assertSame(0, bccomp((string) $purchase->weighings->first()->net, '10', 3));
        $this->goods('sale','4','7000')->call('save','final')->assertHasNoErrors();
        $sale = Document::where('type','sale')->firstOrFail();
        $this->assertSame('6.000', InventoryLot::first()->remaining_quantity);
        $this->assertSame('28000.00', app(Collections::class)->groups()->first()['total']);
        Livewire::test(EasyEntry::class,['type'=>'customer_receipt'])->call('chooseParty',$this->customer->id)
            ->assertSet('form.amount','28000.00')->set('form.amount','20000')->call('save','final')->assertHasNoErrors();
        $this->assertSame('8000.00', app(Ledger::class)->outstanding($sale->fresh()));
        $this->assertSame('20000.00', app(Ledger::class)->balance('CASH'));
        $this->assertSame('50000.00', app(Collections::class)->groups('farmer')->first()['total']);
        $this->assertSame('28000.00', app(\App\Services\Reports::class)->summary('2026-11-11','2026-11-11')['revenue']);
    }

    public function test_insufficient_stock_rolls_back_sale_and_price_history(): void
    {
        $this->goods('purchase','2','5000')->call('save','final')->assertHasNoErrors();
        $this->goods('sale','3','7000')->call('save','final')->assertHasErrors();
        $this->assertSame(0, Document::where('type','sale')->count());
        $this->assertSame('2.000', InventoryLot::first()->remaining_quantity);
        $this->assertSame(0, DB::table('price_histories')->where('side','sell')->count());
    }

    public function test_comma_weight_partial_payment_and_full_payment_do_not_leave_false_receivable(): void
    {
        $this->goods('purchase','12,5','5000')->call('save','final')->assertHasNoErrors();
        $this->goods('sale','2,5','7000','part')->set('form.paid','10000')->call('save','final')->assertHasNoErrors();
        $sale = Document::where('type','sale')->firstOrFail();
        $this->assertSame('7500.00', app(Ledger::class)->outstanding($sale));
        $this->goods('sale','1','7000','now')->set('form.collection_plan','date')->call('save','final')->assertHasNoErrors();
        $this->assertNull(Document::where('type','sale')->latest('id')->first()->collection_plan);
        $this->assertSame(1, app(Collections::class)->invoices()->count());
        $this->assertSame('9.000', InventoryLot::first()->remaining_quantity);
    }

    public function test_draft_is_resumable_without_posting_stock_or_prices(): void
    {
        $this->get(route('transactions.create',['type'=>'purchase','mode'=>'detail']))->assertOk()->assertSee('Penimbangan manual');
        $this->goods('purchase','10','5000')->call('save','draft')->assertHasNoErrors();
        $draft = Document::firstOrFail();
        $this->assertSame(0, InventoryLot::count());
        $this->assertSame(0, DB::table('price_histories')->count());
        $this->get(route('documents.edit',$draft))->assertOk()->assertSee('Simpan sayur masuk');
        Livewire::test(EasyEntry::class,['type'=>'purchase','documentId'=>$draft->id])->call('save','final')->assertHasNoErrors();
        $this->assertSame(1, Document::count());
        $this->assertSame('10.000', InventoryLot::first()->remaining_quantity);
    }

    public function test_legacy_collection_after_three_unpaid_deliveries_is_ready_and_receipt_pays_oldest_first(): void
    {
        $this->goods('purchase','10','5000')->call('save','final')->assertHasNoErrors();
        foreach (range(1,3) as $i) app(Warehouse::class)->submit($this->owner, 'sale', [
            'operational_date'=>'2026-11-11', 'idempotency_key'=>(string) Str::uuid(), 'status'=>'final',
            'party_id'=>$this->customer->id, 'collection_plan'=>'three_deliveries',
            'items'=>[['product_grade_id'=>$this->tomato->grades->first()->id,'quantity'=>'1','price'=>'7000','price_reason'=>'Kesepakatan lama']],
        ]);
        $this->assertTrue(app(Collections::class)->groups()->first()['ready']);
        Livewire::test(EasyEntry::class,['type'=>'customer_receipt'])->call('chooseParty',$this->customer->id)
            ->set('form.amount','8000')->call('save','final')->assertHasNoErrors();
        $sales = Document::where('type','sale')->orderBy('id')->get();
        $this->assertSame('0.00', app(Ledger::class)->outstanding($sales[0]));
        $this->assertSame('6000.00', app(Ledger::class)->outstanding($sales[1]));
        $this->assertSame('7000.00', app(Ledger::class)->outstanding($sales[2]));
    }

    public function test_catalog_is_repeatable_and_quick_add_reuses_existing_party(): void
    {
        app(Catalog::class)->prepare($this->owner);
        $this->assertSame(count(Catalog::PRODUCTS), Product::count());
        $this->assertSame(Product::count(), DB::table('product_grades')->count());
        Livewire::test(EasyEntry::class,['type'=>'purchase'])->set('partySearch','Petani baru')->call('createParty')->assertHasNoErrors();
        $id = Party::where('name','Petani baru')->value('id');
        Livewire::test(EasyEntry::class,['type'=>'purchase'])->set('partySearch','petani baru')->call('createParty')->assertSet('form.party_id',$id);
        $this->assertSame(1, Party::whereRaw('LOWER(name) = ?', ['petani baru'])->count());
    }

    public function test_product_photos_are_validated_private_and_included_in_backup(): void
    {
        $this->post(route('products.image-upload',$this->tomato),['image'=>UploadedFile::fake()->image('tomat.jpg')])->assertRedirect();
        $path = $this->tomato->fresh()->image_path;
        Storage::disk('local')->assertExists($path);
        $this->get(route('products.image',$this->tomato))->assertOk();
        $this->post(route('products.image-upload',$this->tomato),['image'=>UploadedFile::fake()->create('bad.svg',1,'image/svg+xml')])->assertSessionHasErrors('image');
        $archive = app(Backup::class)->create();
        $zip = new \ZipArchive;
        $zip->open($archive);
        $this->assertNotFalse($zip->getFromName($path.'.enc'));
        $zip->close();
        auth()->logout();
        $this->get(route('products.image',$this->tomato))->assertRedirect(route('login'));
    }

    public function test_warehouse_can_use_preset_prices_but_cannot_override_or_view_collections(): void
    {
        $this->goods('purchase','10','5000')->call('save','final')->assertHasNoErrors();
        $worker = User::factory()->create(['role'=>'warehouse','active'=>true]);
        $this->actingAs($worker);
        $this->goods('purchase','1','5000')->call('save','final')->assertHasNoErrors();
        $this->goods('purchase','1','6000')->call('save','final')->assertHasErrors('form.items.0.price');
        $this->get(route('collections'))->assertForbidden();
        $this->post(route('products.image-upload',$this->tomato),['image'=>UploadedFile::fake()->image('test.jpg')])->assertForbidden();
    }

    public function test_wizard_requires_supplier_then_vegetables_before_later_steps(): void
    {
        $wizard=Livewire::test(EasyEntry::class,['type'=>'purchase']);
        $wizard->assertSet('wizardStep',1)->assertDontSee('aria-label="Pilih Tomat"',false)
            ->call('nextStep')->assertHasErrors('form.party_id')->assertSet('wizardStep',1)
            ->call('goToStep',5)->assertHasErrors('form.party_id')->assertSet('wizardStep',1)
            ->call('chooseParty',$this->farmer->id)->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep',2)
            ->assertSee('aria-label="Pilih Tomat"',false)->call('nextStep')->assertHasErrors('form.items')->assertSet('wizardStep',2);
        $this->assertSame(0,Document::count());
        $this->assertSame(0,InventoryLot::count());
    }

    public function test_wizard_checks_each_step_preserves_values_backwards_and_saves_after_review(): void
    {
        $wizard=Livewire::test(EasyEntry::class,['type'=>'purchase'])
            ->call('chooseParty',$this->farmer->id)->call('submitCurrentStep')->assertSet('wizardStep',2)
            ->call('selectProduct',$this->tomato->id)->call('submitCurrentStep')->assertSet('wizardStep',3)
            ->call('nextStep')->assertHasErrors('form.items.0.quantity')->assertSet('wizardStep',3)
            ->set('form.items.0.quantity','12,5')->set('form.items.0.price','5000')->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep',4)
            ->set('paymentChoice','part')->set('form.paid','70000')->call('nextStep')->assertHasErrors('form.paid')->assertSet('wizardStep',4)
            ->set('paymentChoice','later')->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep',5)
            ->call('previousStep')->assertSet('wizardStep',4)->call('previousStep')->assertSet('wizardStep',3)
            ->assertSet('form.items.0.quantity','12,5')->assertSet('form.items.0.price','5000');
        $this->assertSame(0,Document::count());
        $wizard->call('nextStep')->call('nextStep')->call('submitCurrentStep')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('12.500',InventoryLot::first()->remaining_quantity);
        $this->assertSame('62500.00',Document::first()->total);
    }

    public function test_wizard_warns_about_short_stock_and_reaches_review_without_a_payment_schedule(): void
    {
        $this->goods('purchase','2','5000')->call('save','final')->assertHasNoErrors();
        $wizard=$this->goods('sale','3','7000')->call('goToStep',4)->assertHasErrors('form.items.0.quantity')->assertSet('wizardStep',3);
        $wizard->set('form.items.0.quantity','1')->call('nextStep')->assertSet('wizardStep',4)
            ->assertDontSee('Kapan uang akan dijemput?')->assertDontSee('Tanggal janji bayar')
            ->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep',5)->assertDontSee('Jemput uang malam ini');
        $this->assertSame(0,Document::where('type','sale')->count());
    }

    public function test_payment_wizard_rejects_overpayment_and_review_does_not_post_money(): void
    {
        $this->goods('purchase','10','5000')->call('save','final')->assertHasNoErrors();
        $this->goods('sale','4','7000')->call('save','final')->assertHasNoErrors();
        $wizard=Livewire::test(EasyEntry::class,['type'=>'customer_receipt'])->call('chooseParty',$this->customer->id)
            ->call('nextStep')->assertSet('wizardStep',2)->set('form.amount','30000')->call('nextStep')->assertHasErrors('form.amount')->assertSet('wizardStep',2)
            ->set('form.amount','20000')->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep',3);
        $this->assertSame('0.00',app(Ledger::class)->balance('CASH'));
        $wizard->call('submitCurrentStep')->assertHasNoErrors();
        $this->assertSame('20000.00',app(Ledger::class)->balance('CASH'));
    }

    public function test_purchase_uses_cash_automatically_and_cannot_spend_a_hidden_bank_balance(): void
    {
        $bank = DB::table('cash_accounts')->insertGetId(['name'=>'Bank uji', 'kind'=>'bank', 'active'=>true]);
        app(Warehouse::class)->submit($this->owner, 'opening', [
            'operational_date'=>'2026-11-11', 'idempotency_key'=>(string) Str::uuid(), 'status'=>'final',
            'account_code'=>'CASH', 'cash_account_id'=>$bank, 'amount'=>'50000',
        ]);

        $wizard = $this->goods('purchase', '10', '5000', 'now')->call('goToStep', 4);
        $wizard->call('nextStep')->assertHasErrors('form.cash_account_id')->assertSet('wizardStep', 4);
        $this->assertSame(0, Document::where('type', 'purchase')->count());
        $wizard->set('form.cash_account_id', $bank)->call('nextStep')->assertHasErrors('form.cash_account_id')->assertSet('wizardStep', 4);
        $cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->value('id');
        app(Warehouse::class)->submit($this->owner, 'opening', [
            'operational_date'=>'2026-11-11', 'idempotency_key'=>(string) Str::uuid(), 'status'=>'final',
            'account_code'=>'CASH', 'cash_account_id'=>$cash, 'amount'=>'50000',
        ]);
        $wizard->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep', 5)->assertSet('form.cash_account_id', $cash);
        $this->assertSame('50000.00', app(Ledger::class)->balance('CASH', cash: $bank));
        $wizard->call('submitCurrentStep')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('50000.00', app(Ledger::class)->balance('CASH', cash: $bank));
        $this->assertSame('0.00', app(Ledger::class)->balance('CASH', cash: $cash));
        $this->assertSame('0.00', app(Ledger::class)->outstanding(Document::where('type', 'purchase')->firstOrFail()));
    }

    public function test_expense_cannot_reach_review_when_cash_is_insufficient(): void
    {
        $category = DB::table('categories')->insertGetId(['name'=>'Biaya uji', 'type'=>'expense', 'active'=>true]);
        Livewire::test(EasyEntry::class, ['type'=>'expense'])
            ->set('form.category_id', $category)->set('form.amount', '10000')
            ->call('nextStep')->assertHasErrors('form.cash_account_id')->assertSet('wizardStep', 1);
        $this->assertSame(0, Document::count());
    }

    public function test_farmer_advance_cannot_reach_review_when_cash_is_insufficient(): void
    {
        Livewire::test(EasyEntry::class, ['type'=>'advance'])->call('chooseParty', $this->farmer->id)
            ->call('nextStep')->set('form.amount', '10000')
            ->call('nextStep')->assertHasErrors('form.cash_account_id')->assertSet('wizardStep', 2);
        $this->assertSame(0, Document::count());
    }

    public function test_farmer_payment_cannot_reach_review_when_cash_is_insufficient(): void
    {
        $this->goods('purchase', '10', '5000')->call('save', 'final')->assertHasNoErrors();
        Livewire::test(EasyEntry::class, ['type'=>'farmer_payment'])->call('chooseParty', $this->farmer->id)
            ->call('nextStep')->call('nextStep')->assertHasErrors('form.cash_account_id')->assertSet('wizardStep', 2);
        $this->assertSame(0, Document::where('type', 'farmer_payment')->count());
        $this->assertSame('50000.00', app(Ledger::class)->outstanding(Document::where('type', 'purchase')->firstOrFail()));
    }

    public function test_saving_rechecks_cash_consumed_after_review_and_returns_to_the_amount_step(): void
    {
        $cash = DB::table('cash_accounts')->value('id');
        app(Warehouse::class)->submit($this->owner, 'opening', [
            'operational_date'=>'2026-11-11', 'idempotency_key'=>(string) Str::uuid(), 'status'=>'final',
            'account_code'=>'CASH', 'cash_account_id'=>$cash, 'amount'=>'10000',
        ]);
        $wizard = Livewire::test(EasyEntry::class, ['type'=>'advance'])->call('chooseParty', $this->farmer->id)
            ->call('nextStep')->set('form.amount', '10000')->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep', 3);
        Livewire::test(EasyEntry::class, ['type'=>'advance'])->call('chooseParty', $this->farmer->id)
            ->set('form.amount', '5000')->call('save', 'final')->assertHasNoErrors();

        $wizard->call('submitCurrentStep')->assertHasErrors('form.cash_account_id')->assertSet('wizardStep', 2);
        $this->assertSame(1, Document::where('type', 'advance')->count());
        $this->assertSame('5000.00', app(Ledger::class)->balance('CASH', cash: $cash));
    }

    public function test_farmer_repayment_amount_and_displayed_debt_follow_the_transaction_date(): void
    {
        foreach (['2026-11-09'=>'10000', '2026-11-10'=>'20000'] as $date=>$amount) {
            app(Warehouse::class)->submit($this->owner, 'opening', [
                'operational_date'=>$date, 'idempotency_key'=>(string) Str::uuid(), 'status'=>'final',
                'account_code'=>'AR_FARMER', 'party_id'=>$this->farmer->id, 'amount'=>$amount,
            ]);
        }

        Livewire::test(EasyEntry::class, ['type'=>'farmer_repayment'])->call('chooseParty', $this->farmer->id)
            ->assertSet('form.amount', '30000.00')->set('form.operational_date', '2026-11-09')
            ->assertSet('form.amount', '10000.00')->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep', 2)
            ->assertSee('Rp 10.000,00')->assertDontSee('Rp 30.000,00')
            ->call('nextStep')->assertHasNoErrors()->assertSet('wizardStep', 3);
        $this->assertSame(0, Document::where('type', 'farmer_repayment')->count());
        $this->assertSame('30000.00', app(Ledger::class)->balance('AR_FARMER', $this->farmer->id));
    }

    public function test_outgoing_cash_cannot_use_a_balance_recorded_after_the_transaction_date(): void
    {
        $cash = DB::table('cash_accounts')->value('id');
        app(Warehouse::class)->submit($this->owner, 'opening', [
            'operational_date'=>'2026-11-11', 'idempotency_key'=>(string) Str::uuid(), 'status'=>'final',
            'account_code'=>'CASH', 'cash_account_id'=>$cash, 'amount'=>'10000',
        ]);
        Livewire::test(EasyEntry::class, ['type'=>'advance'])->call('chooseParty', $this->farmer->id)
            ->set('form.operational_date', '2026-11-10')->call('nextStep')->set('form.amount', '10000')
            ->call('nextStep')->assertHasErrors('form.cash_account_id')->assertSet('wizardStep', 2);
        $this->assertSame('10000.00', app(Ledger::class)->balance('CASH', cash: $cash));
        $this->assertSame(0, Document::where('type', 'advance')->count());
    }

    public function test_purchase_fully_settled_by_loan_deduction_needs_no_cash(): void
    {
        app(Warehouse::class)->submit($this->owner, 'opening', [
            'operational_date'=>'2026-11-11', 'idempotency_key'=>(string) Str::uuid(), 'status'=>'final',
            'account_code'=>'AR_FARMER', 'party_id'=>$this->farmer->id, 'amount'=>'10000',
        ]);
        $this->goods('purchase', '2', '5000', 'now')->set('form.deduction', '10000')
            ->set('form.cash_account_id', '')->call('goToStep', 5)->assertHasNoErrors()->assertSet('wizardStep', 5)
            ->call('submitCurrentStep')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('0.00', app(Ledger::class)->balance('CASH'));
        $this->assertSame('0.00', app(Ledger::class)->balance('AR_FARMER', $this->farmer->id));
        $this->assertSame('0.00', app(Ledger::class)->outstanding(Document::where('type', 'purchase')->firstOrFail()));
    }
}
