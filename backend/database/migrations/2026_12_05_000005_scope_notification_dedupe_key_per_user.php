<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** dedupe_key unik per penerima: satu pengajuan dikirim ke beberapa approver dengan key yang sama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->unique(['user_id', 'dedupe_key']);
            $table->dropUnique(['dedupe_key']);
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->unique('dedupe_key');
            $table->dropUnique(['user_id', 'dedupe_key']);
        });
    }
};
