<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_rooms', function (Blueprint $table): void {
            $table->string('drive_folder_id', 128)->nullable()->after('scheduled_start_at');
        });
    }

    public function down(): void
    {
        Schema::table('watch_rooms', function (Blueprint $table): void {
            $table->dropColumn('drive_folder_id');
        });
    }
};
