{{--
    Kalender ballroom satu hari — satu penggambar untuk CMS dan halaman publik.

    Menerima:
    - $timeline  hasil BallroomTimeline::forDate()
    - $publik    bool; true = tanpa tautan ke reservasi
    - $tautan    ['kemarin', 'besok', 'hari_ini', 'aksi'] — URL milik permukaannya

    Seluruh geometri sudah dihitung BallroomTimeline. Blade ini hanya
    menempelkan angkanya ke style; JANGAN menghitung ulang posisi blok di sini
    — dua salinan perhitungan akan menggambar blok di tempat yang berbeda.

    CSS-nya di <style> dengan nama kelas sendiri, BUKAN kelas Tailwind: berkas
    ini dipakai CMS juga, dan Filament hanya memuat kelas yang dipakai view
    bawaannya (alasan yang sama dengan TodayWidget dan tabs-full-width). Warna
    memakai variabel Filament dengan cadangan, supaya tetap terbaca di halaman
    publik yang tidak memuat variabel itu.

    JavaScript biasa, bukan Alpine: halaman publik belum tentu memuat Alpine.
--}}
@php
    $jumlahKolom = count($timeline['kolom']);
    $adaAcara = collect($timeline['blok'])->contains('jenis', 'acara');
    $persen = fn (float $nilai): string => number_format($nilai, 4, '.', '');
@endphp

