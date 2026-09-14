<?php

namespace App\Filament\Pages;

use App\Enums\Ability;
use App\Services\BallroomTimeline;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Kalender ballroom satu hari untuk staf, di /cms/ballroom-calendar.
 *
 * Perhitungannya di BallroomTimeline dan gambarnya di ballroom.timeline —
 * keduanya dipakai juga halaman publik /ballroom. Halaman ini hanya memilih
 * tanggal dan menyusun tautan navigasinya.
 *
 * Untuk MEMBACA. Penyuntingan tetap lewat form reservasi, yang memegang seluruh
 * penjagaan (aturan #5, #12, #16, #18, #20); blok hanya menaut ke reservasinya.
 */
class BallroomCalendar extends Page
{
    protected string $view = 'filament.pages.ballroom-calendar';

    protected static ?string $title = 'Kalender Ballroom';

    protected static ?string $navigationLabel = 'Kalender ballroom';

    protected static ?string $slug = 'ballroom-calendar';

    protected static string | UnitEnum | null $navigationGroup = 'Reservasi';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-view-columns';

    protected static ?int $navigationSort = 3;

    public string $tanggal = '';

    /**
     * Ability, bukan nama role (aturan #3). Tanpa ini, role yang sengaja dibuat
     * tanpa hak lihat reservasi tetap membaca nama tamu dan remark di sini.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::ViewReservation->value) ?? false;
    }

    public function mount(): void
    {
        $this->tanggal = BallroomTimeline::tanggal(request()->query('tanggal'));
    }

    protected function getViewData(): array
    {
        // Dinormalkan lagi: properti Livewire publik bisa diubah dari peramban.
        $tanggal = BallroomTimeline::tanggal($this->tanggal);

        return [
            'timeline' => app(BallroomTimeline::class)->forDate($tanggal),
            'tautan' => [
                'kemarin' => static::getUrl(['tanggal' => BallroomTimeline::geser($tanggal, -1)]),
                'besok' => static::getUrl(['tanggal' => BallroomTimeline::geser($tanggal, 1)]),
                'hari_ini' => static::getUrl(),
                'aksi' => static::getUrl(),
            ],
        ];
    }
}
