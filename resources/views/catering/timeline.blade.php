{{--
    Kalender catering satu hari — satu penggambar untuk CMS dan /kalender-ucr.

    Menerima:
    - $timeline  hasil CateringTimeline::forDate()
    - $publik    bool; false = panel detail memuat tautan Ubah ke CMS
    - $tautan    ['kemarin', 'besok', 'hari_ini', 'aksi', 'harian', 'bulanan'] — URL milik permukaannya

    Geometri sudah dihitung CateringTimeline; Blade ini hanya menempelkan
    angkanya. Bentuknya meniru ballroom.timeline, tapi satu jalur — catering tidak
    punya ruangan. Sengaja berkas terpisah: penggambar ballroom membaca kolom
    area, nama tamu, dan pita bersih-bersih yang tidak dimiliki catering.

    Klik blok membuka <dialog> bawaan peramban berisi detail lengkap — alasan yang
    sama dengan pembesar foto area: latar gelap, Esc, dan jebakan fokus sudah
    benar sejak awal. Tombol tutupnya type="button" dan TIDAK di dalam <form>
    (lihat catatan foto area di CLAUDE.md).

    CSS di <style>, JavaScript biasa: Tailwind tidak dimuat Filament, dan Alpine
    belum tentu ada di halaman publik.
--}}
@php
    $persen = fn (float $nilai): string => number_format($nilai, 4, '.', '');
@endphp

@include('catering._gaya-dasar')

