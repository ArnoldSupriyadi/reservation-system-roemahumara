# Pencatatan Catering (UCR) — Rancangan

Tanggal: 2026-12-03
Status: menunggu persetujuan Arnold (pertanyaan builder check sudah dijawab)

## 1. Maksud

Roemah Umara juga menerima pesanan **catering**: acara di luar venue, misalnya
Pertamina pada 24 Desember 2026 pukul 10:00–12:00. Sampai sekarang pesanan itu
tidak tercatat di sistem ini. Tujuannya satu: **mencatat**. Sistem menyimpan
siapa, kapan, di mana, berapa porsi, dan menu apa, lalu menampilkannya dalam
kalender harian seperti kalender ballroom.

Catering **bukan reservasi**. Ia tidak memakai ruangan venue, jadi aturan yang
lahir dari ruangan (area wajib, bentrok area, jeda bersih-bersih, jam
operasional venue) tidak berlaku.

## 2. Sasaran, bukan sasaran, anti-sasaran

**Sasaran**

- Staf bisa menambah, mengubah, membatalkan, dan melihat pesanan catering di
  `/cms/caterings`.
- Setiap pesanan mendapat nomor tetap `UCR-1`, `UCR-2`, … dari penghitungnya
  sendiri.
- Ada kalender harian 00:00–24:00 di CMS dan di halaman publik
  `/kalender-ucr`.

**Bukan sasaran (versi ini)**

- Pengecekan bentrok. Dua catering di jam yang sama **sah**, dan sistem tidak
  memperingatkan apa pun. Keputusan Arnold 2026-12-03: fungsinya pencatat.
- Export Excel, dokumen PDF, widget dashboard. Bisa menyusul sebagai pekerjaan
  terpisah.
- Harga, DP, pembayaran, jadwal antar/ambil peralatan. Arnold menyatakan
  kolomnya sudah cukup.

**Anti-sasaran** (yang membuatnya gagal walaupun "jalan")

- Catering bocor ke `/`, `/ballroom`, tabel reservasi, dashboard reservasi,
  atau `ConflictChecker`/`CleaningBufferChecker`. Kedua dunia harus terpisah
  penuh.
- Telepon atau email klien terbaca di halaman publik.
- Nomor UCR bolong, kembar, atau ikut penghitung reservasi (`RU-R`).

## 3. Pendekatan

| | Pendekatan | Untung | Rugi |
|---|---|---|---|
| **A (dipilih)** | Tabel sendiri `caterings` + pivot `catering_menu`, resource Filament sendiri | Bebas dari aturan venue; tidak perlu pengecualian di mana pun | Tabel, form, dan kalender dibangun lagi (banyak yang bisa meniru pola yang ada) |
| B | Masuk `reservations` lewat area khusus "CATERING" | Tabel, export, dashboard langsung dapat | Dua catering sejam memicu "Area bentrok" dan menuntut Remark; terkena jam operasional; tampil di `/`. Butuh pengecualian di banyak aturan, rawan bocor |

Arnold memilih **A** pada 2026-12-03.

## 4. Data

### 4.1 Tabel `caterings`

