<?php

namespace App\Filament\Resources\Reservations\Concerns;

use Filament\Actions\Action;

/**
 * Tombol Batal yang terlihat sebagai tombol, dipakai bersama Create dan Edit.
 *
 * Bawaan Filament abu-abu tanpa garis tepi; di samping tombol Simpan yang
 * berwarna penuh, ia tidak terbaca sebagai tombol sama sekali. Merah bergaris
 * tepi, bukan merah penuh: Batal berarti keluar tanpa menyimpan — cukup dibedakan
 * dari tombol navigasi supaya tidak tertekan tanpa sengaja, tanpa tampil
 * semencolok tombol Simpan.
 *
 * Satu trait untuk kedua halaman, bukan override di masing-masing — dua salinan
 * akan berangsur berbeda, dan tombol Batal di Create tidak lagi sama dengan di
 * Edit.
 */
trait HasVisibleCancelAction
{
    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()
            ->color('danger')
            ->outlined();
    }
}
