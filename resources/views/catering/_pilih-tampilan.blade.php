{{--
    Harian | Bulanan. $aktif: 'harian' atau 'bulanan'. $tautan['harian'] dan
    $tautan['bulanan'] milik permukaannya (CMS atau publik), dan tetap di
    kalender CATERING — bukan ke kalender reservasi di `/`.
--}}
<nav class="ru-ct-pilih-tampilan" aria-label="Pilih tampilan">
    <a href="{{ $tautan['harian'] }}" rel="nofollow" @if ($aktif === 'harian') aria-current="page" @endif>Harian</a>
    <a href="{{ $tautan['bulanan'] }}" rel="nofollow" @if ($aktif === 'bulanan') aria-current="page" @endif>Bulanan</a>
</nav>