| Kolom | Tipe | Wajib | Catatan |
|---|---|---|---|
| `id` | bigint PK | ya | |
| `catering_number` | varchar, UNIQUE | ya | `UCR-` + angka, tanpa nol di depan. Ditetapkan sekali saat dibuat, tidak pernah berubah |
| `event_date` | date | ya | |
| `start_time` | TIME | ya | di-cast `App\Casts\JamCast` (aturan #17) |
| `end_time` | TIME | tidak | kosong = jam selesai belum diketahui |
| `client_name` | varchar | ya | mis. "Pertamina" |
| `contact_person` | varchar | tidak | |
| `phone` | varchar | tidak | **tidak pernah publik** |
| `email` | varchar | tidak | **tidak pernah publik** |
| `location` | text | ya | alamat/lokasi acara, satu isian teks bebas |
| `pax` | unsigned int | ya | batas bawah |
| `pax_max` | unsigned int | tidak | sama dengan aturan #16: kosong = pasti, harus > `pax` |
| `pic_id` | FK users, `restrictOnDelete` | ya | staf penanggung jawab. Wajib, sama seperti reservasi (keputusan Arnold 2026-12-03). Akun yang sudah jadi PIC tidak bisa dihapus, cukup dinonaktifkan |
| `status` | varchar(20), nullable | tidak | `tentative` / `confirmed` / `cancelled`, dijaga enum `ReservationStatus` yang sudah ada. **Bukan ENUM MySQL** (aturan #19 dan #21) |
| `remark` | text | tidak | tampil penuh di mana pun (aturan #4) |
| `idempotency_key` | varchar, UNIQUE | ya | mencegah dobel simpan, sama seperti reservasi |
| `version` | unsigned int | ya | optimistic lock (aturan #6) |
| `created_by` | FK users | ya | |
| `timestamps` | | | |

Index: `event_date` (kalender selalu menyaring per tanggal).

Tidak ada `dedupe_key`. Dua pesanan catering dari klien yang sama pada jam yang
sama tidak dilarang (lihat bukan sasaran). Dobel klik ditangkap
`idempotency_key`.

### 4.2 Pivot `catering_menu`

`catering_id`, `menu_id`, `pax` (porsi item itu), `remark` (catatan item).
Memakai master `menus` yang sudah ada. Bentuk dan sikapnya meniru
`menu_reservation` (aturan #15): repeater di form **tidak** dinamai sesuai
relasi, writer yang melakukan `sync()` di dalam transaksi, kunci tidak dikirim
= jangan sentuh menu, larik kosong = hapus semua. Porsi awal tiap item terisi
dari batas **atas** pax.

### 4.3 Penghitung

Satu baris baru `counters.name = 'catering'`, nilai awal 0, disisipkan lewat
**migrasi baru** (aturan #21: perubahan bentuk data lewat migrasi baru, karena
deploy tidak menjalankan seeder). Nomor diambil lewat
`NumberSequence::next('catering')` **di dalam transaksi** (aturan #11).
Konstanta prefiks: `Catering::NUMBER_PREFIX = 'UCR-'`.

### 4.4 Audit

Model `Catering` memakai `LogsActivity` seperti `Reservation`, supaya riwayat
perubahan tercatat. Semua penyimpanan lewat `$model->save()` (aturan #2).

## 5. Aturan saat menyimpan

Penyimpanan wajib lewat **`CateringWriter`** (sepadan dengan
`ReservationWriter`, aturan #5). Halaman Create/Edit meng-override
`handleRecordCreation()`/`handleRecordUpdate()`.

Yang diperiksa, di form (pesan ramah, menunjuk kolom) **dan** di writer:

- Kolom wajib terisi.
- `end_time`, kalau diisi, harus **setelah** `start_time` pada hari yang sama.
  Tidak ada acara melewati tengah malam.
- `pax_max`, kalau diisi, harus lebih besar daripada `pax`, diperiksa terhadap
  keadaan **hasil** perubahan.

Yang sengaja **tidak** diperiksa:

- Jam operasional 08:00–22:00. Itu jam venue; catering bisa mulai 06:00.
- Bentrok dengan catering lain, dengan reservasi, atau jeda bersih-bersih.

Kolom jam memakai pola yang sama dengan form reservasi: `TextInput` yang
menerima `10`, `10.00`, `10.00-12.00`, gema "Dibaca 10:00–12:00", datalist saran
jam. **Pakai ulang** `TimeInput` dan `Jam`, jangan menyalin logikanya. Datalist
mencakup 00:00–23:30, karena tidak ada batas operasional.

Pembatalan = status `cancelled`, bukan menghapus baris. Hapus tetap tersedia
bagi yang punya hak.

## 6. Hak akses

Lima `Ability` baru (aturan #3, policy mengecek ability, bukan role):

- `catering.view`, `catering.create`, `catering.update`, `catering.delete`,
- `catering.confirm`: menetapkan status CONFIRMED (keputusan Arnold
  2026-12-03, terpisah dari `reservation.confirm`).

`catering.confirm` bersikap persis seperti `reservation.confirm`: form hanya
menawarkan CONFIRMED kepada yang memilikinya (padanan
`ReservationForm::canConfirm()`), halaman Create dan Edit menjaganya lagi
(padanan `guardConfirmedStatus()`), dan `/cms/roles` menampilkan peringatan yang
sama saat hak itu diberikan. Pakai ulang mekanisme yang ada bila bisa, jangan
menyalin. Pengguna tanpa hak ini yang mengedit catering yang sudah CONFIRMED
diperlakukan sama seperti pada reservasi.

Ditambahkan ke `App\Enums\Ability`, dengan `CateringPolicy`. Role `admin`
mendapatkannya lewat migrasi baru (server hidup) dan `RolePermissionSeeder`
(pemasangan baru). Role lain diatur admin lewat `/cms/roles`. Ingat
`forgetCachedPermissions()` (aturan #8).

## 7. Tampilan

### 7.1 CMS

- **`/cms/caterings`**: tabel, kolom nomor UCR, tanggal, jam, klien, lokasi,
  pax (`paxLabel` gaya `"10–14"`), status, PIC, remark (kolom biasa
  `->wrap()`, tidak dipotong). Urut tanggal lalu jam. Filter status dan rentang
  tanggal. Grup sidebar baru **Catering**.
- **Form** satu halaman (tidak wizard), dipakai bersama Create dan Edit, tiga
  bagian: Jadwal (tanggal, jam), Klien (nama, kontak, telepon, email, lokasi,
  PIC, status), Menu dan Catatan (pax, repeater menu, remark).
- **`/cms/catering-calendar`**: kalender harian, dicek `catering.view`.
  Catering batal tetap tampil di sini, dicoret.
- Sidebar juga mendapat tautan **Kalender catering publik** ke
  `/kalender-ucr`, dibuka di tab baru, URL dibangun di dalam closure (pola yang
  sama dengan tautan Kalender publik).

### 7.2 Publik: `/kalender-ucr`

Route bernama `public.catering`. Tanpa Livewire, memakai `layouts.public`
(sudah membawa `noindex, nofollow`).

```
24 Desember 2026            ‹ kemarin  hari ini  besok ›
─────────────────────────────────────────────
09:00 │
10:00 │ ┌ UCR-1 Pertamina ──┐ ┌ UCR-2 BCA ──────┐
11:00 │ │ 10:00–12:00       │ │ 10:30–13:00     │
12:00 │ └───────────────────┘ │                 │
13:00 │                       └─────────────────┘
```

- Satu hari, 00:00–24:00, tanggal dari `?tanggal=` (pakai
  `BallroomTimeline::tanggal()`/`geser()` atau pindahkan keduanya ke tempat
  bersama; jangan menyalin penjagaannya).
- **Satu jalur**, bukan kolom per ruangan. Catering yang berimpit digambar
  **bersebelahan**, berbagi lebar, tidak saling menutupi.
- Klik blok membuka detail: nomor, klien, jam, lokasi, pax, menu (dengan
  catatan item), PIC, remark.
- Garis merah "sekarang" hanya pada hari ini, jam venue (`Asia/Jakarta`),
  sama seperti kalender ballroom.
- Jam 24 jam di mana pun (aturan #18).

**Batas kolom publik.** Yang tampil hanya yang disetujui Arnold: nomor UCR,
klien, tanggal, jam, lokasi, pax, menu, PIC, remark (plus `status` untuk
label). `phone` dan `email` tidak pernah dimuat. `contact_person` juga tidak
ada di daftar yang disetujui, jadi **tidak dimuat** (keputusan pembuat
rancangan, bisa dibuka Arnold kapan saja dengan menambahkannya ke daftar).
Ditegakkan di `select()` query lewat konstanta
**`Catering::KOLOM_PUBLIK`**, satu daftar dipakai semua permukaan publik
catering. Test memeriksa `getAttributes()` model yang diserahkan ke view, sama
seperti `BallroomCalendarPublicTest::test_the_remaining_private_columns_are_never_even_loaded`.

**Catering batal tidak dimuat** di halaman publik, disaring di query
(semangat aturan #9).

**Peringatan yang disadari:** halaman terbuka tanpa login. Remark yang memuat
keterangan pembayaran ikut terbaca siapa pun yang punya tautannya.

## 8. Mesin kalender

Geometri dihitung sekali di service baru **`App\Services\CateringTimeline`**
(`forDate($tanggal, publik: bool)`), dipakai CMS dan publik. Blade tidak
menghitung posisi. Satuan keluaran sama dengan `BallroomTimeline` (`atas`,
`tinggi` dalam persen sehari; `lebar`, `geser` dalam persen untuk yang
berimpit). Catering tanpa jam selesai digambar dengan durasi tampilan bawaan
(diserahkan ke builder; sarankan 2 jam, ditandai "jam selesai belum
diketahui").

Pilihan penggambar diserahkan ke builder dengan syarat: **satu Blade dipakai
kedua permukaan catering**. Kalau `ballroom.timeline` bisa dipakai ulang dengan
satu kolom tanpa membengkokkannya, lebih baik dipakai ulang; kalau tidak, buat
`catering.timeline` sendiri. CSS di `<style>`, JavaScript biasa (alasan sama
dengan kalender ballroom).

## 9. Test yang wajib ada

- Nomor: `UCR-1`, `UCR-2` berurutan; penghitung `catering` terpisah dari
  `reservation`; tidak berubah saat edit.
- Writer: idempotency, optimistic lock, jam selesai sebelum jam mulai ditolak,
  `pax_max <= pax` ditolak (termasuk perubahan parsial), jam 06:00 dan 23:00
  diterima (tidak ada batas operasional), dua catering berimpit diterima tanpa
  peringatan.
- Menu: sync di writer, kunci absen vs larik kosong.
- Policy: tanpa `catering.view` tidak bisa membuka resource maupun kalender
  CMS; tanpa `catering.confirm` tidak bisa menyimpan status CONFIRMED, dan
  `reservation.confirm` tidak menggantikannya.
- PIC wajib di form dan writer.
- Publik: `phone`/`email` tidak dimuat; batal tidak tampil; `noindex`;
  `?tanggal=` aneh jatuh ke hari ini; dua catering berimpit tampil bersebelahan.
- Pemisahan: catering tidak muncul di `/`, `/ballroom`, `/cms/reservations`,
  dashboard; reservasi tidak muncul di `/kalender-ucr`.
- Jam 24 jam: tambahkan permukaan catering ke `TwentyFourHourClockTest`.
- Migrasi baris penghitung dan ability: uji method logikanya, **jangan**
  memanggil `up()` berisi DDL dari test (aturan #21).

## 10. Diserahkan ke builder

- Nama kelas dan berkas di luar yang disebut di atas.
- Durasi tampilan untuk catering tanpa jam selesai.
- Pakai ulang Blade ballroom atau buat baru (syarat di bagian 8).
- Urutan task di rencana.
- Seeder data contoh catering (opsional, kalau dibuat: tidak ikut `db:seed`
  polos, menulis lewat `CateringWriter`).

Setelah selesai, `CLAUDE.md` mendapat bagian **Catering** dan
`claude/PROGRESS.md` mencatat pekerjaannya.
