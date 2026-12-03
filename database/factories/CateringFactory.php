<?php

namespace Database\Factories;

use App\Models\Catering;
use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Catering>
 */
class CateringFactory extends Factory
{
    // Jauh di atas nomor yang dibuat NumberSequence dalam test, supaya baris
    // factory tidak menabrak UCR-1, UCR-2 yang dibuat CateringWriter.
    private static int $numberSeed = 900000;

    public function configure(): static
    {
        return $this->afterMaking(function (Catering $catering) {
            $catering->offsetUnset('client_name');
        });
    }

    public function definition(): array
    {
        return [
            'catering_number' => Catering::NUMBER_PREFIX.(++static::$numberSeed),
            'event_date' => '2026-12-24',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            // `client_name` boleh dikirim test sebagai jalan pintas: klien
            // dengan nama itu dipakai (atau dibuat), lalu kuncinya dibuang di
            // configure(). Kolom client_name sendiri sudah tidak ada.
            'client_id' => fn (array $a) => isset($a['client_name'])
                ? Client::firstOrCreate(['name' => $a['client_name']])->id
                : Client::factory(),
            'contact_person' => null,
            'phone' => null,
            'email' => null,
            'location' => 'Jl. Medan Merdeka Timur No. 1, Jakarta',
            'pax' => 100,
            'pax_max' => null,
            'pic_id' => User::factory(),
            'status' => null,
            'remark' => null,
            'version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'created_by' => User::factory(),
        ];
    }
}
