# Sistem Reservasi Roemah Umara

Sistem reservasi internal untuk restoran/venue. Menggantikan spreadsheet Excel.
Volume ± 15 reservasi per bulan, sekitar 8 pengguna, semua internal.

## Dokumen

- **Progress dan titik lanjut: `claude/PROGRESS.md`** — baca ini lebih dulu.
  Apa yang sudah selesai, keputusan yang sudah diambil, dan apa yang sedang
  memblokir pekerjaan berikutnya.
- Spec: `claude/2026-08-10-reservasi-roemah-umara-design.md`
- Rencana backend: `claude/2026-08-10-reservasi-roemah-umara-plan.md` (Task 0–11)
- Rencana UI: `claude/2026-08-10-reservasi-roemah-umara-plan-ui.md` (Task 12–18)
- Spec v2: `claude/2026-08-20-kalender-publik-dan-nomor-reservasi-design.md`
- Rencana v2: `claude/2026-08-20-kalender-publik-dan-nomor-reservasi-plan.md` (Task 19–24)
- Spec dan rencana v5 (catering UCR): `claude/2026-12-03-catering-ucr-design.md`,
  `claude/2026-12-03-catering-ucr-plan.md` (Task 38–44)

Kerjakan berurutan. Jangan melompat. Satu task per sesi review.
**Task 0–24 seluruhnya sudah selesai**; pekerjaan sesudahnya tercatat di
`claude/PROGRESS.md`, bukan di kedua dokumen rencana.

## Stack

PHP 8.3, Laravel 12, Filament v5.7, Livewire v4.3, MySQL, PHPUnit 11,
spatie/laravel-activitylog, spatie/laravel-permission.

## Panel Filament

Panel bernama **`cms`**, bukan `admin`.

- Provider: `app/Providers/Filament/CmsPanelProvider.php`
- `->id('cms')` dan `->path('cms')`
- URL: `/cms`, login di `/cms/login`
- Nama route: `filament.cms.*` (mis. `filament.cms.auth.login`)
- `/` adalah **kalender publik**, bukan pengalihan ke `/cms`. Staf masuk lewat
  `/cms` langsung. Sidebar CMS punya tautan **Kalender publik** ke sana, di grup
  Reservasi, dibuka di **tab baru** — staf membukanya untuk memeriksa bagaimana
  sebuah reservasi terbaca dari luar lalu kembali bekerja, dan membukanya di tab
  yang sama akan membuang formulir yang belum tersimpan. URL-nya dibangun di
  dalam closure supaya `route()` dipanggil saat sidebar dirender, bukan saat
  provider boot; kalau tidak, tautannya bisa menunjuk ke localhost di produksi.

Kata `admin` di dalam proyek ini **selalu berarti nama role**, tidak pernah nama panel.

## Dashboard

Dua widget di `app/Filament/Widgets/`, ditemukan lewat `discoverWidgets`.
`FilamentInfoWidget` bawaan sengaja dilepas — isinya versi Filament dan tautan
dokumentasi, tidak ada gunanya bagi staf.

**`TodayWidget`** — tanggal dan jam berjalan. Jamnya adalah **jam venue**, bukan
jam komputer yang membukanya: titik awalnya dari server, ditambah selisih yang
berjalan di peramban, ditampilkan lewat `Intl` dengan `timeZone: 'Asia/Jakarta'`.
Memakai `Date.now()` telanjang akan menampilkan jam laptop masing-masing orang,
dan satu laptop yang zonanya keliru membuat stafnya mencatat jam yang salah tanpa
merasa ada yang aneh. Locale `en-GB`, bukan `id-ID` — yang kedua memisahkan jam
dengan titik (`10.11.05`).

**`UpcomingReservationsWidget`** — versi ringkas tabel reservasi, enam kolom.
Punya tiga rentang:

| Rentang | Isi | Batas jumlah |
|---|---|---|
| Terdekat (bawaan) | mulai hari ini | 10 baris |
| Minggu ini | satu minggu penuh, termasuk yang lampau | tidak ada |
| Bulan ini | satu bulan penuh, termasuk yang lampau | tidak ada |

**Tombol kategori** (Semua / Restaurant / Ballroom, 2026-09-14) memakai mekanisme
yang sama dengan rentang (`$kategori`, `pilihKategori()`). Saringannya **di query
bersama** — aman, karena kategori tidak memotong periode; saringan `>= hari ini`
tetap hanya di cabang Terdekat. Batas 10 Terdekat berlaku **sesudah** disaring.
Pita tanggal lampau tetap ditentukan rentang saja. Nilai kategori yang tidak
dikenal jatuh ke Semua — properti Livewire bisa diubah dari peramban.

Minggu dan bulan memuat periode **penuh**, bukan dipotong dari hari ini:
pertanyaan "bulan ini ada apa saja" hampir selalu berarti seluruh bulannya, dan
memotongnya membuat "Bulan ini" nyaris kosong setiap akhir bulan. Saringan
`>= hari ini` karena itu hanya ada di cabang Terdekat — **jangan memindahkannya
ke query bersama**, di sana ia akan mengosongkan lagi bagian periode yang sudah
lewat, diam-diam.

Karena tanggal lampau ikut, dua penanda wajib ada dan keduanya punya test:
pita peringatan di atas tabel (`memuatTanggalLampau()`, bergantung pada RENTANG
yang dipilih — bukan pada ada tidaknya baris lampau, supaya tidak muncul-hilang
tergantung data), dan keterangan "sudah lewat" per baris di kolom Tanggal.

Hal lain yang perlu diketahui:

