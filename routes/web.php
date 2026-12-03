<?php

use App\Http\Controllers\BallroomCalendarController;
use App\Http\Controllers\CateringCalendarController;
use App\Http\Controllers\PublicCalendarController;
use Illuminate\Support\Facades\Route;

// `/` tidak lagi mengalihkan ke /cms. Staf masuk lewat /cms langsung.
Route::get('/', PublicCalendarController::class)->name('public.calendar');

// Kalender ballroom satu hari. Permukaan publik kedua — batas kolomnya sama
// dengan `/` (aturan #10 CLAUDE.md), ditegakkan di BallroomTimeline.
Route::get('/ballroom', BallroomCalendarController::class)->name('public.ballroom');

// Kalender catering satu hari. Permukaan publik ketiga, dengan daftar kolomnya
// sendiri: Catering::KOLOM_PUBLIK, ditegakkan di CateringTimeline.
Route::get('/kalender-ucr', CateringCalendarController::class)->name('public.catering');

/*
 * Dokumen cetak reservasi TIDAK didaftarkan di sini.
 *
 * Ia hidup di dalam panel cms lewat ->authenticatedRoutes() di CmsPanelProvider.
 * Didaftarkan di berkas ini dengan middleware 'auth' biasa, tamu yang membuka
 * URL-nya mendapat 500 alih-alih diarahkan ke login: middleware bawaan Laravel
 * mencari route bernama 'login', sedangkan panel ini memakai
 * filament.cms.auth.login.
 */
