{{-- A homepage scene's photo (5:4). Params: $photo (name under images/site/photos, saved at 640 and 1200 wide), $alt.
     Lazy and sized: a phone takes the 640 file, a wide screen the 1200 one, and nothing loads before it is near. --}}
<figure class="ns-scene__photo">
    <img src="{{ asset('images/site/photos/'.$photo.'-640.webp') }}"
         srcset="{{ asset('images/site/photos/'.$photo.'-640.webp') }} 640w, {{ asset('images/site/photos/'.$photo.'-1200.webp') }} 1200w"
         sizes="(max-width: 1080px) min(640px, 92vw), 600px"
         alt="{{ $alt }}" width="1200" height="960" loading="lazy" decoding="async">
</figure>
