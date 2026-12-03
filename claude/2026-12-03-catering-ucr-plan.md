# Pencatatan Catering (UCR) — Rencana Implementasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Staf bisa mencatat pesanan catering bernomor `UCR-n` di `/cms/caterings`
dan melihatnya di kalender harian CMS serta halaman publik `/kalender-ucr`.

**Architecture:** Tabel sendiri `caterings` + pivot `catering_menu`, ditulis
hanya lewat `CateringWriter` (idempotency, optimistic lock, nomor dari
`NumberSequence('catering')`). Geometri kalender di `CateringTimeline`, dipakai
CMS dan publik lewat satu Blade `catering.timeline`. Pembagian lebar blok yang
berimpit dipindah dari `BallroomTimeline` ke kelas bersama supaya tidak
tersalin.

**Tech Stack:** PHP 8.3, Laravel 12, Filament v5.7, Livewire v4.3, MySQL 5.7,
PHPUnit 11, spatie/laravel-activitylog, spatie/laravel-permission.

**Spec:** `claude/2026-12-03-catering-ucr-design.md`

## Global Constraints

- Rencana **v5**. Task 25–31 sudah dipakai v3 dan 32–37 dipakai v4, jadi task di sini bernomor **38–44**. (Ledger eksekusi menyebutnya 25–31 — nomor yang dipakai saat dikerjakan; urutannya sama.)
- Prefiks nomor: `UCR-`, tanpa nol di depan (`UCR-1`), penghitung `counters.name = 'catering'`.
- Aturan CLAUDE.md #1 (MySQL untuk test), #2 (`save()`, bukan update massal), #3 (cek `Ability`, bukan role), #4 (remark utuh), #6 (`version` integer), #8 (`forgetCachedPermissions()`), #11 (`NumberSequence::next()` di dalam transaksi), #17 (`JamCast`, kolom tetap `TIME`), #18 (jam 24 jam; rentang jam dirakit dalam satu ekspresi Blade), #19/#21 (status `VARCHAR(20)` bukan ENUM MySQL; perubahan bentuk data lewat migrasi **baru**; jangan panggil `up()` berisi DDL dari test).
- **Tidak** ada batas jam operasional, cek bentrok, maupun jeda bersih-bersih untuk catering.
- Jam selesai (kalau diisi) harus > jam mulai, hari yang sama.
- `pax_max` (kalau diisi) harus > `pax`, diperiksa terhadap keadaan **hasil**.
- `pic_id` **wajib**, `restrictOnDelete`.
- Lima ability: `catering.view`, `catering.create`, `catering.update`, `catering.delete`, `catering.confirm`. `reservation.confirm` tidak menggantikan `catering.confirm`.
- Publik `/kalender-ucr`: hanya `Catering::KOLOM_PUBLIK`; `phone`, `email`, `contact_person` tidak dimuat; `cancelled` tidak dimuat; `noindex` lewat `layouts.public`.
- Catering tidak pernah muncul di `/`, `/ballroom`, `/cms/reservations`, dashboard, `ConflictChecker`, `CleaningBufferChecker`.
- Kerja langsung di `main`; periksa `git diff` sebelum setiap commit (Arnold bisa menyunting berkas saat sesi berjalan). Commit diakhiri `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. Catering mulai 23:30 tanpa jam selesai: durasi bawaan 120 menit tidak boleh menggambar blok melewati 24:00 → dipotong di 100%. Test di Task 42.
2. Staf tanpa `catering.confirm` mengubah remark catering yang **sudah** CONFIRMED: harus tetap tersimpan, karena penjaga hanya menolak perubahan **menjadi** CONFIRMED. Test di Task 41.
3. Dobel submit dengan `idempotency_key` yang sama: mengembalikan baris yang sama, penghitung naik sekali saja (`UCR-1`, bukan `UCR-2`). Test di Task 40.
4. Remark/nama klien berisi `<script>` di `/kalender-ucr`: harus ter-escape. Test di Task 43.
5. `?tanggal[]=x` dan `?tanggal=2026-02-30` di `/kalender-ucr` dan `/cms/catering-calendar`: jatuh ke hari ini, status 200. Test di Task 43.

---

### Task 38: Tabel, model, dan penghitung catering

**Files:**
- Create: `database/migrations/2026_12_03_000001_create_caterings_table.php`
- Create: `database/migrations/2026_12_03_000002_create_catering_menu_table.php`
- Create: `database/migrations/2026_12_03_000003_add_catering_counter.php`
- Create: `app/Models/Catering.php`
- Create: `database/factories/CateringFactory.php`
- Test: `tests/Feature/CateringModelTest.php`

**Interfaces:**
- Produces:
  - Tabel `caterings`: kolom persis tabel 4.1 spec, ditambah `updated_by` (FK users, nullable) dan `softDeletes()` mengikuti `reservations`. `catering_number` `string(20)->unique()`, `idempotency_key` `string(64)->unique()` (sama dengan reservasi), `status` `string(20)->nullable()`, index `event_date`. `pic_id` dan `created_by` `constrained('users')->restrictOnDelete()`.
  - Tabel `catering_menu`: `catering_id` (cascadeOnDelete), `menu_id` (restrictOnDelete), `pax` unsigned int, `remark` text nullable, unique (`catering_id`, `menu_id`).
  - Migrasi 000003: hanya `DB::table('counters')->insertOrIgnore(['name' => 'catering', 'value' => 0, ...])`. DML, tanpa DDL.
  - `App\Models\Catering`: `NUMBER_PREFIX = 'UCR-'`; `KOLOM_PUBLIK = ['id','catering_number','event_date','start_time','end_time','client_name','location','pax','pax_max','pic_id','status','remark']`; `$fillable` = kolom isian spec (tanpa nomor, idempotency, version, created_by, updated_by); casts `event_date` date, `start_time`/`end_time` `JamCast`, `status` `ReservationStatus`, `pax`/`pax_max`/`version` integer; `paxLabel(): string`, `paxUntukDapur(): int` (perilaku sama dengan `Reservation`); relasi `pic()`, `createdBy()`, `updatedBy()`, `menus(): BelongsToMany` (`withPivot('pax','remark')`, tabel `catering_menu`); `LogsActivity` dengan `useLogName('catering')` dan `logOnly` semua kolom isian.

- [ ] **Step 1: Tulis test yang gagal** di `CateringModelTest` (`RefreshDatabase`):
  - `test_the_catering_counter_row_exists`: `DB::table('counters')->where('name','catering')->value('value') === 0` dan baris `reservation` tetap ada.
  - `test_times_cast_to_jam`: factory dengan `start_time '10:00'`, `end_time '12:00'` → `(string) $c->fresh()->start_time === '10:00'`.
  - `test_pax_label`: `pax 10, pax_max 14` → `'10–14'`; `pax 50, pax_max null` → `'50'`.
  - `test_menus_pivot_carries_pax_and_remark`: attach menu dengan `['pax' => 30, 'remark' => 'tidak pedas']` → `$c->menus->first()->pivot->remark === 'tidak pedas'`.
  - `test_pic_is_required_at_database_level`: insert tanpa `pic_id` melempar `QueryException`.
  - `test_public_columns_exclude_private_contact`: `KOLOM_PUBLIK` tidak berisi `phone`, `email`, `contact_person`.
- [ ] **Step 2:** `php artisan test --filter=CateringModelTest` → FAIL (kelas `Catering` tidak ada).
- [ ] **Step 3:** Buat migrasi, model, factory sesuai Interfaces. Factory mengisi `catering_number` dengan `'UCR-'.fake()->unique()->numberBetween(1000, 9999)`, `idempotency_key` uuid, `version` 1, `pic_id`/`created_by` dari `User::factory()`.
- [ ] **Step 4:** `php artisan migrate` (dev) lalu `php artisan test --filter=CateringModelTest` → PASS.
- [ ] **Step 5:** Jalankan seluruh suite (`php artisan test`) → hijau. Periksa `git diff`, commit `catering: tabel, model, dan penghitung UCR`.

---

### Task 39: Hak akses catering

**Files:**
- Modify: `app/Enums/Ability.php` (lima case + label)
- Create: `app/Policies/CateringPolicy.php`
- Create: `database/migrations/2026_12_03_000004_grant_catering_abilities_to_admin.php`
- Modify: `database/seeders/RolePermissionSeeder.php` (tidak perlu diubah kalau admin tetap `syncPermissions(Ability::values())`; staff **tidak** diberi hak catering, admin yang mengaturnya)
- Modify: `app/Filament/Resources/Roles/RoleResource.php:88-92` (peringatan untuk `catering.confirm`)
- Test: `tests/Feature/CateringPolicyTest.php`

**Interfaces:**
- Produces:
  - `Ability::ViewCatering = 'catering.view'`, `CreateCatering = 'catering.create'`, `UpdateCatering = 'catering.update'`, `DeleteCatering = 'catering.delete'`, `ConfirmCatering = 'catering.confirm'`. Label: `Lihat catering`, `Tambah catering`, `Ubah catering`, `Hapus catering`, `Tetapkan status CONFIRMED catering`.
  - `CateringPolicy`: `viewAny`, `view`, `create`, `update`, `delete`, `deleteAny`, `confirm(User, ?Catering = null)`, bentuk persis `ReservationPolicy` (akun aktif DAN ability).
  - Migrasi 000004: kelas bernama dengan method publik `berikan(): void` yang `Permission::findOrCreate()` kelima ability, memberikannya ke role `admin` **kalau role itu ada** (`givePermissionTo`, bukan `syncPermissions` — jangan mencabut hak lain), lalu `forgetCachedPermissions()` sebelum dan sesudah. `up()` hanya memanggil `berikan()`.

- [ ] **Step 1: Tulis test yang gagal** di `CateringPolicyTest` (seed `RolePermissionSeeder`):
  - `test_admin_has_all_five_catering_abilities`.
  - `test_staff_has_no_catering_ability_by_default`.
  - `test_reservation_confirm_does_not_confirm_catering`: role baru dengan `reservation.confirm` + `catering.update` → `can('confirm', Catering::class)` false.
  - `test_inactive_user_can_do_nothing`.
  - `test_grant_migration_adds_abilities_without_removing_others`: role `admin` hanya punya `reservation.view`; panggil `(require migrasi)->berikan()` → admin punya `reservation.view` **dan** kelima hak catering. Jangan memanggil `up()`.
- [ ] **Step 2:** `php artisan test --filter=CateringPolicyTest` → FAIL.
- [ ] **Step 3:** Implementasi sesuai Interfaces. Teks peringatan RoleResource: `'Memberi kemampuan ini berarti mempercayai pengguna untuk mengunci status catering.'` Perbarui komentar "delapan" di `Ability` dan `RoleResource` jadi tanpa angka.
- [ ] **Step 4:** Test berkas itu → PASS; `--filter=RolePermissionTest` dan `--filter=ReservationPolicyTest` tetap PASS.
- [ ] **Step 5:** Suite penuh hijau, `git diff`, commit `catering: lima hak akses dan policy`.

---

### Task 40: `CateringWriter`

**Files:**
- Create: `app/Services/CateringWriter.php`
- Create: `app/Exceptions/InvalidCateringException.php`, `app/Exceptions/StaleCateringException.php`
- Create: `app/Support/CateringInput.php`
- Modify: `app/Support/ReservationInput.php` (jadikan `text()` publik bernama `teks()` supaya dipakai ulang; perbarui pemanggil internal)
- Test: `tests/Feature/CateringWriterTest.php`

**Interfaces:**
- Consumes: `Catering` (Task 38), `NumberSequence::next(string): int`, `TimeInput`, `Jam`.
- Produces:
  - `CateringWriter::create(array $data, string $idempotencyKey, User $actor): Catering`
  - `CateringWriter::update(Catering $catering, array $data, int $expectedVersion, User $actor): Catering`
  - Data memakai kunci kolom + `menu_items` (larik `['menu_id','pax','remark']`); sikap `menu_items` absen vs kosong sama dengan `ReservationWriter::pullMenus()`.
  - `InvalidCateringException` (extends `RuntimeException`) dengan static `missingField(string $label)`, `endNotAfterStart(string $mulai, string $selesai)`, `invalidPaxRange(int $bawah, int $atas)`.
  - `StaleCateringException`.
  - `CateringInput::normalize(array $data): array` — memanggil `ReservationInput::normalize()` (phone, email, status, remark, pemecahan `start_time`), lalu `ReservationInput::teks()` untuk `client_name`, `contact_person`, `location`.

Aturan yang diperiksa di writer, terhadap keadaan **hasil** (`effectiveState` seperti di `ReservationWriter`): wajib `event_date`, `start_time`, `client_name`, `location`, `pax`, `pic_id`; `end_time` > `start_time` kalau diisi; `pax_max` > `pax` kalau diisi. Tidak ada pemeriksaan lain.

- [ ] **Step 1: Tulis test yang gagal**:
  - `test_numbers_are_sequential_with_ucr_prefix`: dua create → `UCR-1`, `UCR-2`.
  - `test_catering_counter_is_separate_from_reservations`: setelah satu reservasi lewat `ReservationWriter` dan satu catering → catering `UCR-1`, counter `reservation` = 1.
  - `test_same_idempotency_key_returns_same_row` (Review Focus #3): dua create kunci sama → id sama, `UCR-1`, counter `catering` = 1.
  - `test_number_never_changes_on_update`.
  - `test_stale_version_is_rejected`: update dengan `expectedVersion` 0 → `StaleCateringException`.
  - `test_end_before_or_equal_start_is_rejected`: `10:00`/`10:00` dan `12:00`/`10:00` → `InvalidCateringException`.
  - `test_early_and_late_hours_are_accepted`: `06:00–07:00` dan `22:30–23:30` tersimpan.
  - `test_overlapping_caterings_are_both_saved`: dua catering `10:00–12:00` di tanggal sama, klien sama → keduanya tersimpan.
  - `test_pax_max_must_exceed_pax_even_on_partial_update`: buat `pax 10, pax_max 14`, update hanya `['pax' => 20]` → ditolak.
  - `test_missing_pic_is_rejected`.
  - `test_menu_items_absent_keeps_menus_and_empty_clears_them`.
  - `test_changes_are_logged`: update remark → `activity_log` berisi entri `log_name = 'catering'`.
- [ ] **Step 2:** `--filter=CateringWriterTest` → FAIL.
- [ ] **Step 3:** Implementasi. Nomor: `Catering::NUMBER_PREFIX.$this->sequence->next('catering')` di dalam `DB::transaction`. Penanganan dobel kunci bersamaan: tangkap `QueryException` 1062 pada indeks `caterings_idempotency_key_unique` dan kembalikan baris yang ada, sama seperti `ReservationWriter`.
- [ ] **Step 4:** Test → PASS; `--filter=ReservationWriterTest` dan `--filter=ReservationValidationTest` tetap PASS (perubahan `teks()`).
- [ ] **Step 5:** Suite hijau, `git diff`, commit `catering: CateringWriter`.

---

### Task 41: Resource Filament `/cms/caterings`

**Files:**
- Create: `app/Filament/Resources/Caterings/CateringResource.php`
- Create: `app/Filament/Resources/Caterings/Schemas/CateringForm.php`
- Create: `app/Filament/Resources/Caterings/Tables/CateringsTable.php`
- Create: `app/Filament/Resources/Caterings/Pages/{ListCaterings,CreateCatering,EditCatering}.php`
- Modify: `app/Providers/Filament/CmsPanelProvider.php` (grup navigasi `Catering` sesudah `Reservasi`)
- Test: `tests/Feature/CateringResourceTest.php`

**Interfaces:**
- Consumes: `CateringWriter`, `CateringInput::normalize()`, `CateringPolicy`, `Catering`.
- Produces: route `filament.cms.resources.caterings.{index,create,edit}`; grup navigasi `'Catering'`, label `Catering`, ikon `heroicon-o-truck`.

Ketentuan:
- Form satu halaman, tiga `Section`: **Jadwal** (`event_date`, `start_time`, toggle + `end_time`), **Klien** (`client_name`, `contact_person`, `phone`, `email`, `location` Textarea, `pic_id` wajib, `status`), **Menu dan Catatan** (`pax`, `pax_max`, repeater `menu_items`, `remark`). Repeater **bernama `menu_items`**, porsi awal dari `paxUntukDapur()`.
- Kolom jam: `TextInput` dengan pemecahan `12.00-15.00` lewat `TimeInput::split()`, gema `Dibaca 10:00–12:00`, datalist `00:00`–`23:00` per jam. **Tanpa** pesan jam operasional. Validasi: tidak dikenali → `'Jam mulai tidak dikenali. Contoh yang benar: 10, 10.00, atau 10:00.'`; selesai ≤ mulai → `'Jam selesai harus lebih lambat daripada jam mulai.'`.
- Status: CONFIRMED hanya ditawarkan kalau `can(Ability::ConfirmCatering->value)`; helper text `'Anda tidak punya hak untuk menetapkan CONFIRMED.'` untuk yang lain.
- Create/Edit meng-override `handleRecordCreation()`/`handleRecordUpdate()` → `CateringWriter`. Penjaga CONFIRMED meniru `CreateReservation::guardConfirmedStatus()` dan `EditReservation::guardConfirmedStatus()` (edit: hanya saat **menjadi** CONFIRMED), pesan `'Anda tidak punya hak untuk menetapkan status CONFIRMED.'` di `data.status`. Stale → error `data.version` `'Catering ini baru saja diubah orang lain. Muat ulang halaman untuk melihat perubahan terbaru.'`. `InvalidCateringException` → error di kolom yang bersangkutan.
- Edit mengisi `menu_items` dari relasi, sama seperti `EditReservation::mutateFormDataBeforeFill()`.
- Jangan override `getRedirectUrl()` (aturan #13).
- Tabel: kolom `catering_number`, `event_date` (d/m/Y), jam (satu ekspresi `mulai–selesai`), `client_name`, `location` `->wrap()`, pax (`paxLabel()`), status badge, `pic.name`, `remark` `->wrap()` tanpa `limit`. Urut `event_date` desc lalu `start_time`. Filter status dan rentang tanggal. Baris `cancelled` dicoret.

- [ ] **Step 1: Tulis test yang gagal** (Livewire test terhadap halaman Filament, pola `ReservationFilamentTest`):
  - `test_user_without_view_ability_cannot_open_the_list`: staff → 403.
  - `test_admin_creates_a_catering_and_returns_to_list`: isi form (Pertamina, 2026-12-24, `10.00-12.00`, lokasi, pax 100, PIC) → baris `UCR-1`, `start_time 10:00`, `end_time 12:00`, redirect ke index.
  - `test_early_hour_is_accepted_in_form`: `06.00` tanpa error.
  - `test_confirmed_requires_catering_confirm`: role dengan `catering.create` + `reservation.confirm` memilih `confirmed` → error `data.status`.
  - `test_editing_an_already_confirmed_catering_without_confirm_ability_saves` (Review Focus #2).
  - `test_remark_is_shown_in_full_in_the_table`: remark 300 karakter tampil utuh.
  - `test_caterings_do_not_appear_in_reservation_list`.
- [ ] **Step 2:** `--filter=CateringResourceTest` → FAIL.
- [ ] **Step 3:** Implementasi sesuai ketentuan.
- [ ] **Step 4:** Test → PASS.
- [ ] **Step 5:** Suite hijau, `git diff`, commit `catering: resource Filament /cms/caterings`.

---

### Task 42: `CateringTimeline` dan kalender CMS

**Files:**
- Create: `app/Support/TimelineLanes.php` (dipindah dari `BallroomTimeline::bagiLebar()` + `berimpit()`)
- Modify: `app/Services/BallroomTimeline.php` (memakai `TimelineLanes`)
- Create: `app/Services/CateringTimeline.php`
- Create: `resources/views/catering/timeline.blade.php`
- Create: `app/Filament/Pages/CateringCalendar.php`, `resources/views/filament/pages/catering-calendar.blade.php`
- Test: `tests/Feature/CateringTimelineTest.php`, `tests/Feature/CateringCalendarCmsTest.php`

**Interfaces:**
- Produces:
  - `TimelineLanes::bagi(array &$acara): void` — setiap item punya `awal`, `akhir` (menit), `kolom`, `rentang`; mengisi `lebar`, `geser`. Algoritmanya **dipindah apa adanya** dari `BallroomTimeline`; `BallroomTimelineTest` harus tetap hijau tanpa diubah.
  - `CateringTimeline::forDate(string $date, bool $publik = false): array{tanggal: string, hari_ini: bool, sekarang: ?float, blok: list<array{catering_id: int, atas: float, tinggi: float, lebar: float, geser: float, tanpa_jam_selesai: bool, catering: Catering}>}`. Satu jalur (`kolom` 0, `rentang` 1 untuk semua). Tanpa jam selesai: `config('reservation.default_duration_minutes')`, `tanpa_jam_selesai = true`, dipotong di 1440. Publik: `select(Catering::KOLOM_PUBLIK)` + buang `cancelled` di query. Eager load `pic:id,name` dan `menus`.
  - Tanggal dari URL lewat `BallroomTimeline::tanggal()`/`geser()` — dipanggil, tidak disalin.
  - Blade `catering.timeline` menerima `timeline`, `publik` (bool), `tautan` (`kemarin`, `besok`, `hari_ini`, `aksi`). Dipakai kedua permukaan. CSS di `<style>` berprefiks `ru-ct-`, JavaScript biasa; garis "sekarang" dengan teknik jam venue `ballroom.timeline` dan penanda test `data-ru-ct-sekarang`. Blok berisi nomor UCR, klien, jam (satu ekspresi), lokasi; klik membuka panel detail (lokasi, pax, menu + catatan item, PIC, remark utuh). Di CMS, blok menaut ke halaman edit catering, dan blok `cancelled` dicoret.
  - Halaman `CateringCalendar`: slug `catering-calendar`, judul `Kalender Catering`, grup `Catering`, `canAccess()` cek `Ability::ViewCatering`.

- [ ] **Step 1: Tulis test yang gagal**:
  - `CateringTimelineTest::test_overlapping_caterings_share_width`: dua catering 10:00–12:00 dan 10:30–13:00 → `lebar` 50 dan `geser` 0/50.
  - `test_missing_end_time_uses_default_duration`: 10:00 tanpa selesai → `tinggi` = 120/1440*100, `tanpa_jam_selesai` true.
  - `test_late_start_without_end_is_clipped_at_midnight` (Review Focus #1): 23:30 → `atas + tinggi` = 100.
  - `test_public_mode_never_loads_private_columns`: `getAttributes()` tiap `catering` tidak memuat `phone`, `email`, `contact_person`.
  - `test_public_mode_drops_cancelled_but_cms_keeps_it`.
  - `test_reservations_never_appear`.
  - `CateringCalendarCmsTest::test_requires_view_catering`: staff 403, admin 200.
  - `test_shows_catering_on_its_date`: `?tanggal=2026-12-24` → `assertSee('UCR-1')`, `assertSee('Pertamina')`, `assertSee('10:00–12:00')`.
- [ ] **Step 2:** Kedua berkas → FAIL.
- [ ] **Step 3:** Pindahkan algoritma ke `TimelineLanes`, jalankan `--filter=BallroomTimelineTest` → PASS. Lalu implementasi `CateringTimeline`, Blade, halaman.
- [ ] **Step 4:** Kedua berkas test → PASS; `--filter=BallroomCalendar` tetap PASS.
- [ ] **Step 5:** Suite hijau, `git diff`, commit `catering: kalender harian CMS`.

---

### Task 43: Halaman publik `/kalender-ucr`

**Files:**
- Create: `app/Http/Controllers/CateringCalendarController.php`
- Modify: `routes/web.php` (route `GET /kalender-ucr` → `public.catering`)
- Create: `resources/views/public/catering.blade.php`
- Modify: `app/Providers/Filament/CmsPanelProvider.php` (NavigationItem `Kalender catering publik`, `->url(fn (): string => route('public.catering'), shouldOpenInNewTab: true)`, grup `Catering`, ikon `heroicon-o-globe-alt`)
- Modify: `tests/Feature/TwentyFourHourClockTest.php`, `tests/Feature/SearchEngineIndexingTest.php`
- Test: `tests/Feature/CateringCalendarPublicTest.php`

**Interfaces:**
- Consumes: `CateringTimeline::forDate($tanggal, publik: true)`, Blade `catering.timeline`.

- [ ] **Step 1: Tulis test yang gagal**:
  - `test_the_page_opens_without_logging_in`: `/kalender-ucr?tanggal=2026-12-24` → 200, `assertSee('Kalender Catering')`, `assertSee('UCR-1')`.
  - `test_private_columns_are_never_loaded`: periksa `getAttributes()` model di view data (pola `BallroomCalendarPublicTest`), juga `assertDontSee` nomor telepon dan email.
  - `test_cancelled_is_not_shown`.
  - `test_html_in_remark_and_client_is_escaped` (Review Focus #4): remark `<script>alert(1)</script>` → `assertDontSee('<script>alert(1)</script>', false)`.
  - `test_bad_date_falls_back_to_today` (Review Focus #5): `?tanggal[]=x` dan `?tanggal=2026-02-30` → 200; sama untuk `/cms/catering-calendar` sebagai admin.
  - `test_reservations_and_caterings_stay_apart`: reservasi tidak tampil di `/kalender-ucr`; catering tidak tampil di `/` dan `/ballroom` pada tanggal yang sama.
  - `test_sidebar_links_to_public_page_in_new_tab`.
  - Tambahan di `SearchEngineIndexingTest`: `/kalender-ucr` membawa `noindex, nofollow`.
  - Tambahan di `TwentyFourHourClockTest`: catering 19:00–21:30 tampil `19:00–21:30` (tidak `7:00 PM`) di `/kalender-ucr`, `/cms/catering-calendar`, dan `/cms/caterings`.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementasi. Controller meniru `BallroomCalendarController`; layout `layouts.public`; tombol ke `Kalender bulanan` seperti `public/ballroom.blade.php`.
- [ ] **Step 4:** Test → PASS.
- [ ] **Step 5:** Suite hijau, `git diff`, commit `catering: kalender publik /kalender-ucr`.

---

### Task 44: Dokumentasi

**Files:**
- Modify: `CLAUDE.md` (bagian baru **Catering** sesudah **Kalender ballroom**; aturan #10 menyebut `/kalender-ucr` sebagai permukaan publik ketiga dengan daftarnya sendiri `Catering::KOLOM_PUBLIK`; daftar Dokumen menyebut spec dan rencana ini)
- Modify: `claude/PROGRESS.md` (Task 38–44 selesai, langkah deploy: `php artisan migrate` saja; migrasi 000003 dan 000004 mengisi penghitung dan hak admin di server hidup)

- [ ] **Step 1:** Tulis bagian Catering: tabel sendiri dan alasannya (bukan area khusus), tidak ada cek bentrok/jam operasional dan itu disengaja, `UCR-`, lima ability dan `catering.confirm` terpisah, `KOLOM_PUBLIK` catering (tanpa `contact_person`, keputusan yang bisa dibuka Arnold), `TimelineLanes` dipakai bersama.
- [ ] **Step 2:** `php artisan test` → seluruh suite hijau.
- [ ] **Step 3:** `git diff`, commit `dokumentasi: catering UCR`.
