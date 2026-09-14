# Desain — Jeda Bersih-bersih Ballroom dan Kalender Ballroom (v3)

Tanggal: 2026-09-11
Melanjutkan: `claude/2026-08-20-kalender-publik-dan-nomor-reservasi-design.md` (v2)

---

## 1. Konteks

Ketiga ballroom — BALLROOM 1, BALLROOM 2, dan GRAND BALLROOM — menuntut waktu
tata ulang di antara dua acara: kursi dibereskan, ruangan dibersihkan, sekat
dikembalikan. Sistem saat ini tidak mengetahui itu. Booking pukul 13:00 tepat
setelah acara yang berakhir 13:00 tersimpan tanpa satu pun tanda, dan yang
menanggungnya tim lapangan pada hari-H.

Dokumen ini menambahkan dua hal yang diminta pemilik sistem pada 2026-09-11:

1. **Jeda bersih-bersih satu jam**, wajib, hanya untuk ketiga ballroom.
2. **Kalender ballroom** — tampilan satu hari dengan jam 00:00–24:00 sebagai
   baris dan ketiga ballroom sebagai kolom, tersedia di CMS maupun untuk umum.

Keduanya bisa dikerjakan terpisah. Bagian 4 berdiri sendiri tanpa bagian 5, dan
sebaliknya — tapi bagian 5 baru berguna penuh setelah bagian 4 ada, karena pita
bersih-bersih yang digambarnya berasal dari aturan itu.

### 1.1 Yang berubah dari keputusan sebelumnya

**Aturan #12 `CLAUDE.md` kehilangan jangkauannya di ballroom.** Aturan itu
memilih "tolak selama Remark kosong" — bukan larangan keras — karena penolakan
mentah mendorong staf mencari jalan pintas, dan pengalaman lapangan mencatat
bentrok yang sah: acara berurutan, sekat VIP dibuka. Untuk ketiga ballroom,
jalan itu kini ditutup atas permintaan eksplisit pemilik sistem. Tumpang tindih
adalah jarak negatif, jadi ia ikut tertolak keras.

Harganya disadari dan dicatat di sini supaya tidak jadi kejutan: **jalan pintas
yang tersisa adalah memendekkan jam selesai.** Staf yang butuh menyimpan bisa
menulis 10:00–12:00 padahal acaranya sampai 13:00. Sistem tidak bisa
mencegahnya, dan akibatnya kolom jam berhenti jujur. Kalau gejala itu muncul,
inilah penyebabnya, dan pertimbangkan kembali "tolak kecuali Remark diisi".

**Aturan #10 bertambah satu permukaan.** Halaman `/ballroom` terbuka tanpa login
dan menampilkan nama tamu, perusahaan, PIC, pax, dan remark — sama dengan
kalender bulanan di `/` sejak pelonggaran 2026-08-22. Yang bertambah adalah
tempatnya, bukan jenis datanya. `phone` dan `email` tetap tidak pernah ikut, dan
batas itu tetap ditegakkan lewat `select()` eksplisit di controller.

---

## 2. Keputusan arsitektur

### 2.1 Jeda menempel pada area lewat kolom, bukan daftar nama di kode

Kolom `areas.cleaning_buffer_minutes` (boleh kosong) menentukan mana yang punya
aturan jeda dan berapa lama — bukan konstanta berisi nama ballroom di dalam kode.

