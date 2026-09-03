<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_click_ids', function (Blueprint $table) {
            $table->string('advert_id')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('session_click_ids', function (Blueprint $table) {
            $table->dropColumn('advert_id');
        });
    }
};