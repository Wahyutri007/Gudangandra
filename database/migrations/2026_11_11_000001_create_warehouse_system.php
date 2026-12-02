<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('warehouse');
            $t->boolean('active')->default(true);
        });
        Schema::create('business_locks', function (Blueprint $t) { $t->id(); });
        DB::table('business_locks')->insert(['id' => 1]);
        Schema::create('parties', function (Blueprint $t) {
            $t->id(); $t->string('type')->index(); $t->string('name');
            $t->string('phone')->nullable(); $t->text('address')->nullable();
            $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->string('name')->unique(); $t->string('unit')->default('kg');
            $t->unsignedSmallInteger('aging_days')->default(3);
            $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('product_grades', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->string('name'); $t->boolean('active')->default(true); $t->timestamps();
            $t->unique(['product_id', 'name']);
        });
        Schema::create('cash_accounts', function (Blueprint $t) {
            $t->id(); $t->string('name')->unique(); $t->string('kind')->default('cash');
            $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('farms', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->text('location')->nullable();
            $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('crop_cycles', function (Blueprint $t) {
            $t->id(); $t->foreignId('farm_id')->constrained()->restrictOnDelete();
            $t->string('name'); $t->date('started_on'); $t->date('ended_on')->nullable();
            $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('categories', function (Blueprint $t) {
            $t->id(); $t->string('type'); $t->string('name'); $t->boolean('active')->default(true);
            $t->timestamps(); $t->unique(['type', 'name']);
        });
        Schema::create('price_histories', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_grade_id')->constrained()->restrictOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->restrictOnDelete();
            $t->date('effective_date')->index(); $t->string('side'); $t->decimal('price',18,2);
            $t->text('reason'); $t->foreignId('user_id')->constrained()->restrictOnDelete(); $t->timestamps();
        });
        Schema::create('ledger_accounts', function (Blueprint $t) {
            $t->string('code',30)->primary(); $t->string('name'); $t->string('type');
        });
        $accounts = [
            ['CASH','Kas dan bank','asset'], ['INVENTORY','Persediaan sayur','asset'],
            ['AR_CUSTOMER','Piutang toke','asset'], ['AR_FARMER','Piutang petani','asset'],
            ['AR_EMPLOYEE','Kasbon karyawan','asset'], ['FARM_WIP','Biaya produksi ladang','asset'],
            ['AP_FARMER','Utang hasil panen','liability'], ['AP_VENDOR','Utang toko pupuk','liability'],
            ['AP_PAYROLL','Utang gaji','liability'], ['EQUITY','Modal dan saldo awal','equity'],
            ['REVENUE','Penjualan sayur','revenue'], ['COGS','Harga pokok terjual','expense'],
            ['LOSS','Kerugian persediaan','expense'], ['OPEX','Biaya operasional dan gaji','expense'],
        ];
        foreach ($accounts as [$code,$name,$type]) DB::table('ledger_accounts')->insert(compact('code','name','type'));
        Schema::create('daily_closings', function (Blueprint $t) {
            $t->id(); $t->date('operational_date')->unique(); $t->string('status')->default('open');
            $t->json('summary')->nullable(); $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->json('cash_verification')->nullable(); $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->text('message')->nullable(); $t->timestamps();
        });
        Schema::create('documents', function (Blueprint $t) {
            $t->id(); $t->string('number')->unique(); $t->string('type')->index();
            $t->string('status')->default('draft')->index(); $t->date('operational_date')->index();
            $t->date('due_date')->nullable()->index();
            $t->foreignId('party_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('related_party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $t->foreignId('cash_account_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('destination_cash_account_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
            $t->foreignId('crop_cycle_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('reference_id')->nullable()->constrained('documents')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->uuid('idempotency_key')->unique(); $t->string('request_hash',64);
            $t->decimal('total',18,2)->default(0); $t->decimal('paid',18,2)->default(0);
            $t->decimal('deduction',18,2)->default(0); $t->decimal('cost',18,2)->default(0);
            $t->text('notes')->nullable(); $t->string('evidence_path')->nullable();
            $t->json('payload'); $t->timestamp('finalized_at')->nullable(); $t->timestamps();
            $t->index(['party_id','type','operational_date']);
        });
        Schema::create('document_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('document_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_grade_id')->constrained()->restrictOnDelete();
            $t->string('disposition')->default('saleable');
            $t->decimal('quantity',15,3); $t->decimal('price',18,2);
            $t->decimal('total',18,2); $t->decimal('cost',18,2)->default(0);
            $t->foreignId('original_item_id')->nullable()->constrained('document_items')->restrictOnDelete();
            $t->text('price_reason')->nullable(); $t->timestamps();
        });
        Schema::create('weighing_entries', function (Blueprint $t) {
            $t->id(); $t->foreignId('document_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('gross',15,3); $t->decimal('tare',15,3)->default(0);
            $t->decimal('net',15,3); $t->timestamps();
        });
        Schema::create('inventory_lots', function (Blueprint $t) {
            $t->id(); $t->foreignId('document_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_grade_id')->constrained()->restrictOnDelete();
            $t->date('received_on')->index(); $t->decimal('quantity',15,3);
            $t->decimal('remaining_quantity',15,3); $t->decimal('cost',18,2);
            $t->decimal('remaining_cost',18,2); $t->timestamps();
            $t->index(['product_grade_id','received_on','id']);
        });
        Schema::create('inventory_movements', function (Blueprint $t) {
            $t->id(); $t->foreignId('document_id')->constrained()->restrictOnDelete();
            $t->foreignId('document_item_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('inventory_lot_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity',15,3); $t->decimal('cost',18,2);
            $t->foreignId('reverses_movement_id')->nullable()->constrained('inventory_movements')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('payment_allocations', function (Blueprint $t) {
            $t->id(); $t->foreignId('payment_id')->constrained('documents')->restrictOnDelete();
            $t->foreignId('invoice_id')->constrained('documents')->restrictOnDelete();
            $t->decimal('amount',18,2); $t->timestamps(); $t->unique(['payment_id','invoice_id']);
        });
        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id(); $t->foreignId('document_id')->unique()->constrained()->restrictOnDelete();
            $t->date('operational_date')->index(); $t->string('description'); $t->timestamps();
        });
        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id(); $t->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $t->string('account_code',30); $t->foreign('account_code')->references('code')->on('ledger_accounts')->restrictOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('cash_account_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('crop_cycle_id')->nullable()->constrained()->restrictOnDelete();
            $t->decimal('debit',18,2)->default(0); $t->decimal('credit',18,2)->default(0);
            $t->index(['account_code','party_id']);
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('action'); $t->string('entity_type'); $t->unsignedBigInteger('entity_id')->nullable();
            $t->json('before')->nullable(); $t->json('after')->nullable(); $t->text('reason')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('settings', function (Blueprint $t) { $t->string('key')->primary(); $t->text('value'); });
        DB::table('settings')->insert([
            ['key'=>'warehouse_name','value'=>'Gudang Sayur Andra'],
            ['key'=>'warehouse_address','value'=>''], ['key'=>'paper_width','value'=>'80'],
        ]);
        DB::table('cash_accounts')->insert(['name'=>'Kas tunai','kind'=>'cash','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
    }

    public function down(): void
    {
        foreach (['settings','audit_logs','journal_lines','journal_entries','payment_allocations','inventory_movements','inventory_lots','weighing_entries','document_items','documents','daily_closings','ledger_accounts','price_histories','categories','crop_cycles','farms','cash_accounts','product_grades','products','parties','business_locks'] as $name) Schema::dropIfExists($name);
        Schema::table('users', fn(Blueprint $t) => $t->dropColumn(['role','active']));
    }
};
