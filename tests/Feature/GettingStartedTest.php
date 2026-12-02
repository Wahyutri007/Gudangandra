<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog;
use App\Services\GettingStarted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GettingStartedTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_admin_enters_preparation_guide_after_account_creation(): void
    {
        $this->app->instance('env','local');
        $this->get(route('setup'))->assertOk();
        $this->post(route('setup'),['_token'=>csrf_token(),'name'=>'Pemilik baru','email'=>'pemilik@example.test','password'=>'kata-sandi-pemilik-2026','password_confirmation'=>'kata-sandi-pemilik-2026'])->assertRedirect(route('getting-started'));
        $this->assertAuthenticated();
        $this->assertSame('admin',auth()->user()->role);
        $this->assertSame(count(Catalog::PRODUCTS),Product::count());
        $this->assertSame(0,Document::count());
    }

    public function test_preparation_recommends_supplier_first_then_customer_and_real_balance_review(): void
    {
        $owner=User::factory()->create(['role'=>'owner','active'=>true]);
        $this->actingAs($owner);
        app(Catalog::class)->prepare($owner);
        $this->assertSame('suppliers',app(GettingStarted::class)->summary()['next']['key']);
        $this->get(route('getting-started'))->assertOk()->assertSee('Isi supplier / petani dahulu')->assertSee('Simpan supplier & lanjut',false);
        $this->post(route('master.save','farmers'),['name'=>'Supplier pertama','return_to'=>'getting-started'])->assertRedirect(route('getting-started').'#customers');
        $this->assertSame('customers',app(GettingStarted::class)->summary()['next']['key']);
        $this->post(route('master.save','customers'),['name'=>'Pembeli pertama','return_to'=>'getting-started'])->assertRedirect(route('getting-started').'#balances');
        $this->assertSame('balances',app(GettingStarted::class)->summary()['next']['key']);
        $this->assertSame(0,Document::count());
        $this->assertSame(0,DB::table('journal_entries')->count());
    }

    public function test_zero_start_requires_explicit_owner_acknowledgment_and_never_creates_fake_balances(): void
    {
        $owner=User::factory()->create(['role'=>'owner','active'=>true]);
        $this->actingAs($owner);
        $this->post(route('getting-started.zero'))->assertSessionHasErrors('confirm_zero');
        $this->assertNull(DB::table('settings')->where('key','onboarding_zero_start')->value('value'));
        $this->post(route('getting-started.zero'),['confirm_zero'=>'1'])->assertRedirect(route('getting-started'));
        $this->assertSame('acknowledged',DB::table('settings')->where('key','onboarding_zero_start')->value('value'));
        $this->assertSame(0,Document::count());
        $this->assertSame(0,DB::table('journal_entries')->count());
        $worker=User::factory()->create(['role'=>'warehouse','active'=>true]);
        $this->actingAs($worker)->post(route('getting-started.zero'),['confirm_zero'=>'1'])->assertForbidden();
        $this->get(route('getting-started'))->assertOk()->assertSee('Persiapan data dilakukan oleh pemilik');
    }

    public function test_inactive_master_data_does_not_count_as_ready(): void
    {
        Party::create(['name'=>'Supplier lama','type'=>'farmer','active'=>false]);
        $product=Product::create(['name'=>'Sayur nonaktif','active'=>true]);
        $product->grades()->create(['name'=>'Utama','active'=>false]);
        $steps=collect(app(GettingStarted::class)->steps())->keyBy('key');
        $this->assertFalse($steps['suppliers']['done']);
        $this->assertFalse($steps['products']['done']);
    }
}
