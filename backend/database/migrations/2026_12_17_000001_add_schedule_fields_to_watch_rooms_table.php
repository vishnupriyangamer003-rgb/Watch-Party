<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_rooms', function (Blueprint $table): void {
            $table->unsignedBigInteger('scheduled_video_id')->nullable()->after('current_video_id');
            $table->timestamp('scheduled_start_at')->nullable()->after('scheduled_video_id');
        });
    }

    public function down(): void
    {
        Schema::table('watch_rooms', function (Blueprint $table): void {
            $table->dropColumn(['scheduled_video_id', 'scheduled_start_at']);
        });
    }
};
