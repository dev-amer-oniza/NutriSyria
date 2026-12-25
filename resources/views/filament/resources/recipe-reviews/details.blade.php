{{--
    «التفاصيل» of a row in the approvals table: what the meal is made of, and why it waits.
    $review: App\Data\Nutrition\RecipeReview; $recipe: RecipeReviews::contents.
--}}
@php
    use App\Enums\NutritionApprovalStatus;
    use App\Services\Nutrition\RecipeDiff;

    $blocker = $review->status->needsReview() ? $review->blocker() : null;
    $kept = fn (string $text): string => (string) preg_replace('/(?<=\d) (?=\S)/u', "\u{A0}", $text);
@endphp
<div class="flex flex-col gap-3 text-sm leading-7">
    @if ($blocker)
        <p class="rounded-lg bg-danger-50 px-3 py-2 font-semibold text-danger-800 dark:bg-danger-400/10 dark:text-danger-200">{{ $kept($blocker) }}</p>
    @endif
    @if ($review->note !== null)
        <p class="rounded-lg bg-gray-100 px-3 py-2 text-gray-800 dark:bg-white/5 dark:text-gray-200">الملاحظة: {{ $review->note }}</p>
    @endif
    @if ($review->status === NutritionApprovalStatus::Changed)
        <p class="rounded-lg bg-warning-50 px-3 py-2 font-semibold text-warning-800 dark:bg-warning-400/10 dark:text-warning-200">
            {{ $review->changes === [] ? 'تغيّرت الوصفة بعد الاعتماد' : $kept('تغيّرت: '.RecipeDiff::text($review->changes, 12)) }}
        </p>
    @endif

    <p class="text-gray-600 dark:text-gray-400">
        كميات الطبخة كلها{{ $recipe['weight'] !== null ? $kept(': '.RecipeDiff::number($recipe['weight']).' غ بعد الطبخ') : '' }}{{ $recipe['servings'] !== 1.0 ? "، والعدد\u{A0}".RecipeDiff::number($recipe['servings']) : '' }}.
    </p>
    <ul class="divide-y divide-gray-200 border-y border-gray-200 dark:divide-white/10 dark:border-white/10">
        @foreach ($recipe['lines'] as $line)
            <li class="flex items-baseline justify-between gap-4 py-2">
                <span class="min-w-0">
                    <b class="text-gray-950 dark:text-white">{{ $line['food'] }}</b>
                    @if ($line['form'])<span class="text-gray-600 dark:text-gray-400">{{ $line['form'] }}</span>@endif
                    @if ($line['after'])<span class="whitespace-nowrap rounded-full bg-gray-100 px-2 py-0.5 text-gray-700 dark:bg-white/5 dark:text-gray-300">على الوجه</span>@endif
                    @if ($line['contents'])<span class="block leading-6 text-gray-600 dark:text-gray-400">{{ $kept($line['contents']) }}</span>@endif
                </span>
                <span class="shrink-0 text-end font-semibold text-gray-950 dark:text-white">{{ $kept($line['amount']) }}
                    @if ($line['grams'] !== null)<span class="block font-normal leading-6 text-gray-600 dark:text-gray-400">{{ $kept('= '.RecipeDiff::number(round($line['grams'], $line['grams'] < 10 ? 1 : 0)).' غ') }}</span>@endif
                </span>
            </li>
        @endforeach
    </ul>
</div>
