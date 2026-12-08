<?php

use App\Support\ContentFingerprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facebook_posts', function (Blueprint $table) {
            // SHA-256 of ContentFingerprint::of(content); null for posts without text.
            $table->char('content_hash', 64)->nullable()->after('content');
            // "Is there an earlier post with the same text?" is answered from this index alone.
            $table->index(['content_hash', 'id'], 'facebook_posts_content_hash_id_index');
        });

        DB::table('facebook_posts')
            ->whereNotNull('content')
            ->select(['id', 'content'])
            ->chunkById(500, function ($posts) {
                foreach ($posts as $post) {
                    $hash = ContentFingerprint::hash($post->content);
                    if ($hash !== null) {
                        DB::table('facebook_posts')->where('id', $post->id)->update(['content_hash' => $hash]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('facebook_posts', function (Blueprint $table) {
            $table->dropIndex('facebook_posts_content_hash_id_index');
            $table->dropColumn('content_hash');
        });
    }
};