<div class="ru-bt" data-ru-bt style="--ru-bt-kolom: {{ $jumlahKolom }};">
    <div class="ru-bt-nav">
        {{-- nofollow, sama seperti tombol bulan di kalender publik: tanpa itu
             mesin pencari menelusuri tanggal satu per satu tanpa ujung. --}}
        <a class="ru-bt-tombol" href="{{ $tautan['kemarin'] }}" rel="nofollow">‹ Kemarin</a>

        {{-- GET biasa: tanggalnya ikut di URL, jadi tautannya bisa dikirim ke
             orang lain. Halaman CMS ini tidak dibungkus <form> Filament, jadi
             tidak ada form bersarang (lihat catatan tombol tutup foto area). --}}
        <form class="ru-bt-pilih" method="get" action="{{ $tautan['aksi'] }}">
            <input
                type="date"
                name="tanggal"
                value="{{ $timeline['tanggal'] }}"
                aria-label="Pilih tanggal"
                onchange="this.form.submit()"
            >
        </form>

        <a class="ru-bt-tombol" href="{{ $tautan['besok'] }}" rel="nofollow">Besok ›</a>

        @unless ($timeline['hari_ini'])
            <a class="ru-bt-tombol" href="{{ $tautan['hari_ini'] }}" rel="nofollow">Hari ini</a>
        @endunless

        <p class="ru-bt-tanggal">
            {{ \Carbon\CarbonImmutable::parse($timeline['tanggal'])->translatedFormat('l, j F Y') }}
        </p>
    </div>

    @unless ($adaAcara)
        <p class="ru-bt-kosong">Belum ada acara ballroom pada tanggal ini.</p>
    @endunless

    <div class="ru-bt-gulir" data-ru-bt-gulir>
        <div class="ru-bt-kepala">
            <div class="ru-bt-sudut"></div>
            @foreach ($timeline['kolom'] as $kolom)
                <div class="ru-bt-judul">{{ $kolom['nama'] }}</div>
            @endforeach
        </div>

        <div class="ru-bt-badan">
            {{-- Sumbu jam 00:00–24:00, selalu 24 jam (aturan #18). --}}
            <div class="ru-bt-jam">
                @for ($jam = 0; $jam < 24; $jam++)
                    <div class="ru-bt-jam-label" @if ($jam === 7) data-ru-bt-tujuh @endif>{{ sprintf('%02d:00', $jam) }}</div>
                @endfor
                <div class="ru-bt-jam-akhir">24:00</div>
            </div>

            <div class="ru-bt-lajur">
                @foreach ($timeline['kolom'] as $kolom)
                    <div class="ru-bt-garis-kolom" style="grid-column: {{ $loop->iteration }};"></div>
                @endforeach

                @foreach ($timeline['blok'] as $blok)
                    {{-- Pembungkus menempati kolom yang dibentangi; GRAND BALLROOM
                         membentang ketiganya, sehingga sekali lihat terbaca bahwa
                         kedua ballroom ikut terpakai. --}}
                    <div class="ru-bt-bentang" style="grid-column: {{ $blok['kolom'] + 1 }} / span {{ $blok['rentang_kolom'] }};">
                        @if ($blok['jenis'] === 'bersih')
                            <div
                                class="ru-bt-bersih"
                                style="top: {{ $persen($blok['atas']) }}%; height: {{ $persen($blok['tinggi']) }}%;"
                                title="Jeda bersih-bersih"
                                aria-hidden="true"
                            ></div>
                        @else
                            @php
                                $r = $blok['reservasi'];
                                $status = $r->status?->value ?? 'belum';
                                $gaya = sprintf(
                                    'top: %s%%; height: %s%%; left: %s%%; width: %s%%;',
                                    $persen($blok['atas']),
                                    $persen($blok['tinggi']),
                                    $persen($blok['geser']),
                                    $persen($blok['lebar']),
                                );
                            @endphp

                            @if ($publik)
                                <div class="ru-bt-acara ru-bt-acara--{{ $status }}" style="{{ $gaya }}" data-status="{{ $status }}">
                            @else
                                <a
                                    class="ru-bt-acara ru-bt-acara--{{ $status }}"
                                    style="{{ $gaya }}"
                                    data-status="{{ $status }}"
                                    href="{{ \App\Filament\Resources\Reservations\ReservationResource::getUrl('view', ['record' => $r]) }}"
                                >
                            @endif
                                {{-- Rentang jamnya SATU ekspresi, tanpa @if. Di dalam
                                     komponen Livewire (halaman CMS), setiap @if Blade
                                     dibungkus penanda morph <!--[if BLOCK]>, dan label
                                     "19:00–21:30" terbelah oleh komentar HTML itu —
                                     tampak utuh di layar, tapi tidak lagi satu teks. --}}
                                <span class="ru-bt-waktu">{{ $r->start_time.($r->end_time !== null ? '–'.$r->end_time : '') }} · {{ $r->area?->name }}</span>
                                <strong class="ru-bt-tamu">{{ $r->guest_name }}</strong>
                                @if (filled($r->company))
                                    <span class="ru-bt-baris">{{ $r->company }}</span>
                                @endif
                                <span class="ru-bt-baris">{{ $r->paxLabel() }} pax @if ($r->pic) · PIC {{ $r->pic->name }} @endif</span>
                                @if ($r->eventType)
                                    <span class="ru-bt-baris">{{ $r->eventType->name }}</span>
                                @endif
                                {{-- Remark penuh (aturan #4). Blok yang isinya panjang
                                     menggulir di dalam dirinya sendiri, tidak dipotong. --}}
                                @if (filled($r->remark))
                                    <span class="ru-bt-remark">{{ $r->remark }}</span>
                                @endif
                            @if ($publik)
                                </div>
                            @else
                                </a>
                            @endif
                        @endif
                    </div>
                @endforeach

                @if ($timeline['hari_ini'])
                    {{-- Penanda untuk test adalah atribut data-ru-bt-sekarang, dan
                         skrip di bawah mencarinya lewat KELAS: kalau skripnya
                         menyebut atribut itu, teksnya ikut tertulis pada tanggal
                         mana pun dan ketiadaannya tidak bisa diuji. --}}
                    <div
                        class="ru-bt-sekarang"
                        data-ru-bt-sekarang
                        data-mulai-server="{{ now()->getTimestampMs() }}"
                        data-zona="{{ config('app.timezone') }}"
                        style="top: {{ $persen($timeline['sekarang']) }}%;"
                    >
                        <span class="ru-bt-sekarang-jam">{{ now()->format('H:i') }}</span>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        document.querySelectorAll('.ru-bt').forEach(function (akar) {
            if (akar.dataset.ruBtSiap) {
                return;
            }
            akar.dataset.ruBtSiap = '1';

            // Tergulir sendiri ke 07:00. Jam operasional 08:00–22:00, jadi
            // membukanya di 00:00 berarti setiap orang menggulir dulu.
            var gulir = akar.querySelector('.ru-bt-gulir');
            var tujuh = akar.querySelectorAll('.ru-bt-jam-label')[7];
            var kepala = akar.querySelector('.ru-bt-kepala');

            if (gulir && tujuh) {
                gulir.scrollTop += tujuh.getBoundingClientRect().top
                    - gulir.getBoundingClientRect().top
                    - (kepala ? kepala.offsetHeight : 0);
            }

            // Garis jam sekarang: jam VENUE, bukan jam komputer pembaca. Titik
            // awal dari server, ditambah selisih yang berjalan di peramban —
            // teknik yang sama dengan TodayWidget. Date.now() telanjang akan
            // menggeser garis ini berjam-jam di laptop yang zonanya keliru.
            var garis = akar.querySelector('.ru-bt-sekarang');

            if (!garis) {
                return;
            }

            var mulaiServer = Number(garis.dataset.mulaiServer);
            var mulaiPeramban = Date.now();
            var label = garis.querySelector('.ru-bt-sekarang-jam');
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
    .ru-bt {
        --ru-bt-tinggi-jam: 3.5rem;
        --ru-bt-tinggi: calc(24 * var(--ru-bt-tinggi-jam));
        --ru-bt-lebar-jam: 4rem;
        --ru-bt-garis: var(--gray-200, #e5e7eb);
        --ru-bt-teks: var(--gray-950, #030712);
        --ru-bt-samar: var(--gray-500, #6b7280);
        --ru-bt-latar: #fff;
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        color: var(--ru-bt-teks);
    }

    .fi-dark .ru-bt {
        --ru-bt-garis: var(--gray-700, #374151);
        --ru-bt-teks: var(--gray-50, #f9fafb);
        --ru-bt-samar: var(--gray-400, #9ca3af);
        --ru-bt-latar: var(--gray-900, #111827);
    }

    .ru-bt-nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }

    .ru-bt-tombol,
    .ru-bt-pilih input {
        border: 1px solid var(--ru-bt-garis);
        border-radius: 0.5rem;
        padding: 0.375rem 0.75rem;
        font-size: 0.875rem;
        background: var(--ru-bt-latar);
        color: inherit;
        text-decoration: none;
    }

    .ru-bt-tanggal {
        margin: 0 0 0 0.25rem;
        font-weight: 600;
    }

    .ru-bt-kosong {
        margin: 0;
        font-size: 0.875rem;
        color: var(--ru-bt-samar);
    }

    .ru-bt-gulir {
        max-height: 70vh;
        overflow: auto;
        border: 1px solid var(--ru-bt-garis);
        border-radius: 0.75rem;
        background: var(--ru-bt-latar);
    }

    .ru-bt-kepala,
    .ru-bt-badan {
        display: grid;
        grid-template-columns: var(--ru-bt-lebar-jam) 1fr;
        min-width: calc(var(--ru-bt-lebar-jam) + var(--ru-bt-kolom) * 9rem);
    }

    .ru-bt-kepala {
        grid-template-columns: var(--ru-bt-lebar-jam) repeat(var(--ru-bt-kolom), minmax(9rem, 1fr));
        position: sticky;
        top: 0;
        z-index: 5;
        background: var(--ru-bt-latar);
        border-bottom: 1px solid var(--ru-bt-garis);
    }

    .ru-bt-judul {
        padding: 0.5rem;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-align: center;
        border-left: 1px solid var(--ru-bt-garis);
    }

    .ru-bt-jam {
        position: relative;
        display: grid;
        grid-template-rows: repeat(24, 1fr);
        height: var(--ru-bt-tinggi);
    }

    .ru-bt-jam-label,
    .ru-bt-jam-akhir {
        padding: 0.125rem 0.5rem 0 0;
        font-size: 0.6875rem;
        text-align: right;
        font-variant-numeric: tabular-nums;
        color: var(--ru-bt-samar);
    }

    .ru-bt-jam-akhir {
        position: absolute;
        right: 0;
        bottom: 0;
    }

    .ru-bt-lajur {
        position: relative;
        display: grid;
        grid-template-columns: repeat(var(--ru-bt-kolom), minmax(9rem, 1fr));
        grid-template-rows: var(--ru-bt-tinggi);
        /* Garis tiap jam, tanpa 24 elemen tambahan. */
        background-image: linear-gradient(to bottom, var(--ru-bt-garis) 1px, transparent 1px);
        background-size: 100% var(--ru-bt-tinggi-jam);
    }

    .ru-bt-garis-kolom {
        grid-row: 1;
        border-left: 1px solid var(--ru-bt-garis);
    }

    .ru-bt-bentang {
        grid-row: 1;
        position: relative;
        pointer-events: none;
    }

    .ru-bt-bersih {
        position: absolute;
        left: 0;
        right: 0;
        z-index: 1;
        background: repeating-linear-gradient(
            135deg,
            rgba(100, 116, 139, 0.22) 0 6px,
            transparent 6px 12px
        );
        pointer-events: none;
    }

    .ru-bt-acara {
        position: absolute;
        z-index: 2;
        box-sizing: border-box;
        display: flex;
        flex-direction: column;
        gap: 0.0625rem;
        margin: 0 2px;
        max-width: calc(100% - 4px);
        padding: 0.25rem 0.4rem;
        overflow-y: auto;
        border: 1px solid var(--primary-500, #f59e0b);
        border-left-width: 4px;
        border-radius: 0.375rem;
        background: var(--primary-50, #fffbeb);
        color: var(--gray-950, #030712);
        font-size: 0.75rem;
        line-height: 1.25;
        text-decoration: none;
        pointer-events: auto;
    }

    a.ru-bt-acara:hover {
        box-shadow: 0 0 0 2px var(--primary-500, #f59e0b);
    }

    /* Belum dipastikan: garis putus-putus, supaya terbaca berbeda dari yang
       sudah confirmed tanpa bergantung pada warna saja. */
    .ru-bt-acara--tentative,
    .ru-bt-acara--belum {
        border-style: dashed;
        background: #fff;
    }

    .ru-bt-acara--cancelled {
        border-color: var(--gray-400, #9ca3af);
        background: var(--gray-100, #f3f4f6);
        opacity: 0.75;
    }

    .ru-bt-acara--cancelled .ru-bt-tamu {
        text-decoration: line-through;
    }

    .ru-bt-waktu {
        font-variant-numeric: tabular-nums;
        font-weight: 600;
    }

    .ru-bt-baris {
        color: #374151;
    }

    .ru-bt-remark {
        margin-top: 0.125rem;
        white-space: pre-line;
        color: #374151;
        font-style: italic;
    }

    .ru-bt-sekarang {
        position: absolute;
        left: 0;
        right: 0;
        z-index: 4;
        height: 0;
        border-top: 2px solid #dc2626;
        pointer-events: none;
    }

    .ru-bt-sekarang-jam {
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