- **Widget mengecek `Ability`**, sama seperti Policy (aturan #3). Tanpa itu, role
  yang sengaja dibuat tanpa hak lihat reservasi tetap membaca nama tamu dan
  remark begitu membuka dashboard.
- **Reservasi `cancelled` tidak ikut**, sejalan dengan aturan #9.
- **`$isLazy = false`** pada keduanya. Widget Filament lazy secara bawaan; di
  sini itu membuat dashboard tampil sebagai kotak kosong selama sesaat setiap
  kali dibuka, dan kotak kosong terbaca sebagai "tidak ada apa-apa".
- **CSS lewat `<style>`, bukan kelas Tailwind.** Filament membangun CSS-nya
  sendiri di `public/css/filament`, terpisah dari `app.css`, dan hanya memuat
  kelas yang dipakai view bawaannya. Alasan yang sama sudah dicatat di
  `resources/views/filament/tabs-full-width.blade.php`. Sorotan hover dibatasi ke
  `.fi-wi-table` supaya tabel di halaman resource tidak ikut berubah.

## Kalender ballroom

Tampilan satu hari 00:00–24:00, tiga kolom: BALLROOM 1, BALLROOM 2, GRAND
BALLROOM. Dua permukaan: **`/cms/ballroom-calendar`** (Filament page, dicek
`Ability::ViewReservation`) dan **`/ballroom`** (publik, tanpa Livewire). Untuk
MEMBACA — penyuntingan tetap lewat form reservasi, yang memegang seluruh
penjagaan.

- **Satu mesin, satu penggambar.** Geometri dihitung sekali di
  `App\Services\BallroomTimeline`; gambarnya satu Blade `ballroom.timeline`
  yang dipakai kedua permukaan. **Jangan menghitung ulang posisi blok di
  Blade**, dan jangan membuat penggambar kedua untuk halaman publik.
- **Kolomnya dari data**: area yang punya `cleaning_buffer_minutes`, diurutkan
  id — bukan daftar nama. Pita bersih-bersih bergaris miring digambar di
  **kedua sisi** acara (zona terlindung aturan #20), tidak untuk yang batal.
- **Membentang, bukan `occupiedAreaIds()` apa adanya.** `area_overlaps` dua
  arah, jadi BALLROOM 1 juga "beririsan" dengan GRAND. X membentang ke kolom Y
  hanya bila X punya **lebih banyak** pasangan irisan daripada Y; `kolom` adalah
  kolom paling kiri yang ditutupi. Kalau kelak ada bagian yang masuk dua
  keseluruhan sekaligus, aturan ini perlu ditinjau.
- **Data lama yang tumpang tindih berbagi lebar**, bersebelahan — blok yang
  menutupi blok lain membuat acara terlihat hilang.
- **Tanggal dari `?tanggal=`**, dibaca `BallroomTimeline::tanggal()`: larik dan
  tanggal melimpah (`2026-02-30`) jatuh ke hari ini, tidak melempar.
- **CSS di `<style>`, JavaScript biasa.** Tailwind tidak dimuat Filament, dan
  Alpine belum tentu dimuat halaman publik. Warna memakai variabel Filament
  dengan cadangan.
- **Garis merah "sekarang" hanya pada hari ini**, digerakkan dengan teknik jam
  venue `TodayWidget`. Penanda test-nya atribut `data-ru-bt-sekarang`, dan
  skripnya mencari lewat **kelas** — nama kelas selalu ada di `<style>`, dan
  skrip yang menyebut atribut penanda membuat teksnya selalu tertulis, sehingga
  ketiadaannya tidak bisa diuji.
- **Rentang jam dirakit dalam satu ekspresi** — lihat aturan #18.

## Catering (UCR)

Pesanan catering — acara di **luar** venue — dicatat di tabel sendiri
`caterings` (+ pivot `catering_menu`), bernomor `UCR-1`, `UCR-2`, … dari
penghitung `counters.name = 'catering'`. Spec dan rencana v5 di `claude/`.

- **Tabel sendiri, bukan reservasi berarea "CATERING".** Aturan yang lahir dari
  ruangan — area wajib (#12), bentrok area, jeda ballroom (#20), jam operasional
  (#18) — tidak berlaku untuk catering. Memasukkannya ke `reservations` menuntut
  pengecualian di setiap aturan itu, dan pengecualian yang tersebar adalah
  tempat kebocoran. **Jangan menyatukannya kembali.**
- **Tidak ada pengecekan bentrok, sengaja** (keputusan Arnold 2026-12-03).
  Fungsinya pencatat: dua catering di jam yang sama sah, tanpa peringatan.
  Jangan menyambungkan `ConflictChecker` atau `CleaningBufferChecker` ke sini.
- **Tidak ada batas jam operasional.** Catering bisa mulai 06:00. Yang dijaga:
  jam selesai (kalau diisi) setelah jam mulai di hari yang sama, `pax_max` >
  `pax`, dan kolom wajib termasuk **PIC**.
- **Penyimpanan wajib lewat `CateringWriter`** — padanan aturan #5: idempotency,
  `version` (#6), nomor di dalam transaksi (#11), menu lewat repeater
  `menu_items` yang di-`sync()` writer (#15). Halaman Create/Edit memakai trait
  `Caterings\Pages\Concerns\SavesThroughCateringWriter`.
- **Lima hak sendiri:** `catering.view|create|update|delete|confirm`.
  `reservation.confirm` **tidak** meloloskan CONFIRMED catering. Hanya perubahan
  **menjadi** CONFIRMED yang dijaga; staf tanpa hak tetap bisa mengubah remark
  pesanan yang sudah dikonfirmasi. Admin mendapat kelimanya; `staff` tidak.
- **Kalender:** `CateringTimeline` menghitung, Blade `catering.timeline`
  menggambar, dipakai `/cms/catering-calendar` dan `/kalender-ucr`. Satu jalur,
  tanpa kolom ruangan. Klik blok membuka `<dialog>` detail; di CMS dialognya
  memuat tautan Ubah. Pembagian lebar blok yang berimpit ada di
  `App\Support\TimelineLanes`, **dipakai bersama `BallroomTimeline`** — jangan
  menyalinnya kembali ke salah satunya.
- **Dua tampilan: Harian dan Bulanan** (2026-12-03), di CMS dan publik. Ada
  `?bulan=` di URL — apa pun isinya — berarti bulanan; nilai asing jatuh ke
  bulan berjalan. `CateringTimeline::forMonth()` memakai query yang sama dengan
  `forDate()`, jadi batas kolom publik tidak tersalin. Kotak tanggal dari
  `MonthGrid`. Panel detail satu partial (`catering._detail`) untuk keduanya,
  begitu juga token warna dan tombol (`catering._gaya-dasar`). Tombol pilihan
  tampilan **tetap di kalender catering** — dulu tombol "Kalender bulanan" di
  `/kalender-ucr` menuju kalender reservasi di `/`.
- **Master klien `/cms/clients`** (2026-12-04). `caterings.client_id` wajib,
  `client_name` sudah dibuang — nama klien satu sumber, unik tanpa membedakan
  huruf besar. Kontak klien adalah kontak **bawaan**: memilih klien di form
  menyalin kontak, telepon, dan email ke pesanan, dan pesanan boleh punya kontak
  sendiri tanpa mengubah data klien (pilihan a). Lokasi hanya diisi dari alamat
  klien kalau masih kosong. Tombol "+ Klien baru" di form memakai isian yang
  sama dengan halaman klien (`ClientForm::fields()`). Hak klien mengikuti hak
  catering (`ClientPolicy`) — tidak ada permission baru. Klien yang punya
  pesanan tidak bisa dihapus. Halaman publik memuat klien hanya
  `client:id,name`: tabel clients juga berisi kontak pribadi.
- **Publik `/kalender-ucr`:** hanya `Catering::KOLOM_PUBLIK` yang dimuat
  (`phone`, `email`, `contact_person` tertutup), catering batal disaring di
  query, `noindex` lewat `layouts.public`. `CateringCalendarPublicTest` memeriksa
  `getAttributes()`. Seperti halaman publik lain: remark ikut terbaca siapa pun
  yang punya tautannya.

## Export Excel

Tombol **Export Excel** di toolbar `/cms/reservations`, dilayani
`App\Services\ReservationSpreadsheet`.

Memakai **openspout**, yang sudah ikut sebagai dependensi Filament — jangan
menambah `maatwebsite/excel` untuk ini. Sengaja **bukan**
`Filament\Actions\ExportAction`: yang itu mengantre lewat job batch dan menuntut
tabel `exports` berikut worker yang hidup, sedangkan setahun penuh data di sistem
ini masih di bawah dua ratus baris dan selesai seketika. Antrean hanya menambah
satu bagian yang bisa rusak diam-diam kalau worker mati.

Yang perlu dijaga:

- **Yang diekspor adalah hasil saringan yang sedang tampak**
  (`getFilteredSortedTableQuery()`), bukan seluruh tabel. Tab bulan, filter,
  rentang tanggal, pencarian, dan urutannya semua ikut. Menyaring satu bulan lalu
  mendapat berkas berisi segalanya adalah kejutan yang tidak diminta siapa pun.
- **Judul dan isi kolom ditulis sebagai satu larik** di `kolom()`. Memisahkannya
  membuat berkas melenceng satu kolom tanpa ada yang tahu sampai dibuka di Excel.
- **Susunan berkas: judul, baris kosong, kepala kolom, data.** Baris kosongnya
  bukan hiasan — tanpa jeda, Excel membaca judul sebagai bagian dari tabel begitu
  penggunanya menekan Sort/Filter atau membuat PivotTable, dan judulnya ikut
  tersortir sebagai data. Ditulis sebagai satu sel kosong (`['']`), bukan larik
  kosong: openspout menulis larik kosong sebagai `<row/>` tanpa isi dan pembaca
  spreadsheet melewatinya.
- **Judul dan nama berkas mengikuti KUNCI tab** (`2026-08` / `all`), bukan
  labelnya. Label dibangun ulang tiap bulan oleh `ListReservations::getTabs()` dan
  bergantung locale; kuncinya tetap dan bisa dibaca sebagai tanggal.
- **Nama berkas memuat periode dan waktu pembuatan** —
  `reservasi-2026-08-2026-08-25-1033.xlsx` berarti "isi Agustus 2026, diambil 25
  Agustus pukul 10:33". Periodenya menjawab "isinya apa", jamnya menjawab "yang
  mana yang paling baru" ketika bulan yang sama diekspor berkali-kali.
- **Berkas sementara lalu `->download()`, bukan `openToBrowser()`.** Aksi Filament
  berjalan di dalam permintaan Livewire; menulis langsung ke output akan
  menyisipkan isi berkas ke tengah balasan JSON-nya.

Testnya **membaca kembali** berkas yang dihasilkan. Berkas .xlsx yang rusak tetap
terkirim dengan status 200 dan content-type yang benar — yang ketahuan hanya saat
Excel menolaknya. Pembacanya menyalakan `SHOULD_PRESERVE_EMPTY_ROWS` supaya baris
kosong pemisah judul ikut terlihat.

## Foto panduan area

Kolom `areas.photo_path` (nullable). Muncul sebagai pratinjau di form reservasi
begitu areanya dipilih, dan sebagai thumbnail di daftar `/cms/areas`. Tujuannya
satu: staf yang belum hafal ruangan sering ragu antara FOYE dan KORIDOR.

- **Hanya di CMS.** Tidak pernah dirender kalender publik, dokumen PDF, atau
  berkas export. Menambahkannya ke halaman publik berarti menambah `photo_path`
  ke `select()` di `PublicCalendarController`, dan itu tunduk pada aturan #10.
- **Kolomnya menyimpan path relatif, bukan URL.** URL dibangun saat dirender
  lewat `Area::photoUrl()`. Menyimpan URL penuh akan membekukan `APP_URL` lama
  ke dalam baris database — kesalahan yang sudah pernah dibayar pada tautan
  kalender publik di sidebar.
- **Kosong itu sah, dan dikatakan.** Area yang sudah dipilih tapi belum difoto
  menampilkan placeholder `public/img/no-image.svg` — bukan ruang kosong, dan
  yang paling penting bukan `<img>` bersrc kosong atau bersrc yang menunjuk
  berkas hilang. Peramban menampilkan kedua yang terakhir sebagai ikon gambar
  rusak, dan staf membacanya sebagai "sistemnya error", bukan "areanya belum
  difoto".

  Sampai 2026-09-10 pratinjaunya disembunyikan seluruhnya. Diganti atas
  permintaan pemilik sistem; alasan aslinya tidak dibuang, justru itu yang
  menentukan bentuk placeholder-nya — ia **bertulisan**, sehingga mengatakan
  keadaannya alih-alih menyisakan ruang kosong yang juga bisa dibaca sebagai
  form yang belum selesai memuat.

  Placeholder-nya tinggal di `public/`, **bukan** di `storage/`: yang kedua
  di-exclude dari rsync deploy, jadi ia akan hilang saat server dipasang ulang
  dan berubah jadi ikon gambar rusak yang ia ada untuk mencegahnya. Sebelum ada
  area yang dipilih tidak ada apa-apa yang dirender — placeholder menjawab
  "mana fotonya?", dan pertanyaan itu belum ada.

- **`Area::photoUrl()` mengembalikan null kalau berkasnya tidak ada**, bukan
  hanya kalau kolomnya kosong. Kolom terisi belum berarti berkasnya ada: foto
  unggahan tinggal di `storage/`, yang tidak ikut git dan tidak ikut deploy,
  sehingga server yang dipasang ulang datang dengan baris database utuh dan
  folder fotonya kosong. Itulah yang membuat form jatuh ke placeholder alih-alih
  menunjuk 404. `ImageColumn` di tabel sudah bersikap begitu sejak awal: ia
  mengecek keberadaan berkas dan tidak merender apa pun kalau tidak ketemu.
- **Fotonya bisa diklik untuk diperbesar; placeholder tidak.** Thumbnail 180px
  cukup untuk membedakan FOYE dari KORIDOR, tapi tidak untuk melihat penataan
  meja. Klik membuka `<dialog>` bawaan peramban — dipilih justru karena latar
  gelap, Esc-untuk-menutup, dan jebakan fokusnya sudah benar sejak awal, juga
  bagi yang memakai keyboard saja; overlay buatan sendiri harus mengerjakan
  ketiganya ulang. Alpine dipakai dua baris saja, dan ia memang sudah ada di
  panel ini.

  Foto yang terbuka **tetap di tengah layar** dengan jarak aman ke keempat
  tepinya (88vw/88vh pada pembungkusnya, bukan pada gambarnya — tombol tutup
  berpaut ke sudut pembungkus itu, jadi ia mengikuti tepi foto seberapa pun
  ukurannya). Tombol tutupnya **sengaja mencolok**: lingkaran putih bergaris
  gelap, menggantung sedikit di luar sudut foto. Foto area berlatar apa saja,
  terang maupun gelap, dan tombol tutup yang menyatu dengan gambar di
  belakangnya sama saja dengan tidak ada. Ia diberi `autofocus`, supaya yang
  memakai keyboard langsung berdiri di sana. Esc dan klik-latar tetap bekerja,
  tapi keduanya tidak terlihat, dan layar sentuh tidak punya Esc sama sekali.

  **Tombolnya wajib `type="button"`, dan TIDAK boleh dibungkus `<form>`.**
  Versi pertamanya memakai `<form method="dialog">` — cara bawaan peramban
  menutup dialog tanpa JavaScript — dan itu bug (2026-09-10). Skema Filament
  dirender di dalam `<form wire:submit="create">`, dan `<form>` di dalam
  `<form>` adalah HTML tidak sah: parser peramban membuang tag bagian dalam
  diam-diam, tombolnya jatuh jadi milik form Filament, dan `type="submit"`
  membuat kliknya **mencoba menyimpan reservasi** alih-alih menutup foto.

  Yang perlu diingat dari kejadian itu bukan cuma aturannya: **test bisa hijau
  sepanjang bug itu hidup.** Pembuangan tag terjadi di parser peramban,
  sedangkan HTML dari server memang berisi form bersarangnya, sehingga test
  yang memeriksa keberadaan tombolnya tidak menangkap apa pun.
  `test_the_close_button_never_nests_a_form` karena itu memeriksa **markupnya**
  — tidak ada `<form>` di antara penanda dialog dan `</form>` penutup form
  Filament yang membungkusnya, dan tombolnya `type="button"`. Batasnya `</form>`
  penutup, bukan akhir dokumen: sejak form Create jadi wizard (2026-09-14),
  halaman merender form modal aksi Filament **sesudah** form utama ditutup —
  bersebelahan, bukan bersarang.

  Seluruh markup pembesarnya — **termasuk aturan CSS-nya** — hanya dirender
  kalau fotonya benar-benar ada. Bukan kerapian: kursor `zoom-in` di atas
  tulisan "No image" menjanjikan sesuatu yang tidak ada, dan staf yang
  mengkliknya lalu tidak mendapat apa-apa akan mengira sistemnya menggantung.
  Testnya memeriksa persis itu lewat ketiadaan penanda `ru-area-photo-dialog`,
  jadi menaruh CSS-nya di luar percabangan akan membuat test itu merah.

  Berlaku di halaman **Create dan Edit** sekaligus, karena `ReservationForm`
  adalah satu skema yang dipakai bersama keduanya — sama seperti
  `Concerns\ChecksAreaConflicts` di aturan #12. **Jangan membelahnya jadi
  perilaku per halaman**; ada test yang menjaga halaman Edit tetap ikut.

- **Diperkecil di peramban sebelum diunggah**, bukan di server — foto dari HP
  rutin 3–5 MB, dan mengecilkannya di server menuntut ekstensi gambar terpasang
  di VPS.

**Foto unggahan TIDAK ikut git.** Ia di `storage/app/public/area/`, dan rsync
deploy meng-exclude `storage/` — jadi unggahan staf selamat dari setiap deploy,
tapi hilang kalau server dipasang ulang. Sepuluh foto bawaan di
`public/img/area/` ada justru untuk itu, dan `AreaPhotoSeeder` menyalinnya masuk:

```
php artisan db:seed --class=AreaPhotoSeeder
```

Seeder itu tidak ikut `db:seed` polos (sama seperti `ReservationDemoSeeder`) dan
**tidak menimpa foto yang sudah ada** — kalau tidak, menjalankannya ulang setelah
menambah area baru akan diam-diam mengembalikan foto yang baru diunggah staf ke
foto bawaan. Nama area → nama berkas didaftarkan tegas di `AreaPhotoSeeder::FOTO`
dan nama yang tidak ketemu **melempar**, tidak dilewati — pelajaran yang sama
dengan `MasterSeeder::MELIPUTI` di aturan #12.

## Database

Development dan test memakai database **terpisah**:

- Development: `ru_reservation` (dari `.env`)
- Test: `ru_reservation_test` (dari `phpunit.xml`)

Sebelumnya keduanya satu database, dan `RefreshDatabase` menghapus seluruh data uji
coba manual setiap kali `php artisan test` dijalankan. Itu memang keputusan sadar
pada awalnya, tapi terbukti mengganggu, jadi dipisah pada 2026-08-22 persis seperti
yang diantisipasi catatan lama ini — hanya `DB_DATABASE` di `phpunit.xml` yang
berubah, tidak ada perubahan kode.

Database test dibuat sekali dengan:

```sql
CREATE DATABASE ru_reservation_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Kalau mesin lain menjalankan test dan gagal menyambung, itu sebabnya.

**Data contoh** untuk melihat tampilan berisi:

```
php artisan db:seed --class=ReservationDemoSeeder
```

Seeder itu sengaja tidak ikut `db:seed` polos, supaya sistem yang baru dipasang tidak
berisi tamu palsu. Aman dijalankan berulang: penulisannya lewat `ReservationWriter`,
jadi idempotency-nya mencegah data kembar.

**Akun.** `db:seed` hanya membuat satu akun: admin `roemahumara@gmail.com`. Sandi
awalnya **`Umara2026!`**, ditulis tegas sebagai konstanta `SANDI_BAWAAN` di trait
`Concerns\ReadsInitialPassword`. `INITIAL_USER_PASSWORD` di `.env` masih dibaca dan
**menimpa** nilai itu kalau diisi; kosong atau masih placeholder berarti "pakai yang
bawaan".

Sampai 2026-09-10 nilai kosong membuat seeder **berhenti melempar**. Penjagaan itu
lahir dari pemasangan VPS 2026-08-24 — akun admin lahir bersandi placeholder tanpa
satu pun tanda, lalu login ditolak dengan pesan yang sama persis untuk email tidak
terdaftar, sandi salah, dan akun nonaktif (Filament menyamakan ketiganya dengan
sengaja), sehingga penyebabnya mustahil dibedakan dari layar. Masalah itu tetap
tertutup dengan cara lain: sandi yang terbentuk sekarang selalu **diketahui**, bukan
tebakan. Yang hilang adalah ongkosnya — `db:seed` di mesin yang `.env`-nya belum
disunting tidak lagi gagal, termasuk saat yang dibutuhkan cuma tabel master.

Dua hal yang harus tetap disadari. `Umara2026!` ada di dalam repositori dan riwayat git,
jadi ia sandi **awal**, bukan sandi tetap: di server yang terbuka ke internet isi
`INITIAL_USER_PASSWORD` **sebelum** seeder pertama kali dijalankan. Dan
`firstOrCreate` tidak pernah memperbaiki akun yang terlanjur jadi — mengganti sandi
sesudahnya hanya bisa lewat panel, satu per satu.

Sepuluh akun staf ada di `StaffSeeder` (tidak ikut `db:seed` polos), memakai sandi
dan trait yang sama — jangan menyalin pembacaan sandinya ke masing-masing seeder.
Sandi bersama itu keadaan sementara: selama belum diganti masing-masing,
`activity_log` bisa menunjuk orang yang keliru. Nilai harfiah `Umara2026!` dijaga
`DatabaseSeederTest` dan `StaffSeederTest`, jadi mengganti konstantanya tanpa
memperbarui berkas ini akan membuat test berbunyi.

## Aturan yang tidak boleh dilanggar

1. **MySQL, bukan SQLite, termasuk untuk test.** `dedupe_key` memakai generated
   stored column dengan `IF()`, `CONCAT_WS()`, `DATE_FORMAT()`, `TIME_FORMAT()`.
   Menjalankan test di SQLite akan melewati constraint terpenting tanpa memberi tanda.

2. **Update model lewat `$model->save()`, bukan `Model::where()->update()`.**
   Update massal tidak memicu event Eloquent, sehingga `activity_log` tidak tercatat
   dan audit trail bolong tanpa error.

3. **Policy mengecek `Ability`, tidak pernah nama role.** Dilarang menulis
   `hasRole('admin')` atau membuat `User::isAdmin()`. Yang benar:
   `$user->can(Ability::DeleteReservation->value)`.

4. **Remark selalu ditampilkan penuh.** Dilarang `->limit()`, `->words()`,
   `->toggleable()`, atau menyembunyikan di balik hover/tombol. Satu pengecualian:
   chip kalender, yang menggantinya dengan panel detail.

   Di tabel, remark adalah **kolom biasa** dengan `->wrap()`. Sebelumnya aturan ini
   mewajibkan `Panel`, dan itu keliru: Filament mematikan `<thead>` seluruh tabel
   begitu ada satu komponen layout di level atas (`HasColumns::pushColumns` menyetel
   `hasColumnsLayout`, dan `index.blade.php` hanya merender header kalau flag itu
   false). Akibatnya nomor reservasi dan pax tampil sebagai angka telanjang tanpa
   judul kolom, dan pengguna melaporkan tabelnya tidak terbaca. Diganti 2026-08-22.
   `ReservationsTableTest::test_the_table_keeps_its_header_row` menjaga agar
   komponen layout tidak masuk lagi diam-diam.

   Berlaku juga di **widget dashboard** dan **berkas export** — di keduanya
   remark tampil utuh, dan masing-masing punya test yang menjaganya.

5. **Penyimpanan reservasi wajib lewat `ReservationWriter`.** Halaman Create dan Edit
   Filament meng-override `handleRecordCreation()` dan `handleRecordUpdate()`. Tanpa
   itu, idempotency dan optimistic lock terlewati diam-diam.

6. **Optimistic lock memakai kolom `version` (integer), bukan `updated_at`.**
   TIMESTAMP MySQL berpresisi detik.

7. **Tidak ada Inertia, React, Breeze, Ziggy, atau Filament Shield.**

8. **Bersihkan cache permission spatie setiap kali role disimpan**
   (`forgetCachedPermissions()`). Kalau terlewat, gejalanya terlihat seperti
   "sistem tidak menyimpan perubahan".

9. **Reservasi berstatus `cancelled` tidak pernah tampil di halaman publik.**
   Blade publik memperlakukan segala yang bukan CONFIRMED sebagai "Sedang
   dijajaki", jadi reservasi batal yang ikut termuat akan terbaca pengunjung
   sebagai slot terpakai padahal sudah bebas. Disaring di `PublicCalendarController`,
   bukan di Blade. Karena alasan yang sama, `ConflictChecker` juga melewatinya —
   reservasi batal tidak memakai tempat. Di kalender staf ia tetap tampil, dicoret.

10. **Halaman publik: hanya `phone` dan `email` yang masih tertutup.** Batasnya
   ditegakkan lewat `select()` eksplisit di `PublicCalendarController`, bukan
   dengan tidak menulisnya di Blade. Daftarnya konstanta
   `PublicCalendarController::KOLOM_PUBLIK` (sejak 2026-09-14), dipakai juga
   `BallroomTimeline` untuk kalender ballroom — **satu daftar untuk semua
   permukaan publik**. Jangan menyalinnya ke tempat lain: menarik satu kolom
   dari satu halaman sementara halaman lain tetap membukanya adalah kebocoran
   yang tidak terlihat.

   **Permukaan publik ketiga: `/kalender-ucr`** (catering, 2026-12-03) punya
   daftarnya sendiri, `Catering::KOLOM_PUBLIK`, karena tabelnya lain. Yang
   tertutup di sana: `phone`, `email`, dan juga `contact_person`. Catering batal
   tidak dimuat. Lihat bagian **Catering**.

   **Permukaan publik kedua: `/ballroom`** (kalender ballroom, 2026-09-14).
   Kolom terlarangnya sama dan ditegakkan di tempat yang sama — `select()` di
   `BallroomTimeline::forDate(publik: true)` memakai `KOLOM_PUBLIK`, bukan daftar
   sendiri. Reservasi `cancelled` juga disaring di query itu (aturan #9).
   `BallroomCalendarPublicTest::test_the_remaining_private_columns_are_never_even_loaded`
   memeriksa `getAttributes()` model yang diserahkan ke view.

   **Saringan kategori `?kategori=`** di `/` (2026-09-14) lewat relasi area —
   kategori milik area, bukan kolom reservasi, jadi `KOLOM_PUBLIK` tidak berubah
   (aturan #21). Nilai asing, huruf besar, dan larik jatuh ke Semua; tautan bulan
   dan chip membawa parameternya. Dilarang menambahkan keduanya ke `select()`
   itu — keduanya kontak pribadi tamu, dan nilainya justru bertambah sekarang
   karena semua konteks di sekitarnya sudah terbuka.

   Halaman ini dulu dibatasi lima kolom. Pada 2026-08-22 dilonggarkan bertahap
   atas permintaan eksplisit pemilik sistem: `pax`, `menu_style_id`, lalu
   `guest_name`, `pic_id`, `remark`, lalu `company`. Yang perlu disadari pembaca
   berkas ini: halaman terbuka tanpa login, sedangkan remark di sistem ini
   terbiasa memuat keterangan pembayaran.

   **Tidak diindeks mesin pencari (2026-09-14, keputusan pemilik sistem).**
   Layout publik membawa `<meta name="robots" content="noindex, nofollow">`,
   berlaku untuk `/` dan `/ballroom` sekaligus. Halamannya tetap bisa dibuka
   siapa pun yang punya tautannya — `noindex` hanya menjauhkannya dari hasil
   pencarian, bukan pengganti login. **`robots.txt` sengaja TIDAK
   `Disallow: /`**: Google yang dilarang membuka halaman tidak pernah membaca
   tanda `noindex`, dan halaman yang terlanjur terindeks tetap tercantum.
   `SearchEngineIndexingTest` menjaga keduanya.
   Menariknya kembali cukup dengan menghapus kolomnya dari `select()`; Blade akan
   menampilkan nilai kosong, bukan error.

   `PublicCalendarTest::test_the_remaining_private_columns_are_never_even_loaded`
   memeriksa `getAttributes()` hasil query, sehingga kolom terlarang ketahuan
   sudah pada tahap dimuat, bukan menunggu bocor di Blade.

11. **`NumberSequence::next()` wajib dipanggil di dalam transaksi.** Di luar
    transaksi, `FOR UPDATE` tidak menahan apa pun. Nomor reservasi ditetapkan sekali
    saat pembuatan dan tidak pernah berubah.

12. **Bentrok area tidak dilarang, tapi menuntut penjelasan di Remark.** Kalau
    area, tanggal, dan jamnya tumpang tindih dengan reservasi lain, penyimpanan
    ditolak selama Remark kosong; begitu diisi, tersimpan dan peringatan "Area
    bentrok" tetap muncul. **Jangan menggantinya jadi larangan keras** — di
    lapangan ada bentrok yang sah (acara berurutan, sekat VIP dibuka), dan
    penolakan mentah mendorong staf mengosongkan kolom Area supaya bisa
    menyimpan. Begitu Area kosong, pengecekan bentrok mati total untuk baris itu.

    **Area wajib diisi** justru karena aturan ini: area kosong membuat
    `ConflictChecker` melewati barisnya sepenuhnya, sehingga kewajiban menjelaskan
    bentrok bisa dihindari cukup dengan tidak mengisi area.

    **Ditegakkan berlapis, dan itu disengaja.** Area wajib di tiga tempat: form
    Filament (pesan ramah, menunjuk kolom), `ReservationWriter` (berlaku untuk
    seeder, tinker, dan kode lain — melempar `InvalidReservationException`), dan
    kolom `area_id` yang `NOT NULL` di database (berlaku bahkan untuk SQL
    langsung dan impor). Kewajiban menjelaskan bentrok di Remark hanya di dua
    lapis pertama; itu aturan bisnis, bukan bentuk data.

    Penjagaan di writer memeriksa keadaan **hasil** perubahan, bukan input mentah.
    `update()` menerima array parsial, jadi memeriksa `$data` apa adanya akan
    menolak perubahan pax yang tidak menyentuh area sama sekali.

    Aturannya ada di trait `Concerns\ChecksAreaConflicts`, dipakai bersama Create
    dan Edit. **Jangan menyalinnya kembali ke masing-masing halaman** — salinan
    seperti itu berangsur berbeda dan menghasilkan larangan yang berlaku saat
    membuat tapi tidak saat mengubah. Pemeriksaannya berjalan **sebelum**
    penulisan; `warnAboutConflicts()` sesudahnya.

    **Form Create adalah wizard tiga langkah (2026-09-14); Edit tiga bagian di
    satu halaman.** Isinya satu sumber — `ReservationForm::jadwalDanTempat()`,
    `tamu()`, `menuDanCatatan()` — yang berbeda hanya wadahnya. Di wizard, tiap
    aturan diperiksa **saat "Berikutnya" di langkah tempat kolomnya berada**,
    karena Filament tidak kembali sendiri ke langkah yang error: jeda ballroom
    menolak di langkah 1, bentrok area biasa hanya **peringatan** di langkah 1
    (`warnAboutConflictsBeforeRemark()`, karena Remark baru ada di langkah 3),
    duplikat menolak di langkah 2. Data diperiksa **sesudah**
    `ReservationInput::normalize()`, dengan `guest_name` dijamin string.
    Pemeriksaan saat Simpan dan lapis writer tetap berjalan. Jangan membuat
    wizard di Edit, dan jangan membuat langkahnya `skippable` — keduanya membawa
    kembali error yang tersembunyi di langkah lain.

    **Area bisa saling meliputi.** GRAND BALLROOM adalah BALLROOM 1 dan 2 dengan
    sekat dibuka, dicatat di tabel `area_overlaps` dan dipakai `ConflictChecker`
    lewat `Area::occupiedAreaIds()`. Relasinya disimpan **dua arah**; selalu
    memakai `Area::overlapWith()`, jangan `attach()` langsung — kalau hanya satu
    arah, bentroknya cuma terdeteksi ketika pengguna kebetulan memesan dari sisi
    yang benar dan diam dari sisi sebaliknya. Dua bagian yang berbeda (BALLROOM 1
    dan BALLROOM 2) sengaja TIDAK saling meliputi.

    Pasangannya didaftarkan di konstanta `MasterSeeder::MELIPUTI`, **bukan
    diketik ulang** di dalam method penghubungnya. Sampai 2026-08-28 nama-nama
    itu ada di dua tempat, dan ketika daftar master diganti (ALL BALLROOM 1–4
    jadi GRAND BALLROOM 1–2) methodnya tidak ikut berubah: ia mencari baris yang
    sudah tidak ada, **keluar tanpa suara**, dan seeder tetap dilaporkan sukses
    sementara pengecekan bentrok ballroom mati total. Karena itu nama yang tidak
    ketemu sekarang **melempar**, tidak dilewati.
    `MasterSeederTest::test_seeder_links_grand_ballroom_to_its_parts_both_ways`
    menjaga akibatnya, bukan isi tabelnya — dan menguji kedua arah terpisah,
    karena relasi satu arah lolos kalau hanya diperiksa dari sisi keseluruhan.

    Duplikat persis dikecualikan: ia juga terbaca sebagai bentrok area, tapi
    pesan "sudah ada reservasi atas nama X" lebih menolong daripada "isi Remark".
    Penjaga ini memanggil `ReservationWriter::findDuplicate()` lalu menyingkir —
    jangan menyalin ulang logika dedupe-nya ke tempat ketiga.

    **Ketiga ballroom kini di luar jangkauan aturan lunak ini (2026-09-14).** Di
    area yang punya `cleaning_buffer_minutes`, tumpang tindih adalah jarak
    negatif dan ditolak keras oleh aturan #20 — mengisi Remark tidak lagi
    meloloskannya. Diminta eksplisit pemilik sistem. Harganya disadari: jalan
    pintas yang tersisa adalah **memendekkan jam selesai** (menulis 10:00–12:00
    untuk acara yang sebenarnya sampai 13:00), dan sistem tidak bisa mencegahnya.
    Kalau jam selesai ballroom mulai terlihat tidak jujur, inilah sebabnya —
    pertimbangkan kembali "tolak kecuali Remark diisi" untuk ballroom.

13. **Selesai create atau edit, kembali ke index.** Disetel sekali di
    `CmsPanelProvider` lewat `->resourceCreatePageRedirect('index')` dan
    `->resourceEditPageRedirect('index')`, sehingga berlaku untuk semua resource
    termasuk yang dibuat nanti. **Jangan meng-override `getRedirectUrl()` di
    halaman mana pun** — override lokal mengalahkan setelan panel diam-diam, dan
    itulah yang dulu membuat CreateReservation lompat ke halaman view.
    `ReservationFilamentTest::test_creating_redirects_back_to_the_list` menjaganya.

14. **Master (Area, EventType, Menu) tidak punya kolom urutan.** Daftarnya
    diurutkan `id`. `sort_order` dihapus 2026-08-22 karena menuntut pengelola
    memikirkan angka setiap menambah baris, padahal isinya belasan dan urutan
    tampilnya tidak pernah jadi persoalan. Urutan larik di `MasterSeeder` tetap
    menentukan urutan di layar, karena id mengikuti urutan penyisipan.

15. **Menu dipesan lewat pivot, bukan kolom.** Satu reservasi bisa memesan banyak
    menu, masing-masing dengan porsinya sendiri di `menu_reservation.pax`. Porsi
    TIDAK diturunkan dari `reservations.pax` — minuman kerap dipesan lebih banyak
    daripada jumlah tamu.

    Repeaternya di form bernama **`menu_items`, bukan `menus`**. Memakai nama
    relasi membuat Filament menyimpan pivotnya sendiri lewat relationship
    handling, sehingga penulisan lolos dari `ReservationWriter` (aturan #5) dan
    terjadi di luar transaksi. Writer yang melakukan `sync()`, di dalam transaksi
    yang sama dengan penyimpanan reservasinya.

    Pada `update()`, kunci `menu_items` yang **tidak dikirim** berarti "jangan
    sentuh menu"; larik **kosong** berarti "hapus semua". Menyamakan keduanya
    membuat perubahan pax saja diam-diam menghapus pesanan.

    Tiap item yang dipesan boleh punya **catatan sendiri** di
    `menu_reservation.remark` — "tidak pedas", "saus dipisah". Terpisah dari
    remark reservasi: yang itu tentang acaranya, yang ini dibaca dapur saat
    menyiapkan hidangannya. Tampil penuh di CMS dan halaman publik, tidak boleh
    dipotong (aturan #4).

    Kategori menu adalah **tabel master** `menu_categories`, bisa ditambah lewat
    `/cms/menu-categories` atau langsung dari form menu. Sampai 2026-08-23 ia
    konstanta `Menu::CATEGORIES`; itu mencegah salah ketik tapi menuntut
    menyunting PHP setiap kali kategori baru dibutuhkan. Urutan tampil daftar
    menu mengikuti id kategori (`Menu::scopeInMenuOrder`), sehingga kategori baru
    muncul di bawah.

16. **Pax boleh berupa rentang.** `pax` wajib dan berarti batas **bawah**;
    `pax_max` boleh kosong, dan kosong berarti jumlahnya sudah pasti. Batas atas
    harus lebih besar daripada batas bawah — ditegakkan di form dan di
    `ReservationWriter`, terhadap keadaan **hasil** perubahan, sehingga menaikkan
    `pax` saja tanpa menyentuh `pax_max` tetap tertangkap.

    **Porsi menu terisi dari batas ATAS** (`Reservation::paxUntukDapur()`).
    Dapur menyiapkan untuk jumlah terbanyak yang mungkin datang; kekurangan
    makanan di tengah acara lebih mahal daripada kelebihan. Tetap bisa diubah per
    item — minuman kerap dipesan lebih banyak daripada jumlah tamu (aturan #15).

    Tampilannya dirakit `Reservation::paxLabel()` — `"50"` atau `"10–14"`, en
    dash seperti rentang jam. **Jangan menulis ulang perakitan itu** di tampilan
    mana pun: tabel, widget, infolist, kalender publik, dan dokumen cetak
    menampilkan hal yang sama, dan lima salinan akan berangsur berbeda — persis
    yang terjadi pada jam sebelum `App\Support\Jam` ada.

    Di berkas export ia **dua kolom angka** (`Pax`, `Pax maks`), bukan satu kolom
    teks: berkas itu dibaca untuk dijumlah dan disaring, dan teks mematikan
    keduanya.

    `pax_max` **tidak** ikut di halaman publik (aturan #10) — reservasi 10–14
    terbaca "10 orang" di sana, angka yang sudah pasti dan bukan angka yang
    keliru. Menambahkannya cukup menyisipkan `'pax_max'` ke `select()` di
    `PublicCalendarController`, dan itu keputusan pemilik sistem.

17. **Jam adalah `App\Support\Jam`, bukan string.** `start_time` dan `end_time`
    di-cast lewat `App\Casts\JamCast`. Sebelum 2026-08-25 keduanya string mentah
    dari MySQL, dan tujuh tempat menulis `substr((string) $r->start_time, 0, 5)`
    sendiri-sendiri — tujuh salinan aturan "buang detiknya".

    **Kolom databasenya TETAP `TIME`.** Jangan mengubahnya: `dedupe_key` adalah
    generated stored column yang memakai `TIME_FORMAT()` di dalam MySQL
    (aturan #1). Yang berubah hanya bentuknya di PHP.

    **Tiga bentuk, tiga alasan, dan ketiganya punya test:**

    | Cara | Hasil | Dipakai |
    |---|---|---|
    | `__toString()` | `11:00` | seluruh tampilan |
    | `JamCast::serialize()` | `11:00` | `attributesToArray()` → isian form Filament |
    | `jsonSerialize()` | `11:00:00` | `activity_log` |

    `serialize()` **wajib ada**. Filament mengisi form dari
    `$record->attributesToArray()`; tanpa itu yang masuk ke state Livewire adalah
    objek `Jam`, dan halaman Edit tumbang dengan HTTP 500 "Property type not
    supported in Livewire".

    `jsonSerialize()` sengaja `H:i:s` **demi kesinambungan riwayat**. spatie
    mencatat nilai sesudah cast (`LogsActivity::logChanges`), dan seluruh entri
    yang tercatat sebelum kelas ini ada berisi `'11:00:00'` apa adanya dari
    MySQL. Menyerialkan `H:i` akan membelah riwayat satu reservasi jadi dua
    bentuk, dan itu **tidak bisa diperbaiki belakangan** — entri lama sudah
    tersimpan.

    **Pembagian tugas dengan `TimeInput`:** TimeInput membaca ketikan manusia
    (`11`, `11.00`, `12.00-15.00`), Jam adalah nilainya. `TimeInput::split()`
    dipakai form untuk memecah rentang sebelum ada nilai jam terbentuk.

    `Jam::dari()` mengembalikan **null** untuk yang tidak terbaca, tidak
    melempar: penolakan input adalah tugas validasi form, dan melempar di sini
    akan membuat halaman daftar tumbang gara-gara satu baris lama yang datanya
    aneh.

    Acara yang melewati tengah malam akan membuat `ConflictChecker` menghitung
    jendela terbalik — `end` lebih kecil daripada `start` — sehingga pengecekan
    bentrok untuk baris itu mati tanpa peringatan. Keadaan itu **tidak bisa
    terbentuk** selama aturan #18 berlaku; kalau jam tutup kelak dihapus atau
    disetel lewat tengah malam, bug ini hidup kembali.

18. **Jam mulai dan jam selesai harus di dalam jam operasional.** Batasnya di
    `config('reservation.jam_buka')` dan `config('reservation.jam_tutup')`,
    bawaannya **08:00–22:00**, bisa diubah lewat `RESERVATION_OPENING_TIME` dan
    `RESERVATION_CLOSING_TIME` di `.env`. Kedua ujungnya inklusif — "buka 08:00
    sampai 22:00" berarti keduanya termasuk.

    **Jam mulai ikut dibatasi, bukan hanya jam selesai.** Reservasi tanpa jam
    selesai diasumsikan berdurasi default oleh `ConflictChecker`, jadi jam mulai
    23:00 menghasilkan jendela yang berakhir esok hari — persis keadaan yang
    batas atas ini ada untuk mencegahnya (lihat aturan #17).

    **Dua lapis, dan itu disengaja:** form Filament (pesan ramah, menunjuk
    kolomnya, dan **memeriksa kedua ujung rentang** yang diketik di kolom Jam
    mulai — tanpa itu "19.00-23.00" lolos dan baru ditolak writer dengan pesan
    yang tidak menunjuk kolom), dan `ReservationWriter` (berlaku untuk seeder,
    tinker, dan kode lain). **Sengaja TIDAK ada CHECK constraint di database** —
    ini aturan bisnis, bukan bentuk data, dan jam tutup venue lebih mungkin
    berubah daripada struktur tabelnya. Bandingkan dengan `area_id` yang
    `NOT NULL` di aturan #12: yang itu bentuk data.

    **Jamnya selalu 24 jam**, di mana pun tampil: 23:00, tidak pernah "11:00 PM".
    `Jam::format()` hanya mengenal `H:i` dan `H:i:s` dan **melempar** untuk
    format lain, jadi 12 jam tidak bisa menyelinap lewat satu pemanggilan di
    ujung aplikasi. Di berkas export, jam ditulis sebagai **teks**, bukan nilai
    waktu — sel bertipe waktu akan ditampilkan ulang Excel menurut locale
    komputer pembacanya, dan 19:00 berubah jadi 7:00 PM tanpa berkasnya berubah.
    `TwentyFourHourClockTest` memeriksa keenam permukaannya sekaligus dengan jam
    19:00, dipilih justru karena angkanya berubah di format 12 jam. Yang keenam,
    kalender ballroom, ditambahkan 2026-09-14.

    **Rentang jam dirakit dalam SATU ekspresi Blade, tanpa `@if` di tengahnya.**
    Di dalam komponen Livewire (seluruh halaman CMS), setiap `@if` dibungkus
    penanda morph `<!--[if BLOCK]><![endif]-->`, sehingga
    `{{ $mulai }}@if ($selesai)–{{ $selesai }}@endif` terbelah jadi
    `19:00<!--[if BLOCK]>…-->–21:30`: tampak utuh di layar, tapi bukan lagi satu
    teks, dan `assertSee('19:00–21:30')` merah. Tulis
    `{{ $mulai.($selesai !== null ? '–'.$selesai : '') }}`. Jebakan ini tidak
    muncul di halaman publik yang bukan Livewire, jadi test permukaan publik
    saja tidak menangkapnya.

    **Kolom jam adalah `TextInput`, bukan `TimePicker`, dan itu keputusan sadar
    (2026-08-25).** Kolom Jam mulai menerima `12.00-15.00` dan memecahnya sendiri
    jadi dua kolom — kemampuan yang mati begitu diganti komponen pemilih waktu,
    dan yang dipakai staf saat mencatat sambil menerima telepon. `TimePicker`
    bawaannya juga `native(true)`, artinya `<input type="time">` yang ditampilkan
    browser menurut locale sistem: di komputer berlocale Amerika kotaknya
    berbunyi `07:00 PM`, dan test tidak bisa menangkapnya karena itu terjadi di
    peramban. Gantinya, kolomnya diberi `->datalist()` berisi saran jam sepanjang
    jam operasional, dan **gema hasil bacaan** di `hint()` — "Dibaca 12:00–15:00",
    merah kalau di luar jam operasional. Gema itu menangkap salah ketik yang paling
    mahal: bukan yang ditolak sistem, melainkan yang diterima dengan arti lain,
    seperti mengetik `9` untuk maksud jam sembilan malam.

    Angkanya dibaca lewat `Jam::buka()` dan `Jam::tutup()`, **jangan mengetiknya
    ulang** di form atau writer — dua salinan aturan yang sama berangsur berbeda, dan yang satu
    akan menolak apa yang diterima yang lain.

    Data lama yang sudah melanggar **tidak diusik** oleh aturan ini: ia berlaku
    saat menyimpan, bukan saat membaca — baris seperti itu tetap tampil, tapi
    tidak bisa disimpan ulang sampai jamnya dibetulkan.
    `ReservationDemoSeeder` diperbaiki 2026-08-25 (dua baris: satu berjam
    20:00–23:00, satu lagi mulai 07:00), dan `ReservationDemoSeederTest`
    menjaganya — data contoh tunduk pada aturan yang sama dengan data sungguhan,
    dan karena ia menulis lewat `ReservationWriter`, pelanggaran akan
    menghentikan seedernya di tengah jalan.

19. **Menambah status baru butuh migrasi, bukan hanya case enum.** Kolom `status`
    bertipe ENUM MySQL. Menambah case di `App\Enums\ReservationStatus` tanpa
    `ALTER TABLE ... MODIFY COLUMN` menghasilkan "Data truncated for column
    'status'" saat menyimpan. Pakai `DB::statement()`, bukan `$table->enum()->change()`
    — doctrine/dbal tidak mengenali ENUM dan diam-diam mengubahnya jadi VARCHAR.
    Status saat ini: `tentative`, `confirmed`, `cancelled`, plus NULL (belum ditentukan).

20. **Jeda bersih-bersih ballroom ditolak keras, bukan diperingatkan.** Dua
    reservasi di area yang saling beririsan (lewat `Area::occupiedAreaIds()`,
    jadi GRAND BALLROOM ikut BALLROOM 1 dan 2) pada tanggal yang sama harus
    berjarak paling sedikit jeda wajib — nilai terbesar `cleaning_buffer_minutes`
    di antara kedua area. Tepat 60 menit boleh, 59 tidak; tumpang tindih
    termasuk. Reservasi `cancelled` dilewati (aturan #9).

    **Sumber kebenarannya kolom `areas.cleaning_buffer_minutes`, bukan daftar nama
    di kode.** Kosong berarti area itu tidak tunduk aturan ini; bawaannya 60 untuk
    BALLROOM 1, BALLROOM 2, GRAND BALLROOM, bisa diubah di `/cms/areas` tanpa
    deploy. Server yang sudah hidup mendapat nilainya dari migrasi
    `2026_09_11_000002` (deploy tidak menjalankan seeder); migrasi itu melewati
    tabel `areas` yang kosong tapi **melempar** kalau tabelnya berisi dan nama
    ballroomnya tidak ketemu — pelajaran yang sama dengan `MasterSeeder::MELIPUTI`.

    `MasterSeeder::JEDA` **hanya mengisi yang masih kosong** — sikap yang sama
    dengan `AreaPhotoSeeder`, supaya jeda yang diubah lewat panel tidak diam-diam
    kembali ke 60 setiap kali seeder dijalankan ulang. Akibatnya **0 dan kosong
    tidak sama**: mematikan jeda sebuah ballroom harus diisi **0**, bukan
    dikosongkan — kolom kosong akan diisi 60 lagi oleh seeder berikutnya.

    **Diperiksa `CleaningBufferChecker`, TERPISAH dari `ConflictChecker`.** Jangan
    menyatukannya, misalnya dengan melebarkan jendela di `ConflictChecker`: itu
    mengubah aturan #12 untuk SEMUA area diam-diam, dan peringatan "Area bentrok"
    mulai muncul untuk reservasi yang tidak tumpang tindih sama sekali.

    **Dua lapis, tanpa lapis database:** `ReservationWriter::guardCleaningBuffer()`
    (melempar `InvalidReservationException`, berlaku untuk seeder dan tinker), dan
    trait `Concerns\ChecksCleaningBuffer` di form (error di kolom Jam mulai). Di
    writer ia **wajib di atas jalan pintas Remark**; di form ia **wajib dipanggil
    sebelum** `requireRemarkWhenAreaConflicts()`, supaya staf tidak disuruh menulis
    Remark yang tidak akan pernah meloloskannya. **Jangan menyalin trait-nya ke
    masing-masing halaman** — sama seperti `ChecksAreaConflicts`.

    Kedua lapis **menyingkir untuk duplikat persis** lewat
    `ReservationWriter::findDuplicate()`, supaya kembaran di ballroom tetap berbunyi
    "sudah ada reservasi atas nama X", bukan "jeda bersih-bersih". Kalimat pesannya
    dirakit sekali di `CleaningBufferViolation` dari satu potongan data: `teks()`
    untuk writer (teks biasa), `html()` untuk form — jangan menulis ulang kalimatnya.

    **Di form, satu butir per acara penghalang** (2026-09-14): kolom Jam mulai
    memakai `allowHtmlValidationMessages()` dan `showAllValidationMessages()`, dan
    area, jam terpakai, serta jam yang boleh ditebalkan. Karena HTML diizinkan,
    **setiap nilai di-escape** sebelum dibungkus tag — nama tamu adalah isian
    pengguna. Pesan baru yang ditambahkan ke kolom itu wajib di-escape juga.

    Pesannya menyebut penghalang (area, jam, nomor, nama tamu) dan **jam yang
    boleh** — mulai paling awal, atau selesai paling lambat kalau penghalangnya
    datang sesudah. Data lama yang melanggar tidak diusik: aturan ini berlaku
    saat menyimpan, bukan saat membaca (sikap yang sama dengan aturan #18).

21. **Kategori menempel di area, bukan di reservasi.** `areas.category` wajib
    (`NOT NULL`, tanpa default), `VARCHAR(20)` yang dijaga enum
    `App\Enums\AreaCategory` — `restaurant` atau `ballroom`. Reservasi TIDAK
    menyimpan kategori; ia selalu dibaca dari areanya, sehingga reservasi
    "Ballroom" di FOYE mustahil terbentuk. Area wajib (aturan #12), jadi tidak
    ada keadaan yang butuh kategori tanpa area.

    **Tidak ada nilai bawaan**, dan itu disengaja: ballroom baru yang lupa diisi
    akan tercatat restoran tanpa ada yang tahu. **Bukan ENUM MySQL** (aturan #19).
    **Kategori tidak menentukan jeda** — jeda tetap dari `cleaning_buffer_minutes`
    (aturan #20); ballroom baru tidak otomatis berjeda, VIP yang butuh jeda tidak
    perlu jadi Ballroom.

    Daftar nama → kategori ada di **dua** tempat yang sengaja dijaga sejalan:
    `MasterSeeder::KATEGORI` (pemasangan baru) dan konstanta `KATEGORI` di migrasi
    `2026_09_14_000001` (server hidup). `AreaCategoryTest` menjaganya. Nama yang
    tidak dikenal **melempar** di keduanya.

    **Perubahan bentuk data master selalu lewat migrasi BARU.** Jangan menyunting
    migrasi yang sudah jalan: ia tidak dijalankan ulang di server, kolomnya tidak
    pernah muncul, dan test tetap hijau karena database test dibangun dari nol.
    Dan **jangan memanggil `up()`/`down()` migrasi berisi DDL dari test** — DDL
    MySQL meng-commit transaksi `RefreshDatabase`; uji method logikanya.

## API Filament v5 — jangan pakai pola v3

- Form: `form(Schema $schema): Schema` dengan `Filament\Schemas\Schema` + `->components([...])`
- Aksi tabel: `Filament\Actions\*`, bukan `Filament\Tables\Actions\*`
- Method tabel: `->recordActions()`, `->toolbarActions()`
- Layout tabel: `Filament\Tables\Columns\Layout\{Split, Stack, Grid, Panel}`
- Struktur: `app/Filament/Resources/<Plural>/` berisi `Pages/`, `Schemas/`, `Tables/`

Kalau sebuah pemanggilan tidak ada, jangan menebak — buka
https://filamentphp.com/docs/5.x/

## Perintah

- Test: `php artisan test`
- Test satu berkas: `php artisan test --filter=NamaTest`
- Reset cache permission: `php artisan permission:cache-reset`
- Dev: `php artisan serve`
- Lihat route panel: `php artisan route:list --path=cms`
