{{-- Said when a step's form was filled back from the browser's draft (Alpine: restored, discard()). --}}
<p class="ns-draft" role="status" x-show="restored" x-cloak>
    رجّعنالك اللي كنت عبّيته وما انحفظ لسا.
    <button class="ns-draft__reset" type="button" @click="discard()">ابدأ من جديد</button>
</p>
