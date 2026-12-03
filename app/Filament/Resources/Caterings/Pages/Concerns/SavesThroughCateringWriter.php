<?php

namespace App\Filament\Resources\Caterings\Pages\Concerns;

use App\Exceptions\InvalidCateringException;
use App\Filament\Resources\Reservations\Concerns\HasVisibleCancelAction;
use App\Support\CateringInput;
use Illuminate\Validation\ValidationException;

/**
 * Yang sama di Create dan Edit catering — satu tempat, bukan dua salinan yang
 * berangsur berbeda (pelajaran ChecksAreaConflicts, aturan #12).
 */
trait SavesThroughCateringWriter
{
    use HasVisibleCancelAction;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return CateringInput::normalize($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return CateringInput::normalize($data);
    }

    /**
     * Penolakan writer yang lolos dari validasi form ditampilkan di kolomnya
     * sendiri, bukan sebagai halaman error.
     */
    protected function tolakDariWriter(InvalidCateringException $e): never
    {
        throw ValidationException::withMessages(['data.'.$e->kolom => $e->getMessage()]);
    }

    protected function tolakKonfirmasi(): never
    {
        throw ValidationException::withMessages([
            'data.status' => 'Anda tidak punya hak untuk menetapkan status CONFIRMED.',
        ]);
    }
}
