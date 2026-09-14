<?php

namespace App\Http\Controllers;

use App\Services\BallroomTimeline;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kalender ballroom untuk umum, di /ballroom.
 *
 * Tanpa Livewire, mengikuti kalender bulanan di /. Perhitungan dan batas
 * kolomnya BUKAN di sini: BallroomTimeline::forDate(publik: true) yang memuat
 * hanya PublicCalendarController::KOLOM_PUBLIK dan membuang reservasi batal di
 * query (aturan #9 dan #10). Controller ini hanya membaca tanggal dan menyusun
 * tautan navigasinya.
 */
class BallroomCalendarController extends Controller
{
    public function __invoke(Request $request, BallroomTimeline $timeline): View
    {
        // query() bisa berupa larik (`?tanggal[]=x`); tanggal() menjatuhkannya
        // ke hari ini alih-alih menumbangkan halaman.
        $tanggal = BallroomTimeline::tanggal($request->query('tanggal'));

        return view('public.ballroom', [
            'timeline' => $timeline->forDate($tanggal, publik: true),
            'tautan' => [
                'kemarin' => route('public.ballroom', ['tanggal' => BallroomTimeline::geser($tanggal, -1)]),
                'besok' => route('public.ballroom', ['tanggal' => BallroomTimeline::geser($tanggal, 1)]),
                'hari_ini' => route('public.ballroom'),
                'aksi' => route('public.ballroom'),
            ],
        ]);
    }
}
