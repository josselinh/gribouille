{{-- The application's name (APP_NAME, "Skribbl-Tools"), shown in the header as "Skribbl" with "Tools" as its exponent, as in the app's header. --}}
@php([$nameBase, $nameExponent] = array_pad(explode('-', config('app.name'), 2), 2, ''))
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ $nameBase }}<sup style="font-size: 60%; font-weight: 600; line-height: 0; margin-left: 1px;">{{ $nameExponent }}</sup>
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
© {{ date('Y') }} {{ config('app.name') }}. {{ __('All rights reserved.') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