<div @class(['ru-ct', 'ru-ct--publik' => $publik])>
    <div class="ru-ct-nav">
        @include('catering._pilih-tampilan', ['aktif' => 'harian', 'tautan' => $tautan])

        <a class="ru-ct-tombol" href="{{ $tautan['kemarin'] }}" rel="nofollow">‹ Kemarin</a>

        <form class="ru-ct-pilih" method="get" action="{{ $tautan['aksi'] }}">
            <input
                type="date"
                name="tanggal"
                value="{{ $timeline['tanggal'] }}"
                aria-label="Pilih tanggal"
                onchange="this.form.submit()"
            >
        </form>

        <a class="ru-ct-tombol" href="{{ $tautan['besok'] }}" rel="nofollow">Besok ›</a>

        @unless ($timeline['hari_ini'])
            <a class="ru-ct-tombol" href="{{ $tautan['hari_ini'] }}" rel="nofollow">Hari ini</a>
        @endunless

        <p class="ru-ct-tanggal">
            {{ \Carbon\CarbonImmutable::parse($timeline['tanggal'])->translatedFormat('l, j F Y') }}
        </p>
    </div>

    @if ($timeline['blok'] === [])
        <p class="ru-ct-kosong">Belum ada catering pada tanggal ini.</p>
    @endif

    <div class="ru-ct-gulir">
        <div class="ru-ct-badan">
            {{-- Sumbu jam 00:00–24:00, selalu 24 jam (aturan #18). --}}
            <div class="ru-ct-jam">
                @for ($jam = 0; $jam < 24; $jam++)
                    <div class="ru-ct-jam-label">{{ sprintf('%02d:00', $jam) }}</div>
                @endfor
                <div class="ru-ct-jam-akhir">24:00</div>
            </div>

            <div class="ru-ct-lajur">
                @foreach ($timeline['blok'] as $blok)
                    @php
                        $c = $blok['catering'];
                        $status = $c->status?->value ?? 'belum';
                        $gaya = sprintf(
                            'top: %s%%; height: %s%%; left: %s%%; width: %s%%;',
                            $persen($blok['atas']),
                            $persen($blok['tinggi']),
                            $persen($blok['geser']),
                            $persen($blok['lebar']),
                        );
                    @endphp

                    <button type="button" class="ru-ct-acara ru-ct-buka ru-ct-acara--{{ $status }}" style="{{ $gaya }}" data-status="{{ $status }}">
                        {{-- Rentang jam SATU ekspresi, tanpa @if (aturan #18). --}}
                        <span class="ru-ct-waktu">{{ $c->start_time.($c->end_time !== null ? '–'.$c->end_time : '') }} · {{ $c->catering_number }}</span>
                        <strong class="ru-ct-klien">{{ $c->client?->name }}</strong>
                        <span class="ru-ct-baris">{{ $c->location }}</span>
                    </button>

                    @include('catering._detail', ['c' => $c, 'publik' => $publik])
                @endforeach

                @if ($timeline['hari_ini'])
                    {{-- Penanda test: data-ru-ct-sekarang. Skrip mencarinya lewat
                         KELAS, supaya teks penanda hanya muncul bila garisnya ada. --}}
                    <div
                        class="ru-ct-sekarang"
                        data-ru-ct-sekarang
                        data-mulai-server="{{ now()->getTimestampMs() }}"
                        data-zona="{{ config('app.timezone') }}"
                        style="top: {{ $persen($timeline['sekarang']) }}%;"
                    >
                        <span class="ru-ct-sekarang-jam">{{ now()->format('H:i') }}</span>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        document.querySelectorAll('.ru-ct').forEach(function (akar) {
            if (akar.dataset.ruCtSiap) {
                return;
            }
            akar.dataset.ruCtSiap = '1';

            // Tergulir ke 06:00 — catering sering mulai pagi.
            var gulir = akar.querySelector('.ru-ct-gulir');
            var enam = akar.querySelectorAll('.ru-ct-jam-label')[6];
            if (gulir && enam) {
                gulir.scrollTop += enam.getBoundingClientRect().top - gulir.getBoundingClientRect().top;
            }

            // Garis sekarang pada jam VENUE, teknik yang sama dengan TodayWidget
            // dan ballroom.timeline: titik awal dari server + selisih peramban.
            var garis = akar.querySelector('.ru-ct-sekarang');
            if (!garis) {
                return;
            }

            var mulaiServer = Number(garis.dataset.mulaiServer);
            var mulaiPeramban = Date.now();
            var label = garis.querySelector('.ru-ct-sekarang-jam');
            var format = new Intl.DateTimeFormat('en-GB', {
                timeZone: garis.dataset.zona,
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
            });

            function ambil(bagian, jenis) {
                for (var i = 0; i < bagian.length; i++) {
                    if (bagian[i].type === jenis) {
                        return Number(bagian[i].value);
                    }
                }
                return 0;
            }

            function perbarui() {
                var bagian = format.formatToParts(new Date(mulaiServer + (Date.now() - mulaiPeramban)));
                var jam = ambil(bagian, 'hour') % 24;
                var menit = ambil(bagian, 'minute');

                garis.style.top = ((jam * 60 + menit) / 1440 * 100) + '%';

                if (label) {
                    label.textContent = String(jam).padStart(2, '0') + ':' + String(menit).padStart(2, '0');
                }
            }

            perbarui();
            setInterval(perbarui, 30000);
        });
    })();
</script>

<style>
    .ru-ct-tanggal {
        margin: 0 0 0 0.25rem;
        font-weight: 600;
    }

    .ru-ct-kosong {
        margin: 0;
        font-size: 0.875rem;
        color: var(--ru-ct-samar);
    }

    .ru-ct-gulir {
        max-height: 70vh;
        overflow: auto;
        border: 1px solid var(--ru-ct-garis);
        border-radius: 0.75rem;
        background: var(--ru-ct-latar);
    }

    .ru-ct-badan {
        display: grid;
        grid-template-columns: var(--ru-ct-lebar-jam) 1fr;
        min-width: calc(var(--ru-ct-lebar-jam) + 16rem);
    }

    .ru-ct-jam {
        position: relative;
        display: grid;
        grid-template-rows: repeat(24, 1fr);
        height: var(--ru-ct-tinggi);
    }

    .ru-ct-jam-label,
    .ru-ct-jam-akhir {
        padding: 0.125rem 0.5rem 0 0;
        font-size: 0.6875rem;
        text-align: right;
        font-variant-numeric: tabular-nums;
        color: var(--ru-ct-samar);
    }

    .ru-ct-jam-akhir {
        position: absolute;
        right: 0;
        bottom: 0;
    }

    .ru-ct-lajur {
        position: relative;
        height: var(--ru-ct-tinggi);
        border-left: 1px solid var(--ru-ct-garis);
        background-image: linear-gradient(to bottom, var(--ru-ct-garis) 1px, transparent 1px);
        background-size: 100% var(--ru-ct-tinggi-jam);
    }

    .ru-ct-acara {
        position: absolute;
        z-index: 2;
        box-sizing: border-box;
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 0.0625rem;
        margin: 0 2px;
        max-width: calc(100% - 4px);
        padding: 0.25rem 0.4rem;
        overflow: hidden;
        border: 1px solid var(--primary-500, #f59e0b);
        border-left-width: 4px;
        border-radius: 0.375rem;
        background: var(--primary-50, #fffbeb);
        color: var(--gray-950, #030712);
        font: inherit;
        font-size: 0.75rem;
        line-height: 1.25;
        text-align: left;
        cursor: pointer;
    }

    .ru-ct-acara:hover,
    .ru-ct-acara:focus-visible {
        box-shadow: 0 0 0 2px var(--primary-500, #f59e0b);
    }

    /* Belum dipastikan: garis putus-putus, tidak bergantung pada warna saja. */
    .ru-ct-acara--tentative,
    .ru-ct-acara--belum {
        border-style: dashed;
        background: #fff;
    }

    .ru-ct-acara--cancelled {
        border-color: var(--gray-400, #9ca3af);
        background: var(--gray-100, #f3f4f6);
        opacity: 0.75;
    }

    .ru-ct-acara--cancelled .ru-ct-klien {
        text-decoration: line-through;
    }

    .ru-ct-waktu {
        font-variant-numeric: tabular-nums;
        font-weight: 600;
    }

    .ru-ct-baris {
        color: #374151;
    }

    .ru-ct-sekarang {
        position: absolute;
        left: 0;
        right: 0;
        z-index: 4;
        height: 0;
        border-top: 2px solid #dc2626;
        pointer-events: none;
    }

    .ru-ct-sekarang-jam {
        position: absolute;
        top: -0.6rem;
        left: 0.25rem;
        padding: 0 0.3rem;
        border-radius: 0.25rem;
        background: #dc2626;
        color: #fff;
        font-size: 0.6875rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
</style>
