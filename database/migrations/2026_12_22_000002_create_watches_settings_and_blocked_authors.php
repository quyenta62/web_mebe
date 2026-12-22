<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watches', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('keywords', 500);
            $table->string('exclude_keywords', 500)->nullable();
            $table->unsignedInteger('price_max')->nullable();
            $table->string('area', 10)->nullable();
            $table->boolean('hide_shops')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('post_watch', function (Blueprint $table) {
            $table->foreignId('watch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facebook_post_id')->constrained('facebook_posts')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['watch_id', 'facebook_post_id']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('name', 50)->primary();
            $table->text('value')->nullable();
        });

        Schema::create('blocked_authors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_authors');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('post_watch');
        Schema::dropIfExists('watches');
    }
};
