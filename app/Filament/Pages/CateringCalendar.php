<?php

namespace App\Filament\Pages;

use App\Enums\Ability;
use App\Services\BallroomTimeline;
use App\Services\CateringTimeline;
use App\Support\MonthGrid;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Kalender catering satu hari untuk staf, di /cms/catering-calendar.
 *
 * Perhitungan di CateringTimeline, gambar di catering.timeline — keduanya
 * dipakai juga /kalender-ucr; tampilan bulanan lewat ?bulan= dan
 * catering.month. Untuk MEMBACA; penyuntingan lewat form catering
 * (tautan Ubah di panel detail).
 */
class CateringCalendar extends Page
{
    protected string $view = 'filament.pages.catering-calendar';

    protected static ?string $title = 'Kalender Catering';

    protected static ?string $navigationLabel = 'Kalender catering';

    protected static ?string $slug = 'catering-calendar';

    protected static string | UnitEnum | null $navigationGroup = 'Catering';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-calendar';

    protected static ?int $navigationSort = 2;

    public string $tanggal = '';

    /** Terisi = tampilan bulanan (`?bulan=2026-12`); null = tampilan harian. */
    public ?string $bulan = null;

    /** Ability, bukan nama role (aturan #3). */
    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::ViewCatering->value) ?? false;
    }

    public function mount(): void
    {
        $this->tanggal = BallroomTimeline::tanggal(request()->query('tanggal'));

        if (request()->query->has('bulan')) {
            $mentah = request()->query('bulan');
            $this->bulan = MonthGrid::normalize(is_string($mentah) ? $mentah : null);
        }
    }

    protected function getViewData(): array
    {
        $ini = now()->format('Y-m');

        // Dinormalkan lagi: properti Livewire publik bisa diubah dari peramban.
        if ($this->bulan !== null) {
            $bulanan = app(CateringTimeline::class)->forMonth($this->bulan);

            return [
                'bulanan' => $bulanan,
                'tautan' => [
                    'sebelum' => static::getUrl(['bulan' => $bulanan['sebelum']]),
                    'sesudah' => static::getUrl(['bulan' => $bulanan['sesudah']]),
                    'bulan_ini' => static::getUrl(['bulan' => $ini]),
                    'harian' => static::getUrl(['tanggal' => $bulanan['bulan'] === $ini ? today()->toDateString() : $bulanan['bulan'].'-01']),
                    'bulanan' => static::getUrl(['bulan' => $bulanan['bulan']]),
                ],
                'keHari' => fn (string $iso) => static::getUrl(['tanggal' => $iso]),
            ];
        }

        // Penjagaan tanggalnya milik BallroomTimeline — dipanggil, tidak disalin.
        $tanggal = BallroomTimeline::tanggal($this->tanggal);

        return [
            'timeline' => app(CateringTimeline::class)->forDate($tanggal),
            'tautan' => [
                'kemarin' => static::getUrl(['tanggal' => BallroomTimeline::geser($tanggal, -1)]),
                'besok' => static::getUrl(['tanggal' => BallroomTimeline::geser($tanggal, 1)]),
                'hari_ini' => static::getUrl(),
                'aksi' => static::getUrl(),
                'harian' => static::getUrl(['tanggal' => $tanggal]),
                'bulanan' => static::getUrl(['bulan' => substr($tanggal, 0, 7)]),
            ],
        ];
    }
}
