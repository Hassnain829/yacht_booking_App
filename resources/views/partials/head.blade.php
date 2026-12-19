{{--
    Shared <head> for every layout. Expects $seo? (a public page's key in App\Support\Seo — its title and description
    come from Admin → Website → Search & sharing), or $title? / $description? (pages whose words come from a record
    or that search engines don't list), $ogImage? (a path for asset(), e.g. a boat's cover), $robots?.
--}}
@php
    $seoPages = app(App\Support\Seo::class);
    $managed = isset($seo) ? $seoPages->page($seo) : null;
    $fullTitle = $managed['full_title'] ?? (isset($title) ? App\Support\Seo::fullTitle($title) : $seoPages->page('home')['full_title']);
    $metaDescription = Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $managed['description'] ?? $description ?? $seoPages->page('home')['description'])), App\Support\Seo::DESCRIPTION_MAX);
    $share = isset($ogImage) ? ['url' => asset($ogImage), 'width' => null, 'height' => null] : $seoPages->shareImage();
    $verification = $seoPages->googleVerification();
@endphp
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    @isset($robots)<meta name="robots" content="{{ $robots }}">@endisset
    @if ($verification !== '')<meta name="google-site-verification" content="{{ $verification }}">@endif
    <meta name="theme-color" content="#07111e">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <meta property="og:type" content="website">
    <meta property="og:locale" content="en_US">
    <meta property="og:site_name" content="{{ site('name') }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $share['url'] }}">
    @if ($share['width'])
        <meta property="og:image:width" content="{{ $share['width'] }}">
        <meta property="og:image:height" content="{{ $share['height'] }}">
    @endif
    <meta property="og:image:alt" content="{{ $fullTitle }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="sitemap" type="application/xml" href="{{ route('sitemap') }}">

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <noscript><link rel="stylesheet" href="{{ asset('css/noscript.css') }}"></noscript>
    @stack('head')
</head>
