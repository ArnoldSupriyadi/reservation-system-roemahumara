<?php

namespace App\Http\Controllers;

use App\Services\BallroomTimeline;
use App\Services\CateringTimeline;
use App\Support\MonthGrid;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kalender catering untuk umum, di /kalender-ucr. Tanpa Livewire, sama seperti
 * /ballroom. Dua tampilan: harian (`?tanggal=`, bawaan) dan bulanan (`?bulan=`).
 *
 * Batas kolomnya BUKAN di sini: CateringTimeline (forDate dan forMonth, publik)
 * yang memuat hanya Catering::KOLOM_PUBLIK dan membuang catering batal di query.
 * Controller ini hanya membaca parameter dan menyusun tautan.
 */
class CateringCalendarController extends Controller
{
    public function __invoke(Request $request, CateringTimeline $timeline): View
    {
        $url = fn (array $q = []) => route('public.catering', $q);

        // Ada `bulan` di URL — apa pun isinya, termasuk larik — berarti tampilan
        // bulanan; nilai asing jatuh ke bulan berjalan di forMonth().
        if ($request->query->has('bulan')) {
            $mentah = $request->query('bulan');
            $bulanan = $timeline->forMonth(is_string($mentah) ? $mentah : null, publik: true);

            return view('public.catering', [
                'bulanan' => $bulanan,
                'tautan' => [
                    'sebelum' => $url(['bulan' => $bulanan['sebelum']]),
                    'sesudah' => $url(['bulan' => $bulanan['sesudah']]),
                    'bulan_ini' => $url(['bulan' => now()->format('Y-m')]),
                    'harian' => $url(['tanggal' => $bulanan['bulan'] === now()->format('Y-m') ? today()->toDateString() : $bulanan['bulan'].'-01']),
                    'bulanan' => $url(['bulan' => $bulanan['bulan']]),
                ],
                'keHari' => fn (string $iso) => $url(['tanggal' => $iso]),
            ]);
        }

        // Penjagaan tanggal milik BallroomTimeline — dipanggil, tidak disalin.
        $tanggal = BallroomTimeline::tanggal($request->query('tanggal'));

        return view('public.catering', [
            'timeline' => $timeline->forDate($tanggal, publik: true),
            'tautan' => [
                'kemarin' => $url(['tanggal' => BallroomTimeline::geser($tanggal, -1)]),
                'besok' => $url(['tanggal' => BallroomTimeline::geser($tanggal, 1)]),
                'hari_ini' => $url(),
                'aksi' => $url(),
                'harian' => $url(['tanggal' => $tanggal]),
                'bulanan' => $url(['bulan' => MonthGrid::normalize(substr($tanggal, 0, 7))]),
            ],
        ]);
    }
}
