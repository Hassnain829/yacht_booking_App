{{--
    Cloudflare Turnstile (Phase 9, D32): the widget, only when the keys are set (App\Services\Turnstile). Its script
    (once per page, here rather than in <head>: the footer renders after it) loads from Cloudflare with the page's nonce; the CSP allows challenges.cloudflare.com only then. The widget adds
    the `cf-turnstile-response` field to the surrounding form.
--}}
@php
    $siteKey = app(App\Services\Turnstile::class)->siteKey();
@endphp
@if ($siteKey)
    <div {{ $attributes->except('data-theme')->class(['cf-turnstile']) }} data-sitekey="{{ $siteKey }}" data-theme="{{ $attributes->get('data-theme', 'light') }}"></div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    @endonce
@endif
