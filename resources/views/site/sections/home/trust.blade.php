{{-- The verification levels on a pine band, beside the scale photo with one record's source on it (example).
     Optional params: $eyebrow, $title, $lead, $note (one more line), $link (false hides the method link), $linkLabel. --}}
<section class="ns-trust" aria-labelledby="trust-title">
    <div class="ns-wrap ns-trust__in">
        <div>
            <p class="ns-eyebrow ns-eyebrow--on-pine">{{ $eyebrow ?? 'الشفافية' }}</p>
            <h2 class="t-title" id="trust-title">{{ $title ?? 'أرقام تعرف مصدرها' }}</h2>
            <p class="t-lead ns-trust__lead">{{ $lead ?? 'كل قيمة في NutriSyria تظهر مع مستوى التحقق منها، لتعرف مقدار الثقة الذي يمكنك أن تضعه فيها.' }}</p>

            <ul class="ns-levels">
                @foreach (config('site.verification') as $level => $v)
                    <li class="ns-level">
                        @include('site.components.verify-badge', ['level' => $level])
                        <p>{{ $v['text'] }}</p>
                    </li>
                @endforeach
            </ul>

            @isset($note)<p class="ns-trust__lead">{{ $note }}</p>@endisset

            @if ($link ?? true)
                <a class="ns-btn ns-btn--on-pine" href="{{ route('site.method') }}">{{ $linkLabel ?? 'اقرأ منهجية التحقق' }}</a>
            @endif
        </div>

        <div class="ns-scene ns-scene--trust">
            @include('site.components.scene-photo', ['photo' => 'trust-scale', 'alt' => 'ميزان مطبخ عليه صحن عدس، وحوله برغل وبصل وزيت زيتون'])
            <div class="ns-float ns-float--a" aria-hidden="true">
                <span class="ns-float__badge">@include('site.partials.icon', ['name' => 'document', 'size' => 'sm'])</span>
                <span><b>عدس، نيء</b><small>المصدر: USDA Foundation</small></span>
            </div>
            <div class="ns-float ns-float--c ns-float--chip" aria-hidden="true">@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])معتمد بعد المراجعة</div>
        </div>
    </div>
</section>
