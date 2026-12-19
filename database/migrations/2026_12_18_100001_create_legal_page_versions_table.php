<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 10.C.5: the Terms, Privacy and Cancellation policy text the admin edits (Admin → Website → Legal pages). Every save
 * adds a version (append-only): the newest one is on the website and the earlier ones stay, so the team can always
 * see what a page said on a given day ("The version shown when you booked applies to that booking"). Until a page is
 * first saved the website shows the designed draft (resources/legal/*.md, LegalPageService::DEFAULTS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_page_versions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('page', 20);
            $table->string('heading', 60);
            $table->string('intro', 200);
            $table->mediumText('body');
            $table->date('updated_on');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['page', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_page_versions');
    }
};
