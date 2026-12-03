<x-filament-panels::page>
    @include('catering.timeline', [
        'timeline' => $timeline,
        'publik' => false,
        'tautan' => $tautan,
    ])
</x-filament-panels::page>
