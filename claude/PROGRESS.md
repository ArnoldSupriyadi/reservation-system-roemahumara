# Progress dan Titik Lanjut

Berkas ini menjawab satu pertanyaan: **kalau saya duduk di mesin lain besok, apa
yang sudah selesai dan apa yang harus saya kerjakan?**

Isinya sengaja ikut git. Catatan sesi Claude Code tersimpan per-mesin dan **tidak
ikut berpindah laptop**; sampai 2026-08-29 hasil brainstorm meja hanya hidup di
sana, dan pindah mesin akan menghapusnya tanpa jejak. Karena itu ia dipindahkan
ke sini.

Perbarui berkas ini setiap kali sebuah keputusan diambil atau sebuah task
selesai — bukan setiap commit.

**Terakhir diperbarui:** 2026-12-03 — v5 pencatatan catering UCR (Task 38–44)
selesai, menunggu review Arnold.

---

## Keadaan sekarang

| | |
|---|---|
| Cabang | `main`, seluruhnya sudah di-push |
| Commit terakhir sebelum v3 | `0c25312` "Fixing bug expand button close" (2026-09-11) |
| Produksi | <https://reservation.roemahumara.com/> — live sejak 2026-09-07 |
| Test | **686 test, 681 hijau** (2026-12-03, sesudah v5); 5 merah sejak `b085908`, lihat bagian v5. |
| Mesin dev | PHP 8.3.1, MySQL 5.7.24 (MAMP, port 3306) |

Tidak ada branch lain, tidak ada PR — pekerjaan masuk **langsung ke `main`**, dan
pengamannya suite test yang hijau, bukan review. Jalankan `php artisan test`
sampai hijau sebelum commit.

## Yang sudah selesai

**Task 0–24 seluruhnya**, yaitu kedua dokumen rencana pertama sampai habis: model
dan penulisan reservasi, panel CMS Filament, role dan permission, nomor reservasi
`RU-R1`, kalender publik, dan gaya neo-brutalism.

Setelah Task 24, pekerjaan berjalan di luar dokumen rencana. Berurutan:

| Commit | Isi |
|---|---|
| `cdef860` | Dashboard: jam venue berjalan + ringkasan reservasi terdekat |
| `010de87` | Export `.xlsx` dari toolbar `/cms/reservations` |
| `d6cae1f` | Tautan kalender publik di sidebar CMS |
| `959b9e0`…`03f07e4` | Jam jadi value object `App\Support\Jam`; jam operasional 08:00–22:00 |
| `0d589fe` | Pax boleh berupa rentang (`10–14`) |
| `0856f18` | `MasterSeeder::MELIPUTI` jadi sumber tunggal pasangan area yang saling meliputi |
| `76f31d9`, `fdea24c` | Foto panduan area: kolom `areas.photo_path`, pratinjau di form reservasi, thumbnail di `/cms/areas`, `AreaPhotoSeeder` |
| `9b1214c` | Migrasi data: nama area di server lama disamakan dengan `MasterSeeder` |
| `3b9cf9e` | Foto area di form Create/Edit dengan placeholder "No image"; sandi awal seeder pindah ke konstanta `Umara2026!`, `.env` jadi penimpa opsional |
| `5c64875`, `0c25312` | Foto di form bisa diperbesar lewat `<dialog>`; tombol tutupnya tidak lagi membungkus `<form>` (bug: kliknya mencoba menyimpan reservasi) |

Masing-masing sudah punya aturannya sendiri di `CLAUDE.md` (nomor 15–18 dan
bagian Dashboard, Export, Foto panduan area, Akun). Baca dari sana, bukan dari
sini — di sini hanya urutannya.

---

## Yang sedang dikerjakan: v3, Task 25–31

- Spec: `claude/2026-09-11-jeda-ballroom-dan-kalender-ballroom-design.md`
- Rencana: `claude/2026-09-11-jeda-ballroom-dan-kalender-ballroom-plan.md`

Diminta pemilik sistem 2026-09-11. Dua bagian:

1. **Jeda bersih-bersih 60 menit**, wajib dan ditolak keras, hanya untuk BALLROOM
   1, BALLROOM 2, dan GRAND BALLROOM (Task 25–28). Aturan #12 kehilangan
   jangkauannya di ketiga ballroom — tumpang tindih di sana tidak lagi bisa
   diloloskan dengan mengisi Remark.
2. **Kalender ballroom** satu hari 00:00–24:00, di `/cms/ballroom-calendar` dan
   publik di `/ballroom` (Task 29–31).

Task 25–28 berguna sendiri tanpa 29–31. Kalau berhenti di tengah, berhenti
sesudah Task 28.

