<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_provider_settings', function (Blueprint $table) {
            $table->id();
            $table->enum('provider', ['terabox', 'google_drive'])->unique();
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_primary')->default(false);
            $table->text('credentials_encrypted')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('storage_provider_settings')->insert([
            [
                'provider' => 'terabox',
                'is_enabled' => false,
                'is_primary' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'provider' => 'google_drive',
                'is_enabled' => false,
                'is_primary' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_provider_settings');
    }
};
