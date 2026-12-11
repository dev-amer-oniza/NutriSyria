{{-- Line icons, 24px grid, stroke 1.6. Params: $name, $size ('sm' optional). --}}
<svg @class(['ns-icon', 'ns-icon--'.$name, 'ns-icon--sm' => ($size ?? null) === 'sm']) viewBox="0 0 24 24" aria-hidden="true">
    @switch($name)
        @case('bread')
            <path d="M5 11.5a3.5 3.5 0 0 1 1-6.9h12a3.5 3.5 0 0 1 1 6.9V19a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1Z"/><path d="M9 11v5M12 10v6M15 11v5"/>
            @break
        @case('pot')
            <path d="M4 10h16v7a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3Z"/><path d="M2.5 10h19"/><path d="M9 6.5c0-1 .8-1 .8-2M12 6.5c0-1 .8-1 .8-2M15 6.5c0-1 .8-1 .8-2"/>
            @break
        @case('user')
            <circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20c.9-3.6 4-5.6 7.5-5.6s6.6 2 7.5 5.6"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('close')
            <path d="M6 6l12 12M18 6 6 18"/>
            @break
        @case('logout')
            <path d="M10 4.5H6.5a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2H10"/><path d="M14 8l-4 4 4 4M10 12h10"/>
            @break
        @case('panel')
            <rect x="4" y="4.5" width="16" height="15" rx="2"/><path d="M4 9.5h16M9.5 9.5v10"/>
            @break
        @case('search')
            <circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.4 15.4 20 20"/>
            @break
        @case('arrow')
            <path d="M14.5 6 8.5 12l6 6"/>
            @break
        @case('back')
            <path d="M9.5 6l6 6-6 6"/>
            @break
        @case('bell')
            <path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 1.5h-15Z"/><path d="M10 20.5a2.2 2.2 0 0 0 4 0"/>
            @break
        @case('menu')
            <path d="M4 7h16M4 12h16M4 17h16"/>
            @break
        @case('document')
            <path d="M6.5 3.5h7l4 4v13h-11Z"/><path d="M13.5 3.5v4h4"/><path d="M9 12h6M9 15.5h4"/>
            @break
        @case('chart')
            <rect x="4" y="12" width="3.6" height="8" rx="1"/><rect x="10.2" y="5" width="3.6" height="15" rx="1"/><rect x="16.4" y="9" width="3.6" height="11" rx="1"/>
            @break
        @case('bowl')
            <path d="M3 11.5h18a9 9 0 0 1-18 0Z"/><path d="M12.5 11.5c.2-3.3 2.3-5.5 5.6-6-.3 3.3-2.4 5.5-5.6 6Z"/><path d="M8.5 8.2c-.6-1.2-.6-2.4 0-3.6"/>
            @break
        @case('target')
            <circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r=".9" fill="currentColor"/>
            @break
        @case('compare')
            <rect x="3.5" y="4.5" width="7" height="15" rx="2"/><rect x="13.5" y="4.5" width="7" height="15" rx="2"/><path d="M6 9.5h2M16 9.5h2M6 13h2M16 13h2"/>
            @break
        @case('qr')
            <rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><path d="M14 14h2.5v2.5H14zM17.5 17.5H20V20h-2.5zM14 20h1.5M20 14v1.5"/>
            @break
        @case('drop')
            <path d="M12 3.5c3.6 4.3 6 7.5 6 10.6a6 6 0 0 1-12 0c0-3.1 2.4-6.3 6-10.6Z"/>
            @break
        @case('leaf')
            <path d="M12 20.5v-8.5"/><path d="M12 12c0-3.6 2.4-6.2 6.2-6.2 0 3.6-2.5 6.2-6.2 6.2Z"/><path d="M12 14.5c0-2.9-2-5-5-5 0 2.9 2 5 5 5Z"/>
            @break
        @case('heart')
            <path d="M12 19.5s-7.5-4.4-7.5-10a4.2 4.2 0 0 1 7.5-2.6 4.2 4.2 0 0 1 7.5 2.6c0 5.6-7.5 10-7.5 10Z"/>
            @break
        @case('scale')
            <path d="M5 20h14"/><path d="M12 4v16"/><path d="M5 8h14"/><path d="M5 8l-2.5 6a2.5 2.5 0 0 0 5 0Z"/><path d="M19 8l-2.5 6a2.5 2.5 0 0 0 5 0Z"/>
            @break
        @case('camera')
            <path d="M5 7h1.5a2 2 0 0 0 1.7-1l.6-1a2 2 0 0 1 1.7-1h3a2 2 0 0 1 1.7 1l.6 1a2 2 0 0 0 1.7 1H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Z"/><circle cx="12" cy="13" r="3.5"/>
            @break
        @case('copy')
            <rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>
            @break
        @case('upload')
            <path d="M4 17v1a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1"/><path d="M7 9l5-5 5 5M12 4v12"/>
            @break
        @case('download')
            <path d="M4 17v1a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1"/><path d="M7 11l5 5 5-5M12 4v12"/>
            @break
        @case('check')
            <path d="M5 12.5l4.5 4.5L19 7.5"/>
            @break
        @case('bookmark')
            <path d="M7 4h10a1 1 0 0 1 1 1v15l-6-4-6 4V5a1 1 0 0 1 1-1Z"/>
            @break
        @case('trash')
            <path d="M5 7h14M10 11v6M14 11v6M6 7l1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-12M9 7V4.5h6V7"/>
            @break
        @case('clock')
            <circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 2.5"/>
            @break
    @endswitch
</svg>
