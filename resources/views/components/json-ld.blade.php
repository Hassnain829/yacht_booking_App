{{--
    schema.org data for search engines (10.D, App\Support\StructuredData). A data block, never run as a script; it carries
    the page's CSP nonce anyway. StructuredData::json() escapes < > & and quotes, so no text can close the tag.
    Use in a page: @push('head') <x-json-ld :data="app(App\Support\StructuredData::class)->boat($yacht)" /> @endpush
--}}
@props(['data'])
<script type="application/ld+json" nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">{!! App\Support\StructuredData::json($data) !!}</script>
