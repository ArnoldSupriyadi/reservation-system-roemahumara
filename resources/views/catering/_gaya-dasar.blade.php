{{--
    Token warna, baris navigasi, dan tombol — dipakai tampilan harian dan bulanan
    kalender catering, supaya keduanya serupa tanpa menyalin CSS.

    .ru-ct--publik memakai tema situs publik (neo-brutalism: garis hitam tebal,
    kuning brand, bayangan keras), dengan angka warna yang sama dengan
    tailwind.config.js. Hanya di halaman publik: di CMS penggambar yang sama
    tetap bergaya Filament. Ditulis sebagai CSS biasa, bukan kelas brut-*,
    karena Filament tidak memuat app.css.
--}}
@once
<style>
    .ru-ct {
        --ru-ct-tinggi-jam: 3.5rem;
        --ru-ct-tinggi: calc(24 * var(--ru-ct-tinggi-jam));
        --ru-ct-lebar-jam: 4rem;
        --ru-ct-garis: var(--gray-200, #e5e7eb);
        --ru-ct-teks: var(--gray-950, #030712);
        --ru-ct-samar: var(--gray-500, #6b7280);
        --ru-ct-latar: #fff;
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        color: var(--ru-ct-teks);
    }

    .fi-dark .ru-ct {
        --ru-ct-garis: var(--gray-700, #374151);
        --ru-ct-teks: var(--gray-50, #f9fafb);
        --ru-ct-samar: var(--gray-400, #9ca3af);
        --ru-ct-latar: var(--gray-900, #111827);
    }

    .ru-ct-nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }

    .ru-ct-tombol,
    .ru-ct-pilih input {
        border: 1px solid var(--ru-ct-garis);
        border-radius: 0.5rem;
        padding: 0.375rem 0.75rem;
        font-size: 0.875rem;
        background: var(--ru-ct-latar);
        color: inherit;
        text-decoration: none;
    }


    .ru-ct-pilih-tampilan {
        display: inline-flex;
        border: 1px solid var(--ru-ct-garis);
        border-radius: 0.5rem;
        overflow: hidden;
    }

    .ru-ct-pilih-tampilan a {
        padding: 0.375rem 0.75rem;
        font-size: 0.875rem;
        color: inherit;
        text-decoration: none;
        background: var(--ru-ct-latar);
    }

    .ru-ct-pilih-tampilan a + a {
        border-left: 1px solid var(--ru-ct-garis);
    }

    .ru-ct-pilih-tampilan a[aria-current="page"] {
        background: var(--primary-500, #f59e0b);
        color: #fff;
        font-weight: 600;
    }
    /* ── Tema situs publik ─────────────────────────────────────────────── */
    .ru-ct--publik {
        --ru-ct-ink: #111111;
        --ru-ct-brand: #FFD400;
        --ru-ct-garis: var(--ru-ct-ink);
        --ru-ct-teks: var(--ru-ct-ink);
        --ru-ct-samar: #444444;
        --ru-ct-latar: #ffffff;
    }

    .ru-ct--publik .ru-ct-tombol,
    .ru-ct--publik .ru-ct-pilih input {
        border: 3px solid var(--ru-ct-ink);
        border-radius: 0;
        padding: 0.5rem 1rem;
        background: var(--ru-ct-brand);
        color: var(--ru-ct-ink);
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.025em;
        box-shadow: 3px 3px 0 0 var(--ru-ct-ink);
        transition: transform 0.08s, box-shadow 0.08s;
    }

    .ru-ct--publik .ru-ct-pilih input {
        background: #ffffff;
        text-transform: none;
    }

    .ru-ct--publik .ru-ct-tombol:hover,
    .ru-ct--publik .ru-ct-tombol:focus-visible {
        transform: translate(2px, 2px);
        box-shadow: none;
    }

    .ru-ct--publik .ru-ct-tanggal {
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.025em;
    }

    /* Pilihan tampilan: satu kotak bersekat, seperti saringan kategori di `/`. */
    .ru-ct--publik .ru-ct-pilih-tampilan {
        border: 3px solid var(--ru-ct-ink);
        border-radius: 0;
        box-shadow: 3px 3px 0 0 var(--ru-ct-ink);
    }

    .ru-ct--publik .ru-ct-pilih-tampilan a {
        padding: 0.5rem 1.25rem;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.025em;
    }

    .ru-ct--publik .ru-ct-pilih-tampilan a + a {
        border-left: 3px solid var(--ru-ct-ink);
    }

    .ru-ct--publik .ru-ct-pilih-tampilan a:hover {
        background: var(--ru-ct-brand);
    }

    .ru-ct--publik .ru-ct-pilih-tampilan a[aria-current="page"] {
        background: var(--ru-ct-ink);
        color: #ffffff;
    }

    .ru-ct--publik .ru-ct-gulir,
    .ru-ct--publik .ru-cm-gulir {
        border: 3px solid var(--ru-ct-ink);
        border-radius: 0;
    }

    /* Blok dan chip: warna status sama dengan chip kalender `/` — hijau BOOKED,
       biru putus-putus tentatif. */
    .ru-ct--publik .ru-ct-acara,
    .ru-ct--publik .ru-cm-chip {
        border: 2px solid var(--ru-ct-ink);
        border-radius: 0;
        background: #ffffff;
        color: var(--ru-ct-ink);
        font-weight: 700;
    }

    .ru-ct--publik .ru-ct-acara--confirmed,
    .ru-ct--publik .ru-cm-chip--confirmed {
        background: #00D26A;
    }

    .ru-ct--publik .ru-ct-acara--tentative,
    .ru-ct--publik .ru-ct-acara--belum,
    .ru-ct--publik .ru-cm-chip--tentative,
    .ru-ct--publik .ru-cm-chip--belum {
        border-style: dashed;
        background: rgba(127, 179, 255, 0.4);
    }

    .ru-ct--publik .ru-ct-acara:hover,
    .ru-ct--publik .ru-ct-acara:focus-visible,
    .ru-ct--publik .ru-cm-chip:hover,
    .ru-ct--publik .ru-cm-chip:focus-visible {
        box-shadow: 3px 3px 0 0 var(--ru-ct-ink);
    }

    .ru-ct--publik .ru-cm-tabel th {
        background: var(--ru-ct-ink);
        color: #ffffff;
    }

    .ru-ct--publik .ru-cm-angka {
        color: var(--ru-ct-ink);
    }

    .ru-ct--publik .ru-ct-detail,
    .ru-ct--publik .ru-ct-detail-isi {
        border-radius: 0;
    }

    .ru-ct--publik .ru-ct-detail-isi {
        border: 3px solid var(--ru-ct-ink);
        box-shadow: 6px 6px 0 0 var(--ru-ct-ink);
    }

    .ru-ct--publik .ru-ct-tutup {
        border: 3px solid var(--ru-ct-ink);
        border-radius: 0;
        background: var(--ru-ct-brand);
        font-weight: 900;
    }
</style>
@endonce
