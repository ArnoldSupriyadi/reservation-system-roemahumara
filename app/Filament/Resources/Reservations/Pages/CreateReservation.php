<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Enums\ReservationStatus;
use App\Exceptions\DuplicateReservationException;
use App\Filament\Resources\Reservations\Concerns\ChecksAreaConflicts;
use App\Filament\Resources\Reservations\Concerns\ChecksCleaningBuffer;
use App\Filament\Resources\Reservations\Concerns\HasVisibleCancelAction;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Reservations\Schemas\ReservationForm;
use App\Models\Reservation;
use App\Services\ReservationWriter;
use App\Support\ReservationInput;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateReservation extends CreateRecord
{
    use ChecksAreaConflicts;
    use ChecksCleaningBuffer;
    use HasVisibleCancelAction;
    // Dialiaskan: getWizardComponent() milik trait, jadi parent:: tidak bisa
    // menjangkaunya. Versi bawaannya dipanggil lewat wizardBawaan().
    use HasWizard {
        getWizardComponent as protected wizardBawaan;
    }

    protected static string $resource = ReservationResource::class;

    /**
     * Tombol "Sebelumnya" terlihat sebagai tombol: amber bergaris tepi.
     *
     * Bawaan Filament abu-abu tanpa garis tepi, dan di samping "Berikutnya" yang
     * amber penuh ia tidak terbaca sebagai tombol. Warna yang sama dengan
     * "Berikutnya" (bergaris, bukan penuh) membuat keduanya terbaca sebagai
     * pasangan navigasi, dibedakan dari Batal yang merah.
     */
    public function getWizardComponent(): Component
    {
        /** @var Wizard $wizard */
        $wizard = $this->wizardBawaan();

        return $wizard->previousAction(fn (Action $action): Action => $action
            ->color('primary')
            ->outlined());
    }

    /**
     * Tiga langkah berurutan (tidak skippable): melompat ke langkah 3 lalu Simpan
     * membawa kembali error yang tersembunyi di langkah lain.
     *
     * Tiap aturan diperiksa saat "Berikutnya" DI LANGKAH TEMPAT KOLOMNYA — Filament
     * tidak kembali sendiri ke langkah yang error. Pemeriksaan saat Simpan
     * (handleRecordCreation) dan ReservationWriter tetap berjalan.
     *
     * Isi langkahnya diambil dari ReservationForm — sumber yang sama dengan tiga
     * bagian di halaman Edit.
     */
    public function getSteps(): array
    {
        return [
            Step::make('Jadwal & tempat')
                ->columns(2)
                ->schema([...ReservationForm::jadwalDanTempat(), ...ReservationForm::tersembunyi()])
                ->afterValidation(fn () => $this->periksaLangkahJadwal()),

            Step::make('Tamu')
                ->columns(2)
                ->schema(ReservationForm::tamu())
                ->afterValidation(fn () => $this->periksaLangkahTamu()),

            Step::make('Menu & catatan')
                ->description(ReservationForm::KETERANGAN_MENU)
                ->schema([...ReservationForm::menuDanCatatan(), ...ReservationForm::ringkasan()]),
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ReservationInput::normalize($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $this->guardConfirmedStatus($data);
        // Aturan keras dulu (aturan #20), baru aturan lunak (aturan #12).
        $this->requireCleaningBuffer($data);
        $this->requireRemarkWhenAreaConflicts($data);

        $key = $data['idempotency_key'] ?? (string) Str::uuid();
        unset($data['idempotency_key']);

        try {
            $reservation = app(ReservationWriter::class)->create($data, $key, auth()->user());
        } catch (DuplicateReservationException $e) {
            $this->throwDuplicateError($e);
        }

        $this->warnAboutConflicts($data, $reservation->id);

        return $reservation;
    }

    /**
     * Aturan keras dulu (#20), baru peringatan lunak (#12) — urutan yang sama
     * dengan handleRecordCreation(). Jam operasional sudah ditangani aturan field
     * start_time/end_time lewat validasi langkah.
     *
     * Nama tamu belum diisi di sini, jadi pengecualian duplikat belum bekerja:
     * kembaran persis di ballroom tertahan dengan pesan JEDA (yang menyebut tamu
     * penghalangnya). Disadari dan diterima — spec v4 bagian 4.3.
     */
    private function periksaLangkahJadwal(): void
    {
        $data = $this->dataTernormalkan();

        $this->requireCleaningBuffer($data);
        $this->warnAboutConflictsBeforeRemark($data);
    }

    private function periksaLangkahTamu(): void
    {
        $existing = app(ReservationWriter::class)->findDuplicate($this->dataTernormalkan());

        if ($existing !== null) {
            throw ValidationException::withMessages(['data.guest_name' => $this->pesanDuplikat($existing)]);
        }
    }

    /**
     * Data form yang sudah dinormalkan SEPERTI saat disimpan — "12.00-15.00" baru
     * terpecah jadi dua jam di sini. Memeriksa state mentah membaca jam yang salah.
     *
     * guest_name dijamin string: di langkah 1 kolomnya belum diisi, normalize()
     * menjadikannya null, dan findDuplicate() — yang dipanggil pengecualian
     * duplikat di kedua trait — menjalankan trim() atasnya.
     */
    private function dataTernormalkan(): array
    {
        $data = ReservationInput::normalize($this->data ?? []);
        $data['guest_name'] ??= '';

        return $data;
    }

    private function guardConfirmedStatus(array $data): void
    {
        if (($data['status'] ?? null) !== ReservationStatus::Confirmed->value) {
            return;
        }

        if (auth()->user()?->can('confirm', Reservation::class)) {
            return;
        }

        throw ValidationException::withMessages([
            'data.status' => 'Hanya admin yang boleh menetapkan status CONFIRMED.',
        ]);
    }

    private function throwDuplicateError(DuplicateReservationException $e): never
    {
        throw ValidationException::withMessages(['data.guest_name' => $this->pesanDuplikat($e->existing())]);
    }

    /** Dirakit satu tempat: dipakai saat Simpan dan saat "Berikutnya" di langkah 2. */
    private function pesanDuplikat(?Reservation $existing): string
    {
        return $existing
            ? sprintf(
                'Sudah ada reservasi atas nama %s pada %s jam %s.',
                $existing->guest_name,
                $existing->reservation_date->format('d/m/Y'),
                (string) $existing->start_time
            )
            : 'Reservasi dengan tanggal, nama, dan jam mulai yang sama sudah ada.';
    }
}
