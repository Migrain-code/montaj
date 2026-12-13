<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="text-sm text-gray-700 dark:text-gray-300">
                <p class="font-semibold">{{ $headline }}</p>
                <p class="text-gray-500 dark:text-gray-400">Telefonunuzda ya da bilgisayarınızda bildirimleri bir kez açmanız yeterli.</p>
            </div>
            <x-filament::button tag="a" :href="$url" icon="heroicon-o-bell-alert">Bildirimleri kur</x-filament::button>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
