{{--
    Kalender catering satu bulan — satu penggambar untuk CMS dan /kalender-ucr.

    Menerima:
    - $bulanan  hasil CateringTimeline::forMonth()
    - $publik   bool; false = panel detail memuat tautan Ubah ke CMS
    - $tautan   ['sebelum', 'sesudah', 'bulan_ini', 'harian', 'bulanan'] dan
                $keHari: fn (string $iso): string — URL tampilan harian tanggal itu

    Kotak tanggal dari MonthGrid (Senin di kiri), sama dengan kalender `/`.
    Chip berisi jam, nomor, dan klien; klik membuka panel detail yang sama dengan
    tampilan harian (catering._detail). Angka tanggal menaut ke tampilan harian.

    CSS di <style>, bukan Tailwind — dipakai CMS juga (alasan ballroom.timeline).
--}}
@include('catering._gaya-dasar')

<div @class(['ru-ct', 'ru-cm', 'ru-ct--publik' => $publik])>
    <div class="ru-ct-nav">
        @include('catering._pilih-tampilan', ['aktif' => 'bulanan', 'tautan' => $tautan])

        <a class="ru-ct-tombol" href="{{ $tautan['sebelum'] }}" rel="nofollow">‹ Bulan lalu</a>
        <a class="ru-ct-tombol" href="{{ $tautan['sesudah'] }}" rel="nofollow">Bulan depan ›</a>

        @if ($bulanan['bulan'] !== now()->format('Y-m'))
            <a class="ru-ct-tombol" href="{{ $tautan['bulan_ini'] }}" rel="nofollow">Bulan ini</a>
        @endif

        <p class="ru-ct-tanggal">{{ $bulanan['label'] }} · {{ $bulanan['total'] }} catering</p>
    </div>

    <div class="ru-cm-gulir">
        <table class="ru-cm-tabel">
            <thead>
                <tr>
                    @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $hari)
                        <th scope="col">{{ $hari }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach (array_chunk($bulanan['sel'], 7) as $minggu)
                    <tr>
                        @foreach ($minggu as $sel)
                            @if ($sel['day'] === null)
                                <td class="ru-cm-kosong"></td>
                            @else
                                <td @class(['ru-cm-hari-ini' => $sel['iso'] === today()->toDateString()])>
                                    <a class="ru-cm-angka" href="{{ $keHari($sel['iso']) }}" rel="nofollow" title="Lihat tampilan harian">{{ $sel['day'] }}</a>

                                    @foreach ($bulanan['perTanggal'][$sel['iso']] ?? [] as $c)
                                        <button type="button" class="ru-cm-chip ru-ct-buka ru-cm-chip--{{ $c->status?->value ?? 'belum' }}">
                                            {{-- Rentang jam SATU ekspresi, tanpa @if (aturan #18). --}}
                                            <span class="ru-cm-jam">{{ $c->start_time.($c->end_time !== null ? '–'.$c->end_time : '') }}</span>
                                            <span class="ru-cm-nomor">{{ $c->catering_number }}</span>
                                            <strong class="ru-cm-klien">{{ $c->client?->name }}</strong>
                                        </button>
                                        @include('catering._detail', ['c' => $c, 'publik' => $publik])
                                    @endforeach
                                </td>
                            @endif
                        @endforeach

                        {{-- Minggu terakhir yang pendek tetap tujuh kolom. --}}
                        @for ($i = count($minggu); $i < 7; $i++)
                            <td class="ru-cm-kosong"></td>
                        @endfor
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($bulanan['total'] === 0)
        <p class="ru-ct-kosong">Belum ada catering pada bulan ini.</p>
    @endif
</div>

<style>
    .ru-cm-gulir {
        overflow-x: auto;
        border: 1px solid var(--ru-ct-garis);
        border-radius: 0.75rem;
        background: var(--ru-ct-latar);
    }

    .ru-cm-tabel {
        width: 100%;
        min-width: 49rem;
        border-collapse: collapse;
        table-layout: fixed;
    }

    .ru-cm-tabel th {
        padding: 0.375rem;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        color: var(--ru-ct-samar);
        border-bottom: 1px solid var(--ru-ct-garis);
    }

    .ru-cm-tabel td {
        height: 6.5rem;
        padding: 0.25rem;
        vertical-align: top;
        border: 1px solid var(--ru-ct-garis);
    }

    .ru-cm-kosong {
        background: rgba(0, 0, 0, 0.03);
    }

    .ru-cm-hari-ini .ru-cm-angka {
        background: #dc2626;
        color: #fff;
    }

    .ru-cm-angka {
        display: inline-block;
        min-width: 1.5rem;
        margin-bottom: 0.25rem;
        padding: 0 0.25rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 700;
        text-align: center;
        color: inherit;
        text-decoration: none;
    }

    .ru-cm-angka:hover {
        text-decoration: underline;
    }

    .ru-cm-chip {
        display: flex;
        flex-wrap: wrap;
        gap: 0 0.25rem;
        width: 100%;
        margin-bottom: 0.25rem;
        padding: 0.125rem 0.3rem;
        border: 1px solid var(--primary-500, #f59e0b);
        border-left-width: 3px;
        border-radius: 0.25rem;
        background: var(--primary-50, #fffbeb);
        color: var(--gray-950, #030712);
        font: inherit;
        font-size: 0.6875rem;
        line-height: 1.25;
        text-align: left;
        cursor: pointer;
    }

    .ru-cm-chip:hover,
    .ru-cm-chip:focus-visible {
        box-shadow: 0 0 0 2px var(--primary-500, #f59e0b);
    }

    /* Belum dipastikan: garis putus-putus, tidak bergantung pada warna saja. */
    .ru-cm-chip--tentative,
    .ru-cm-chip--belum {
        border-style: dashed;
        background: #fff;
    }

    .ru-cm-chip--cancelled {
        border-color: var(--gray-400, #9ca3af);
        background: var(--gray-100, #f3f4f6);
        opacity: 0.75;
    }

    .ru-cm-chip--cancelled .ru-cm-klien {
        text-decoration: line-through;
    }

    .ru-cm-jam {
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .ru-cm-nomor {
        color: #6b7280;
        font-family: ui-monospace, monospace;
    }

    .ru-cm-klien {
        flex-basis: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
</style>
