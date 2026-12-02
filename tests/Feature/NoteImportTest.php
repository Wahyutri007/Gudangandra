<?php

namespace Tests\Feature;

use App\Livewire\NoteImport;
use App\Livewire\QuickEntry;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class NoteImportTest extends TestCase
{
    use RefreshDatabase;

    private Party $farmer;

    private Product $tomato;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner);
        app(Catalog::class)->prepare($owner);
        $this->farmer = Party::create(['name' => 'Wahyu', 'type' => 'farmer', 'active' => true]);
        $this->tomato = Product::where('name', 'Tomat')->firstOrFail();
        config(['note-reader.enabled' => true]);
        Http::preventStrayRequests();
    }

    private function response(array $changes = []): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:11435/*' => Http::response(['choices' => [['message' => ['content' => json_encode(array_replace([
            'party_name' => 'Wahyu', 'date' => today()->toDateString(),
            'items' => [['product_name' => 'Tomat', 'grade_name' => '', 'quantity' => '12,5', 'unit' => 'kg', 'unit_price' => '5.000']],
        ], $changes))]]]])]);
    }

    public function test_reading_maps_an_image_to_a_review_without_writing_any_transaction(): void
    {
        $this->response();
        Livewire::test(NoteImport::class, ['type' => 'purchase'])
            ->set('photo', UploadedFile::fake()->image('nota.jpg'))
            ->call('read')->assertHasNoErrors()
            ->assertSet('preview.party_id', $this->farmer->id)
            ->assertSet('preview.items.0.product_grade_id', $this->tomato->grades->first()->id)
            ->assertSet('preview.items.0.quantity', '12.500')
            ->assertSet('preview.items.0.price', '5000.00')
            ->assertNotDispatched('note-import-approved')
            ->call('apply')->assertHasNoErrors()->assertDispatched('note-import-approved');
        $this->assertSame(0, Document::count());
        $this->assertSame(0, DB::table('inventory_lots')->count());
        Http::assertSent(fn ($request) => str_contains($request->url(), '127.0.0.1:11435/v1/chat/completions')
            && str_starts_with($request['messages'][1]['content'][1]['image_url']['url'], 'data:image/jpeg;base64,')
            && $request['response_format']['type'] === 'json_schema');
    }

    public function test_unknown_people_ambiguous_grades_and_non_kg_weights_require_review(): void
    {
        $this->tomato->grades()->create(['name' => 'B', 'active' => true]);
        $this->response(['party_name' => 'Orang baru', 'items' => [['product_name' => 'Tomat', 'grade_name' => '', 'quantity' => '2', 'unit' => 'peti', 'unit_price' => '5000']]]);
        Livewire::test(NoteImport::class, ['type' => 'purchase'])
            ->set('photo', UploadedFile::fake()->image('nota.png'))->call('read')->assertHasNoErrors()
            ->assertSet('preview.party_id', '')->assertSet('preview.items.0.product_grade_id', '')
            ->assertSet('preview.items.0.quantity', '')->assertSet('preview.items.0.price', '')->call('apply')
            ->assertHasErrors(['preview.party_id', 'preview.items.0.product_grade_id'])
            ->assertNotDispatched('note-import-approved');
    }

    public function test_invalid_upload_and_an_unavailable_or_malformed_model_preserve_the_preview(): void
    {
        $form = Livewire::test(NoteImport::class, ['type' => 'purchase'])
            ->set('photo', UploadedFile::fake()->create('nota.pdf', 40, 'application/pdf'))
            ->call('read')->assertHasErrors('photo');
        Http::assertNothingSent();
        Http::fake(['*' => Http::response(['error' => 'internal server path'], 503)]);
        $form->set('photo', UploadedFile::fake()->image('nota.jpg'))->call('read')->assertHasErrors('photo')
            ->assertDontSee('internal server path')->assertNotDispatched('note-import-approved');
        $this->response();
        $form->call('read')->assertHasNoErrors();
        $preview = $form->get('preview');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => '{broken']]]])]);
        $form->call('read')->assertHasErrors('photo')->assertSet('preview', $preview);
    }

    public function test_an_approved_read_fills_the_form_without_saving_any_transaction(): void
    {
        $grade = $this->tomato->grades->first();
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('applyNoteImport', ['party_id' => $this->farmer->id, 'operational_date' => null,
                'items' => [['product_grade_id' => $grade->id, 'quantity' => '12.500', 'price' => '5000.00']]])
            ->assertHasNoErrors()->assertSet('form.party_id', $this->farmer->id)
            ->assertSet('form.items.0.quantity', '12.500')->assertSet('form.items.0.price', '')
            ->assertSet('form.items.0.price_mode', 'daily')->assertSet('paymentChoice', 'later');
        $this->assertSame(0, Document::count());
        $this->assertSame(0, DB::table('journal_entries')->count());
        $this->assertSame(0, DB::table('price_histories')->count());
    }

    public function test_replacing_form_contents_requires_payment_to_be_chosen_again(): void
    {
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->set('paymentChoice', 'part')
            ->set('form.paid', '1000')->set('form.deduction', '500')->set('form.notes', 'Catatan admin')
            ->call('applyNoteImport', ['party_id' => $this->farmer->id, 'operational_date' => null,
                'items' => [['product_grade_id' => $this->tomato->grades->first()->id, 'quantity' => '2', 'price' => '5000']]])
            ->assertSet('paymentChoice', 'later')->assertSet('form.paid', '0')->assertSet('form.deduction', '0')
            ->assertSet('form.notes', 'Catatan admin');
    }

    public function test_selecting_another_photo_invalidates_the_previous_result_even_when_the_next_read_fails(): void
    {
        $this->response();
        $form = Livewire::test(NoteImport::class, ['type' => 'purchase'])
            ->set('photo', UploadedFile::fake()->image('nota-a.jpg'))->call('read')->assertHasNoErrors()
            ->assertSet('preview.party_id', $this->farmer->id);
        $form->set('photo', UploadedFile::fake()->image('nota-b.jpg'))
            ->assertSet('preview', [])->assertSet('source', []);
        Http::swap(new Factory);
        Http::fake(['*' => Http::response([], 503)]);
        $form->call('read')->assertHasErrors('photo')->assertSet('preview', [])
            ->call('apply')->assertHasErrors()->assertNotDispatched('note-import-approved');
        $this->assertSame(0, Document::count());
    }

    public function test_one_project_can_reach_its_private_ai_container_but_refuses_external_endpoints(): void
    {
        config(['note-reader.url' => 'http://note-reader:8080/v1']);
        Http::fake(['note-reader:8080/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'party_name' => 'Wahyu', 'date' => '', 'items' => [['product_name' => 'Tomat', 'grade_name' => '', 'quantity' => '1', 'unit' => 'kg', 'unit_price' => '5000']],
        ])]]]])]);
        Livewire::test(NoteImport::class, ['type' => 'purchase'])
            ->set('photo', UploadedFile::fake()->image('nota.jpg'))->call('read')->assertHasNoErrors();
        Http::assertSent(fn ($request) => $request->url() === 'http://note-reader:8080/v1/chat/completions');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        config(['note-reader.url' => 'https://ai.example.test/v1']);
        Livewire::test(NoteImport::class, ['type' => 'purchase'])
            ->set('photo', UploadedFile::fake()->image('nota.jpg'))->call('read')->assertHasErrors('photo');
        Http::assertNothingSent();
    }

    public function test_tampered_import_cannot_replace_a_valid_form_and_workers_cannot_import_prices(): void
    {
        $customer = Party::create(['name' => 'Toke', 'type' => 'customer', 'active' => true]);
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('chooseParty', $this->farmer->id);
        $form->call('applyNoteImport', ['party_id' => $customer->id, 'operational_date' => null, 'items' => []])
            ->assertHasErrors()->assertSet('form.party_id', $this->farmer->id);
        $worker = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($worker);
        Livewire::test(NoteImport::class, ['type' => 'purchase'])->assertForbidden();
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('applyNoteImport', ['party_id' => $this->farmer->id, 'operational_date' => null,
                'items' => [['product_grade_id' => $this->tomato->grades->first()->id, 'quantity' => '1', 'price' => '5000']]])
            ->assertForbidden();
    }
}
