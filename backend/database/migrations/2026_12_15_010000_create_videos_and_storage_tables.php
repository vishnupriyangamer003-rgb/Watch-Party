<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('watch_rooms')->nullOnDelete();
            $table->enum('source_type', ['upload', 'youtube'])->default('upload');
            $table->string('youtube_id', 32)->nullable();
            $table->string('title', 200);
            $table->string('original_filename', 500)->nullable();
            $table->unsignedBigInteger('original_file_id')->nullable();
            $table->unsignedBigInteger('processed_file_id')->nullable();
            $table->unsignedBigInteger('original_size_bytes')->nullable();
            $table->unsignedBigInteger('compressed_size_bytes')->nullable();
            $table->double('duration_seconds')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->enum('visibility', ['private', 'room'])->default('room');
            $table->enum('upload_status', ['none', 'uploading', 'uploaded', 'failed'])->default('none');
            $table->enum('processing_status', ['none', 'queued', 'processing', 'ready', 'failed'])->default('none');
            $table->text('failure_reason')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'upload_status']);
            $table->index('processing_status');
            $table->index('room_id');
        });

        Schema::create('storage_files', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('provider_file_id', 128)->unique();
            $table->string('storage_path', 500);
            $table->foreignId('video_id')->nullable()->constrained('videos')->nullOnDelete();
            $table->enum('role', ['original', 'compressed', 'thumbnail', 'avatar']);
            $table->string('content_type', 100);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('checksum_sha256', 64)->nullable();
            $table->enum('verification_state', ['pending', 'verified', 'failed'])->default('pending');
            $table->enum('deletion_state', ['none', 'pending', 'deleting', 'deleted', 'failed'])->default('none');
            $table->timestamps();

            $table->index('video_id');
            $table->index('verification_state');
            $table->index('deletion_state');
        });

        Schema::create('video_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_id')->constrained('videos')->cascadeOnDelete();
            $table->text('resumable_uri');
            $table->unsignedBigInteger('bytes_sent')->default(0);
            $table->enum('status', ['active', 'completed', 'aborted', 'failed'])->default('active');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['video_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_uploads');
        Schema::dropIfExists('storage_files');
        Schema::dropIfExists('videos');
    }
};
