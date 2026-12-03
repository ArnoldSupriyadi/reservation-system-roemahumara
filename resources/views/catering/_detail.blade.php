{{--
    Panel detail satu catering — dipakai tampilan harian dan bulanan.

    Menerima $c (Catering) dan $publik (bool). <dialog> bawaan peramban: latar
    gelap, Esc, dan jebakan fokus sudah benar sejak awal. Dibuka oleh elemen
    .ru-ct-buka TEPAT sebelum dialog ini. Tombol tutupnya type="button" dan
    tidak di dalam <form> (lihat catatan foto area di CLAUDE.md).
--}}
<dialog class="ru-ct-detail" aria-label="Detail {{ $c->catering_number }}">
    <div class="ru-ct-detail-isi">
        <button type="button" class="ru-ct-tutup" aria-label="Tutup" autofocus>×</button>

        <p class="ru-ct-detail-nomor">{{ $c->catering_number }}</p>
        <h3 class="ru-ct-detail-klien">{{ $c->client?->name }}</h3>

        <dl class="ru-ct-daftar">
            <dt>Jam</dt>
            <dd>{{ $c->start_time.($c->end_time !== null ? '–'.$c->end_time : ' (jam selesai belum diketahui)') }}</dd>

            <dt>Lokasi</dt>
            <dd class="ru-ct-panjang">{{ $c->location }}</dd>

            <dt>Pax</dt>
            <dd>{{ $c->paxLabel() }}</dd>

            <dt>PIC</dt>
            <dd>{{ $c->pic?->name ?? '—' }}</dd>

            <dt>Status</dt>
            <dd>{{ $publik ? ($c->status?->publicLabel() ?? 'Sedang dijajaki') : ($c->status?->label() ?? 'Belum ditentukan') }}</dd>

            @if ($c->menus->isNotEmpty())
                <dt>Menu</dt>
                <dd>
                    <ul class="ru-ct-menu">
                        @foreach ($c->menus as $menu)
                            <li>
                                {{ $menu->name }} — {{ $menu->pivot->pax }} porsi
                                @if (filled($menu->pivot->remark))
                                    <span class="ru-ct-panjang ru-ct-catatan">{{ $menu->pivot->remark }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </dd>
            @endif

            {{-- Remark penuh (aturan #4). --}}
            @if (filled($c->remark))
                <dt>Remark</dt>
                <dd class="ru-ct-panjang">{{ $c->remark }}</dd>
            @endif
        </dl>

        {{-- Hanya bagi yang boleh mengubah: tautan menuju 403 terbaca
             sebagai "sistemnya error". --}}
        @if (! $publik && auth()->user()?->can('update', $c))
            <a class="ru-ct-tombol ru-ct-ubah" href="{{ \App\Filament\Resources\Caterings\CateringResource::getUrl('edit', ['record' => $c]) }}">Ubah</a>
        @endif
    </div>
</dialog>

@once
<script>
    (function () {
        function pasang() {
            document.querySelectorAll('.ru-ct-buka').forEach(function (pembuka) {
                if (pembuka.dataset.ruCtSiap) {
                    return;
                }
                pembuka.dataset.ruCtSiap = '1';

                var dialog = pembuka.nextElementSibling;
                if (!dialog || !dialog.showModal) {
                    return;
                }

                pembuka.addEventListener('click', function (e) {
                    e.preventDefault();
                    dialog.showModal();
                });
                dialog.querySelector('.ru-ct-tutup').addEventListener('click', function () {
                    dialog.close();
                });
                // Klik di latar (di luar kotak isi) menutup.
                dialog.addEventListener('click', function (e) {
                    if (e.target === dialog) {
                        dialog.close();
                    }
                });
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', pasang);
        } else {
            pasang();
        }
    })();
</script>

<style>
    .ru-ct-detail {
        width: min(32rem, 92vw);
        max-height: 88vh;
        padding: 0;
        border: none;
        border-radius: 0.75rem;
        overflow: visible;
    }

    .ru-ct-detail::backdrop {
        background: rgba(0, 0, 0, 0.6);
    }

    .ru-ct-detail-isi {
        position: relative;
        max-height: 88vh;
        overflow-y: auto;
        padding: 1.25rem;
        color: #030712;
        background: #fff;
        border-radius: 0.75rem;
    }

    /* Mencolok, sama seperti tombol tutup foto area: lingkaran putih bergaris. */
    .ru-ct-tutup {
        position: absolute;
        top: 0.5rem;
        right: 0.5rem;
        width: 2.25rem;
        height: 2.25rem;
        border: 2px solid #111827;
        border-radius: 9999px;
        background: #fff;
        color: #111827;
        font-size: 1.25rem;
        line-height: 1;
        cursor: pointer;
    }

    .ru-ct-detail-nomor {
        margin: 0;
        font-family: ui-monospace, monospace;
        font-size: 0.8125rem;
        font-weight: 700;
        color: #6b7280;
    }

    .ru-ct-detail-klien {
        margin: 0.125rem 2.5rem 0.75rem 0;
        font-size: 1.125rem;
        font-weight: 700;
    }

    .ru-ct-daftar {
        display: grid;
        grid-template-columns: 5.5rem 1fr;
        gap: 0.375rem 0.75rem;
        margin: 0;
        font-size: 0.875rem;
    }

    .ru-ct-daftar dt {
        font-weight: 600;
        color: #6b7280;
    }

    .ru-ct-daftar dd {
        margin: 0;
    }

    .ru-ct-panjang {
        white-space: pre-line;
    }

    .ru-ct-menu {
        margin: 0;
        padding-left: 1rem;
    }

    .ru-ct-catatan {
        display: block;
        font-style: italic;
        color: #374151;
    }

    .ru-ct-ubah {
        display: inline-block;
        margin-top: 1rem;
    }

</style>
@endonce