Alasannya konkret dan sudah pernah dibayar. Nama area di sistem ini berganti
sekali (ALL BALLROOM 1–4 → GRAND BALLROOM 1–2), dan daftar nama yang diketik di
tempat lain **berhenti cocok tanpa bersuara** — `MasterSeeder` mencari baris yang
sudah tidak ada, keluar tanpa pesan, dan pengecekan bentrok ballroom mati total
sementara seedernya tetap dilaporkan sukses (aturan #12, catatan 2026-08-28).
Daftar nama di `ConflictChecker` akan mengulang kesalahan yang sama, dengan
gejala yang sama: diam.

Konsekuensi yang diterima: nilainya bisa diubah lewat `/cms/areas` tanpa deploy,
termasuk kalau kelak VIP juga perlu jeda atau ballroom butuh 90 menit. Itu
bonus, bukan tujuan. Tujuannya menghindari daftar yang membusuk diam-diam.

### 2.2 Pemeriksa jeda terpisah dari `ConflictChecker`

| | `ConflictChecker` (sudah ada) | `CleaningBufferChecker` (baru) |
|---|---|---|
| Mendeteksi | jam benar-benar tumpang tindih | jarak antar-booking kurang dari jeda wajib |
| Akibat | ditolak selama Remark kosong (aturan #12) | ditolak, titik |
| Berlaku di | semua area | hanya area ber-`cleaning_buffer_minutes` |

Menggabungkan keduanya — misalnya dengan melebarkan jendela di dalam
`ConflictChecker` — akan membuat aturan #12 ikut berubah untuk **semua** area
sekaligus, diam-diam. Peringatan "Area bentrok" akan mulai muncul untuk booking
yang tidak tumpang tindih sama sekali, dan pesan yang menyuruh "isi Remark" akan
bertabrakan dengan penolakan keras di jalur lain.

Dipisah, masing-masing punya satu tugas, satu pesan, dan satu test.
`ConflictChecker` **tidak disentuh** oleh pekerjaan ini.

### 2.3 Satu mesin perhitungan, satu penggambar, dua permukaan

Posisi blok di layar (menit → persentase) dan pembangkitan pita bersih-bersih
dihitung **satu kali** di `App\Services\BallroomTimeline`, dipakai CMS maupun
halaman publik.

Proyek ini sudah dua kali membayar pelajaran yang sama: aturan #16 melarang
merakit ulang `paxLabel()` di tampilan mana pun, dan aturan itu lahir setelah jam
terbukti melahirkan tujuh salinan aturan "buang detiknya" sebelum
`App\Support\Jam` ada. Perhitungan geometri adalah jenis yang persis sama — dua
salinan akan berangsur berbeda, dan yang satu akan menggambar blok di tempat yang
tidak sama dengan yang lain.

### 2.4 CSS-nya sendiri, bukan kelas Tailwind

Penggambarnya satu berkas Blade dengan `<style>` di dalamnya dan nama kelas
biasa. Halaman publik memang punya Tailwind lewat `app.css`, tetapi CMS tidak:
Filament membangun CSS-nya sendiri di `public/css/filament`, terpisah, dan hanya
memuat kelas yang dipakai view bawaannya. View ber-Tailwind akan tampil benar di
`/ballroom` dan berantakan di `/cms` — alasan yang sama sudah tercatat di
`resources/views/filament/tabs-full-width.blade.php` dan di bagian Dashboard
`CLAUDE.md`.

Dengan CSS sendiri, satu berkas melayani keduanya.

---

## 3. Model data

### 3.1 Kolom `areas.cleaning_buffer_minutes`

```php
$table->unsignedSmallInteger('cleaning_buffer_minutes')->nullable()->after('photo_path');
```

Kosong berarti **tidak ada aturan jeda** — bukan nol. Perbedaannya penting saat
membaca: nol berarti "sudah dipikirkan, jedanya memang tidak ada", kosong berarti
"aturan ini tidak berlaku di sini". Keduanya berperilaku sama di pengecek, tapi
hanya yang pertama yang perlu dijelaskan kalau kelak dipertanyakan.

Tidak ada CHECK constraint. Ini aturan bisnis, bukan bentuk data — bandingkan
`area_id` yang `NOT NULL` (aturan #12), yang memang bentuk data.

### 3.2 Migrasi data, bukan hanya seeder

Nilai 60 untuk ketiga ballroom dibawa **migrasi**, bukan hanya `MasterSeeder`.

Deploy menjalankan `migrate` dan **tidak pernah** `db:seed` (`deploy/deploy.sh`).
Seeder hanya berpengaruh pada pemasangan baru, jadi perubahan master yang harus
menjangkau server yang sudah hidup wajib dibawa migrasi — persis pelajaran
`2026_09_08_000002_samakan_nama_area_dengan_master.php`.

Migrasinya mencari berdasarkan nama, dan nama yang tidak ketemu **melempar**,
tidak dilewati — sama seperti `MasterSeeder::MELIPUTI` dan `AreaPhotoSeeder::FOTO`.
Migrasi yang diam saat tidak menemukan apa-apa akan melaporkan sukses sementara
aturan jedanya tidak pernah hidup.

### 3.3 `MasterSeeder` dan form `/cms/areas`

`MasterSeeder` ikut mengisi nilainya untuk pemasangan baru. Form area mendapat
satu kolom angka opsional dengan keterangan singkat: kosong berarti tidak ada
jeda.

---

## 4. Aturan jeda

### 4.1 Definisi

Dua reservasi **berbenturan menurut aturan ini** bila seluruhnya benar:

1. Areanya beririsan — lewat `Area::occupiedAreaIds()`, sehingga GRAND BALLROOM
   mencakup BALLROOM 1 dan 2, dua arah.
2. Tanggalnya sama.
3. Jarak antar-jendela waktunya **kurang dari** jeda wajib. Jarak negatif
   (tumpang tindih) termasuk.

Jeda wajib = **nilai terbesar** di antara `cleaning_buffer_minutes` kedua area
yang terlibat. Kalau keduanya kosong, aturan ini tidak berlaku sama sekali.

Jendela waktu dihitung seperti `ConflictChecker`: reservasi tanpa `end_time`
dianggap berdurasi `config('reservation.default_duration_minutes')`.

Reservasi berstatus `cancelled` dilewati — ia tidak memakai tempat, dan karenanya
tidak perlu dibersihkan (sejalan aturan #9).

Contoh, dengan jeda 60 menit:

| Yang sudah ada | Yang baru | Hasil |
|---|---|---|
| BALLROOM 1, 10:00–13:00 | BALLROOM 1, 13:00–15:00 | ditolak (jarak 0) |
| BALLROOM 1, 10:00–13:00 | BALLROOM 1, 14:00–16:00 | diterima (jarak tepat 60) |
| BALLROOM 1, 10:00–13:00 | BALLROOM 1, 13:59–16:00 | ditolak (jarak 59) |
| BALLROOM 1, 10:00–13:00 | BALLROOM 1, 08:00–10:00 | ditolak (jarak 0, dari arah sebelum) |
| GRAND, 15:00–17:00 | BALLROOM 2, 17:30–19:00 | ditolak (area beririsan, jarak 30) |
| VIP 1, 10:00–13:00 | VIP 1, 13:00–15:00 | diterima (VIP tanpa jeda) |

### 4.2 Kelas dan tempatnya

`App\Services\CleaningBufferChecker`, bersebelahan dengan `ConflictChecker`.
Mengembalikan koleksi reservasi yang menghalangi, kosong kalau tidak ada.

### 4.3 Dua lapis penegakan

Seperti aturan #18, dan dengan pembagian yang sama:

1. **Form Filament** — pesan ramah yang menunjuk kolom Jam mulai, lewat trait
   `Concerns\ChecksCleaningBuffer` yang dipakai bersama `CreateReservation` dan
   `EditReservation`. **Jangan menyalinnya ke masing-masing halaman**; salinan
   seperti itu berangsur berbeda dan menghasilkan larangan yang berlaku saat
   membuat tapi diam saat mengubah — persis yang dihindari
   `Concerns\ChecksAreaConflicts`.
2. **`ReservationWriter`** — melempar `InvalidReservationException`, sehingga
   berlaku juga untuk seeder, tinker, dan impor.

Pemeriksaan di writer memeriksa keadaan **hasil** perubahan, bukan input mentah:
`update()` menerima array parsial, jadi memeriksa `$data` apa adanya akan menolak
perubahan pax yang tidak menyentuh jam sama sekali.

**Tidak ada lapis ketiga di database.**

### 4.4 Pesannya

Menyebut penghalangnya dan jam paling awal yang boleh — bukan sekadar menolak:

```
BALLROOM 1 dipakai 10:00–13:00 (RU-R42, Ibu Sari).
Jeda bersih-bersih 1 jam — paling awal 14:00.
```

Menyebut nomor reservasi dan nama tamu supaya staf bisa langsung menelusurinya,
dan menyebut jam paling awal supaya tidak perlu menebak-nebak sambil mencoba.

### 4.5 Data lama tidak diusik

Aturan ini berlaku saat **menyimpan**, bukan saat membaca. Baris lama yang
melanggar tetap tampil di mana pun ia tampil, tapi tidak bisa disimpan ulang
sampai jamnya dibetulkan — sikap yang sama dengan aturan #18.

---

## 5. Kalender ballroom

### 5.1 Dua rute

| Rute | Akses |
|---|---|
| `/cms/ballroom-calendar` | perlu login, mengecek `Ability::ViewReservation` seperti Policy — bukan nama role (aturan #3) |
| `/ballroom` | terbuka, tanpa Livewire — mengikuti keputusan 2.4 dokumen v2 |

Halaman CMS ditautkan di sidebar grup Reservasi.

### 5.2 `App\Services\BallroomTimeline`

Masukan: satu tanggal, dan penanda apakah ini permukaan publik.
Keluaran: data siap gambar — daftar kolom (ketiga ballroom), daftar blok berisi
posisi atas dan tinggi dalam persen, serta pita bersih-bersihnya.

Pita bersih-bersih **dibangkitkan di sini** dari `cleaning_buffer_minutes`, bukan
diketik ulang di view. Kalau jedanya diubah jadi 90 menit lewat `/cms/areas`,
gambarnya ikut berubah tanpa menyentuh kode.

### 5.3 Tata letak

Baris jam **00:00–24:00**, ditulis 24 jam (aturan #18). Tiga kolom: BALLROOM 1,
BALLROOM 2, GRAND BALLROOM. Blok GRAND BALLROOM **membentang ketiga kolom**,
karena memang itu yang terjadi secara fisik — sekali lihat terbaca bahwa kedua
ballroom ikut terpakai, tanpa pembaca perlu tahu isi `area_overlaps`.

Halaman **tergulir sendiri ke 07:00** saat dibuka. Jam operasional 08:00–22:00
(aturan #18), jadi separuh lebih dari 00:00–24:00 selalu kosong; membukanya di
00:00 berarti setiap pengunjung menggulir dulu sebelum melihat apa pun.

### 5.4 Pita bersih-bersih digambar di kedua sisi

Zona terlindung sebuah booking adalah `[mulai − jeda, selesai + jeda]`, dan
keduanya digambar. Menggambar hanya sisi sesudah akan membuat penolakan atas
booking yang berakhir tepat saat acara lain mulai terjadi **tanpa sebab yang
terlihat di layar**.

### 5.5 Garis penanda jam sekarang

Garis merah seperti contoh yang diberikan pemilik sistem, muncul **hanya** kalau
tanggal yang dilihat adalah hari ini.

Jamnya **jam venue**, bukan jam komputer yang membukanya: titik awal dari server,
ditambah selisih yang berjalan di peramban — teknik yang sama persis dengan
`TodayWidget`. `Date.now()` telanjang akan menggeser garis itu berjam-jam di
laptop yang zonanya keliru, dan pembacanya tidak akan merasa ada yang aneh.

### 5.6 Navigasi hari

Kemarin/besok dan pemilih tanggal. Tanggalnya ikut di URL
(`/ballroom?tanggal=2026-09-11`), supaya tautannya bisa dikirim ke orang lain dan
halaman publiknya bisa ditautkan langsung ke tanggal tertentu. Tanpa parameter
berarti hari ini. Parameter yang tidak terbaca sebagai tanggal jatuh ke hari ini,
tidak melempar — halaman publik tidak boleh tumbang gara-gara URL yang diketik
sembarangan.

### 5.7 Beda kedua permukaan

| | `/cms/ballroom-calendar` | `/ballroom` |
|---|---|---|
| Isi blok | nama tamu, perusahaan, PIC, pax, remark | sama |
| `cancelled` | tampil, dicoret | tidak dimuat sama sekali (aturan #9) |
| Blok bisa diklik | ya, menuju reservasinya | tidak |

Batas kolom publiknya ditegakkan lewat `select()` eksplisit di controller, bukan
dengan tidak menulisnya di Blade (aturan #10). `phone` dan `email` tidak ikut.

Remark tampil **penuh** di kedua permukaan — aturan #4. Blok yang isinya panjang
boleh menggulir di dalam dirinya sendiri, tidak boleh dipotong.

### 5.8 Data lama yang bertabrakan

Aturan bagian 4 mencegah tabrakan baru, tapi baris lama bisa sudah tumpang
tindih. Blok yang bertabrakan dalam satu kolom **berbagi lebar, bersebelahan**.
Tanpa itu satu blok menutupi yang lain, dan acara yang ada terlihat hilang dari
layar — kegagalan yang jauh lebih buruk daripada tampilan yang sesak.

---

## 6. Test

**Aturan jeda**

- jarak tepat 60 menit diterima, 59 menit ditolak
- ditolak dari kedua arah: booking baru sebelum maupun sesudah yang sudah ada
- GRAND BALLROOM memblokir BALLROOM 1 dan 2 berikut jedanya, diuji **dua arah
  terpisah** — relasi satu arah lolos kalau hanya diperiksa dari sisi keseluruhan
  (pelajaran `MasterSeederTest`)
- area tanpa `cleaning_buffer_minutes` tidak terpengaruh sama sekali
- reservasi `cancelled` dilewati
- penolakan berlaku lewat `ReservationWriter`, bukan hanya di form
- pesannya menyebut jam paling awal yang boleh
- migrasi benar-benar mengisi ketiga ballroom, dan melempar kalau namanya tidak
  ketemu

**Kalender**

- posisi dan tinggi blok untuk 10:00–13:00
- pita bersih-bersih muncul di kedua sisi
- GRAND membentang tiga kolom, BALLROOM 1 tidak
- dua blok bertabrakan tetap keduanya tergambar
- garis "sekarang" hanya pada hari ini
- `cancelled` tidak pernah dimuat di halaman publik
- `phone` dan `email` tidak pernah **dimuat** di halaman publik — diperiksa lewat
  `getAttributes()` hasil query, seperti
  `PublicCalendarTest::test_the_remaining_private_columns_are_never_even_loaded`
- label jamnya 24 jam — permukaan keenam untuk `TwentyFourHourClockTest`
- URL tanggal yang tidak terbaca jatuh ke hari ini, tidak tumbang

---

## 7. Yang sengaja TIDAK dikerjakan

- **Menggeser atau mengubah ukuran blok dengan tetikus.** Penyuntingan tetap
  lewat form, yang sudah memegang seluruh penjagaan (aturan #5, #12, #16, #18).
  Kalender ini untuk membaca.
- **Tampilan minggu atau bulan untuk ballroom.** Yang diminta tampilan hari.
- **Kalender serupa untuk area lain.** Kalau kelak diminta, `BallroomTimeline`
  sudah mengambil daftar kolomnya dari data, bukan dari nama yang diketik.
- **Kapasitas kursi dan satuan meja.** Rancangan itu ditutup 2026-09-11: memakai
  sistem yang ada.

---

## 8. Urutan pengerjaan

1. Kolom, migrasi data, `MasterSeeder`, form `/cms/areas`
2. `CleaningBufferChecker` dan testnya — tanpa menyentuh UI
3. Penegakan di `ReservationWriter`
4. Penegakan di form lewat trait, dipakai Create dan Edit
5. `BallroomTimeline` dan testnya — tanpa Blade
6. Blade penggambar, dipakai halaman CMS
7. Halaman publik `/ballroom`
8. `CLAUDE.md`: aturan baru dan catatan jangkauan aturan #12 yang menyempit

Langkah 1–4 berguna sendiri tanpa 5–8: aturannya sudah menjaga, hanya belum
tergambar.
