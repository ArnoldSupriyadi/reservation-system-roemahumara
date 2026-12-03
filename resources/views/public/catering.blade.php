@extends('layouts.public')

@section('title', 'Kalender Catering — Roemah Umara')

@section('content')
    <section class="mb-5 flex flex-wrap items-center gap-3">
        <h2 class="text-2xl font-black uppercase">Kalender Catering</h2>
    </section>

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