**Keputusan 2026-09-14 (Arnold): `MasterSeeder` tidak menimpa jeda yang sudah
ada**, mengikuti sikap `AreaPhotoSeeder`. Konsekuensinya, mematikan jeda sebuah
ballroom diisi **0**, bukan dikosongkan — kolom kosong diisi 60 lagi oleh seeder
berikutnya. Dicatat di aturan #20 `CLAUDE.md` dan di teks bantuan form area.

Migrasi 2026-09-11 sudah dijalankan manual di database dev (2026-09-14). Push ke
GitHub dan deploy dikerjakan Arnold sendiri.

| Task | Isi | Status |
|---|---|---|
| 25 | Kolom `areas.cleaning_buffer_minutes`, migrasi data, `MasterSeeder`, form area | **selesai** 2026-09-14 |
| 26 | `CleaningBufferChecker` | **selesai** 2026-09-14 |
| 27 | Penegakan di `ReservationWriter` | **selesai** 2026-09-14 |
| 28 | Penegakan di form lewat trait bersama | **selesai** 2026-09-14 |
| 29 | `BallroomTimeline` | **selesai** 2026-09-14 |
| 30 | Penggambar Blade + halaman CMS | **selesai** 2026-09-14 — pemeriksaan mata di peramban (Step 7) **belum**, ikut review Arnold |
| 31 | Halaman publik `/ballroom` | **selesai** 2026-09-14 |

**v3 selesai seluruhnya (2026-09-14), menunggu review Arnold.** Atas permintaan
Arnold, Task 29–31 dikerjakan dan di-commit berurutan tanpa jeda review per
task; review dilakukan sekaligus sesudahnya. Yang perlu diperiksa dengan mata,
karena test tidak bisa membuktikannya:

- `/cms/ballroom-calendar` dan `/ballroom`: blok berada di jam yang benar, pita
  bergaris miring di **kedua** sisi acara, GRAND BALLROOM membentang tiga
  kolom, halaman terbuka tergulir di sekitar 07:00, garis merah hanya pada hari
  ini dan di jam Jakarta yang benar.
- Menu "Kalender ballroom" di grup Reservasi; tautan "Kalender ballroom" di `/`
  dan "Kalender bulanan" di `/ballroom`.
- Form reservasi: booking ballroom yang terlalu rapat ditolak di kolom Jam mulai
  dengan jam paling awal yang boleh.

Pemeriksaan di peramban belum dilakukan Claude: ekstensi Chrome tidak merespons
pada 2026-09-14.

**Diputuskan Arnold 2026-09-14: halaman publik tidak diindeks mesin pencari.**
`/` dan `/ballroom` kini ber-`noindex` lewat layout publik; keduanya tetap bisa
dibuka lewat tautan. Lihat aturan #10 `CLAUDE.md`.

**Koreksi rencana sebelum Task 25 dimulai (2026-09-14).** Versi pertama migrasi
data jeda melempar kalau nama ballroom tidak ketemu, termasuk ketika tabel
`areas` masih **kosong**. `RefreshDatabase` dan pemasangan server baru sama-sama
menjalankan `migrate` sebelum seeder, jadi suite akan merah seluruhnya dan
pemasangan baru gagal di `migrate`. Diperbaiki di dokumen rencana: tabel kosong
dilewati (seeder yang mengisi), tabel berisi tanpa nama ballroom tetap melempar.

---

## v4: kategori area dan wizard form reservasi (Task 32–37)

- Spec: `claude/2026-09-14-kategori-area-dan-wizard-reservasi-design.md`
- Rencana: `claude/2026-09-14-kategori-area-dan-wizard-reservasi-plan.md`

