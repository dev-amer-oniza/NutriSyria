{{--
    A restaurant's QR card, to print and set on the table (the owner's decision 2a, in the
    owner's own design and colours: warm cream paper, the identity's soft clovers in the corners,
    pine and terracotta arcs at the foot, terracotta rules). It is the restaurant's card: its logo
    and name lead, the code in terracotta corners with the short address, the nutrients each meal
    shows; NutriSyria is named once, small, with its diamond and wordmark at the foot.
    A page of its own: on screen a bar with "print" and "the code alone"; printed, the card alone
    on an A6 sheet. The code holds /r/{id} (BrandQr).
--}}
@php
    // One clover of the identity's tiles: four rounded petals (blush up and down, sage the
    // sides), parted by the paper's colour.
    $clover = '<g>'
        .'<rect x="-17" y="-17" width="34" height="34" rx="9" fill="#efd9cc" transform="translate(0 -25) rotate(45)"/>'
        .'<rect x="-17" y="-17" width="34" height="34" rx="9" fill="#efd9cc" transform="translate(0 25) rotate(45)"/>'
        .'<rect x="-17" y="-17" width="34" height="34" rx="9" fill="#cbd9cf" transform="translate(-25 0) rotate(45)"/>'
        .'<rect x="-17" y="-17" width="34" height="34" rx="9" fill="#cbd9cf" transform="translate(25 0) rotate(45)"/>'
        .'<path d="M-50 0H50M0 -50V50" stroke="#f7f2ec" stroke-width="2.6"/></g>';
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
            --terracotta-rule: #c98a6d;
            --paper: #f7f2ec;
            --sand: #e8e1d6;
            --wheat: #b8975f;
            --charcoal: #1f1f1f;
            --ink-muted: #56615a;
            --line: #e4d9cd;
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

        /* The card: A6 cream paper. */
        .card {
            position: relative;
            width: 105mm;
            max-width: 100%;
            min-height: 148mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 11mm 10mm 6mm;
            background: var(--paper);
            border-radius: 3mm;
            box-shadow: 0 18px 40px rgb(15 61 50 / 0.16);
            overflow: hidden;
            text-align: center;
        }
        .card > * { position: relative; z-index: 1; }
        .deco { position: absolute; z-index: 0; pointer-events: none; }
        .deco--top { top: -9mm; right: -9mm; width: 30mm; }
        .deco--side { top: 20mm; right: -7mm; width: 14mm; }
        .deco--left { bottom: 34mm; left: -8mm; width: 20mm; }
        .deco--corner { bottom: 6mm; left: -7mm; width: 12mm; }
        .deco--arcs { bottom: 0; right: 0; width: 34mm; }

        /* The restaurant leads. */
        .logo {
            width: 25mm; height: 25mm;
            border-radius: 50%;
            object-fit: cover;
            background: #fff;
            box-shadow: 0 0 0 1mm var(--paper), 0 0 0 1.35mm var(--pine);
        }
        .name { margin: 3mm 0 0; font-size: 1.6rem; font-weight: 700; line-height: 1.25; overflow-wrap: anywhere; }

        /* Terracotta rules around the identity's diamond, as on the brand's own cover. */
        .rule { display: flex; align-items: center; gap: 2.5mm; width: 62mm; margin: 2.5mm 0 0; }
        .rule::before, .rule::after { content: ''; flex: 1; height: 0.3mm; background: var(--terracotta-rule); }
        .rule span {
            width: 4.5mm; height: 4.5mm;
            background: var(--terracotta-rule);
            -webkit-mask: url('{{ asset('images/site/mark.svg') }}') center / contain no-repeat;
            mask: url('{{ asset('images/site/mark.svg') }}') center / contain no-repeat;
        }

        .lead { margin: 2.5mm 0 0; font-size: 0.95rem; line-height: 1.45; }
        .lead b { display: block; font-size: 1.05rem; font-weight: 700; }

        /* The code, held by four terracotta corners, with its address under it. */
        .code { position: relative; width: 44mm; margin-top: 5mm; }
        .code svg { display: block; width: 100%; height: auto; }
        .code::after {
            content: '';
            position: absolute;
            inset: -1.8mm;
            --c: var(--terracotta); --l: 6mm; --w: 0.6mm;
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

        /* What each meal shows, each nutrient in its own colour (as on the site). */
        .values { display: flex; flex-wrap: wrap; justify-content: center; gap: 1.4mm; margin: 2.5mm 0 0; padding: 0; list-style: none; }
        .values li {
            display: inline-flex; align-items: center; gap: 1.2mm;
            padding: 0.5mm 2.2mm;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: rgb(255 255 255 / 0.7);
            color: var(--charcoal);
            font-size: 0.6875rem; font-weight: 500;
        }
        .values li::before { content: ''; width: 1.6mm; height: 1.6mm; border-radius: 50%; background: var(--dot); }

        /* The platform, named once and small, at the foot. */
        .by { margin-top: auto; padding-top: 3mm; display: flex; flex-direction: column; align-items: center; gap: 1mm; }
        .by small { color: var(--ink-muted); font-size: 0.625rem; }
        .by__logo { display: flex; align-items: center; gap: 1.4mm; direction: ltr; }
        .by__logo .mark { height: 5mm; width: auto; display: block; }
        .by__logo .word { height: 3.8mm; width: auto; display: block; }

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
            {{-- The identity's soft clovers in the corners, and its pine and terracotta arcs at the foot. --}}
            @foreach (['top', 'side', 'left', 'corner'] as $place)
                <svg class="deco deco--{{ $place }}" viewBox="-50 -50 100 100" aria-hidden="true">{!! $clover !!}</svg>
            @endforeach
            <svg class="deco deco--arcs" viewBox="0 0 100 100" aria-hidden="true">
                <circle cx="62" cy="150" r="78" fill="#c67a56"/>
                <circle cx="150" cy="118" r="88" fill="#1f4d40" stroke="#f7f2ec" stroke-width="4"/>
            </svg>

            <img class="logo" src="{{ $logo ?? asset('images/site/restaurant-cover.svg') }}" alt="">
            <h1 class="name">{{ $brand->name }}</h1>
            <p class="rule" aria-hidden="true"><span></span></p>

            <p class="lead">امسح الرمز واكتشف<b>وجباتنا وقيمها الغذائية</b></p>

            <div class="code" role="img" aria-label="رمز QR لصفحة {{ $brand->name }} على NutriSyria">{!! $svg !!}</div>
            <p class="url">{{ preg_replace('#^https?://#', '', $url) }}</p>

            <ul class="values" aria-label="ما تعرضه كل وجبة">
                <li style="--dot: var(--charcoal)">السعرات</li>
                <li style="--dot: var(--pine)">البروتين</li>
                <li style="--dot: var(--wheat)">الكربوهيدرات</li>
                <li style="--dot: var(--terracotta)">الدهون</li>
            </ul>

            <footer class="by">
                <small>قيمنا الغذائية على منصة</small>
                <span class="by__logo">
                    <img class="mark" src="{{ asset('images/site/mark.svg') }}" alt="">
                    <img class="word" src="{{ asset('images/site/wordmark-pine.png') }}" alt="NutriSyria">
                </span>
            </footer>
        </article>
    </main>
</body>
</html>
