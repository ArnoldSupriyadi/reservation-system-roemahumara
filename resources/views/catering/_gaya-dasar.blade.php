{{--
    Token warna, baris navigasi, dan tombol — dipakai tampilan harian dan bulanan
    kalender catering, supaya keduanya serupa tanpa menyalin CSS.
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
</style>
@endonce
