{{-- "كيف بتشتغل؟": four stops on one dashed road; down the right side on a phone.
     Other pages pass their own $stops (four), $id, $eyebrow, $title and $lead. --}}
@php
    $id ??= 'road-title';
    $eyebrow ??= 'أربع محطات';
    $title ??= 'كيف بتشتغل؟';
    $lead ??= 'من الوجبة لقرارك، بأربع خطوات.';
    $stops ??= [
        ['icon' => 'search', 'title' => 'دوّر على وجبة', 'text' => 'بالاسم، أو باسم المطعم.'],
        ['icon' => 'chart', 'title' => 'شوف قيمها', 'text' => 'لكل صحن، وكل رقم مع مصدره.'],
        ['icon' => 'target', 'title' => 'اعرف إذا بتناسبك', 'text' => 'درجة من أربعة، حسب معلوماتك.'],
        ['icon' => 'bowl', 'title' => 'اختار حصتك', 'text' => 'منقترحلك قديش تاكل منها.'],
    ];
@endphp
<section class="ns-road ns-tint ns-tint--sage" aria-labelledby="{{ $id }}">
    <div class="ns-wrap">
        <div class="ns-section__head ns-section__head--center">
            <div>
                <p class="ns-eyebrow">{{ $eyebrow }}</p>
                <h2 class="t-title" id="{{ $id }}">{{ $title }}</h2>
                <p class="t-lead ns-muted">{{ $lead }}</p>
            </div>
        </div>
        <div class="ns-road__track">
            {{-- Crosses each stop's centre: the stops sit at 0, ⅓, ⅔ and 1 of the line. --}}
            <svg class="ns-road__line" viewBox="0 0 1000 80" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 40 C 111 -14, 222 94, 333 40 S 555 -14, 667 40 S 889 94, 1000 40"/></svg>
            <ol class="ns-road__stops">
                @foreach ($stops as $i => $stop)
                    <li class="ns-road__stop">
                        <span class="ns-road__icon">@include('site.partials.icon', ['name' => $stop['icon']])<span class="ns-road__n ns-num">{{ $i + 1 }}</span></span>
                        <h3>{{ $stop['title'] }}</h3>
                        <p>{{ $stop['text'] }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</section>
