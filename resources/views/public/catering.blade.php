@extends('layouts.public')

@section('title', 'Kalender Umara Catering')

@section('judul', 'Kalender Umara Catering')

@section('logo')
    <img
        src="{{ asset('img/ucr-logo.png') }}"
        alt="Umara Catering"
        width="1726"
        height="855"
        class="h-16 w-auto sm:h-20"
    >
@endsection

@section('content')

    {{-- Penggambarnya sama persis dengan yang dipakai CMS dan membawa CSS-nya
         sendiri — jangan membuat versi Tailwind terpisah untuk halaman ini.
         Pilihan Harian | Bulanan ada di dalam penggambar, dan tetap di kalender
         catering (dulu tombol "Kalender bulanan" di sini menuju kalender
         reservasi di `/`). --}}
    <div class="brut-box p-3">
        @isset($bulanan)
            @include('catering.month', [
                'bulanan' => $bulanan,
                'publik' => true,
                'tautan' => $tautan,
                'keHari' => $keHari,
            ])
        @else
            @include('catering.timeline', [
                'timeline' => $timeline,
                'publik' => true,
                'tautan' => $tautan,
            ])
        @endisset
    </div>
@endsection
