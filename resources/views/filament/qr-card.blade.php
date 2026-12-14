{{--
    A restaurant's QR card, to print and set on the table (the owner's decision 2a, in the
    owner's own design: cream paper, the identity's geometric corners, the restaurant's logo and
    name, the code in terracotta corners, NutriSyria's diamond and wordmark at the foot, "معاً نحو
    غذاء أوضح"; with the nutrients each meal shows and the short address under the code).
    A page of its own: on screen a bar with "print" and "the code alone"; printed, the card alone
    on an A6 sheet. The code holds /r/{id} (BrandQr).
--}}
@php
    $kind = $brand->kind instanceof \App\Enums\BrandKind ? $brand->kind : \App\Enums\BrandKind::Restaurant;
    $isBrand = $kind === \App\Enums\BrandKind::Brand;
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>رمز QR · {{ $brand->name }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/site/mark.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Sora:wght@500;600&display=swap">
    <style>
        :root {
            --pine: #0f3d32;
            --terracotta: #c15b3f;
            --sand: #e8e1d6;
            --cream: #fbf8f2;
            --wheat: #b8975f;
            --charcoal: #1f1f1f;
            --ink-muted: #56615a;
            --line: #e2dacb;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: var(--sand);
            color: var(--pine);
            font-family: 'IBM Plex Sans Arabic', system-ui, sans-serif;
            font-size: 1rem;
            line-height: 1.6;
        }

        /* On screen only: print, the code alone, and how to get a PDF. */
        .bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 0.75rem; padding: 1.25rem 1rem 1rem; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;
            min-height: 44px; padding: 0.5rem 1.25rem; border-radius: 999px;
            border: 2px solid var(--pine); background: transparent; color: var(--pine);
            font: inherit; font-weight: 600; text-decoration: none; cursor: pointer;
        }
        .btn--primary { background: var(--pine); color: #fff; box-shadow: 0 6px 16px rgb(15 61 50 / 0.22); }
        .btn:focus-visible { outline: 3px solid var(--terracotta); outline-offset: 2px; }
        .hint { width: 100%; margin: 0; text-align: center; color: var(--ink-muted); font-size: 0.875rem; }
        .sheet { display: flex; justify-content: center; padding: 0 1rem 2.5rem; }

        /* The card: A6 cream paper, the geometric corners top-left and bottom-right. */
        .card {
            position: relative;
            width: 105mm;
            max-width: 100%;
            min-height: 148mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 7mm 9mm 5mm;
            background: var(--cream);
            border-radius: 4mm;
            box-shadow: 0 18px 40px rgb(15 61 50 / 0.18);
            overflow: hidden;
            text-align: center;
        }
        .corner { position: absolute; width: 22mm; height: 22mm; pointer-events: none; }
        .corner--top { top: 0; left: 0; }
        .corner--bottom { bottom: 0; right: 0; transform: rotate(180deg); }

        .logo {
            width: 20mm; height: 20mm;
            border-radius: 50%;
            object-fit: cover;
            background: #fff;
            box-shadow: 0 0 0 0.8mm var(--cream), 0 0 0 1.2mm var(--pine);
        }
        .title { margin: 2.5mm 0 0; font-size: 1.45rem; font-weight: 700; line-height: 1.25; overflow-wrap: anywhere; }
        .ruled {
            display: flex; align-items: center; gap: 3mm;
            width: 100%;
        }
        .ruled::before, .ruled::after { content: ''; flex: 1; height: 0.35mm; background: var(--pine); }
        .partner {
            margin: 1mm 0 0;
            font-family: 'Sora', system-ui, sans-serif;
            font-size: 0.6875rem; font-weight: 600;
            letter-spacing: 0.28em;
            direction: ltr;
        }
        .partner::before, .partner::after { max-width: 12mm; }

        /* The code, held by four terracotta corners, with its address under it. */
        .code {
            position: relative;
            width: 45mm;
            margin-top: 4.5mm;
        }
        .code svg { display: block; width: 100%; height: auto; }
        .code::after {
            content: '';
            position: absolute;
            inset: -1.8mm;
            --c: var(--terracotta); --l: 6mm; --w: 0.7mm;
            background:
                linear-gradient(var(--c), var(--c)) top left / var(--l) var(--w),
                linear-gradient(var(--c), var(--c)) top left / var(--w) var(--l),
                linear-gradient(var(--c), var(--c)) top right / var(--l) var(--w),
                linear-gradient(var(--c), var(--c)) top right / var(--w) var(--l),
                linear-gradient(var(--c), var(--c)) bottom left / var(--l) var(--w),
                linear-gradient(var(--c), var(--c)) bottom left / var(--w) var(--l),
                linear-gradient(var(--c), var(--c)) bottom right / var(--l) var(--w),
                linear-gradient(var(--c), var(--c)) bottom right / var(--w) var(--l);
            background-repeat: no-repeat;
            pointer-events: none;
        }
        .url { margin: 2.5mm 0 0; color: var(--ink-muted); font-family: 'Sora', system-ui, sans-serif; font-size: 0.5625rem; direction: ltr; }

        .lead { margin: 2.5mm 0 0; font-size: 0.95rem; line-height: 1.45; }
        .lead b { display: block; font-size: 1.05rem; font-weight: 700; }

        /* What each meal shows, each nutrient in its own colour (as on the site). */
        .values { display: flex; flex-wrap: wrap; justify-content: center; gap: 1.4mm; margin: 2.5mm 0 0; padding: 0; list-style: none; }
        .values li {
            display: inline-flex; align-items: center; gap: 1.2mm;
            padding: 0.5mm 2.2mm;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: #fff;
            color: var(--charcoal);
            font-size: 0.6875rem; font-weight: 500;
        }
        .values li::before { content: ''; width: 1.6mm; height: 1.6mm; border-radius: 50%; background: var(--dot); }

        /* At the foot: the platform, its diamond and its official wordmark. */
        .platform { margin-top: auto; padding: 2.5mm 7mm 0; }
        .platform__logo { display: flex; align-items: center; gap: 1.8mm; direction: ltr; }
        .platform__logo .mark { height: 6.5mm; width: auto; display: block; }
        .platform__logo .word { height: 5mm; width: auto; display: block; }
        .motto { margin: 1.5mm 0 0; padding-inline: 16mm; font-size: 0.8125rem; }
        .motto::before, .motto::after { max-width: 9mm; height: 0.3mm; }

        @page { size: A6; margin: 0; }
        @media print {
            body { background: #fff; min-height: 0; }
            .bar { display: none; }
            .sheet { padding: 0; }
            .card { width: 105mm; height: 148mm; min-height: 0; box-shadow: none; border-radius: 0; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <nav class="bar" aria-label="أدوات البطاقة">
        <button type="button" class="btn btn--primary" onclick="window.print()">اطبع البطاقة</button>
        <a class="btn" href="{{ route('brands.qr.svg', $brand) }}">نزّل الرمز وحده (SVG)</a>
        <p class="hint">لملف PDF: اضغط «اطبع البطاقة» واختر «حفظ كـ PDF».</p>
    </nav>

    <main class="sheet">
        <article class="card">
            {{-- The identity's geometric corner: pine squares, triangles and quarter circles, terracotta accents. --}}
            @foreach (['top', 'bottom'] as $corner)
                <svg class="corner corner--{{ $corner }}" viewBox="0 0 36 36" aria-hidden="true">
                    <rect x="0" y="0" width="12" height="12" fill="#0f3d32"/>
                    <polygon points="12,0 12,12 24,12" fill="#0f3d32"/>
                    <path d="M24 0 H36 A12 12 0 0 1 24 12 Z" fill="#c15b3f"/>
                    <polygon points="0,12 12,12 0,24" fill="#0f3d32"/>
                    <path d="M12 12 H24 A12 12 0 0 1 12 24 Z" fill="#0f3d32"/>
                    <path d="M0 24 H12 A12 12 0 0 1 0 36 Z" fill="#c15b3f"/>
                </svg>
            @endforeach

            <img class="logo" src="{{ $logo ?? asset('images/site/restaurant-cover.svg') }}" alt="">
            <h1 class="title">{{ $brand->name }}</h1>
            <p class="ruled partner">NUTRISYRIA PARTNER</p>

            <div class="code" role="img" aria-label="رمز QR لصفحة {{ $brand->name }} على NutriSyria">{!! $svg !!}</div>
            <p class="url">{{ preg_replace('#^https?://#', '', $url) }}</p>

            <p class="lead">امسح الرمز واكتشف<b>{{ $isBrand ? 'وجباتنا' : 'وجبات المطعم' }} وقيمها الغذائية</b></p>
            <ul class="values" aria-label="ما تعرضه كل وجبة">
                <li style="--dot: var(--charcoal)">السعرات</li>
                <li style="--dot: var(--pine)">البروتين</li>
                <li style="--dot: var(--wheat)">الكربوهيدرات</li>
                <li style="--dot: var(--terracotta)">الدهون</li>
            </ul>

            <div class="ruled platform">
                <span class="platform__logo">
                    <img class="mark" src="{{ asset('images/site/mark.svg') }}" alt="">
                    <img class="word" src="{{ asset('images/site/wordmark-pine.png') }}" alt="NutriSyria">
                </span>
            </div>
            <p class="ruled motto">معاً نحو غذاء أوضح</p>
        </article>
    </main>
</body>
</html>