Diminta Arnold 2026-09-14: data lebih rapi dan terstruktur. Area dikelompokkan
Restaurant (VIP 1, VIP 2, FOYE, INDOOR, SOFA, KORIDOR, OUTDOOR) dan Ballroom
(BALLROOM 1, BALLROOM 2, GRAND BALLROOM); kategori menempel di area, tidak
disimpan di reservasi (aturan #21). Form Create jadi wizard tiga langkah.

| Task | Isi | Status |
|---|---|---|
| 32 | Kolom wajib `areas.category`, satu migrasi baru, seeder, `/cms/areas` | **selesai** |
| 33 | Pilihan Kategori menyaring Area di form | **selesai** |
| 34 | Wizard 3 langkah di Create, tiga bagian di Edit | **selesai** |
| 35 | Saringan dan kolom Kategori di daftar reservasi | **selesai** |
| 36 | Tombol kategori di dashboard | **selesai** |
| 37 | Saringan kategori di kalender publik | **selesai** |

Atas permintaan Arnold, keenam task dikerjakan dan di-commit berurutan tanpa
jeda review per task; review dilakukan sekaligus sesudahnya.

**Menunggu review Arnold, dengan pemeriksaan mata di peramban:**

- `/cms/reservations/create`: tiga langkah; Area terkunci sampai kategori
  dipilih; jeda ballroom tertahan di langkah 1 dengan pesan di Jam mulai;
  bentrok area biasa hanya notifikasi; duplikat tertahan di langkah 2;
  ringkasan langkah 3 benar; Simpan hanya di langkah 3.
- Halaman Edit: tiga bagian tanpa wizard, kategori terisi dari area.
- `/cms/reservations`: saringan dan kolom Kategori.
- Dashboard: tombol Semua / Restaurant / Ballroom.
- `/`: tombol kategori, tautan bulan dan chip membawa `?kategori=`, label di
  panel detail.
- `/cms/areas`: kolom dan pilihan Kategori.

**Sebelum dan sesudah deploy:** migrasi `2026_09_14_000001` berhenti dengan pesan
kalau ada area yang namanya tidak dikenal. Area contoh `RUANGAN 1` di database dev
sudah dihapus 2026-09-14 atas izin Arnold; periksa `/cms/areas` produksi sebelum
deploy. Database dev perlu `php artisan migrate`.

---

## v5: pencatatan catering UCR (Task 38–44)

- Spec: `claude/2026-12-03-catering-ucr-design.md`
- Rencana: `claude/2026-12-03-catering-ucr-plan.md`

Diminta Arnold 2026-12-03: mencatat pesanan catering, yaitu acara di **luar**
venue (mis. Pertamina, 24 Desember 2026, 10:00–12:00). Fungsinya pencatat, jadi
dua catering di jam yang sama sah dan tidak diperingatkan. Tabel sendiri, bukan
reservasi berarea khusus (bagian 3 spec). Nomor `UCR-1`, `UCR-2`, … dari
penghitung sendiri.

| Task | Isi | Status |
|---|---|---|
| 38 | Tabel `caterings` + `catering_menu`, model, penghitung `catering` | **selesai** |
| 39 | Lima hak `catering.*`, `CateringPolicy`, migrasi hak admin | **selesai** |
| 40 | `CateringWriter` (nomor, idempotency, version, jam, pax, PIC wajib) | **selesai** |
| 41 | `/cms/caterings` — daftar dan form satu halaman | **selesai** |
| 42 | `CateringTimeline` + `/cms/catering-calendar`; `TimelineLanes` dipakai bersama ballroom | **selesai** |
| 43 | Halaman publik `/kalender-ucr`, tautan sidebar | **selesai** |
| 44 | Dokumentasi | **selesai** |

Dikerjakan berurutan tanpa review per task (permintaan Arnold); satu review
menyeluruh di akhir.

**Menunggu pemeriksaan mata Arnold di peramban:** form `/cms/caterings/create`
(jam `10.00-12.00` terpecah, CONFIRMED hanya untuk pemilik `catering.confirm`),
`/cms/catering-calendar` (klik blok membuka detail + tautan Ubah), dan
`/kalender-ucr` (tanpa telepon, email, kontak; catering batal tidak tampil).

**Tambahan 2026-12-03: tampilan Bulanan** di `/kalender-ucr?bulan=2026-12` dan
`/cms/catering-calendar?bulan=2026-12`, dengan tombol Harian | Bulanan di kedua
tampilan. Tanpa migrasi.

**Tambahan 2026-12-04: master klien** di `/cms/clients`; kolom Klien di form
catering jadi pilihan dari master itu, dengan tombol "+ Klien baru". Tiga migrasi
`2026_12_04_00000{1,2,3}`: tabel `clients`, lalu catering lama dihubungkan ke klien
menurut namanya (nama sama tanpa membedakan huruf besar jadi satu klien), lalu
`client_name` dibuang. Periksa `/cms/clients` produksi sesudah deploy — nama
yang dulu diketik berbeda ejaan ("PT Pertamina" vs "Pertamina") jadi dua klien
dan perlu dirapikan tangan.

**Deploy:** cukup `php artisan migrate`. Migrasi `2026_12_03_000003` menyisipkan
baris penghitung `catering`, dan `2026_12_03_000004` memberi kelima hak ke role
`admin` tanpa mencabut hak lain. Role `staff` sengaja **tidak** diberi hak
catering — atur lewat `/cms/roles`.

**Catatan mesin dev.** Sampai 2026-12-04 `php.ini` MAMP mematikan `gd` dan
`intl` dan membatasi memori 128M, sehingga `php artisan test` gagal ± 35 test dan
halaman bertabel Filament error "The intl PHP extension is required". Sudah
dinyalakan 2026-12-04 atas izin Arnold (cadangan: `php.ini.bak-2026-12-04`);
`php artisan test` kini jalan biasa.

Lima test sudah merah sebelum v5, dari commit `b085908`: label sidebar "Kalender
publik" berganti jadi "Kalender hai " (4 test `PublicCalendarNavigationTest`) dan
render hook gaya langkah wizard dihapus (`ReservationFormButtonsTest`). Belum
disentuh — menunggu keputusan Arnold.

---

## Rancangan meja — ditutup 2026-09-11

Brainstorm 2026-08-28 untuk memindahkan satuan reservasi dari area ke nomor meja
(pendekatan C, pohon area lewat `parent_id`) berhenti di Bagian 1 dari 6 sambil
menunggu survei lapangan. Pada 2026-09-11 rancangan itu **ditutup**: sistem tetap
memakai area (spec v3 bagian 7). Jangan dibuka lagi tanpa permintaan pemilik
sistem.

Kalau kelak dibuka kembali, seluruh keputusan dan pohon area yang sudah disepakati
ada di riwayat git berkas ini — versi sebelum commit v3.

---

## Sudah live

**<https://reservation.roemahumara.com/> — sejak 2026-09-07.** Ketiga hambatan
jaringan yang menahan bagian 8 sejak 2026-08-24 sudah tidak menghalangi;
**cara menyelesaikannya akan diisi Arnold menyusul**, jadi jangan menebaknya.
Statusnya, bukti pemeriksaan dari luar, dan sisa pekerjaan yang lahir karena
sistem kini menghadap internet ada di **`deploy/CHECKPOINT.md`** — sengaja tidak
disalin ke sini.

Tiga hal dari daftar itu perlu diketahui juga oleh yang tidak mengurus server,
karena keputusannya milik pemilik sistem, bukan teknis:

1. `http://` belum dialihkan ke `https://`, dan cookie sesi belum bertanda
   `secure`.
2. ~~Kalender publik bisa diindeks mesin pencari~~ — **selesai 2026-09-14**:
   `/` dan `/ballroom` ber-`noindex` atas keputusan Arnold. Isinya (nama tamu,
   perusahaan, PIC, remark) tetap terbaca siapa pun yang punya tautannya;
   menarik kolom tertentu tetap lewat `KOLOM_PUBLIK` (aturan #10 `CLAUDE.md`).
3. Sebelas akun staf masih bersandi sama; selama itu `activity_log` bisa
   menunjuk orang yang keliru. Sandi awal `Umara2026!` kini ada di repositori,
   jadi server wajib mengisi `INITIAL_USER_PASSWORD` sebelum seeder pertama.

**2026-09-10 — foto area dan nama area sampai ke produksi.** Kesepuluh foto
bawaan tersaji di `/storage/area/*.jpg` dengan ukuran byte yang sama persis
dengan berkas di repo, dan migrasi `2026_09_08_000002` ikut jalan di sana.

Yang kedua terbukti tanpa membuka server: `AreaPhotoSeeder` mengumpulkan seluruh
masalah dulu lalu **melempar sebelum menulis satu berkas pun**, dan daftarnya
memuat GRAND BALLROOM, FOYE, INDOOR, dan SOFA — nama-nama yang baru ada setelah
migrasi itu. Kesepuluh berkas benar-benar tertulis, jadi keempat nama itu pasti
sudah ada di database server.

Dua langkah itu **harus berurutan dan seedernya manual**: `deploy.sh` menjalankan
`migrate`, tidak pernah `db:seed`, dan `storage/` di-exclude dari rsync — jadi
foto tidak akan pernah ikut terbawa deploy sendirian.

BALLROOM 3 dan 4 sudah **terhapus**, diperiksa Arnold di `/cms/areas` produksi
2026-09-10. Terhapus, bukan sekadar dinonaktifkan: halaman itu tidak menyaring
baris nonaktif — `is_active` cuma kolom ikon di sana — jadi baris yang
dinonaktifkan tetap akan terlihat. Dan migrasi hanya menghapus area yang tidak
ditunjuk satu reservasi pun, jadi di server memang tidak ada reservasi yang
memakai keduanya.

---

## Kalau melanjutkan di mesin lain

1. Ikuti `claude/SETUP-MESIN-BARU.md` sampai `php artisan test` hijau.
2. Baca `CLAUDE.md` — dua puluh aturan yang tidak boleh dilanggar.
3. Baca berkas ini untuk tahu di mana kita berhenti.
4. `deploy/CHECKPOINT.md` hanya perlu dibuka kalau yang dikerjakan urusan server.

Yang **tidak** ikut pindah dan memang tidak perlu: `.env`, isi database,
`vendor/`, `node_modules/`, `public/build/`. Semuanya dibangkitkan ulang oleh
langkah di `SETUP-MESIN-BARU.md`.
