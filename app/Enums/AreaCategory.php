<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Pengelompokan area untuk staf: restoran atau ballroom.
 *
 * Disimpan sebagai VARCHAR di areas.category, BUKAN ENUM MySQL — ENUM menuntut
 * ALTER TABLE setiap kali nilai bertambah dan diam-diam jadi VARCHAR kalau
 * diubah lewat ->change() (aturan #19).
 *
 * TIDAK menentukan jeda bersih-bersih. Jeda tetap dari
 * areas.cleaning_buffer_minutes (aturan #20); jangan menurunkannya dari sini.
 */
enum AreaCategory: string implements HasColor, HasLabel
{
    case Restaurant = 'restaurant';
    case Ballroom = 'ballroom';

    public function getLabel(): string
    {
        return match ($this) {
            self::Restaurant => 'Restaurant',
            self::Ballroom => 'Ballroom',
        };
    }

    /**
     * Bukan success/warning/danger: warna itu sudah dipakai status reservasi,
     * dan kategori yang berwarna sama dengan status akan terbaca sebagai status.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::Restaurant => 'info',
            self::Ballroom => 'primary',
        };
    }
}
