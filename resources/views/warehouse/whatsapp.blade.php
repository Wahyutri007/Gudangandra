<x-layout title="Pesan WhatsApp">
    <x-page-header title="Periksa pesan WhatsApp" :description="$party->name.' · '.config('warehouse.party_types.'.$party->type)">
        <a class="btn secondary" wire:navigate href="{{ route('parties.show', ['party'=>$party->id]+$period) }}">Rincian saldo</a>
    </x-page-header>
    <form method="GET" class="filters card">
        <label class="field">Dari tanggal<input type="date" name="from" value="{{ $period['from'] }}" max="{{ today()->toDateString() }}" required></label>
        <label class="field">Sampai tanggal<input type="date" name="to" value="{{ $period['to'] }}" max="{{ today()->toDateString() }}" required></label>
        <button class="btn secondary">Susun ulang pesan</button>
        <p class="small muted">{{ $statement['count'] }} transaksi pada periode ini. Saldo sebelumnya tetap diperhitungkan.</p>
    </form>
    <section class="card gap whatsapp-draft" x-data="{
        message: @js($statement['text']), original: @js($statement['text']), phone: @js($party->phone ?? ''), status: '',
        get number() {
            const raw = this.phone.trim();
            if (!/^[+\d\s().-]+$/.test(raw)) return '';
            let number = raw.replace(/[\s().-]/g, '');
            if (number.startsWith('+')) number = number.slice(1);
            else if (number.startsWith('00')) number = number.slice(2);
            else if (number.startsWith('0')) number = '62' + number.slice(1);
            else if (number.startsWith('8')) number = '62' + number;
            return /^[1-9]\d{7,14}$/.test(number) ? number : '';
        },
        get linkLength() { return ('https://wa.me/' + this.number + '?text=' + encodeURIComponent(this.message)).length; },
        get whatsappUrl() { return this.number &amp;&amp; this.message.trim() &amp;&amp; this.linkLength &lt;= 7500 ? 'https://wa.me/' + this.number + '?text=' + encodeURIComponent(this.message) : null; },
        async copyMessage() {
            this.status = '';
            try {
                if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(this.message);
                else {
                    this.$refs.message.focus(); this.$refs.message.select();
                    if (!document.execCommand('copy')) throw new Error('copy unavailable');
                }
                this.status = 'Pesan disalin. Tempel ke WhatsApp dan periksa sebelum mengirim.';
            } catch (error) {
                this.$refs.message.focus(); this.$refs.message.select();
                this.status = 'Teks telah dipilih. Gunakan Salin pada perangkat Anda, lalu tempel ke WhatsApp.';
            }
        }
    }">
        <div class="whatsapp-recipient">
            <label class="field">Nomor WhatsApp tujuan<input type="tel" inputmode="tel" autocomplete="off" x-model="phone" maxlength="40" placeholder="Contoh: 081234567890" aria-describedby="whatsapp-phone-help"></label>
            <p class="small muted" id="whatsapp-phone-help">Nomor 08 otomatis menjadi 62. Nomor yang diubah di sini hanya dipakai untuk pesan ini.</p>
        </div>
        <p class="small muted gap">Periksa nama, periode, dan saldo. Teks di bawah bisa diedit; perubahan teks tidak mengubah pembukuan.</p>
        <div class="field gap"><label for="whatsapp-message">Pesan untuk diperiksa</label><textarea id="whatsapp-message" x-ref="message" x-model="message" x-on:input="status = ''" rows="22" spellcheck="false" class="whatsapp-message">{{ $statement['text'] }}</textarea></div>
        <div class="row gap whatsapp-actions">
            <button type="button" class="btn secondary" x-on:click="copyMessage()" :disabled="!message.trim()">Salin pesan</button>
            <a class="btn" :href="whatsappUrl" :class="{ 'is-disabled': !whatsappUrl }" :aria-disabled="whatsappUrl ? 'false' : 'true'" :tabindex="whatsappUrl ? 0 : -1" x-on:click="if (!whatsappUrl) $event.preventDefault()" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">Buka WhatsApp</a>
            <button type="button" class="btn ghost" x-on:click="message = original; status = ''">Kembalikan teks awal</button>
        </div>
        <p class="small gap" role="status" x-text="status" x-cloak></p>
        <p class="small muted gap" x-show="!number" x-cloak>Isi nomor WhatsApp yang benar untuk membuka chat. Pesan tetap dapat disalin.</p>
        <p class="small muted gap" x-show="number &amp;&amp; linkLength &gt; 7500" x-cloak>Pesan terlalu panjang untuk tombol buka chat. Salin dan tempel teks ke WhatsApp, atau pilih periode yang lebih pendek.</p>
        <p class="small muted gap">WhatsApp akan dibuka dengan teks yang sudah disiapkan. Periksa kembali, lalu tekan Kirim di WhatsApp. Membuka chat belum berarti pesan terkirim.</p>
    </section>
</x-layout>
