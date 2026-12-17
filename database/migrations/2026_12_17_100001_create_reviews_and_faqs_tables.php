<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * 10.C.2: the guest reviews (home carousel) and the questions (home FAQ, Contact page "Quick answers") become
 * records the admin edits (Admin → Website → Reviews / FAQs); they were Phase 1 demo config. The current content is
 * copied in, so the website looks the same after migrating.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 40);
            $table->string('trip', 60)->nullable();
            $table->unsignedTinyInteger('rating')->default(5);
            $table->text('quote');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort']);
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('question', 120);
            $table->text('answer');
            $table->boolean('on_home')->default(true);
            $table->boolean('on_contact')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort']);
        });

        $now = now();
        $row = fn (array $fields, int $sort) => $fields + ['ulid' => strtolower((string) Str::ulid()), 'is_active' => true, 'sort' => $sort * 10, 'created_at' => $now, 'updated_at' => $now];

        DB::table('reviews')->insert(array_map($row, [
            ['name' => 'Daniel R.', 'trip' => 'Birthday · Playpen Swim Party', 'rating' => 5, 'quote' => "Booked The Azure for my wife's 40th and it was flawless. Captain Mike knew exactly where to anchor at the Playpen and the décor was set up when we arrived."],
            ['name' => 'Aisha P.', 'trip' => 'Corporate Outing', 'rating' => 5, 'quote' => 'We hosted 45 clients on Skyline Majesty. The booking was easy, the invoice was clean, and the crew made us look like rock stars. Already booked next summer.'],
            ['name' => 'Jordan T.', 'trip' => 'Proposal · Sunset Sail', 'rating' => 5, 'quote' => 'I proposed on Windward at sunset. The team helped me plan everything — rose petals, champagne, even a hidden photographer. She said yes!'],
            ['name' => 'Maria L.', 'trip' => 'Navy Pier Fireworks', 'rating' => 5, 'quote' => 'The fireworks cruise was the highlight of our Chicago trip. Front-row view, no crowds, and the skyline on the way back was unreal.'],
            ['name' => 'Sophie K.', 'trip' => 'Bachelorette', 'rating' => 5, 'quote' => 'Bachelorette party for 12 on Golden Hour. Our captain was so fun and the whole thing felt VIP. Best decision of the weekend.'],
            ['name' => 'Chris W.', 'trip' => 'River Architecture Cruise', 'rating' => 5, 'quote' => 'Transparent pricing was a breath of fresh air — what we saw at checkout is exactly what we paid. The river architecture tour was fascinating.'],
        ], range(1, 6)));

        DB::table('faqs')->insert(array_map($row, [
            ['question' => 'Is the captain included in the price?', 'answer' => "Yes. Every charter includes a licensed USCG captain (and crew on larger yachts). The captain fee is shown as its own line in your quote so you always know exactly what you're paying for.", 'on_home' => true, 'on_contact' => false],
            ['question' => 'Can we bring our own food and drinks?', 'answer' => "Absolutely — most charters are BYOB (21+) and you're welcome to bring food. No glass bottles please. You can also add chef-curated catering or a champagne toast during booking.", 'on_home' => true, 'on_contact' => false],
            ['question' => 'What happens if the weather is bad?', 'answer' => 'Safety comes first. If your captain cancels due to weather, you can reschedule for free or receive a full refund of everything you paid.', 'on_home' => true, 'on_contact' => false],
            ['question' => 'How much do I pay upfront?', 'answer' => 'You pay the full price at checkout, and your yacht is booked right away. Every line is shown before you pay, and our cancellation policy tells you exactly what comes back if your plans change.', 'on_home' => true, 'on_contact' => false],
            ['question' => 'Where do we board?', 'answer' => "Each yacht departs from one of four harbors: DuSable Harbor, Navy Pier, Belmont Harbor or Burnham Harbor. Your confirmation includes the exact dock, parking tips and your captain's phone number.", 'on_home' => true, 'on_contact' => false],
            ['question' => 'How far in advance should I book?', 'answer' => "Summer weekends and fireworks nights often sell out 4–6 weeks ahead. Weekdays are usually available with a few days' notice.", 'on_home' => true, 'on_contact' => false],
            ['question' => 'Is the captain included?', 'answer' => 'Yes — every charter includes a licensed captain, shown as its own line in your quote.', 'on_home' => false, 'on_contact' => true],
            ['question' => 'Can I change my date?', 'answer' => 'Date changes are free up to 14 days before your charter, subject to availability.', 'on_home' => false, 'on_contact' => true],
            ['question' => 'Do you offer gift cards?', 'answer' => 'Gift cards are coming soon. Until then, call us and we will set up a custom gift package.', 'on_home' => false, 'on_contact' => true],
        ], range(1, 9)));
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('reviews');
    }
};
