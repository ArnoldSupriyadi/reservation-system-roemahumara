<x-filament-panels::page>
    @include('ballroom.timeline', [
        'timeline' => $timeline,
        'publik' => false,
        'tautan' => $tautan,
    ])
</x-filament-panels::page>
