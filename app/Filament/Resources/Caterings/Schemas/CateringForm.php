<?php

namespace App\Filament\Resources\Caterings\Schemas;

use App\Enums\Ability;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Clients\Schemas\ClientForm;
use App\Filament\Resources\Reservations\Schemas\ReservationForm;
use App\Models\Catering;
use App\Models\Client;
use App\Models\User;
use App\Support\ClientInput;
use App\Support\Jam;
use App\Support\TimeInput;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * Form catering, satu skema untuk Create dan Edit — satu halaman, tiga bagian,
 * bukan wizard.
 *
 * Kolom jam meniru form reservasi (TextInput, "10.00-12.00" terpecah sendiri,
 * gema "Dibaca …"), memakai TimeInput dan Jam yang sama. Bedanya satu dan
 * disengaja: TIDAK ada batas jam operasional — catering di luar venue bisa
 * mulai 06:00.
 */
class CateringForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Jadwal')
                ->columns(3)
                ->columnSpanFull()
                ->schema(self::jadwal()),

            Section::make('Klien')
                ->columns(2)
                ->columnSpanFull()
                ->schema(self::klien()),

            Section::make('Menu dan Catatan')
                ->columns(2)
                ->columnSpanFull()
                ->schema(self::menuDanCatatan()),

            Hidden::make('idempotency_key')
                ->default(fn () => (string) Str::uuid())
                ->dehydrated(),
        ]);
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    private static function jadwal(): array
    {
        return [
            DatePicker::make('event_date')
                ->label('Tanggal')
                ->required()
                ->native(false)
                ->displayFormat('d/m/Y'),

            TextInput::make('start_time')
                ->label('Jam mulai')
                ->required()
                ->maxLength(20)
                ->placeholder('10.00')
                ->datalist(self::saranJam())
                ->live(onBlur: true)
                ->hint(fn (?string $state) => self::gemaJamMulai($state))
                ->hintColor(fn (?string $state) => self::gemaJamMulai($state) === 'Tidak dikenali' ? 'danger' : 'gray')
                ->helperText('Boleh 10, 10.00, atau 10:00. Menulis 10.00-12.00 di sini akan otomatis terpecah.')
                ->rules([
                    fn (): Closure => function (string $attribute, $value, Closure $fail) {
                        $split = TimeInput::split($value);

                        if ($split['start'] === null) {
                            $fail('Jam mulai tidak dikenali. Contoh yang benar: 10, 10.00, atau 10:00.');

                            return;
                        }

                        if ($split['end'] !== null && $split['end'] <= $split['start']) {
                            $fail('Jam selesai harus lebih lambat daripada jam mulai.');
                        }
                    },
                ]),

            Toggle::make('has_end_time')
                ->label('Sampai jam tertentu')
                ->dehydrated(false)
                ->live()
                ->afterStateHydrated(fn (Toggle $component, $record) => $component->state(filled($record?->end_time)))
                ->afterStateUpdated(function (bool $state, callable $set) {
                    if (! $state) {
                        $set('end_time', null);
                    }
                }),

            TextInput::make('end_time')
                ->label('Jam selesai')
                ->maxLength(20)
                ->placeholder('12.00')
                ->datalist(self::saranJam())
                ->live(onBlur: true)
                ->hint(fn (?string $state) => self::gemaJamSelesai($state))
                ->visible(fn (callable $get) => (bool) $get('has_end_time'))
                ->rules([
                    fn (callable $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                        $end = TimeInput::normalize($value);

                        if ($end === null) {
                            $fail('Jam selesai tidak dikenali. Contoh yang benar: 12, 12.00, atau 12:00.');

                            return;
                        }

                        $start = TimeInput::split($get('start_time'))['start'];

                        if ($start !== null && $end <= $start) {
                            $fail('Jam selesai harus lebih lambat daripada jam mulai.');
                        }
                    },
                ]),
        ];
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    private static function klien(): array
    {
        return [
            /*
             * Klien dari master /cms/clients. Memilihnya menyalin kontak bawaan
             * klien ke pesanan ini — kontak tetap bisa diubah per pesanan tanpa
             * mengubah data klien (pilihan a, 2026-12-04). Lokasi hanya diisi
             * kalau masih kosong: tempat acara bisa berbeda dari alamat klien.
             */
            Select::make('client_id')
                ->label('Klien')
                ->required()
                ->searchable()
                ->preload()
                ->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))
                ->live()
                ->afterStateUpdated(fn ($state, Set $set, Get $get) => self::salinKontak(Client::find($state), $set, $get))
                ->createOptionForm(ClientForm::fields())
                ->createOptionModalHeading('Klien baru')
                ->createOptionUsing(fn (array $data): int => Client::create(ClientInput::normalize($data))->getKey())
                // Filament tidak memanggil afterStateUpdated untuk opsi yang baru
                // dibuat; kontaknya disalin di sini supaya perilakunya sama.
                ->createOptionAction(fn (Action $action) => $action
                    ->label('Klien baru')
                    ->after(fn (Set $set, Get $get) => self::salinKontak(Client::find($get('client_id')), $set, $get))),

            TextInput::make('contact_person')
                ->label('Kontak')
                ->maxLength(150),

            TextInput::make('phone')
                ->label('Telepon')
                ->tel()
                ->maxLength(30),

            TextInput::make('email')
                ->label('Email')
                ->email()
                ->maxLength(150),

            Textarea::make('location')
                ->label('Lokasi')
                ->required()
                ->rows(2)
                ->columnSpanFull(),

            Select::make('pic_id')
                ->label('PIC')
                ->required()
                ->searchable()
                ->preload()
                ->options(fn () => User::query()->active()->orderBy('name')->pluck('name', 'id')),

            Select::make('status')
                ->label('Status')
                ->options(fn (?Catering $record) => self::statusOptions($record))
                ->placeholder('Belum ditentukan')
                ->helperText(fn () => self::canConfirm()
                    ? null
                    : 'Anda tidak punya hak untuk menetapkan CONFIRMED.'),
        ];
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    private static function menuDanCatatan(): array
    {
        return [
            TextInput::make('pax')
                ->label('Pax')
                ->required()
                ->numeric()
                ->minValue(1)
                ->live(onBlur: true)
                ->helperText('Kalau jumlahnya masih perkiraan, isi angka terendah di sini dan angka tertingginya di kolom sebelah.'),

            TextInput::make('pax_max')
                ->label('Pax maksimal')
                ->numeric()
                ->minValue(1)
                ->live(onBlur: true)
                ->gt('pax')
                ->validationMessages(['gt' => 'Pax maksimal harus lebih besar daripada pax.'])
                ->helperText('Opsional. Kosongkan kalau jumlahnya sudah pasti.'),

            // Bernama menu_items, BUKAN nama relasi: penulisan pivot harus
            // lewat CateringWriter, di dalam transaksinya (aturan #15).
            Repeater::make('menu_items')
                ->label('Menu')
                ->dehydrated()
                ->default([])
                ->addActionLabel('Tambah menu')
                ->columns(3)
                ->columnSpanFull()
                ->schema([
                    Select::make('menu_id')
                        ->label('Menu')
                        ->required()
                        ->searchable()
                        ->columnSpan(2)
                        ->options(fn () => ReservationForm::menuOptions()),

                    // Batas ATAS pax: dapur menyiapkan untuk jumlah terbanyak.
                    TextInput::make('pax')
                        ->label('Porsi')
                        ->required()
                        ->numeric()
                        ->minValue(1)
                        ->default(fn (callable $get) => max(
                            (int) $get('../../pax'),
                            (int) $get('../../pax_max'),
                        ) ?: null),

                    Textarea::make('remark')
                        ->label('Catatan untuk dapur')
                        ->rows(1)
                        ->columnSpanFull(),
                ]),

            // Aturan #4: remark tampil utuh di mana pun.
            Textarea::make('remark')
                ->label('Remark')
                ->rows(3)
                ->columnSpanFull(),
        ];
    }

    /** Kontak bawaan klien → kolom pesanan. Lokasi hanya kalau masih kosong. */
    private static function salinKontak(?Client $klien, Set $set, Get $get): void
    {
        if ($klien === null) {
            return;
        }

        $set('contact_person', $klien->contact_person);
        $set('phone', $klien->phone);
        $set('email', $klien->email);

        if (blank($get('location')) && filled($klien->address)) {
            $set('location', $klien->address);
        }
    }

    /** Saran per jam sepanjang hari — catering tidak dibatasi jam venue. */
    private static function saranJam(): array
    {
        return array_map(fn (int $jam) => sprintf('%02d:00', $jam), range(0, 23));
    }

    private static function gemaJamMulai(?string $state): ?string
    {
        if (blank($state)) {
            return null;
        }

        $split = TimeInput::split($state);

        if ($split['start'] === null) {
            return 'Tidak dikenali';
        }

        return 'Dibaca '.$split['start'].($split['end'] !== null ? '–'.$split['end'] : '');
    }

    private static function gemaJamSelesai(?string $state): ?string
    {
        if (blank($state)) {
            return null;
        }

        $jam = Jam::dari($state);

        return $jam === null ? 'Tidak dikenali' : "Dibaca {$jam}";
    }

    private static function canConfirm(): bool
    {
        return auth()->user()?->can(Ability::ConfirmCatering->value) ?? false;
    }

    /**
     * CONFIRMED hanya ditawarkan kepada pemilik catering.confirm — kenyamanan
     * UI; penegakan sebenarnya di CreateCatering dan EditCatering.
     *
     * Catering yang SUDAH CONFIRMED tetap menampilkan pilihannya kepada yang
     * tidak berhak: tanpa itu Select menolak nilainya sendiri, dan staf tidak
     * bisa menyimpan perubahan remark pada pesanan yang sudah dikonfirmasi.
     *
     * @return array<string, string>
     */
    private static function statusOptions(?Catering $record): array
    {
        $options = [ReservationStatus::Tentative->value => ReservationStatus::Tentative->label()];

        if (self::canConfirm() || $record?->status === ReservationStatus::Confirmed) {
            $options[ReservationStatus::Confirmed->value] = ReservationStatus::Confirmed->label();
        }

        $options[ReservationStatus::Cancelled->value] = ReservationStatus::Cancelled->label();

        return $options;
    }
}
