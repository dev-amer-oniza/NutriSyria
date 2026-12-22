@extends('site.layouts.onboarding')

@section('title', 'عنّي')
@section('heading', 'عرّفنا عليك')
@section('lead', 'منحتاج هالأرقام لنحسب احتياجك اليومي. ما حدا بيشوفها غيرك، إلا أخصائي إذا إنت اخترته.')

@section('form')
    @php
        // Each number is checked while the person types, with the server's own limits and words.
        $limits = \App\Http\Requests\Profile\BodyStepRequest::limits();
        $state = [
            'values' => [
                'sex' => old('sex', $profile->sex?->value),
                'birth_year' => (string) old('birth_year', $profile->birth_year ?? ''),
                'height_cm' => (string) old('height_cm', $profile->height_cm ?? ''),
                'weight_kg' => (string) old('weight_kg', $profile->weight_kg ?? ''),
            ],
            'limits' => $limits,
            'messages' => \App\Http\Requests\Profile\BodyStepRequest::MESSAGES,
            'draftKey' => 'ns-draft:'.auth()->id().':body',
            'sent' => session()->hasOldInput(),
        ];
        $fields = [
            'birth_year' => ['label' => 'سنة الميلاد', 'mode' => 'numeric', 'placeholder' => '1994', 'hint' => 'متل 1994.'],
            'height_cm' => ['label' => 'الطول', 'mode' => 'decimal', 'placeholder' => '172', 'unit' => 'سم', 'hint' => 'بالسنتي، بين '.$limits['height_cm'][0].' و'.$limits['height_cm'][1].'.'],
            'weight_kg' => ['label' => 'الوزن', 'mode' => 'decimal', 'placeholder' => '75.5', 'unit' => 'كغ', 'hint' => 'بالكيلو، والكسور مقبولة متل 75.5.'],
        ];
    @endphp
    <form class="ns-form" method="post" action="{{ route('site.onboarding.body') }}" novalidate
          x-data="bodyStep(@js($state))" x-effect="saveDraft()" @submit="clearDraft()">
        @csrf
        @include('site.partials.draft-note')

        @include('site.components.form.choice-cards', [
            'name' => 'sex', 'legend' => 'الجنس', 'cols' => 2, 'selected' => $profile->sex?->value, 'model' => 'values.sex',
            'options' => collect($options['sexes'])->mapWithKeys(fn ($s) => [$s->value => ['label' => $s->label()]])->all(),
        ])
        <div class="ns-form__cols">
            @foreach ($fields as $name => $field)
                <div class="ns-field">
                    <label class="ns-field__label" for="f-{{ $name }}">{{ $field['label'] }}</label>
                    <div @class(['ns-input-unit' => isset($field['unit'])])>
                        <input class="ns-input" id="f-{{ $name }}" name="{{ $name }}" type="text" dir="ltr" required
                               inputmode="{{ $field['mode'] }}" placeholder="{{ $field['placeholder'] }}"
                               value="{{ $state['values'][$name] }}"
                               x-model="values.{{ $name }}" @blur="touch('{{ $name }}')"
                               :aria-invalid="problem('{{ $name }}') || ({{ $errors->has($name) ? 'true' : 'false' }} && ! touched['{{ $name }}']) ? 'true' : null"
                               aria-describedby="f-{{ $name }}-hint f-{{ $name }}-error">
                        @isset($field['unit'])<span class="ns-input-unit__label" aria-hidden="true">{{ $field['unit'] }}</span>@endisset
                    </div>
                    <p class="ns-field__hint" id="f-{{ $name }}-hint" x-show="! problem('{{ $name }}')">{{ $field['hint'] }}</p>
                    {{-- The server's message until the person edits the field; then the live check speaks. --}}
                    <p class="ns-field__error" id="f-{{ $name }}-error" aria-live="polite">
                        @error($name)<span x-show="! touched['{{ $name }}']">{{ $message }}</span>@enderror
                        <span x-show="problem('{{ $name }}')" x-text="problem('{{ $name }}')" x-cloak></span>
                    </p>
                </div>
            @endforeach
        </div>
        <button class="ns-btn ns-btn--primary ns-form__submit" type="submit">التالي</button>
    </form>
@endsection
