{{--
    Where the dish stands, as a path to read at a glance instead of a status to choose (the owner's
    request): الوصفة ← عند اللي بيعتمدها ← ظاهر بالموقع. From ProductForm::stepsOf: $status
    (App\Enums\NutritionApprovalStatus, null on a new product), $missing (what the recipe still
    lacks: it goes to nobody before that), $nutritionist (the client's own, by name, or null for the
    reviewers), $place (مطعمك / براندك), $approver (the reader approves it: told what to do instead),
    $hidden (Product::hiddenBy: approved, but switched off, so not on the site).
--}}
@php
    use App\Enums\NutritionApprovalStatus as S;

    $incomplete = $missing !== [];
    $at = match (true) {
        $status === null, $status === S::NoRecipe, $incomplete => 1,
        $status === S::Approved => 3,
        default => 2,
    };
    // Named as the reader knows them: the owner's own nutritionist, or the platform's reviewer.
    $who = $nutritionist ? ($approver ? "الأخصائي: {$nutritionist}" : "أخصائي {$place}: {$nutritionist}") : 'المراجع';
    $steps = [
        1 => 'اكتب الوصفة',
        2 => match (true) {
            $status === S::ChangesRequested => $approver ? 'عند صاحب المطعم للتعديل' : 'مطلوب منك تعديل',
            // Whoever approved it may not be who has the client now.
            $at === 3 => 'تمت المراجعة',
            default => "عند {$who}",
        },
        3 => $at === 3 && $hidden ? 'معتمد، ومخفي عن الموقع' : 'معتمد وظاهر بالموقع',
    ];
    // What it means for the reader right now, and what happens next (the owner's request: say it plainly).
    $next = match (true) {
        $incomplete => [
            'title' => 'الوصفة لسا ناقصة',
            'text' => 'ناقصها: '.implode('، ', $missing).'. '.($approver
                ? 'بيوصل إشعار لما يكمّلها صاحب المطعم.'
                : ($status === S::Changed ? 'الطبق مو ظاهر بالموقع لحد ما تكمّلها وتنعتمد.' : 'لما تكمّلها وتحفظ، بتروح للاعتماد لحالها.')),
        ],
        ($status === null || $status === S::NoRecipe) && $approver => ['title' => 'بلا وصفة بعد', 'text' => 'بيوصل إشعار لما يكتبها صاحب المطعم.'],
        $status === null, $status === S::NoRecipe => [
            'title' => 'ابدأ بالوصفة',
            'text' => 'عبّي الخطوات ١ و٢ و٣ تحت واضغط «حفظ». الوصفة بتروح '.($nutritionist ? "لأخصائي {$place}" : 'لمراجع الوصفات').' لحالها، ما في شي تاني تعمله.',
        ],
        $approver => match ($status) {
            S::Awaiting => ['title' => 'تنتظر الاعتماد', 'text' => 'إذا القيم صح، اضغط «احفظ واعتمد» وبتظهر بالموقع. وإذا في شي غلط عدّله هون، أو ابعت ملاحظة لصاحب المطعم.'],
            S::Changed => ['title' => 'تغيّرت الوصفة، وتنتظر الاعتماد من جديد', 'text' => 'انشالت عن الموقع لحد ما تنعتمد. راجع القيم الجديدة واضغط «احفظ واعتمد».'],
            S::ChangesRequested => ['title' => 'عند صاحب المطعم للتعديل', 'text' => 'عليها ملاحظة مفتوحة. بيوصل إشعار لما يعدّلها.'],
            default => ['title' => $hidden ? 'معتمدة، بس مخفية عن الموقع' : 'معتمدة وظاهرة للناس', 'text' => 'إذا عدّلتها إنت، بتنحسب من جديد وبتضل معتمدة. وإذا عدّلها صاحب المطعم، بترجع لتنعتمد من جديد.'],
        },
        $status === S::Awaiting => [
            'title' => $nutritionist ? "الوصفة عند {$who}" : 'الوصفة عند مراجع الوصفات هلق',
            'text' => 'ما عليك شي. عم يتأكد من المكوّنات والكميات. لما يخلص بيوصلك إشعار على الجرس فوق: يا «اعتُمد» وبيطلع الطبق للناس بالموقع، يا «بدها تعديل» مع ملاحظة بتقلك شو تغيّر.',
        ],
        $status === S::Changed => [
            'title' => $nutritionist ? 'تغيّرت الوصفة، فرجعت لأخصائيك' : 'تغيّرت الوصفة، فرجعت للمراجع',
            'text' => 'لحد ما يراجع التعديل ويعتمده، الطبق مو ظاهر بالموقع. بيوصلك إشعار على الجرس لما يخلص ويرجع يظهر.',
        ],
        $status === S::ChangesRequested => [
            'title' => 'مطلوب منك تعديل',
            'text' => 'اقرأ الملاحظة تحت، عدّل الوصفة واضغط «حفظ»، وبعدين اضغط «تم التعديل» لترجع للاعتماد.',
        ],
        $hidden !== null => [
            'title' => 'معتمد، بس مخفي عن الموقع',
            'text' => $hidden === 'product' ? 'قيمه الرسمية جاهزة. شغّل «ظاهر بالموقع» تحت واحفظ ليشوفه الناس.'
                : 'قيمه الرسمية جاهزة. بيظهر للناس لما تفعّل الإدارة صفحة '.$place.'.',
        ],
        default => [
            'title' => 'معتمد وظاهر للناس',
            'text' => 'قيمه الرسمية ظاهرة بالموقع. إذا غيّرت الوصفة (مكوّن، كمية، وزن أو عدد) بينشال الطبق عن الموقع لحد ما '.($nutritionist ? 'يعتمدها أخصائيك' : 'يراجعها المراجع').'. الاسم والصورة والوصف والسعر عدّلهن براحتك.',
        ],
    };
    $attention = $status === S::ChangesRequested || $incomplete;
