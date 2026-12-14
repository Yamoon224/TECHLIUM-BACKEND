<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The shop's social pages are Instagram, TikTok (already there) and Facebook.
        Schema::table('shop_settings', function (Blueprint $table) {
            $table->string('instagram_url')->nullable()->after('tiktok_url');
            $table->string('facebook_url')->nullable()->after('instagram_url');
        });
    }

    public function down(): void
    {
        Schema::table('shop_settings', function (Blueprint $table) {
            $table->dropColumn(['instagram_url', 'facebook_url']);
        });
    }
};
