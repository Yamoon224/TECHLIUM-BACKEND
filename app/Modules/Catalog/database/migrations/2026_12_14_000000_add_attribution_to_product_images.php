<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            // Credit required by CC BY / CC BY-SA photos; null for photos uploaded by staff.
            $table->string('license')->nullable()->after('position');
            $table->string('author')->nullable()->after('license');
            $table->string('source_url', 500)->nullable()->after('author');
        });
    }

    public function down(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            $table->dropColumn(['license', 'author', 'source_url']);
        });
    }
};
