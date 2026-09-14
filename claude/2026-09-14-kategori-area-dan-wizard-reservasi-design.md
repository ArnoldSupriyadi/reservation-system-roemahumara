# Desain — Kategori Area (Restaurant/Ballroom) dan Wizard Form Reservasi (v4)

Tanggal: 2026-09-14
Melanjutkan: `claude/2026-09-11-jeda-ballroom-dan-kalender-ballroom-design.md` (v3)

---

## 1. Konteks

Staf mencatat dua jenis reservasi yang isiannya **sama persis** — tamu, tanggal,
jam, pax, menu, remark — dan hanya berbeda di **area**: restoran atau ballroom.
Kolom Area di form sekarang menampilkan kesepuluh area dalam satu daftar.

Pemilik sistem meminta pada 2026-09-14, dengan dua tujuan: **data lebih rapi**
dan **lebih terstruktur**.

1. **Kategori area**: Restaurant dan Ballroom. Memilih kategori menyaring daftar
   area di form, dan kategori terlihat di daftar reservasi, dashboard, dan
   kalender publik.
2. **Form reservasi dirapikan** jadi wizard tiga langkah di halaman Create.

Pembagiannya:

| Kategori | Area |
|---|---|
| Restaurant | VIP 1, VIP 2, FOYE, INDOOR, SOFA, KORIDOR, OUTDOOR |
| Ballroom | BALLROOM 1, BALLROOM 2, GRAND BALLROOM |

### 1.1 Yang dipertimbangkan dan ditolak

