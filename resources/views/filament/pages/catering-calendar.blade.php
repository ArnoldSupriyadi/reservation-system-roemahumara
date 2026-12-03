<x-filament-panels::page>
    @isset($bulanan)
        @include('catering.month', [
            'bulanan' => $bulanan,
            'publik' => false,
            'tautan' => $tautan,
            'keHari' => $keHari,
        ])
    @else
        @include('catering.timeline', [
            'timeline' => $timeline,
            'publik' => false,
            'tautan' => $tautan,
        ])
    @endisset
</x-filament-panels::page>
