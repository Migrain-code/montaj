<x-filament-panels::page>
    <div
        x-data="{
            state: 'checking',
            busy: false,
            error: null,
            endpoint: null,
            async refresh() {
                if (! window.adminPush) { this.state = 'unsupported'; return; }
                try {
                    this.state = await window.adminPush.state();
                    this.endpoint = await window.adminPush.endpoint();
                } catch (e) { this.state = 'unsupported'; }
            },
            async run(action) {
                this.busy = true; this.error = null;
                try {
                    this.state = await window.adminPush[action]();
                    this.endpoint = await window.adminPush.endpoint();
                    $wire.$refresh();
                } catch (e) {
                    // Gizli sekmede ve bazı tarayıcılarda (Brave vb.) push servisi kapalıdır.
                    this.error = /incognito|permission denied|push service/i.test(e.message || '')
                        ? 'Bu tarayıcı penceresinde bildirim açılamıyor. Gizli sekmedeyseniz normal pencerede deneyin; Brave kullanıyorsanız Chrome ile açın.'
                        : 'Bildirimler açılamadı: ' + (e.message || 'beklenmeyen hata');
                } finally { this.busy = false; }
            },
        }"
        x-init="refresh()"
        class="space-y-6"
    >
        <x-filament::section>
            <x-slot name="heading">Bu cihaz</x-slot>
            <x-slot name="description">Bildirimler cihaz başına açılır. Telefonda ve bilgisayarda ayrı ayrı açın.</x-slot>

            <div class="space-y-4 text-sm text-gray-700 dark:text-gray-300">
                <p x-show="state === 'checking'">Kontrol ediliyor…</p>

                <div x-show="state === 'on'" x-cloak class="space-y-3">
                    <p><x-filament::badge color="success" class="inline-flex">Açık</x-filament::badge> Bu cihaza bildirim geliyor.</p>
                    <div class="flex flex-wrap gap-3">
                        <x-filament::button icon="heroicon-o-paper-airplane" x-on:click="$wire.sendTest(endpoint)">Test bildirimi gönder</x-filament::button>
                        <x-filament::button color="gray" x-on:click="run('disable')" x-bind:disabled="busy">Bu cihazda kapat</x-filament::button>
                    </div>
                </div>

                <div x-show="state === 'off'" x-cloak class="space-y-3">
                    <p>Bu cihazda bildirimler kapalı. Düğmeye basınca tarayıcı izin isteyecek; <strong>İzin ver</strong> deyin.</p>
                    <x-filament::button icon="heroicon-o-bell-alert" x-on:click="run('enable')" x-bind:disabled="busy">Bu cihazda bildirimleri aç</x-filament::button>
                </div>

                <div x-show="state === 'denied'" x-cloak class="rounded-lg border border-warning-300 bg-warning-50 p-3 text-warning-900 dark:border-warning-800 dark:bg-warning-950/40 dark:text-warning-200">
                    <p class="font-semibold">Bildirim izni bu tarayıcıda engellenmiş.</p>
                    <p class="mt-1">Adres çubuğundaki kilit simgesine dokunun → <strong>Bildirimler</strong> → <strong>İzin ver</strong>. Sonra sayfayı yenileyin.</p>
                </div>

                <div x-show="state === 'ios-install'" x-cloak class="rounded-lg border border-warning-300 bg-warning-50 p-3 text-warning-900 dark:border-warning-800 dark:bg-warning-950/40 dark:text-warning-200">
                    <p class="font-semibold">iPhone'da önce paneli ana ekrana ekleyin.</p>
                    <ol class="mt-2 list-decimal space-y-1 ps-5">
                        <li>Bu sayfayı <strong>Safari</strong>'de açın.</li>
                        <li>Alttaki <strong>Paylaş</strong> düğmesine dokunun → <strong>Ana Ekrana Ekle</strong>.</li>
                        <li>Ana ekrandaki simgeden paneli açın, giriş yapın ve bu sayfaya gelip <strong>Bu cihazda bildirimleri aç</strong> deyin.</li>
                    </ol>
                    <p class="mt-2">iOS 16.4 ve üstü gerekir. Apple, bildirimleri yalnız ana ekrana eklenmiş uygulamalara izin veriyor.</p>
                </div>

                <p x-show="state === 'unsupported'" x-cloak>
                    Bu tarayıcı anlık bildirimi desteklemiyor. Android'de Chrome, bilgisayarda Chrome, Edge ya da Firefox kullanın.
                </p>

                <p x-show="error" x-text="error" x-cloak class="text-danger-600 dark:text-danger-400"></p>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Ne zaman bildirim gelir?</x-slot>
            <ul class="list-disc space-y-1 ps-5 text-sm text-gray-700 dark:text-gray-300">
                @foreach ($receives as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                Kilit ekranında müşterinin adı ve telefonu görünmez; yalnız hizmet ve ilçe yazar. Ayrıntı için bildirime dokunun.
                Bildirimler ayrıca sağ üstteki zil simgesinde listelenir.
            </p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Bildirim gelen cihazlarım</x-slot>

            @if ($devices->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Henüz hiçbir cihazda açılmadı.</p>
            @else
                <ul class="divide-y divide-gray-200 text-sm dark:divide-white/10">
                    @foreach ($devices as $device)
                        <li class="flex items-center justify-between gap-3 py-2" wire:key="device-{{ $device->id }}">
                            <span class="text-gray-700 dark:text-gray-300">
                                {{ $device->device_label }}
                                <span class="text-xs text-gray-500 dark:text-gray-400">· {{ $device->updated_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</span>
                                <span data-endpoint="{{ $device->endpoint }}" x-show="endpoint === $el.dataset.endpoint" x-cloak class="ms-1 inline-flex">
                                    <x-filament::badge color="success">bu cihaz</x-filament::badge>
                                </span>
                            </span>
                            <x-filament::link color="danger" tag="button" wire:click="removeDevice({{ $device->id }})" wire:confirm="Bu cihaza bildirim gönderilmesin mi?">Kaldır</x-filament::link>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
