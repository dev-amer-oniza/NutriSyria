{{-- The restaurant's QR code in the panel (EditBrand::qrAction): the code, and where it leads. --}}
<div class="ns-brand-qr">
    <div class="ns-brand-qr__code" role="img" aria-label="رمز QR لصفحة المطعم">{!! $svg !!}</div>
    <p class="ns-brand-qr__text">بيفتح صفحة المطعم على المنصة لما حدا يمسحه بكاميرا الموبايل.</p>
    <p class="ns-brand-qr__url" dir="ltr">{{ $url }}</p>
</div>
