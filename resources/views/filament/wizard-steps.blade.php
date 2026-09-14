{{--
    Langkah wizard yang sedang aktif diberi latar berbeda.

    Bawaan Filament hanya mengubah warna nomor dan label langkah aktif; di
    header tiga langkah itu terlalu halus untuk menjawab "saya di langkah mana"
    sekilas pandang. Latar amber muda membuatnya terbaca tanpa perlu membaca
    labelnya.

    Disuntikkan sebagai <style> lewat render hook, BUKAN kelas Tailwind — alasan
    yang sama dengan tabs-full-width.blade.php: Filament membangun CSS-nya sendiri
    dan tidak memuat kelas di luar view bawaannya.

    DIBATASI ke .fi-resource-reservations: wizard lain yang dibuat nanti tidak
    ikut berubah diam-diam. Kelas fi-active dipasang Alpine di <li> header saat
    langkah berpindah (Filament\Schemas\Components\Wizard).

    Warna memakai variabel Filament, jadi ikut berubah kalau warna utama panel
    diganti. Cadangannya amber, warna utama panel ini.
--}}
<style>
    .fi-resource-reservations .fi-sc-wizard-header-step.fi-active {
        background-color: var(--primary-50, #fffbeb);
        border-radius: 0.75rem;
    }

    .fi-resource-reservations .fi-sc-wizard-header-step.fi-active .fi-sc-wizard-header-step-label {
        color: var(--primary-700, #b45309);
    }

    /* Mode gelap: amber transparan, supaya latarnya tetap terbedakan tanpa
       menyilaukan di atas latar gelap. */
    .fi-dark .fi-resource-reservations .fi-sc-wizard-header-step.fi-active,
    .dark .fi-resource-reservations .fi-sc-wizard-header-step.fi-active {
        background-color: color-mix(in oklab, var(--primary-500, #f59e0b) 18%, transparent);
    }

    .fi-dark .fi-resource-reservations .fi-sc-wizard-header-step.fi-active .fi-sc-wizard-header-step-label,
    .dark .fi-resource-reservations .fi-sc-wizard-header-step.fi-active .fi-sc-wizard-header-step-label {
        color: var(--primary-300, #fcd34d);
    }
</style>
