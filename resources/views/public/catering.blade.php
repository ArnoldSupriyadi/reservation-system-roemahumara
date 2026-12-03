@extends('layouts.public')

@section('title', 'Kalender Catering — Umara Catering')

@section('judul', 'Kalender Catering')

{{-- Logo emas bergaris tipis tenggelam di latar kuning header, jadi ia duduk di
     kotak putih bergaris (brut-box). Padding lewat style, bukan kelas Tailwind
     baru: kelas yang belum pernah dipakai tidak ada di CSS hasil build. --}}
@section('logo')
    <span class="brut-box" style="display: inline-block; padding: 0.5rem 0.875rem;">
        <img
            src="{{ asset('img/ucr-logo.png') }}"
            alt="Umara Catering"
            width="1726"
            height="855"
            class="h-16 w-auto sm:h-20"
        >
    </span>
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
