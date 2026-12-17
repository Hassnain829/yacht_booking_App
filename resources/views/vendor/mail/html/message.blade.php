<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
<span class="brand-eyebrow">CHICAGO</span><span class="brand-name">Yacht Booking</span>
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
{{ site('name') }} · {{ site('office') }}<br>
{{ site('phone') }} · {{ site('email') }} · {{ site('hours') }}<br>
© {{ date('Y') }} {{ site('name') }}. All rights reserved.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
