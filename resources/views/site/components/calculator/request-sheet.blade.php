{{--
    "ما لقيت المكوّن؟": the ingredient's name and what the person knows of it, sent to the team
    (IngredientRequests) without leaving the meal being built. Opened by customRecipe's askFor().
--}}
@php($form = \App\Http\Requests\Calculator\IngredientRequestForm::class)
<div class="ns-sheet-wrap" x-show="asking" x-cloak @keydown.escape.window="asking = false">
    <div class="ns-sheet-dim" @click="asking = false"></div>
    <div class="ns-sheet" role="dialog" aria-modal="true" aria-labelledby="ask-title">
        <span class="ns-sheet__grab" aria-hidden="true"></span>
        <div class="ns-sheet__head">
            <span class="ns-sheet__mark">@include('site.partials.icon', ['name' => 'leaf'])</span>
            <div>
                <h2 class="ns-sheet__title" id="ask-title">ما لقيت المكوّن؟</h2>
                <p class="ns-sheet__lead">ابعتلنا اسمه وشو بتعرف عنه، ومنضيفه بأسرع وقت. لما يصير متوفر بيوصلك إشعار.</p>
            </div>
            <button class="ns-sheet__close" type="button" @click="asking = false" aria-label="إغلاق">@include('site.partials.icon', ['name' => 'close'])</button>
        </div>

        {{-- Sent: the thanks stays in the sheet, and the meal being built is untouched. --}}
        <div class="ns-calc-asked" x-show="asked" role="status">
            <span class="ns-calc-asked__mark" aria-hidden="true">✓</span>
            <p x-text="asked"></p>
            <button class="ns-btn ns-btn--primary" type="button" @click="asking = false">رجوع لوجبتي</button>
        </div>

        <form class="ns-form ns-sheet__form" x-show="!asked" @submit.prevent="sendAsk($el)" novalidate>
            @include('site.components.form.honeypot')

            <div class="ns-field">
                <label class="ns-field__label" for="ask-ingredient">اسم المكوّن</label>
                <input class="ns-input" id="ask-ingredient" name="ingredient" x-ref="askName" x-model="askName"
                       maxlength="{{ $form::NAME_MAX }}" placeholder="مثلاً: حبة البركة" required>
            </div>

            <div class="ns-field">
                <label class="ns-field__label" for="ask-details">شو بتعرف عنه؟ <small class="ns-muted">(اختياري)</small></label>
                <textarea class="ns-input ns-textarea" id="ask-details" name="details" rows="3" maxlength="{{ $form::DETAILS_MAX }}"
                          placeholder="مثلاً: نيء أو مطبوخ، الماركة، أو القيم المكتوبة على الملصق"></textarea>
                <p class="ns-field__hint">كل ما كتبت تفاصيل أكتر، كل ما لقيناه أسرع وأدق.</p>
            </div>

            <p class="ns-field__error" role="alert" x-show="askError" x-text="askError"></p>

            <button class="ns-btn ns-btn--primary ns-sheet__submit" type="submit" :disabled="askBusy">
                <span x-show="!askBusy">ابعت الطلب</span><span x-show="askBusy">عم نبعت…</span>
            </button>
        </form>
    </div>
</div>
