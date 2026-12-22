{{-- What the add sheet's search found (site.daily.search). Params $found (rows), $more, $text. --}}
@if ($found)
    <h3>{{ $more ? 'أول '.count($found).' نتيجة، كمّل الاسم لتضيّقها' : 'لقينا' }}</h3>
    @include('site.components.daily.rows', ['rows' => $found])
@else
    <p class="ns-add__none">ما لقينا «{{ $text }}» عند المطاعم والبراندات. فيك تطلب إضافتها من «أكلت شي مو موجود؟».</p>
@endif
