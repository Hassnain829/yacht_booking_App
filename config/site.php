<?php

/*
|--------------------------------------------------------------------------
| Site settings
|--------------------------------------------------------------------------
|
| The main navigation, the domain, and the business details' first values.
| Since 10.C.1 the business details are edited in Admin → Settings → Business
| details and read through site() (App\Support\SiteInfo); the values below
| are only what a new install starts with (CatalogSeeder) and the fallback
| when the settings can't be read. The promo strip is Admin → Promo codes.
|
*/

return [

    'business' => [
        'name' => 'Chicago Yacht Booking',
        'domain' => 'chicagoyachtbooking.com',
        'phone' => '(312) 555-0148',
        'phone_href' => '+13125550148',
        'email' => 'hello@chicagoyachtbooking.com',
        'office' => 'DuSable Harbor, Chicago, IL 60601',
        'hours' => 'Daily 8:00 AM – 9:00 PM',
        // The same hours as times (Chicago), for the Contact page's "Open now" line — keep them in step with `hours`.
        'opens' => '08:00',
        'closes' => '21:00',
        'tagline' => 'Private yacht charters on Lake Michigan and the Chicago River. Licensed captains, transparent pricing and instant online booking — seven days a week.',
    ],

    // Main navigation. `active` = route-name patterns that highlight the link.
    'nav' => [
        ['label' => 'Home', 'route' => 'home', 'active' => ['home']],
        ['label' => 'Yachts', 'route' => 'yachts.index', 'active' => ['yachts.*']],
        ['label' => 'Experiences', 'route' => 'experiences.index', 'active' => ['experiences.*']],
        ['label' => 'About Us', 'route' => 'about', 'active' => ['about']],
        ['label' => 'Contact Us', 'route' => 'contact', 'active' => ['contact']],
        ['label' => 'List Your Boat', 'route' => 'list-your-boat', 'active' => ['list-your-boat', 'owner.*']],
    ],

    // The promo strip above the header is managed in Admin → Promo codes since 10.B.4 (App\Support\PromoBar).

];
