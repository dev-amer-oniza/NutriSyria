{{--
    The meals a preparation is in, for whoever approves them: the calories of what is sold as saved
    and as typed now. $meals: list<App\Data\Nutrition\PreparationMeal>.
--}}
@php
    use App\Enums\NutritionApprovalStatus as S;
    use App\Support\Amount;

    $approved = array_filter($meals, fn ($meal) => $meal->status === S::Approved);
@endphp
<div class="flex flex-col gap-3 text-sm leading-7">
    @if ($approved !== [])
        <p class="rounded-xl bg-success-50 px-4 py-3 text-success-800 dark:bg-success-400/10 dark:text-success-200">
            لما تحفظ، المعتمدة بتنحسب من جديد وبتضل معتمدة باسمك، وبيوصل الفرق لصاحب المطعم بإشعار واحد.</p>
    @endif
    <ul class="flex flex-col divide-y divide-gray-200 dark:divide-white/10">
        @forelse ($meals as $meal)
            <li class="flex flex-wrap items-baseline justify-between gap-x-4 py-2">
                <span class="min-w-0">
                    <b class="text-gray-950 dark:text-white">{{ $meal->name }}</b>
                    <span class="block text-xs text-gray-600 dark:text-gray-400">{{ match ($meal->status) {
                        S::Approved => 'معتمدة',
                        S::ChangesRequested => 'عند المطعم للتعديل',
                        default => 'بانتظار الاعتماد',
                    } }}</span>
                </span>
                <span class="tabular-nums text-gray-950 dark:text-white">
                    @if ($meal->now === null)
                        —
                    @elseif ($meal->was !== null && Amount::value($meal->was) !== Amount::value($meal->now))
                        <span class="text-gray-600 dark:text-gray-400">كانت {{ Amount::value($meal->was) }}، صارت</span> <b>{{ Amount::value($meal->now) }}</b> سعرة
                    @else
                        <b>{{ Amount::value($meal->now) }}</b> سعرة
                    @endif
                </span>
                @if ($meal->blocker)
                    <span class="w-full text-danger-700 dark:text-danger-300">{{ $meal->blocker }}{{ $meal->status === S::Approved ? '. ما بينحفظ هيك، لأنها معتمدة.' : '.' }}</span>
                @endif
            </li>
        @empty
            <li class="py-2 text-gray-600 dark:text-gray-400">مو مستعمل بأي وجبة هلّق.</li>
        @endforelse
    </ul>
</div>
