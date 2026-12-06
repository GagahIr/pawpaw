@php
    [$heading, $description, $hint] = match ($status) {
        401 => ['Yuk, masuk dulu.', 'Kamu perlu masuk ke akunmu untuk membuka halaman ini.', 'Masuk kembali melalui beranda PawPaw.'],
        402 => ['Ada langkah yang belum selesai.', 'Halaman ini membutuhkan pembayaran sebelum dapat diakses.', 'Periksa kembali status pembayaranmu.'],
        403 => ['Ups, belum bisa masuk ke sini.', 'Akunmu tidak memiliki akses ke halaman ini.', 'Pastikan kamu menggunakan akun yang sesuai.'],
        404 => ['Sepertinya kita salah jalan.', 'Halaman yang kamu cari tidak ditemukan. Mungkin alamatnya berubah, atau si anabul membawanya bermain.', null],
        405 => ['Jalannya bukan lewat sini.', 'Halaman ini tidak dapat dibuka dengan cara tersebut.', 'Kembali ke beranda dan coba melalui menu yang tersedia.'],
        408 => ['Waktu tunggunya habis.', 'Permintaanmu belum selesai diproses dalam waktu yang tersedia.', 'Periksa koneksi internetmu, lalu coba lagi.'],
        419 => ['Sesimu sudah beristirahat.', 'Halaman ini sudah terlalu lama terbuka sehingga sesimu berakhir.', 'Buka kembali halaman dari beranda sebelum melanjutkan.'],
        429 => ['Pelan-pelan dulu, yuk.', 'Ada terlalu banyak permintaan dalam waktu singkat.', 'Tunggu beberapa saat sebelum mencoba lagi.'],
        500 => ['PawPaw sedang tersandung.', 'Ada kendala di sisi kami sehingga halaman ini belum bisa ditampilkan.', 'Silakan kembali beberapa saat lagi.'],
        502, 504 => ['Koneksi kami sedang tersendat.', 'PawPaw belum mendapatkan respons dari layanan yang dibutuhkan.', 'Tunggu beberapa saat, lalu coba lagi.'],
        503 => ['Kami sedang berbenah.', 'PawPaw sedang tidak tersedia untuk sementara waktu.', 'Terima kasih sudah menunggu. Sampai jumpa sebentar lagi!'],
        default => $status >= 500
            ? ['Ada kendala sebentar.', 'PawPaw belum bisa memproses permintaanmu saat ini.', 'Silakan coba kembali beberapa saat lagi.']
            : ['Ups, belum berhasil.', 'Permintaanmu belum bisa diproses.', 'Kembali ke beranda untuk melanjutkan.'],
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#fff8f5">
    <title>{{ $status }} · {{ $heading }} | PawPaw</title>
    <link rel="icon" href="{{ asset('assets/pawpaw-logo.webp') }}" type="image/webp">
    <style>
        @font-face { font-family: 'Fredoka'; font-style: normal; font-weight: 400 700; font-display: swap; src: url('{{ asset('assets/fredoka-latin.woff2') }}') format('woff2'); }
        @font-face { font-family: 'Nunito'; font-style: normal; font-weight: 400 900; font-display: swap; src: url('{{ asset('assets/nunito-latin.woff2') }}') format('woff2'); }
        @font-face { font-family: 'Inter'; font-style: normal; font-weight: 400 700; font-display: swap; src: url('{{ asset('assets/inter-latin.woff2') }}') format('woff2'); }
        :root { color-scheme: light; font-family: 'Inter', sans-serif; color: #263c34; background: #fff8f5; }
        * { box-sizing: border-box; }
        body { margin: 0; min-width: 280px; }
        a { color: inherit; text-decoration: none; }
        a:focus-visible { outline: 3px solid #b84a3a; outline-offset: 6px; }
        .error-page { min-height: 100vh; min-height: 100svh; display: flex; flex-direction: column; position: relative; isolation: isolate; overflow: hidden; }
        .error-page::before { content: ''; position: absolute; z-index: -1; width: 650px; height: 650px; top: 0; left: -420px; border-radius: 50%; background: radial-gradient(circle, #e3ead7 0, transparent 70%); pointer-events: none; }
        .error-ambient { position: absolute; z-index: -1; width: clamp(240px, 35vw, 520px); aspect-ratio: 1; border-radius: 43% 57% 65% 35% / 44% 38% 62% 56%; background: #edcabb; opacity: .22; filter: blur(32px); pointer-events: none; animation: error-drift 16s ease-in-out infinite alternate; }
        .error-ambient--peach { top: -20%; right: -9%; }
        .error-ambient--sage { bottom: -24%; right: 9%; background: #d8e5c8; animation-delay: -7s; }
        .error-ambient--cream { width: 280px; top: 45%; left: 34%; background: #f1deb7; opacity: .16; animation-delay: -11s; }
        .error-header { width: min(1120px, 100%); margin: 0 auto; padding: 32px 32px 0; }
        .error-logo { display: inline-flex; padding: 8px 0; border-radius: 8px; }
        .error-logo img { width: 128px; height: auto; }
        .error-main { flex: 1; width: min(1050px, 100%); margin: 0 auto; padding: 48px 32px 64px; display: grid; grid-template-columns: 1fr 1fr; gap: 64px; align-items: center; }
        .error-art { position: relative; display: grid; place-items: center; min-width: 0; aspect-ratio: 1; }
        .error-blob { position: absolute; inset: 8% 1% 5%; background: #e4ecd9; border-radius: 46% 54% 62% 38% / 53% 40% 60% 47%; transform: rotate(-8deg); animation: error-breathe 12s ease-in-out infinite alternate; }
        .error-art::before { content: ''; position: absolute; width: 43%; height: 42%; bottom: 0; right: -3%; border-radius: 62% 38% 42% 58% / 42% 58% 42% 58%; background: #f6dfd1; opacity: .65; transform: rotate(18deg); }
        .error-art::after { content: ''; position: absolute; z-index: -1; width: 24%; height: 26%; top: 10%; left: -3%; border-radius: 62% 38% 60% 40%; background: #f3e6ca; opacity: .6; }
        .error-blob::after { content: ''; position: absolute; inset: -12px 10px 10px -12px; border: 1px dashed #91a783; border-radius: inherit; }
        .error-code { position: absolute; top: 7%; font-family: 'Fredoka', sans-serif; font-weight: 500; font-size: clamp(100px, 12vw, 156px); line-height: 1; color: #1b5e43; letter-spacing: .02em; }
        .error-dog { position: absolute; width: 70%; height: 64%; object-fit: contain; bottom: 3%; filter: drop-shadow(0 12px 12px #29493212); animation: error-appear .9s cubic-bezier(.2,.7,.3,1) both; }
        .error-bubble { position: absolute; top: 46%; right: 0; background: #fffdf9; border: 1px solid #efd9cc; padding: 12px 18px; border-radius: 22px 22px 22px 4px; transform: rotate(8deg); font-family: 'Nunito', sans-serif; font-weight: 800; font-size: 22px; color: #b84a3a; animation: error-bubble-float 6s ease-in-out infinite; }
        .error-sparkle { position: absolute; left: 2%; top: 34%; width: 36px; height: 36px; color: #bd7255; }
        .error-eyebrow { display: inline-flex; align-items: center; gap: 8px; font-family: 'Nunito', sans-serif; font-size: 12px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; color: #667760; }
        .error-paw { width: 20px; height: 20px; fill: currentColor; }
        .error-copy { animation: error-appear .8s .12s cubic-bezier(.2,.7,.3,1) both; }
        h1 { margin: 20px 0; font-family: 'Fredoka', 'Nunito', sans-serif; font-weight: 600; font-size: clamp(34px, 4vw, 50px); line-height: 1.12; letter-spacing: -.02em; color: #1b5e43; text-wrap: balance; }
        .error-description { margin: 0; max-width: 440px; font-size: 15px; line-height: 1.85; color: #58675e; }
        .error-actions { margin-top: 30px; }
        .error-home { display: inline-flex; align-items: center; justify-content: center; gap: 12px; min-height: 48px; padding: 14px 24px; border-radius: 999px; background: #1b5e43; color: #fffdf9; font-family: 'Nunito', sans-serif; font-weight: 800; font-size: 15px; transition: background .2s ease, transform .2s ease; }
        .error-home:hover { background: #144b35; transform: translateY(-2px); }
        .error-home svg { width: 18px; height: 18px; }
        .error-hint { max-width: 440px; margin: 18px 0 0; font-size: 12px; line-height: 1.7; color: #68756b; }
        @keyframes error-appear { from { opacity: 0; translate: 0 12px; } to { opacity: 1; translate: 0 0; } }
        @keyframes error-drift { from { transform: translate3d(0, 0, 0) rotate(-5deg); } to { transform: translate3d(20px, 16px, 0) rotate(5deg); } }
        @keyframes error-breathe { from { transform: rotate(-8deg) scale(1); } to { transform: rotate(-4deg) scale(1.025); } }
        @keyframes error-bubble-float { 0%, 100% { transform: translateY(0) rotate(8deg); } 50% { transform: translateY(-5px) rotate(5deg); } }
        @media (hover: hover) and (pointer: fine) {
            body { cursor: url('{{ asset('assets/paw-cursor.svg') }}') 12 10, auto; }
            a { cursor: url('{{ asset('assets/paw-cursor-pressed.svg') }}') 12 10, pointer; }
        }
        @media (max-width: 700px) {
            .error-header { padding: 20px 24px 0; }
            .error-logo img { width: 110px; }
            .error-main { grid-template-columns: 1fr; gap: 28px; padding: 24px 24px 40px; text-align: center; }
            .error-art { width: min(310px, 100%); margin: 0 auto; }
            .error-code { font-size: clamp(100px, 30vw, 120px); }
            .error-bubble { font-size: 18px; padding: 10px 15px; }
            h1 { margin: 16px 0; font-size: clamp(32px, 8vw, 40px); }
            .error-description, .error-hint { margin-inline: auto; }
            .error-description { font-size: 14px; }
            .error-actions { margin-top: 24px; }
        }
        @media (max-width: 360px) {
            .error-main { padding-inline: 20px; }
            .error-art { width: 240px; max-width: 100%; }
            .error-home { width: 100%; }
        }
        @media (prefers-reduced-motion: reduce) {
            .error-ambient, .error-blob, .error-dog, .error-bubble, .error-copy { animation: none; }
            .error-home { transition: none; }
            .error-home:hover { transform: none; }
        }
    </style>
</head>
<body>
    <div class="error-page">
        <div class="error-ambient error-ambient--peach" aria-hidden="true"></div>
        <div class="error-ambient error-ambient--sage" aria-hidden="true"></div>
        <div class="error-ambient error-ambient--cream" aria-hidden="true"></div>
        <header class="error-header">
            <a class="error-logo" href="{{ route('landing_page') }}" aria-label="Beranda PawPaw">
                <img src="{{ asset('assets/pawpaw-logo.webp') }}" alt="PawPaw" width="128" height="44">
            </a>
        </header>
        <main class="error-main">
            <div class="error-art" aria-hidden="true">
                <div class="error-blob"></div>
                <span class="error-code">{{ $status }}</span>
                <img class="error-dog" src="{{ asset('assets/error-sad-puppy.png') }}" alt="" width="420" height="420">
                <span class="error-bubble">Aduh..</span>
                <svg class="error-sparkle" viewBox="0 0 40 40" fill="none"><path d="M20 3c0 11-6 17-17 17 11 0 17 6 17 17 0-11 6-17 17-17C26 20 20 14 20 3Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
            </div>
            <div class="error-copy">
                <div class="error-eyebrow">
                    <svg class="error-paw" aria-hidden="true" viewBox="0 0 32 32"><ellipse cx="8" cy="10" rx="3" ry="4" transform="rotate(-25 8 10)"/><ellipse cx="16" cy="6" rx="3" ry="4"/><ellipse cx="24" cy="10" rx="3" ry="4" transform="rotate(25 24 10)"/><path d="M7 23c0-5 5-11 9-11s9 6 9 11c0 6-6 3-9 3s-9 3-9-3Z"/></svg>
                    Error {{ $status }}
                </div>
                <h1>{{ $heading }}</h1>
                <p class="error-description">{{ $description }}</p>
                <div class="error-actions">
                    <a class="error-home" href="{{ route('landing_page') }}">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1Z"/><path d="M9 21v-8h6v8"/></svg>
                        Kembali ke beranda
                    </a>
                </div>
                @if ($hint)
                    <p class="error-hint">{{ $hint }}</p>
                @endif
            </div>
        </main>
    </div>
</body>
</html>
