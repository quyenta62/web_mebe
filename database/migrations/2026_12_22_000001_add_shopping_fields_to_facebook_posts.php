<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a buyer needs to know about a post. Existing posts are analysed by `php artisan posts:analyze`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facebook_posts', function (Blueprint $table) {
            // App\Support\PostAnalyzer results.
            $table->string('intent', 10)->nullable()->after('content_hash');
            $table->unsignedInteger('price_min')->nullable()->after('intent');
            $table->unsignedInteger('price_max')->nullable()->after('price_min');
            $table->string('area', 10)->nullable()->after('price_max');
            $table->json('categories')->nullable()->after('area');
            $table->boolean('is_shop')->default(false)->after('categories');
            // posted_at, or the time the post was first seen when Facebook gives no date.
            $table->timestamp('listed_at')->nullable()->after('posted_at');
            // saved | hidden | bought (null = nothing decided yet).
            $table->string('user_status', 10)->nullable()->after('checked_at');

            $table->index(['intent', 'listed_at']);
            $table->index('listed_at');
            $table->index('author_name');
            $table->index('user_status');
        });

        DB::table('facebook_posts')->update(['listed_at' => DB::raw('coalesce(posted_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('facebook_posts', function (Blueprint $table) {
            $table->dropIndex(['intent', 'listed_at']);
            $table->dropIndex(['listed_at']);
            $table->dropIndex(['author_name']);
            $table->dropIndex(['user_status']);
            $table->dropColumn(['intent', 'price_min', 'price_max', 'area', 'categories', 'is_shop', 'listed_at', 'user_status']);
        });
    }
};
