@extends('layouts.public')

@section('title', 'Kalender Catering — Roemah Umara')

@section('content')
    <section class="mb-5 flex flex-wrap items-center gap-3">
        <h2 class="text-2xl font-black uppercase">Kalender Catering</h2>

        <a href="{{ route('public.calendar') }}" rel="nofollow" class="brut-btn ms-auto">Kalender bulanan</a>
    </section>

    {{-- Penggambarnya sama persis dengan yang dipakai CMS dan membawa CSS-nya
         sendiri — jangan membuat versi Tailwind terpisah untuk halaman ini. --}}
    <div class="brut-box p-3">
        @include('catering.timeline', [
            'timeline' => $timeline,
            'publik' => true,
            'tautan' => $tautan,
        ])
    </div>
@endsection
