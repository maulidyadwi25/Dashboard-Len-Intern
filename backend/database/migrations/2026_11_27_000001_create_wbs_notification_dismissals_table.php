<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wbs_notification_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('progress_change_request_id')
                ->constrained('wbs_progress_change_requests')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'progress_change_request_id'], 'wbs_notice_dismissal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wbs_notification_dismissals');
    }
};
