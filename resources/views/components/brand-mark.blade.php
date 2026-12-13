{{--
    Brand mark: the Borneo Refugia hornbill, elephant and leaf on a white tile.
    Decorative (the wordmark next to it carries the name). Size with classes:
    <x-brand-mark class="w-9 h-9" />
    The PNG is 132px square: sharp up to w-11 (44px) on 3x screens.
--}}
<img src="{{ asset('images/brand/borneo-refugia-mark.png') }}" alt="" width="132" height="132"
     {{ $attributes->merge(['class' => 'shrink-0']) }}>
