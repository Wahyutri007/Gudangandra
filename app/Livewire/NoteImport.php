<?php

namespace App\Livewire;

use App\Models\Party;
use App\Models\ProductGrade;
use App\Services\NoteReader;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class NoteImport extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $type;

    public $photo;

    public array $preview = [];

    #[Locked]
    public array $source = [];

    public function mount(string $type): void
    {
        $this->type = $type;
        $this->authorizeRead();
    }

    private function authorizeRead(): void
    {
        abort_unless(config('note-reader.enabled') && in_array($this->type, ['purchase', 'sale'], true), 404);
        Gate::authorize('transact', $this->type);
        Gate::authorize('set-prices');
    }

    public function read(): void
    {
        $this->authorizeRead();
        $this->resetValidation();
        $this->validate(['photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=5000,max_height=5000'], [
            'photo.required' => 'Pilih foto nota terlebih dahulu.', 'photo.image' => 'Gunakan foto JPG, PNG, atau WebP.',
            'photo.mimes' => 'Gunakan foto JPG, PNG, atau WebP. Untuk PDF, unggah foto halamannya.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.', 'photo.dimensions' => 'Ukuran gambar maksimal 5000 × 5000 piksel.',
        ]);
        if (RateLimiter::tooManyAttempts('note-read:'.auth()->id(), 6)) {
            throw ValidationException::withMessages(['photo' => 'Tunggu satu menit sebelum membaca nota berikutnya.']);
        }
        $lock = Cache::lock('local-note-reader', config('note-reader.timeout') + 15);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['photo' => 'Pembaca nota sedang dipakai. Coba kembali sebentar lagi.']);
        }
        try {
            RateLimiter::hit('note-read:'.auth()->id(), 60);
            $reader = app(NoteReader::class);
            $data = $reader->read($this->photo, $this->type);
            $parties = Party::where('active', true)->where('type', $this->type === 'purchase' ? 'farmer' : 'customer')->get();
            $matching = $parties->filter(fn ($party) => $this->key($party->name) === $this->key($data['party_name'] ?? ''));
            $date = $data['date'] ?? '';
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)) || $date > today()->toDateString()) {
                $date = null;
            }
            $preview = ['party_id' => $matching->count() === 1 ? $matching->first()->id : '', 'operational_date' => $date, 'items' => []];
            $grades = $this->grades();
            foreach ($data['items'] as $index => $row) {
                $matches = $grades->filter(fn ($grade) => $this->key($grade->product->name) === $this->key($row['product_name'] ?? '')
                    && (empty($row['grade_name']) || $this->key($grade->name) === $this->key($row['grade_name'])));
                $weightInKg = in_array($this->key($row['unit'] ?? ''), ['kg', 'kilogram', 'kilo'], true);
                $data['items'][$index]['needs_kg'] = ! $weightInKg;
                $preview['items'][] = [
                    'product_grade_id' => $matches->count() === 1 ? $matches->first()->id : '',
                    'quantity' => $weightInKg ? $reader->number($row['quantity'] ?? '', 3) : '',
                    'price' => $weightInKg ? $reader->number($row['unit_price'] ?? '', 2) : '',
                ];
            }
            $this->preview = $preview;
            $this->source = $data;
            $this->dispatch('note-read-ready');
        } finally {
            $lock->release();
        }
    }

    public function updatedPhoto(): void
    {
        $this->reset('preview', 'source');
        $this->resetValidation();
    }

    public function apply(): void
    {
        $this->authorizeRead();
        try {
            $data = app(NoteReader::class)->validateImport($this->preview, $this->type);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => ['preview.'.$key => $messages])->all());
        }
        $this->dispatch('note-import-approved', data: $data)->to(QuickEntry::class);
        $this->discard();
    }

    public function discard(): void
    {
        $this->photo?->delete();
        $this->reset('photo', 'preview', 'source');
        $this->resetValidation();
    }

    private function key(?string $value): string
    {
        return Str::lower(Str::squish((string) $value));
    }

    private function grades()
    {
        return ProductGrade::with('product')->where('active', true)->whereHas('product', fn ($query) => $query->where('active', true))->orderBy('product_id')->orderBy('name')->get();
    }

    public function render()
    {
        return view('livewire.note-import', [
            'parties' => Party::where('active', true)->where('type', $this->type === 'purchase' ? 'farmer' : 'customer')->orderBy('name')->get(['id', 'name']),
            'grades' => $this->grades(),
        ]);
    }
}
