<?php

/*
|--------------------------------------------------------------------------
| Demo data for the admin (Phase 1 leftovers)
|--------------------------------------------------------------------------
|
| Since 7.6 only two things read this file: the inbox (App\Support\Demo\DemoAdmin::messages, until the contact
| form and inbox are built in Phase 9) and DemoFleetSeeder (the sample captains and the license types). Everything
| else on the admin screens comes from the database. Day / hour offsets are relative to now (Chicago).
|
*/

return [

    // captains (PLAN §6.4). license_type: master_100 | master_50 | oupv (six-pack, max 6 passengers).
    'captains' => [
        ['id' => 'devon', 'name' => 'Capt. Devon J.', 'email' => 'devon.j@example.com', 'phone' => '(312) 555-0181', 'license_type' => 'master_50', 'license_number' => 'MML-4471902', 'license_expires_days' => 410, 'rate_cents' => 8500, 'active' => true, 'trips_month' => 11, 'years' => 12, 'bio' => 'River architecture buff — ask him about every bridge.'],
        ['id' => 'maria', 'name' => 'Capt. Maria L.', 'email' => 'maria.l@example.com', 'phone' => '(312) 555-0172', 'license_type' => 'master_100', 'license_number' => 'MML-3390117', 'license_expires_days' => 215, 'rate_cents' => 9500, 'active' => true, 'trips_month' => 9, 'years' => 18, 'bio' => '18 seasons on Lake Michigan. Knows the Playpen like her backyard.'],
        ['id' => 'luis', 'name' => 'Capt. Luis P.', 'email' => 'luis.p@example.com', 'phone' => '(773) 555-0144', 'license_type' => 'oupv', 'license_number' => 'OUPV-2218835', 'license_expires_days' => 24, 'rate_cents' => 6500, 'active' => true, 'trips_month' => 4, 'years' => 6, 'bio' => 'Sunset specialist on our sailboats and small motor yachts.'],
        ['id' => 'grace', 'name' => 'Capt. Grace K.', 'email' => 'grace.k@example.com', 'phone' => '(312) 555-0119', 'license_type' => 'master_100', 'license_number' => 'MML-5502764', 'license_expires_days' => 600, 'rate_cents' => 9500, 'active' => false, 'trips_month' => 0, 'years' => 15, 'bio' => 'Former racing sailor and our go-to captain for proposals.'],
    ],

    'license_types' => [
        'master_100' => ['label' => 'USCG Master · 100-ton', 'max_passengers' => 150],
        'master_50' => ['label' => 'USCG Master · 50-ton', 'max_passengers' => 150],
        'oupv' => ['label' => 'OUPV "six-pack"', 'max_passengers' => 6],
    ],

    // contact_messages (PLAN §6.7)
    'messages' => [
        ['name' => 'Priya Shah', 'email' => 'priya.s@example.com', 'subject' => 'Company outing for 35 people in August', 'experience' => 'Corporate Outings', 'guests' => '26–49', 'status' => 'new', 'hours_ago' => 2],
        ['name' => 'Tom Hughes', 'email' => 'tom.h@example.com', 'subject' => 'Can we bring a birthday cake on board?', 'experience' => 'Sunset Skyline Cruise', 'guests' => '1–6', 'status' => 'new', 'hours_ago' => 5],
        ['name' => 'Lena Novak', 'email' => 'lena.n@example.com', 'subject' => 'Proposal on the 4th of July?', 'experience' => 'Proposals & Romance', 'guests' => '1–6', 'status' => 'open', 'hours_ago' => 26],
        ['name' => 'Chris Park', 'email' => 'chris.p@example.com', 'subject' => 'Gift card for my parents', 'experience' => null, 'guests' => null, 'status' => 'replied', 'hours_ago' => 70],
        ['name' => 'Spam Bot', 'email' => 'win@prize.example', 'subject' => 'You have won!!!', 'experience' => null, 'guests' => null, 'status' => 'spam', 'hours_ago' => 90],
    ],

];