@endphp

<div class="flex flex-col gap-3">
    <ol class="flex flex-wrap items-center gap-2" aria-label="مراحل المنتج">
        @foreach ($steps as $n => $label)
            @php
                $done = $n < $at || ($n === 3 && $at === 3);
                $current = $n === $at && ! $done;
            @endphp
            <li @class([
                'flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold',
                'bg-success-50 text-success-700 dark:bg-success-400/10 dark:text-success-300' => $done,
                'bg-warning-50 text-warning-700 ring-2 ring-warning-400 dark:bg-warning-400/10 dark:text-warning-300' => $current && $attention,
                'bg-primary-50 text-primary-700 ring-2 ring-primary-500 dark:bg-primary-400/10 dark:text-primary-300' => $current && ! $attention,
                'bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-400' => ! $done && ! $current,
            ]) @if ($current) aria-current="step" @endif>
                <span @class([
                    'grid h-6 w-6 place-items-center rounded-full text-xs',
                    'bg-success-600 text-white' => $done,
                    'bg-warning-500 text-white' => $current && $attention,
                    'bg-primary-600 text-white' => $current && ! $attention,
                    'bg-gray-300 text-white dark:bg-white/20' => ! $done && ! $current,
                ])>{{ $done ? '✓' : $n }}</span>
                {{ $label }}
            </li>
            @if (! $loop->last)
                <li aria-hidden="true" class="text-gray-300 dark:text-gray-600">←</li>
            @endif
        @endforeach
    </ol>
    <div @class([
        'rounded-xl border p-3 sm:p-4',
        'border-warning-300 bg-warning-50 dark:border-warning-400/30 dark:bg-warning-400/10' => $attention,
        'border-success-300 bg-success-50 dark:border-success-400/30 dark:bg-success-400/10' => $status === S::Approved,
        'border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5' => ! $attention && $status !== S::Approved,
    ])>
        <p class="text-base font-bold text-gray-950 dark:text-white">{{ $next['title'] }}</p>
        <p class="mt-1 text-sm leading-6 text-gray-700 dark:text-gray-300">{{ $next['text'] }}</p>
    </div>
</div>
