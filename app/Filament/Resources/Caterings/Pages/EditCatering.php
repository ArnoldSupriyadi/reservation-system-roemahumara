<?php

namespace App\Filament\Resources\Caterings\Pages;

use App\Enums\ReservationStatus;
use App\Exceptions\InvalidCateringException;
use App\Exceptions\StaleCateringException;
use App\Filament\Resources\Caterings\CateringResource;
use App\Filament\Resources\Caterings\Pages\Concerns\SavesThroughCateringWriter;
use App\Services\CateringWriter;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCatering extends EditRecord
{
    use SavesThroughCateringWriter;

    protected static string $resource = CateringResource::class;

    /** Versi yang dilihat pengguna saat form dimuat (aturan #6). */
    public ?int $loadedVersion = null;

    public function getTitle(): string
    {
        return 'Ubah '.$this->getRecord()->catering_number.' · '.$this->getRecord()->client?->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->loadedVersion = $this->getRecord()->version;

        // Repeater sengaja tidak memakai nama relasi (aturan #15), jadi pivot
        // diisi di sini.
        $data['menu_items'] = $this->getRecord()->menus
            ->map(fn ($menu) => [
                'menu_id' => $menu->id,
                'pax' => $menu->pivot->pax,
                'remark' => $menu->pivot->remark,
            ])
            ->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Baris terhapus terjangkau lewat TrashedFilter, tapi tidak disunting:
        // writer mengabaikannya dan menyimpan akan gagal tanpa pesan yang jelas.
        if ($record->trashed()) {
            throw ValidationException::withMessages([
                'data.remark' => 'Catering ini sudah dihapus. Pulihkan dulu sebelum mengubahnya.',
            ]);
        }

        // Hanya perubahan MENJADI confirmed yang dijaga: staf tanpa hak tetap
        // boleh mengubah remark pesanan yang sudah dikonfirmasi orang lain.
        $menjadiConfirmed = ($data['status'] ?? null) === ReservationStatus::Confirmed->value
            && $record->status !== ReservationStatus::Confirmed;

        if ($menjadiConfirmed && ! auth()->user()?->can('confirm', $record)) {
            $this->tolakKonfirmasi();
        }

        unset($data['idempotency_key']);

        try {
            $updated = app(CateringWriter::class)->update(
                $record,
                $data,
                $this->loadedVersion ?? $record->version,
                auth()->user(),
            );
        } catch (StaleCateringException) {
            throw ValidationException::withMessages([
                'data.version' => 'Catering ini baru saja diubah orang lain. '
                    .'Muat ulang halaman untuk melihat perubahan terbaru.',
            ]);
        } catch (InvalidCateringException $e) {
            $this->tolakDariWriter($e);
        }

        $this->loadedVersion = $updated->version;

        return $updated;
    }
}
