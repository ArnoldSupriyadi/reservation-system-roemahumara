<?php

namespace App\Support;

/**
 * Bersihkan data klien sebelum disimpan — aturan telepon dan email yang sama
 * dengan reservasi dan catering (ReservationInput), bukan salinan.
 */
class ClientInput
{
    public static function normalize(array $data): array
    {
        $data = ReservationInput::normalize($data);

        foreach (['name', 'contact_person', 'address'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = ReservationInput::teks($data[$key]);
            }
        }

        return $data;
    }
}
