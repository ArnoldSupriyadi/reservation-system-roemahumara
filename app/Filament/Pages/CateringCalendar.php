<?php

namespace App\Filament\Pages;

use App\Enums\Ability;
use App\Services\BallroomTimeline;
use App\Services\CateringTimeline;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Kalender catering satu hari untuk staf, di /cms/catering-calendar.
 *
 * Perhitungan di CateringTimeline, gambar di catering.timeline — keduanya
 * dipakai juga /kalender-ucr. Untuk MEMBACA; penyuntingan lewat form catering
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

    /** Ability, bukan nama role (aturan #3). */
    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::ViewCatering->value) ?? false;
    }

    public function mount(): void
    {
        $this->tanggal = BallroomTimeline::tanggal(request()->query('tanggal'));
    }

    protected function getViewData(): array
    {
        // Dinormalkan lagi: properti Livewire publik bisa diubah dari peramban.
        // Penjagaan tanggalnya milik BallroomTimeline — dipanggil, tidak disalin.
        $tanggal = BallroomTimeline::tanggal($this->tanggal);

        return [
            'timeline' => app(CateringTimeline::class)->forDate($tanggal),
            'tautan' => [
                'kemarin' => static::getUrl(['tanggal' => BallroomTimeline::geser($tanggal, -1)]),
                'besok' => static::getUrl(['tanggal' => BallroomTimeline::geser($tanggal, 1)]),
                'hari_ini' => static::getUrl(),
                'aksi' => static::getUrl(),
            ],
        ];
    }
}
