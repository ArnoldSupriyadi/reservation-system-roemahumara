<?php

namespace App\Http\Controllers;

use App\Services\BallroomTimeline;
use App\Services\CateringTimeline;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kalender catering untuk umum, di /kalender-ucr. Tanpa Livewire, sama seperti
 * /ballroom.
 *
 * Batas kolomnya BUKAN di sini: CateringTimeline::forDate(publik: true) yang
 * memuat hanya Catering::KOLOM_PUBLIK dan membuang catering batal di query.
 * Controller ini hanya membaca tanggal dan menyusun tautan navigasinya.
 */
class CateringCalendarController extends Controller
{
    public function __invoke(Request $request, CateringTimeline $timeline): View
    {
        // Penjagaan tanggal milik BallroomTimeline — dipanggil, tidak disalin.
        $tanggal = BallroomTimeline::tanggal($request->query('tanggal'));

        return view('public.catering', [
            'timeline' => $timeline->forDate($tanggal, publik: true),
            'tautan' => [
                'kemarin' => route('public.catering', ['tanggal' => BallroomTimeline::geser($tanggal, -1)]),
                'besok' => route('public.catering', ['tanggal' => BallroomTimeline::geser($tanggal, 1)]),
                'hari_ini' => route('public.catering'),
                'aksi' => route('public.catering'),
            ],
        ]);
    }
}
