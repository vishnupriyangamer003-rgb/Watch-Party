<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        // 1. Expand users.role to support 'super_admin', 'admin', 'member' across pgsql/mysql/sqlite
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('super_admin', 'admin', 'member'))");
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('super_admin', 'admin', 'member') NOT NULL DEFAULT 'member'");
        } elseif ($driver === 'sqlite') {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('role', 32)->default('member')->change();
            });
        }

        // 2. Expand storage_provider_settings.provider to support 'r2', 'local', 'google_drive', 'terabox'
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE storage_provider_settings DROP CONSTRAINT IF EXISTS storage_provider_settings_provider_check');
            DB::statement("ALTER TABLE storage_provider_settings ADD CONSTRAINT storage_provider_settings_provider_check CHECK (provider IN ('r2', 'local', 'google_drive', 'terabox'))");
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE storage_provider_settings MODIFY COLUMN provider ENUM('r2', 'local', 'google_drive', 'terabox') NOT NULL");
        } elseif ($driver === 'sqlite') {
            Schema::table('storage_provider_settings', function (Blueprint $table): void {
                $table->string('provider', 32)->change();
            });
        }

        // 3. Centralized system settings
        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('group', 64)->index();
            $table->string('key', 120)->unique();
            $table->text('value')->nullable();
            $table->string('type', 32)->default('string'); // string|boolean|integer|json
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 4. Configuration version history (never stores credentials)
        Schema::create('configuration_histories', function (Blueprint $table): void {
            $table->id();
            $table->string('setting_key', 120)->index();
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        // 5. Centralized backend-enforced feature flags
        Schema::create('feature_flags', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->json('environments')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 6. FCM device tokens
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token', 512);
            $table->string('platform', 32)->default('android');
            $table->string('device_name', 120)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'token']);
        });

        // 7. Scheduled streams
        Schema::create('scheduled_streams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained('watch_rooms')->cascadeOnDelete();
            $table->foreignId('video_id')->constrained('videos')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('scheduled_start_at')->index();
            $table->string('timezone', 64)->default('UTC');
            $table->string('status', 32)->default('scheduled')->index(); // pending|scheduled|starting|live|completed|cancelled|failed
            $table->timestamp('started_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });

        // 8. Storage migrations
        Schema::create('storage_migrations', function (Blueprint $table): void {
            $table->id();
            $table->string('source_provider', 32);
            $table->string('destination_provider', 32);
            $table->string('status', 32)->default('pending'); // pending|running|completed|failed
            $table->unsignedInteger('total_files')->default(0);
            $table->unsignedInteger('migrated_files')->default(0);
            $table->unsignedInteger('failed_files')->default(0);
            $table->unsignedBigInteger('total_bytes')->default(0);
            $table->json('report')->nullable();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_migrations');
        Schema::dropIfExists('scheduled_streams');
        Schema::dropIfExists('device_tokens');
        Schema::dropIfExists('feature_flags');
        Schema::dropIfExists('configuration_histories');
        Schema::dropIfExists('system_settings');
    }
};
