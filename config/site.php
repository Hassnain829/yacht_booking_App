<?php

/*
|--------------------------------------------------------------------------
| Site settings
|--------------------------------------------------------------------------
|
| Business details and navigation used by the header and
| footer (the promo strip is managed in Admin → Promo codes since 10.B.4). In Phase 10 these values move to the `settings` table so the
| admin can edit them from the dashboard. Views read them through
| config('site.…') until then.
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

    'social' => [
        'instagram' => '#',
        'facebook' => '#',
        'youtube' => '#',
    ],

    // Main navigation. `active` = route-name patterns that highlight the link.
    'nav' => [
        ['label' => 'Home', 'route' => 'home', 'active' => ['home']],
        ['label' => 'Yachts', 'route' => 'yachts.index', 'active' => ['yachts.*']],
        ['label' => 'Experiences', 'route' => 'experiences.index', 'active' => ['experiences.*']],
        ['label' => 'Pricing', 'route' => 'pricing', 'active' => ['pricing']],
        ['label' => 'About Us', 'route' => 'about', 'active' => ['about']],
        ['label' => 'Contact Us', 'route' => 'contact', 'active' => ['contact']],
        ['label' => 'List Your Boat', 'route' => 'list-your-boat', 'active' => ['list-your-boat', 'owner.*']],
    ],

    // The promo strip above the header is managed in Admin → Promo codes since 10.B.4 (App\Support\PromoBar).

];