**Dua form terpisah (ballroom dan restoran).** Ditolak karena isiannya sama.
Dua form berarti aturan bentrok (#12), jeda (#20), jam operasional (#18),
duplikat, dan penulisan lewat `ReservationWriter` (#5) dijaga di dua tempat —
proyek ini sudah berkali-kali membayar salinan aturan yang berangsur berbeda.

**Menyunting migrasi lama untuk menambah kolom.** Ditolak karena Laravel tidak
menjalankan ulang migrasi yang sudah tercatat. `2026_08_10_000002_create_master_tables`
sudah jalan di dev dan produksi; kolom yang ditambahkan di sana tidak pernah
sampai ke server, halaman error karena kolomnya tidak ada — sementara test tetap
hijau, karena database test dibangun dari nol setiap kali. Satu-satunya jalan
agar migrasi lama yang disunting berlaku adalah `migrate:fresh`, yang menghapus
reservasi yang sudah hidup. Berkas itu juga membuat tiga tabel sekaligus lewat
satu perulangan.

---

## 2. Keputusan arsitektur

### 2.1 Kategori menempel di area, tidak di reservasi

Kolom `areas.category`. Tabel `reservations` **tidak berubah**. Kategori sebuah
reservasi selalu **dibaca dari areanya**.

Area wajib diisi (aturan #12), jadi tidak ada satu keadaan pun yang butuh
kategori tanpa area. Menyimpannya juga di reservasi hanya menambah kemungkinan
tidak cocok ("Ballroom" dengan area FOYE) berikut penjagaan untuk mencegahnya.
Karena tidak disimpan dua kali, keadaan itu mustahil terbentuk.

Konsekuensi yang diterima: memindahkan area ke kategori lain ikut memindahkan
seluruh reservasinya. Itu benar — ruangannya sama.

### 2.2 `VARCHAR`, dijaga PHP enum — bukan ENUM MySQL

Kolom `VARCHAR(20)`, nilainya dijaga `App\Enums\AreaCategory` dan di-cast di
model `Area`. ENUM MySQL menuntut `ALTER TABLE` setiap kali nilai bertambah dan
diam-diam jadi VARCHAR kalau diubah lewat `->change()` (aturan #19).

### 2.3 Wajib diisi, tanpa nilai bawaan

`NOT NULL`, tanpa `DEFAULT`. Area tanpa kategori tidak muncul di saringan mana
pun, sehingga hilang dari form tanpa tanda. Nilai bawaan lebih buruk lagi:
ballroom baru yang lupa diisi tercatat sebagai restoran tanpa ada yang tahu.
Sikap yang sama dengan `area_id` wajib di aturan #12.

### 2.4 Satu migrasi baru, tidak menyunting yang lama

Lihat 1.1. Kolom dan isinya dibawa **satu** berkas.

### 2.5 Kategori tidak menggantikan aturan jeda

"Ballroom" adalah pengelompokan untuk staf. Jeda bersih-bersih tetap ditentukan
`areas.cleaning_buffer_minutes` (aturan #20). Kalau kelak VIP butuh jeda, ia
tidak perlu dipindah jadi Ballroom; ballroom baru tidak otomatis mendapat jeda.
**Jangan menurunkan jeda dari kategori**, dan jangan menurunkan kolom kalender
ballroom dari kategori — `BallroomTimeline` tetap membaca kolom jeda.

### 2.6 Satu sumber isi form, dua wadah

`ReservationForm` menyediakan tiga kelompok komponen — **Jadwal & tempat**,
**Tamu**, **Menu & catatan** — yang dipakai kedua halaman:

| | Create | Edit |
|---|---|---|
| Wadah | Wizard 3 langkah, berurutan | Tiga bagian berurutan di satu halaman |
| Tombol Simpan | di langkah 3 | di bawah halaman |
| Isi kolom dan aturannya | sama | sama |

Yang berbeda hanya wadahnya. Larangan `CLAUDE.md` untuk "membelah perilaku
per halaman" (bagian Foto panduan area, dan aturan #12 soal
`Concerns\ChecksAreaConflicts`) tetap dipatuhi: isi dan aturannya tidak dibelah.

Edit tidak memakai wizard karena perubahan di sana biasanya satu-dua kolom, dan
wizard memaksa melewati tiga langkah atau — kalau langkahnya bisa diklik —
membawa kembali jebakan error yang tersembunyi di langkah lain (2.7).

### 2.7 Pemeriksaan per langkah, memanggil aturan yang sudah ada

**Masalahnya:** jeda ballroom, bentrok area, dan duplikat diperiksa saat Simpan,
padahal di wizard tombol Simpan ada di langkah 3 dan kolom yang salah ada di
langkah 1 atau 2. Filament tidak kembali sendiri ke langkah yang error; staf
menekan Simpan, tidak terjadi apa-apa, dan pesannya tersembunyi. Test tidak
menangkapnya — datanya tetap benar, yang salah tampilannya.

**Keputusannya:** tiap aturan juga diperiksa **saat "Berikutnya" ditekan** di
langkah tempat kolomnya berada, lewat `Step::afterValidation()`. Pemeriksaan
saat Simpan dan lapis `ReservationWriter` tetap berjalan seperti sekarang.

Pemeriksaan per langkah **memanggil trait dan method yang sudah ada**
(`ChecksCleaningBuffer`, `ChecksAreaConflicts`, `ReservationWriter::findDuplicate()`).
Tidak ada salinan aturan baru.

---

## 3. Model data

### 3.1 `App\Enums\AreaCategory`

```php
enum AreaCategory: string
{
    case Restaurant = 'restaurant';
    case Ballroom = 'ballroom';

    public function label(): string; // 'Restaurant' / 'Ballroom'
}
```

### 3.2 Migrasi baru `2026_09_14_000001_add_category_to_areas_table.php`

Tiga langkah di satu berkas, berurutan:

1. Tambah kolom `category` `VARCHAR(20)` **nullable** — baris yang sudah ada
   tidak bisa langsung `NOT NULL`.
2. Isi kesepuluh area berdasarkan nama (tabel di bagian 1), lewat `save()` per
   baris (aturan #2).
3. Kunci jadi `NOT NULL` lewat `DB::statement('ALTER TABLE areas MODIFY category VARCHAR(20) NOT NULL')`
   — bukan `->change()`.

Penjagaan, mengikuti pelajaran migrasi jeda (`2026_09_11_000002`):

- **Tabel `areas` kosong** (pemasangan baru, database test): langkah 2
  dilewati; `MasterSeeder` yang mengisi. Langkah 3 tetap jalan — tabel kosong
  tidak menolak `NOT NULL`.
- **Ada area yang namanya tidak dikenal**: **melempar sebelum menulis apa
  pun**, dengan pesan yang menyebut nama-namanya. Menganggapnya restoran diam-diam
  adalah salah klasifikasi yang tidak pernah ketahuan. Per 2026-09-10 server
  hanya berisi kesepuluh nama itu.

`down()` menghapus kolomnya.

### 3.3 Model `Area`

`category` masuk `$fillable` dan di-cast ke `AreaCategory`.
`scopeInCategory(Builder $query, AreaCategory $category)` untuk dipakai form,
tabel, widget, dan controller publik — satu tempat, bukan empat `where()`.

### 3.4 `MasterSeeder`

Konstanta `KATEGORI` (nama → kategori) di sebelah `MELIPUTI` dan `JEDA`.
`firstOrCreate(['name' => $nama], ['category' => …])` — kolomnya wajib, jadi
kategori ikut saat baris dibuat. Nama di `$areas` yang tidak ada di `KATEGORI`
**melempar**, sama seperti `MELIPUTI` dan `JEDA`.

### 3.5 `/cms/areas`

- Form: pilihan **Kategori**, wajib.
- Tabel: kolom **Kategori** (label berwarna), menyempit seperti kolom Aktif.

### 3.6 Test dan factory yang membuat area

49 tempat di 19 berkas membuat area tanpa kategori (`Area::create(['name' => …])`,
termasuk `ReservationFactory`). Semuanya diberi kategori. Yang terlewat gagal
dengan pesan SQL yang jelas — bukan lolos diam-diam.

---

## 4. Form reservasi

### 4.1 Pilihan Kategori

- Komponen dua tombol (`ToggleButtons`, Restaurant/Ballroom), di kelompok
  **Jadwal & tempat**, tepat di atas Area.
- **`dehydrated(false)`** — tidak ikut ke data yang disimpan. Kategori reservasi
  tetap dibaca dari area (2.1).
- **Awal kosong**, bukan otomatis Restaurant: bawaan Restaurant membuat reservasi
  ballroom yang tergesa-gesa lebih mudah salah area.
- **Kolom Area terkunci** sampai kategori dipilih, dengan keterangan "Pilih
  kategori dulu"; opsinya tersaring lewat `Area::inCategory()` dan tetap hanya
  area aktif.
- **Mengganti kategori mengosongkan Area** yang sudah dipilih kalau area itu
  bukan kategori baru.
- **Halaman Edit mengisi kategori dari area** reservasi (`afterStateHydrated`).
- Foto panduan area tetap seperti sekarang (bergantung pada `area_id`).

Area dari kategori lain yang dikirim dengan mengakali form tetap tersimpan
benar — kategorinya mengikuti area. Tidak ada penjagaan tambahan di writer.

### 4.2 Tiga kelompok

1. **Jadwal & tempat** — tanggal, Kategori, Area (+ foto), jam mulai (tetap
   menerima `12.00-15.00`, aturan #18), jam selesai, jenis acara, pax, pax maks.
2. **Tamu** — nama tamu, perusahaan, telepon, email, PIC, status. Nomor
   reservasi tetap hanya di judul halaman Edit.
3. **Menu & catatan** — repeater `menu_items` (nama tetap, aturan #15), Remark,
   dan di wizard **ringkasan** (tanggal, jam, area, kategori, tamu, pax) sebelum
   Simpan.

### 4.3 Wizard di Create

`CreateReservation` memakai `CreateRecord\Concerns\HasWizard`. Langkah berurutan
(tidak `skippable`) — melompat ke langkah 3 lalu Simpan membawa kembali jebakan
error tersembunyi.

Pemeriksaan saat "Berikutnya":

| Selesai langkah | Diperiksa | Akibat | Error di |
|---|---|---|---|
| 1 | Jam operasional (#18) | menolak | Jam mulai / Jam selesai |
| 1 | Jeda ballroom (#20) | menolak | Jam mulai |
| 1 | Bentrok area biasa (#12) | **peringatan saja** — Remark baru ada di langkah 3 | notifikasi: "Area bentrok dengan X. Jelaskan alasannya di Remark pada langkah 3." |
| 2 | Duplikat | menolak | Nama tamu |
| Simpan | Semua yang sekarang, termasuk bentrok tanpa Remark | menolak | Remark (langkah yang sama) |

**Data per langkah harus dinormalkan dulu** lewat `ReservationInput::normalize()`
— jam yang diketik `12.00-15.00` baru terpecah di sana. Memeriksa state mentah
akan membaca jam yang salah dan menolak (atau meloloskan) hal yang keliru.

Urutan di langkah 1 mengikuti aturan yang sudah berlaku saat Simpan: **aturan
keras sebelum aturan lunak** (#20 sebelum #12), dan **duplikat persis
menyingkir** dari keduanya.

**Satu kasus yang disadari dan diterima:** di langkah 1 nama tamu belum diisi,
jadi pengecualian duplikat belum bisa bekerja — `findDuplicate()` butuh nama.
Reservasi kembar persis di ballroom karena itu tertahan di langkah 1 dengan
pesan **jeda**, bukan pesan duplikat. Pesan jeda menyebut nomor reservasi dan
nama tamu penghalangnya, jadi staf tetap langsung melihat bahwa acaranya sudah
tercatat. Di area tanpa jeda, kembaran tidak tertahan di langkah 1 (bentrok biasa
hanya peringatan) dan baru ditolak sebagai duplikat di akhir langkah 2. **Ini
bukan bug**; memindahkan Nama tamu ke langkah 1 demi kasus ini akan membongkar
urutan "jadwal duluan" yang dipilih pemilik sistem.

### 4.4 Edit tanpa wizard

Tiga kelompok yang sama sebagai tiga bagian berurutan. Pemeriksaan saat Simpan
tidak berubah. Semua kolom terlihat, jadi tidak ada error yang tersembunyi.

---

## 5. Daftar reservasi di CMS

- **Saringan Kategori** (Restaurant/Ballroom), paling depan di antara saringan,
  lewat relasi area. Bisa digabung dengan tab bulan, saringan lain, dan
  pencarian.
- **Saringan Area tidak diubah** — tetap sepuluh area, tidak menyempit mengikuti
  kategori. Gabungan yang mustahil (Ballroom + FOYE) hanya menghasilkan daftar
  kosong yang langsung terlihat.
- **Kolom Kategori** di sebelah Area, label berwarna. Kolom biasa, **bukan
  komponen layout** — satu komponen layout mematikan `<thead>` seluruh tabel
  (aturan #4).
- **Export Excel tidak mendapat kolom Kategori** (keputusan pemilik sistem).
  Tapi karena export mengikuti hasil saringan yang tampak, menyaring "Ballroom"
  lalu Export menghasilkan berkas ballroom saja — tanpa perubahan kode export.

---

## 6. Dashboard

Widget `UpcomingReservationsWidget` yang sudah ada; tidak ada widget baru.

- Tombol **Semua / Restaurant / Ballroom** setelah tombol rentang, mekanisme
  yang sama: properti `$kategori` (bawaan `semua`) dan `pilihKategori()`. Nilai
  yang tidak dikenal jatuh ke `semua` — properti Livewire bisa diubah dari
  peramban.
- **Saringan kategori di query bersama**, dipakai ketiga rentang. Aman, karena
  kategori tidak memotong periode waktu — berbeda dari saringan `>= hari ini`
  yang **tetap hanya di cabang Terdekat** (bagian Dashboard `CLAUDE.md`).
- **Batas 10 baris Terdekat berlaku sesudah disaring**: "Terdekat + Ballroom"
  berarti 10 acara ballroom terdekat.
- Pita peringatan tanggal lampau tetap ditentukan rentang saja
  (`memuatTanggalLampau()` tidak berubah). Yang batal tetap tidak ditampilkan.
  Pemeriksaan `Ability` tetap.
- Tetap enam kolom. Label kategori di bawah nama area (deskripsi kolom Area).
- Keterangan di atas tabel menyebut kategori bila dipilih: "Satu minggu penuh ·
  Ballroom. Yang batal tidak ditampilkan."

---

## 7. Kalender publik `/`

- **Saringan Semua / Restaurant / Ballroom** di baris atas kalender, gaya
  `brut-btn`, tombol aktif bertanda `aria-current`.
- **Lewat URL `?kategori=`**. Tanpa parameter = Semua, sehingga `/` tampil persis
  seperti sekarang. Nilai tidak dikenal, huruf besar, dan larik (`?kategori[]=`)
  jatuh ke Semua tanpa tumbang — disaring di batas HTTP, seperti `bulan`.
- **Terbawa ke semua tautan**: bulan sebelumnya/berikutnya dan chip (`pilih`).
  Tombol Semua menghapus parameternya.
- **"N Booking"** menghitung hasil saringan.
- **`pilih` dari kategori yang disaring keluar diabaikan**, sama seperti pilihan
  dari bulan lain sekarang.
- **Label di panel detail**: "BALLROOM 1 · Ballroom". Chip tidak berubah.
- Saringan di query `PublicCalendarController`, bukan Blade. Relasi area dimuat
  `area:id,name,category`. **`KOLOM_PUBLIK` tidak berubah** — kategori milik
  area, bukan kolom reservasi (aturan #10).
- Tautan saringan `rel="nofollow"`; halaman tetap `noindex`. `/ballroom` tidak
  disentuh.

---

## 8. Test

**Data**
- migrasi mengisi kesepuluh area dengan kategori yang benar
- migrasi melewati tabel kosong, dan melempar tanpa menulis apa pun kalau ada
  nama tak dikenal
- kolom `NOT NULL`: area tanpa kategori ditolak database
- `MasterSeeder` mengisi kategori, dan melempar kalau `KATEGORI` tidak sejalan
  dengan `$areas`
- form `/cms/areas` mewajibkan kategori; tabelnya menampilkan kolom Kategori

**Form**
- opsi Area tersaring sesuai kategori; Area terkunci sebelum kategori dipilih
- mengganti kategori mengosongkan Area yang tidak cocok
- Edit mengisi kategori dari area
- kategori tidak ikut disimpan; reservasi tetap lewat `ReservationWriter`
- wizard: langkah 1 tertahan oleh jeda ballroom (error di Jam mulai) dan jam
  operasional; bentrok area biasa hanya peringatan; langkah 2 tertahan oleh
  duplikat (error di Nama tamu); jam rentang `12.00-15.00` dinormalkan sebelum
  diperiksa; ringkasan langkah 3 benar
- Edit tanpa wizard; ketiga bagian tampil
- test Create/Edit yang sudah ada tetap hijau (yang bergantung pada letak kolom
  atau judul bagian disesuaikan)

**Daftar reservasi**
- saringan Ballroom memuat GRAND BALLROOM; Restaurant memuat VIP
- kolom Kategori tampil; `<thead>` tetap ada

**Dashboard**
- tombol kategori menyaring di ketiga rentang
- batas 10 Terdekat sesudah disaring
- nilai tak dikenal jatuh ke Semua
- pita tanggal lampau tidak terpengaruh kategori

**Kalender publik**
- saringan per kategori; tanpa parameter semua tampil
- parameter aneh dan larik tidak menumbangkan halaman
- tautan bulan dan chip membawa `kategori`
- jumlah booking mengikuti saringan; label di panel detail
- `phone` dan `email` tetap tidak pernah dimuat

**Pemeriksaan mata di peramban wajib** untuk wizard (perpindahan langkah, letak
pesan error, ringkasan) dan tombol-tombol kategori.

---

## 9. Yang sengaja TIDAK dikerjakan

- **Kolom kategori di tabel `reservations`** (2.1).
- **Tabel master kategori** (`/cms/area-categories`). Dua nilai tetap; kalau
  kelak butuh kategori ketiga, pindah dari enum ke tabel master cukup satu
  migrasi.
- **Kolom Kategori di Export Excel** — keputusan pemilik sistem (5).
- **Saringan Area yang menyempit mengikuti kategori** di daftar reservasi (5).
- **Label kategori di chip kalender publik** (7).
- **Wizard di halaman Edit**, termasuk wizard yang langkahnya bisa diklik (2.6).
- **Kategori di `/ballroom` dan kalender ballroom CMS** — kolomnya dari jeda,
  bukan kategori (2.5).
- **Kategori awal otomatis** di form (4.1).

---

## 10. Dokumen yang ikut diperbarui

- `CLAUDE.md`: **aturan #21** — kategori menempel di area, wajib, VARCHAR +
  enum, tidak disimpan di reservasi, tidak menggantikan jeda; perubahan
  bentuk data master wajib lewat **migrasi baru**, tidak menyunting migrasi yang
  sudah jalan. Catatan di bagian Dashboard (tombol kategori di query bersama)
  dan catatan wizard + pemeriksaan per langkah di dekat aturan #12/#20.
- `claude/PROGRESS.md`: status v4.

---

## 11. Urutan pengerjaan

1. **Data** — enum, migrasi, model, `MasterSeeder`, `/cms/areas`, 49 tempat di
   test dan factory
2. **Pilihan Kategori di form** — masih dengan tata letak bagian yang sekarang
3. **Wizard di Create, tiga bagian di Edit** — termasuk pemeriksaan per langkah
   dan ringkasan
4. **Daftar reservasi** — saringan dan kolom
5. **Dashboard** — tombol kategori
6. **Kalender publik** — saringan dan label
7. **`CLAUDE.md` dan `PROGRESS.md`**

Langkah 4–6 hanya bergantung pada langkah 1, bukan pada 2–3. Langkah 3 bergantung
pada 2.
