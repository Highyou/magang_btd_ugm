<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('sso_id')->nullable()->unique();
        });

        Schema::create('content_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status')->default('draft')->index();
            $table->timestampTz('requested_start_at');
            $table->timestampTz('requested_end_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revision_requested_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index('user_id');
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_request_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('round');
            $table->string('decision');
            $table->text('note')->nullable();
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at');
            $table->timestampsTz();
            $table->unique(['content_request_id', 'round']);
        });

        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_request_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->string('original_name');
            $table->string('path');
            $table->string('mime');
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('checksum_sha256', 64);
            $table->string('xibo_media_id')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        DB::statement('CREATE UNIQUE INDEX media_assets_one_active_per_request ON media_assets (content_request_id) WHERE deleted_at IS NULL');

        Schema::create('screens', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('xibo_display_id')->nullable();
            $table->string('xibo_display_group_id')->nullable();
            $table->string('location')->nullable();
            $table->unsignedSmallInteger('resolution_width')->nullable();
            $table->unsignedSmallInteger('resolution_height')->nullable();
            $table->string('orientation')->default('landscape');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('screen_id')->constrained()->restrictOnDelete();
            $table->timestampTz('start_at');
            $table->timestampTz('end_at');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('sync_status')->default('pending');
            $table->unsignedInteger('sync_attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->string('xibo_layout_id')->nullable();
            $table->string('xibo_event_id')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->index(['start_at', 'end_at']);
            $table->index('sync_status');
        });

        DB::statement("CREATE UNIQUE INDEX schedules_one_active_per_request ON schedules (content_request_id) WHERE sync_status IN ('pending', 'synced')");
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
        Schema::dropIfExists('screens');
        DB::statement('DROP INDEX IF EXISTS media_assets_one_active_per_request');
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('content_requests');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['sso_id']);
            $table->dropColumn('sso_id');
        });
    }
};
