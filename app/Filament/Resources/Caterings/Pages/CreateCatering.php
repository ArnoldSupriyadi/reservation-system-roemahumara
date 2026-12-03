<?php

namespace App\Filament\Resources\Caterings\Pages;

use App\Enums\ReservationStatus;
use App\Exceptions\InvalidCateringException;
use App\Filament\Resources\Caterings\CateringResource;
use App\Filament\Resources\Caterings\Pages\Concerns\SavesThroughCateringWriter;
use App\Models\Catering;
use App\Services\CateringWriter;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CreateCatering extends CreateRecord
{
    use SavesThroughCateringWriter;

    protected static string $resource = CateringResource::class;

    protected static ?string $title = 'Tambah catering';

    /** Wajib lewat CateringWriter: nomor UCR, idempotency, menu dalam transaksi. */
    protected function handleRecordCreation(array $data): Model
    {
        if (($data['status'] ?? null) === ReservationStatus::Confirmed->value
            && ! auth()->user()?->can('confirm', Catering::class)) {
            $this->tolakKonfirmasi();
        }

        $key = $data['idempotency_key'] ?? (string) Str::uuid();
        unset($data['idempotency_key']);

        try {
            return app(CateringWriter::class)->create($data, $key, auth()->user());
        } catch (InvalidCateringException $e) {
            $this->tolakDariWriter($e);
        }
    }
}
