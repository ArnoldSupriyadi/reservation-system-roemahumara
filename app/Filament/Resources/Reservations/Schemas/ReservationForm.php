<?php

namespace App\Filament\Resources\Reservations\Schemas;

use App\Enums\Ability;
use App\Enums\AreaCategory;
use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\EventType;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Jam;
use App\Support\TimeInput;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class ReservationForm
{
    /**
     * Gambar yang dirender saat areanya sudah dipilih tapi belum difoto.
     *
     * Tinggal di public/, bukan di storage/: storage/ di-exclude dari rsync
     * deploy, jadi placeholder yang tinggal di sana akan hilang saat server
     * dipasang ulang — dan berubah jadi ikon gambar rusak yang ia ada untuk
     * mencegahnya.
     */
    private const PLACEHOLDER = 'img/no-image.svg';

    /**
     * Keterangan bagian menu, dipakai bagian Edit dan langkah wizard yang sama.
     */
    public const KETERANGAN_MENU = 'Menu opsional. Jumlah porsi tiap item boleh berbeda dari jumlah tamu.';

    /**
     * Dipakai halaman Edit (dan sebagai form resource). Tiga bagian berurutan
     * dengan isi yang SAMA dengan langkah wizard di CreateReservation — yang
     * berbeda hanya wadahnya, bukan isi atau aturannya (spec v4 bagian 2.6).
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Jadwal & tempat')->columns(2)->schema(self::jadwalDanTempat()),
            Section::make('Tamu')->columns(2)->schema(self::tamu()),
            Section::make('Menu & catatan')->description(self::KETERANGAN_MENU)->schema(self::menuDanCatatan()),
            ...self::tersembunyi(),
        ]);
    }

    /**
     * Kelompok 1: kapan dan di mana.
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function jadwalDanTempat(): array
    {
        return [
            DatePicker::make('reservation_date')
                ->label('Tanggal')
                ->required()
                ->native(false)
                ->displayFormat('d/m/Y'),

            /*
             * Penyaring, bukan isian. Kategori reservasi TIDAK disimpan —
             * ia selalu dibaca dari areanya (aturan #21) — jadi field ini
             * dehydrated(false). Awalnya kosong, bukan Restaurant: bawaan
             * Restaurant membuat reservasi ballroom yang tergesa-gesa lebih
             * mudah salah area.
             */
            ToggleButtons::make('kategori')
                ->label('Kategori')
                ->options(AreaCategory::class)
                ->inline()
                ->live()
                ->dehydrated(false)
                ->afterStateHydrated(function (ToggleButtons $component, ?Reservation $record): void {
                    $component->state($record?->area?->category?->value);
                })
                // $state berupa enum AreaCategory, bukan string: Filament
                // meng-cast state field yang opsinya enum. Semua perbandingan
                // lewat nilaiKategori(), supaya enum tidak dibandingkan dengan
                // string dan diam-diam selalu dianggap berbeda.
                ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                    $area = self::cariArea($get('area_id'));

                    if ($area !== null && $area->category?->value !== self::nilaiKategori($state)) {
                        $set('area_id', null);
                    }
                }),

            // Wajib. Area yang kosong membuat ConflictChecker melewati
            // baris ini sepenuhnya, sehingga kewajiban menjelaskan bentrok
            // di Remark bisa dihindari hanya dengan tidak mengisi area.
            //
            // ->live() ada demi pratinjau foto di bawahnya: tanpa itu
            // fotonya baru berganti setelah form dikirim, yang berarti
            // tidak pernah berguna sebagai panduan saat memilih.
            //
            // Terkunci sampai kategori dipilih. Filament v5 tetap menyimpan
            // field disabled, dan afterStateUpdated di bawah mengisi kategori
            // dari area, sehingga isian lewat kode (test, dan apa pun yang
            // mengisi area_id langsung) tetap konsisten.
            Select::make('area_id')
                ->label('Area')
                ->required()
                ->live()
                ->disabled(fn (Get $get): bool => blank($get('kategori')))
                ->hint(fn (Get $get): ?string => blank($get('kategori')) ? 'Pilih kategori dulu' : null)
                ->options(fn (Get $get): array => blank($get('kategori'))
                    ? []
                    : Area::query()->active()->inCategory(self::nilaiKategori($get('kategori')))->orderBy('id')->pluck('name', 'id')->all())
                ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                    $kategori = self::cariArea($state)?->category?->value;

                    if ($kategori !== null && self::nilaiKategori($get('kategori')) !== $kategori) {
                        $set('kategori', $kategori);
                    }
                }),

            /*
             * Panduan visual, bukan isian.
             *
             * Staf yang belum hafal ruangan sering ragu antara FOYE dan
             * KORIDOR; fotonya menjawab itu tanpa harus meninggalkan
             * form. Sengaja hanya di CMS — kalender publik tidak
             * menampilkannya sama sekali (aturan #10).
             *
             * Areanya sudah dipilih tapi belum ada fotonya: yang
             * muncul placeholder bertulisan "No image", bukan ruang
             * kosong. Yang TIDAK boleh terjadi adalah merender <img>
             * dengan src kosong atau src yang menunjuk berkas hilang —
             * peramban menampilkan keduanya sebagai ikon gambar rusak,
             * dan staf membacanya sebagai "sistemnya error", bukan
             * "areanya belum difoto". Placeholder mengatakannya.
             *
             * Sebelum ada area yang dipilih, tidak ada apa-apa sama
             * sekali: placeholder menjawab "mana fotonya?", dan
             * pertanyaan itu belum ada.
             *
             * Tingginya dipatok supaya foto potret tidak mendorong
             * tombol Simpan jauh ke bawah layar.
             */
            View::make('filament.area-photo')
                ->viewData(fn (Get $get): array => [
                    'url' => self::fotoArea($get('area_id')) ?? asset(self::PLACEHOLDER),
                    'adaFoto' => self::fotoArea($get('area_id')) !== null,
                ])
                ->visible(fn (Get $get): bool => filled($get('area_id')))
                ->columnSpanFull(),

            TextInput::make('start_time')
                ->label('Jam mulai')
                ->required()
                /*
                 * Pesan jeda bersih-bersih tampil sebagai daftar, satu butir per
                 * acara penghalang, dengan bagian penting ditebalkan.
                 *
                 * HTML diizinkan HANYA karena setiap pesan di kolom ini aman:
                 * CleaningBufferViolation::html() meng-escape nama tamu dan semua
                 * nilainya, dan pesan aturan jam di bawah hanya berisi jam yang
                 * sudah dinormalkan. Menambah pesan yang memuat isian pengguna ke
                 * kolom ini wajib di-escape juga.
                 */
                ->allowHtmlValidationMessages()
                ->showAllValidationMessages()
                ->maxLength(20)
                ->placeholder('11.00')
                /*
                 * Daftar saran, bukan pilihan tertutup.
                 *
                 * Sengaja TIDAK diganti TimePicker. Kolom ini menerima
                 * "12.00-15.00" dan memecahnya sendiri jadi dua kolom —
                 * kemampuan yang hilang begitu diganti komponen pemilih
                 * waktu, dan yang dipakai staf saat mencatat sambil
                 * menerima telepon. TimePicker bawaannya juga native,
                 * yang berarti <input type="time"> dan ditampilkan
                 * browser menurut locale sistem: di komputer berlocale
                 * Amerika kotaknya berbunyi 07:00 PM, dan test tidak
                 * bisa menangkapnya karena itu terjadi di peramban.
                 */
                ->datalist(self::saranJam())
                // Menggemakan hasil bacaan begitu kursor pindah. Salah
                // ketik ketahuan di kolomnya sendiri, bukan setelah
                // seluruh formulir diisi dan tombol Simpan ditekan.
                ->live(onBlur: true)
                ->hint(fn (?string $state) => self::gemaJamMulai($state))
                ->hintColor(fn (?string $state) => self::gemaBermasalah(self::gemaJamMulai($state)) ? 'danger' : 'gray')
                ->helperText(fn () => 'Boleh 11, 11.00, atau 11:00. Menulis 12.00-15.00 di sini akan otomatis terpecah. '
                    .'Jam venue '.Jam::buka().'–'.Jam::tutup().'.')
                ->rules([
                    fn (): Closure => function (string $attribute, $value, Closure $fail) {
                        $split = TimeInput::split($value);

                        if ($split['start'] === null) {
                            $fail('Jam mulai tidak dikenali. Contoh yang benar: 11, 11.00, atau 11:00.');

                            return;
                        }

                        if ($split['end'] !== null && $split['end'] <= $split['start']) {
                            $fail('Pada rentang yang diketik di sini, jam selesai harus lebih lambat daripada jam mulai.');

                            return;
                        }

                        // Kedua ujung rentang yang diketik di kolom ini
                        // ikut diperiksa: kalau hanya jam mulainya,
                        // "20.00-23.00" akan lolos dari sini dan baru
                        // ditolak ReservationWriter dengan pesan yang
                        // jauh lebih kaku.
                        foreach (['start' => 'Jam mulai', 'end' => 'Jam selesai'] as $ujung => $label) {
                            $jam = Jam::dari($split[$ujung]);

                            if ($jam?->diLuarJamOperasional()) {
                                $fail("{$label} {$jam} di luar jam operasional ".Jam::buka().'–'.Jam::tutup().'.');

                                return;
                            }
                        }
                    },
                ]),

            Toggle::make('has_end_time')
                ->label('Sampai jam tertentu')
                ->dehydrated(false)
                ->live()
                ->afterStateHydrated(fn (Toggle $component, $state, $record) => $component->state(filled($record?->end_time)))
                ->afterStateUpdated(function (bool $state, callable $set) {
                    if (! $state) {
                        $set('end_time', null);
                    }
                }),

            TextInput::make('end_time')
                ->label('Jam selesai')
                ->maxLength(20)
                ->placeholder('15.00')
                ->datalist(self::saranJam())
                ->live(onBlur: true)
                ->hint(fn (?string $state) => self::gemaJamSelesai($state))
                ->hintColor(fn (?string $state) => self::gemaBermasalah(self::gemaJamSelesai($state)) ? 'danger' : 'gray')
                ->visible(fn (callable $get) => (bool) $get('has_end_time'))
                ->rules([
                    fn (callable $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                        $end = TimeInput::normalize($value);

                        if ($end === null) {
                            $fail('Jam selesai tidak dikenali. Contoh yang benar: 15, 15.00, atau 15:00.');

                            return;
                        }

                        $start = TimeInput::split($get('start_time'))['start'];

                        if ($start !== null && $end <= $start) {
                            $fail('Jam selesai harus lebih lambat daripada jam mulai.');

                            return;
                        }

                        if (Jam::dari($end)?->diLuarJamOperasional()) {
                            $fail('Jam selesai '.$end.' di luar jam operasional '.Jam::buka().'–'.Jam::tutup().'.');
                        }
                    },
                ]),

            Select::make('event_type_id')
                ->label('Event')
                ->options(fn () => EventType::query()->active()->orderBy('id')->pluck('name', 'id'))
                ->helperText('Opsional'),

            TextInput::make('pax')
                ->label('Pax')
                ->required()
                ->numeric()
                ->minValue(1)
                ->live(onBlur: true)
                ->helperText('Kalau jumlahnya masih perkiraan, isi angka terendah di sini dan angka tertingginya di kolom sebelah.'),

            /*
             * Batas atas, boleh kosong. Kosong berarti jumlahnya pasti.
             *
             * Sebelum kolom ini ada, rentang ditulis di Remark atas
             * petunjuk teks bantuan di atas. Itu membuat rentangnya jadi
             * teks bebas yang tidak bisa dijumlah maupun dicari, dan
             * tenggelam di antara catatan pembayaran yang juga tinggal
             * di Remark.
             */
            TextInput::make('pax_max')
                ->label('Sampai (opsional)')
                ->numeric()
                ->minValue(1)
                ->live(onBlur: true)
                ->placeholder('kosongkan kalau sudah pasti')
                ->helperText(fn (callable $get) => self::gemaPax($get('pax'), $get('pax_max')))
                ->rules([
                    fn (callable $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                        $bawah = (int) $get('pax');
                        $atas = (int) $value;

                        if ($atas > 0 && $bawah > 0 && $atas <= $bawah) {
                            $fail('Angka tertinggi harus lebih besar daripada Pax. Kalau jumlahnya sudah pasti, kosongkan saja kolom ini.');
                        }
                    },
                ]),
        ];
    }

    /**
     * Kelompok 2: siapa.
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function tamu(): array
    {
        return [
            // Bukan field, hanya keterangan. Namanya sengaja BUKAN
            // 'reservation_number': nomor ditetapkan NumberSequence di dalam
            // transaksi saat disimpan, jadi menawarkannya sebagai isian akan
            // mengundang pengguna menimpanya.
            //
            // Di Create nomornya belum ada dan JANGAN ditebak — duplikat yang
            // ditolak tidak membakar nomor, dan dua pembuatan bersamaan akan
            // menebak angka yang sama padahal hanya satu yang mendapatkannya.
            Placeholder::make('reservation_number_display')
                ->label('No. reservasi')
                ->columnSpanFull()
                ->content(fn (?Reservation $record) => $record?->reservation_number
                    ?? 'Dibuat otomatis setelah disimpan.'),

            TextInput::make('guest_name')
                ->label('Nama tamu')
                ->required()
                ->maxLength(150),

            TextInput::make('company')
                ->label('Company')
                ->maxLength(150)
                ->helperText('Opsional'),

            TextInput::make('phone')
                ->label('HP')
                ->required()
                ->tel()
                ->maxLength(30)
                ->placeholder('0812 3456 7890'),

            TextInput::make('email')
                ->label('Email')
                ->email()
                ->maxLength(150)
                ->helperText('Opsional'),

            Select::make('pic_id')
                ->label('PIC / Sales')
                ->required()
                ->searchable()
                ->preload()
                ->options(fn () => User::query()->active()->orderBy('name')->pluck('name', 'id')),

            Select::make('status')
                ->label('Status')
                ->options(self::statusOptions())
                ->placeholder('Belum ditentukan')
                ->helperText(fn () => self::canConfirm()
                    ? null
                    : 'Anda tidak punya hak untuk menetapkan CONFIRMED.'),
        ];
    }

    /**
     * Kelompok 3: menu dan catatan.
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function menuDanCatatan(): array
    {
        return [
            /*
             * Menu bersifat opsional dan boleh berisi banyak item, masing-masing
             * dengan jumlah porsinya sendiri.
             *
             * Kuncinya 'menu_items', bukan 'menus'. Kalau memakai nama relasinya,
             * Filament akan mencoba mengisi dan menyimpannya sendiri lewat
             * relationship handling, dan penulisan pivot lolos dari
             * ReservationWriter — melanggar aturan #5 CLAUDE.md sekaligus
             * membuat sinkronisasinya terjadi di luar transaksi.
             */
            Repeater::make('menu_items')
                ->label('Menu')
                ->dehydrated()
                ->default([])
                ->addActionLabel('Tambah menu')
                ->columns(3)
                ->itemLabel(fn (array $state) => filled($state['remark'] ?? null) ? '• ada catatan' : null)
                ->schema([
                    Select::make('menu_id')
                        ->label('Menu')
                        ->required()
                        ->searchable()
                        ->columnSpan(2)
                        // Dikelompokkan per kategori: 137 item dalam satu
                        // daftar rata tidak mungkin ditelusuri dengan mata.
                        ->options(fn () => self::menuOptions()),

                    TextInput::make('pax')
                        ->label('Porsi')
                        ->required()
                        ->numeric()
                        ->minValue(1)
                        /*
                         * Batas ATAS jumlah tamu, bukan bawah: dapur
                         * menyiapkan untuk jumlah terbanyak yang mungkin
                         * datang, karena kekurangan makanan di tengah
                         * acara lebih mahal daripada kelebihan. Tetap
                         * bisa diubah per item — minuman kerap dipesan
                         * lebih banyak daripada jumlah tamu (aturan #15).
                         */
                        ->default(fn (callable $get) => max(
                            (int) $get('../../pax'),
                            (int) $get('../../pax_max'),
                        ) ?: null),

                    // Catatan per hidangan, terpisah dari Remark
                    // reservasi. Yang ini dibaca dapur saat menyiapkan
                    // hidangan itu; digabungkan ke Remark reservasi,
                    // permintaan "tidak pedas" akan tenggelam di antara
                    // catatan soal sekat ruangan dan pembayaran.
                    Textarea::make('remark')
                        ->label('Catatan')
                        ->rows(2)
                        ->columnSpanFull()
                        ->placeholder('Tidak pedas, tanpa kacang, saus dipisah…'),
                ])
                // Satu menu tidak boleh dipesan dua kali dalam satu
                // reservasi; pivot-nya berkunci gabungan dan akan
                // menolak dengan galat SQL yang tidak menolong.
                ->distinct()
                ->columnSpanFull(),

            Textarea::make('remark')
                ->label('Remark')
                ->rows(4)
                ->columnSpanFull()
                ->helperText('Ditampilkan penuh di daftar reservasi.'),
        ];
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    public static function tersembunyi(): array
    {
        return [
            Hidden::make('idempotency_key')
                ->default(fn () => (string) Str::uuid())
                ->dehydrated(),
        ];
    }

    /**
     * Ringkasan sebelum Simpan, hanya di wizard.
     *
     * Satu teks utuh per baris, dirakit di PHP — rentang jam yang dipecah @if di
     * Blade Livewire terbelah penanda morph (aturan #18).
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function ringkasan(): array
    {
        return [
            Placeholder::make('ringkasan')
                ->label('Ringkasan')
                ->columnSpanFull()
                ->content(function (Get $get): HtmlString {
                    $jam = TimeInput::split($get('start_time'));
                    $selesai = TimeInput::normalize($get('end_time')) ?? $jam['end'];
                    $area = self::cariArea($get('area_id'));
                    $pax = (int) $get('pax_max') > 0 ? $get('pax').'–'.$get('pax_max') : $get('pax');

                    $baris = [
                        'Tanggal: '.(filled($get('reservation_date'))
                            ? CarbonImmutable::parse($get('reservation_date'))->translatedFormat('l, j F Y')
                            : '—'),
                        'Jam: '.($jam['start'] ?? '—').($selesai !== null ? '–'.$selesai : ''),
                        'Area: '.($area !== null ? $area->name.' · '.$area->category->getLabel() : '—'),
                        'Tamu: '.(filled($get('guest_name')) ? $get('guest_name') : '—'),
                        'Pax: '.(filled($pax) ? $pax : '—'),
                    ];

                    return new HtmlString(implode('<br>', array_map('e', $baris)));
                }),
        ];
    }

    /**
     * Menggemakan rentang pax yang sedang terbentuk, berikut akibatnya di dapur.
     *
     * Akibatnya ikut disebut karena itulah yang tidak terlihat dari angkanya:
     * porsi menu terisi dari batas atas, dan staf yang mengisi 10–40 sambil
     * mengira porsinya ikut 10 baru menyadarinya saat tagihan dapur datang.
     */
    private static function gemaPax(mixed $pax, mixed $paxMax): ?string
    {
        $bawah = (int) $pax;
        $atas = (int) $paxMax;

        if ($atas <= 0) {
            return 'Kosongkan kalau jumlahnya sudah pasti.';
        }

        if ($bawah <= 0 || $atas <= $bawah) {
            return null;
        }

        return "Rentang {$bawah}–{$atas} tamu. Porsi menu terisi {$atas}.";
    }

    /**
     * Jam operasional venue, jam demi jam, sebagai saran di kotak isian.
     *
     * Kedua ujungnya mengikuti config (aturan #17), jadi daftar ini tidak pernah
     * menyarankan jam yang akan ditolak validasi. Mulai dari jam buka; menit
     * ganjil seperti 11:30 tetap boleh diketik sendiri — daftar ini saran, bukan
     * pilihan tertutup.
     *
     * @return array<int, string>
     */
    private static function saranJam(): array
    {
        $saran = [];

        for ($jam = Jam::buka()->jam; $jam <= 23; $jam++) {
            $kandidat = Jam::dari(sprintf('%02d:00', $jam));

            if ($kandidat === null || $kandidat->melewatiJamTutup()) {
                break;
            }

            $saran[] = (string) $kandidat;
        }

        return $saran ?: [(string) Jam::buka()];
    }

    /**
     * "Yang saya baca dari ketikanmu adalah ini."
     *
     * Lebih menolong daripada sekadar menolak: salah ketik yang paling mahal
     * bukan yang ditolak sistem, melainkan yang diterima dengan arti lain —
     * mengetik 9 untuk maksud jam sembilan malam tersimpan sebagai 09:00 tanpa
     * ada yang keberatan. Gema ini menampakkannya sebelum disimpan.
     */
    private static function gemaJamMulai(?string $state): ?string
    {
        if (blank($state)) {
            return null;
        }

        $split = TimeInput::split($state);

        if ($split['start'] === null) {
            return 'Tidak dikenali';
        }

        foreach (['start', 'end'] as $ujung) {
            $jam = Jam::dari($split[$ujung]);

            if ($jam?->diLuarJamOperasional()) {
                return "Dibaca {$jam} — di luar jam ".Jam::buka().'–'.Jam::tutup();
            }
        }

        return $split['end'] === null
            ? "Dibaca {$split['start']}"
            : "Dibaca {$split['start']}–{$split['end']}";
    }

    private static function gemaJamSelesai(?string $state): ?string
    {
        if (blank($state)) {
            return null;
        }

        $jam = Jam::dari($state);

        if ($jam === null) {
            return 'Tidak dikenali';
        }

        return $jam->diLuarJamOperasional()
            ? "Dibaca {$jam} — di luar jam ".Jam::buka().'–'.Jam::tutup()
            : "Dibaca {$jam}";
    }

    /**
     * Gema yang menandakan ada yang salah, dipakai memilih warnanya.
     *
     * Warna saja bukan satu-satunya penanda — kalimatnya sendiri sudah
     * menjelaskan masalahnya, jadi yang tidak bisa membedakan merah dari abu-abu
     * tetap terbantu.
     */
    private static function gemaBermasalah(?string $gema): bool
    {
        return $gema !== null
            && (str_contains($gema, 'Tidak dikenali') || str_contains($gema, 'di luar jam'));
    }

    /**
     * Pilihan menu, dikelompokkan per kategori dan diurutkan menurut alur
     * hidangan — pembuka lebih dulu, minuman belakangan.
     *
     * @return array<string, array<int, string>>
     */
    private static function menuOptions(): array
    {
        return Menu::query()
            ->active()
            ->with('category:id,name')
            ->inMenuOrder()
            ->get()
            ->groupBy(fn (Menu $menu) => $menu->category?->name ?? 'Tanpa kategori')
            ->map(fn ($items) => $items->pluck('name', 'id')->all())
            ->all();
    }

    private static function canConfirm(): bool
    {
        return auth()->user()?->can(Ability::ConfirmReservation->value) ?? false;
    }

    /**
     * CONFIRMED hanya ditawarkan kepada yang punya kemampuannya. Ini
     * kenyamanan UI — penegakan sebenarnya ada di CreateReservation dan
     * EditReservation.
     *
     * Perhatikan bahwa yang dicek adalah kemampuan, bukan nama role.
     * Ketika role "manajer" dibuat lewat UI dan diberi kemampuan
     * reservation.confirm, opsi ini langsung muncul untuknya tanpa
     * perubahan kode apa pun.
     *
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [ReservationStatus::Tentative->value => 'TENTATIVE'];

        if (self::canConfirm()) {
            $options[ReservationStatus::Confirmed->value] = 'CONFIRMED';
        }

        // CANCEL tidak digerbangi kemampuan apa pun: siapa pun yang boleh
        // mengubah reservasi boleh membatalkannya. Perhatikan konsekuensinya —
        // staf tanpa reservation.confirm yang membatalkan reservasi CONFIRMED
        // tidak akan bisa mengembalikannya sendiri.
        $options[ReservationStatus::Cancelled->value] = 'CANCEL';

        return $options;
    }

    /**
     * URL foto panduan sebuah area, atau null kalau belum ada fotonya.
     *
     * Dipanggil dua kali per render — sekali oleh visible(), sekali oleh url().
     * Keduanya lookup primary key, bukan query yang tumbuh mengikuti jumlah
     * baris. Menyimpannya ke properti statis akan menahan foto lama setelah
     * staf menggantinya di tab sebelah, dengan penghematan yang tidak sepadan.
     *
     * Menerima id apa adanya dari state form: Livewire mengirimnya sebagai
     * string, dan kosongnya bisa berupa null maupun ''. blank() memperlakukan
     * keduanya sama — "belum memilih area".
     */
    private static function fotoArea(mixed $areaId): ?string
    {
        if (blank($areaId)) {
            return null;
        }

        return Area::find($areaId)?->photoUrl();
    }

    /**
     * Area dari id state form. Livewire mengirim id sebagai string, dan
     * kosongnya bisa null maupun ''.
     */
    private static function cariArea(mixed $areaId): ?Area
    {
        return blank($areaId) ? null : Area::find($areaId);
    }

    /**
     * Nilai kategori sebagai string, dari state form.
     *
     * State field Kategori bisa berupa enum AreaCategory (Filament meng-cast
     * field yang opsinya enum) maupun string (nilai yang baru di-set). Tanpa
     * penyamaan ini, perbandingan enum dengan string selalu berbeda — area yang
     * cocok ikut dikosongkan, atau kategori ditimpa berulang kali.
     */
    private static function nilaiKategori(mixed $state): ?string
    {
        if ($state instanceof AreaCategory) {
            return $state->value;
        }

        return blank($state) ? null : (string) $state;
    }
}
