{{-- Today's weight: − / +, the slider, or typed. Param $value (kg); the field is weight_kg. --}}
<div class="ns-way__pick" x-data="{ kg: {{ $value }}, low: {{ max(30, floor($value) - 5) }}, high: {{ min(300, ceil($value) + 5) }}, move(d) { this.kg = Math.min(300, Math.max(30, Math.round((Number(this.kg) + d) * 10) / 10)); } }">
    <div class="ns-way__set">
        <button class="ns-day__round" type="button" @click="move(0.1)" aria-label="زيد 100 غرام">@include('site.partials.icon', ['name' => 'plus'])</button>
        <label><input class="ns-num" type="number" name="weight_kg" inputmode="decimal" step="0.1" min="30" max="300" x-model="kg" value="{{ $value }}" aria-label="وزنك اليوم بالكيلوغرام"> كغ</label>
        <button class="ns-day__round" type="button" @click="move(-0.1)" aria-label="نقّص 100 غرام">@include('site.partials.icon', ['name' => 'minus'])</button>
    </div>
    <input class="ns-way__range" type="range" :min="low" :max="high" step="0.1" x-model.number="kg" aria-label="وزنك اليوم">
</div>
