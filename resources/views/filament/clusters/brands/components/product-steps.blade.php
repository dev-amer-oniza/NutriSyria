{{--
    Where the dish stands, as a path to read at a glance instead of a status to choose (the owner's
    request): الوصفة ← عند اللي بيعتمدها ← ظاهر بالموقع, and one line saying what it means now. From
    ProductForm::stepsOf: $status (App\Enums\NutritionApprovalStatus, null on a new product), $missing
    (what the saved recipe still lacks: it goes to nobody before that), $preview (PreviewedRecipe, as
    typed now), $madeTab (what the tab with the restaurant's own in it is called), $nutritionist (the client's own, by name, or null for the reviewers), $place (مطعمك /
    براندك), $approver (the reader approves it: told what to do instead), $hidden (Product::hiddenBy:
    approved, but switched off, so not on the site), $signed (who approved it and when).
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
    $goesTo = $nutritionist ? "لأخصائي {$place}" : 'لمراجع الوصفات';
    // What it means for the reader right now, and what happens next (the owner's request: say it plainly).
    [$tone, $title, $text] = match (true) {
        $preview->impossible !== null => ['danger', $preview->impossible.'.', 'ما بتنعتمد هيك: '.($preview->wrongMade !== null
            ? 'الغلط بوزن '.($preview->wrongMade['product'] ? 'المنتج اللي جوّاه' : 'التحضير')."، صلّحه من «{$madeTab}»." : 'راجع الوزن والعدد بـ«الطبخة».')],
        $incomplete => ['danger', 'الوصفة لسا ناقصة: '.implode('، ', $missing).'.', match (true) {
            $approver => 'بيوصل إشعار لما يكمّلها صاحب المطعم.',
            $status === S::Changed => 'الطبق مو ظاهر بالموقع لحد ما تكمّلها وتنعتمد.',
            default => 'لما تكمّلها وتحفظ، بتروح للاعتماد لحالها.',
        }],
        ($status === null || $status === S::NoRecipe) && $approver => ['gray', 'بلا وصفة بعد.', 'بيوصل إشعار لما يكتبها صاحب المطعم.'],
        $status === null => ['gray', 'ابدأ بالطبق.', "عبّي «الطبق والسعر» و«الوصفة» و«الطبخة» و«مسبّبات الحساسية»، واضغط «احفظ». الوصفة بتروح {$goesTo} لحالها."],
        $status === S::NoRecipe => ['gray', 'باقي الوصفة.', "عبّي «الوصفة» و«الطبخة» و«مسبّبات الحساسية»، واضغط «احفظ». بتروح {$goesTo} لحالها."],
        $status === S::Approved && $preview->lacksAllergens => ['warning', ($hidden ? 'معتمد' : 'معتمد وظاهر للناس').'، بس باقي مسبّبات الحساسية.',
            'صفحته بالموقع بتقول «لم نتحقق بعد». اخترها من «مسبّبات الحساسية» واضغط «احفظ»، والطبق بيضل معتمد.'],
        $approver => match ($status) {
            S::Awaiting => ['warning', 'تنتظر الاعتماد.', 'إذا القيم صح، اضغط «احفظ واعتمد» وبتظهر بالموقع. وإذا في شي غلط عدّله هون، أو ابعت ملاحظة لصاحب المطعم.'],
            S::Changed => ['warning', 'تغيّرت الوصفة، وتنتظر الاعتماد من جديد.', 'انشالت عن الموقع لحد ما تنعتمد. راجع القيم الجديدة واضغط «احفظ واعتمد».'],
            S::ChangesRequested => ['gray', 'عند صاحب المطعم للتعديل.', 'عليها ملاحظة مفتوحة. بيوصل إشعار لما يعدّلها.'],
            default => ['success', $hidden ? 'معتمدة، بس مخفية عن الموقع.' : 'معتمدة وظاهرة للناس.', 'إذا عدّلتها إنت، بتنحسب من جديد وبتضل معتمدة. وإذا عدّلها صاحب المطعم، بترجع لتنعتمد من جديد.'],
        },
        $status === S::Awaiting => ['warning', ($nutritionist ? "الوصفة عند {$who}" : 'الوصفة عند مراجع الوصفات').' هلّق.',
            'ما عليك شي. بيوصلك إشعار على الجرس لما يخلص: يا بتنعتمد وبيطلع الطبق بالموقع، يا ملاحظة بتقلك شو تعدّل.'],
        $status === S::Changed => ['warning', $nutritionist ? 'تغيّرت الوصفة، فرجعت لأخصائيك.' : 'تغيّرت الوصفة، فرجعت للمراجع.',
            'الطبق مو ظاهر بالموقع لحد ما يعتمد التعديل. بيوصلك إشعار لما يخلص.'],
        $status === S::ChangesRequested => ['danger', 'مطلوب منك تعديل.', 'اقرأ الملاحظة تحت، عدّل «الوصفة» واضغط «احفظ»، وبعدين اضغط «تم التعديل» لترجع للاعتماد.'],
        $hidden !== null => ['gray', 'معتمد، بس مخفي عن الموقع.', $hidden === 'product'
            ? 'قيمه الرسمية جاهزة. شغّل «ظاهر بالموقع» من «الطبق والسعر» واحفظ ليشوفه الناس.'
            : 'قيمه الرسمية جاهزة. بيظهر للناس لما تفعّل الإدارة صفحة '.$place.'.'],
        default => ['success', 'معتمد وظاهر للناس.', trim("{$signed} إذا غيّرت مكوّناً أو كمية أو وزناً أو عدداً، بينشال الطبق عن الموقع لحد ما ".($nutritionist ? 'يعتمدها أخصائيك' : 'يراجعها المراجع').'. الاسم والصورة والوصف والسعر ومسبّبات الحساسية عدّلهن براحتك.')],
    };
@endphp

<div class="ns-steps">
    <ol aria-label="مراحل المنتج">
        @foreach ($steps as $n => $label)
            @php
                $done = $n < $at || ($n === 3 && $at === 3);
                $current = $n === $at && ! $done;
            @endphp
            <li @class(['is-done' => $done, 'is-now' => $current, 'is-yours' => $current && $tone === 'danger']) @if ($current) aria-current="step" @endif>
                @if ($done)<span aria-hidden="true">✓</span><span class="sr-only">خلصت:</span>@endif
                {{ $label }}
            </li>
        @endforeach
    </ol>
    @include('filament.recipe.status')
</div>
