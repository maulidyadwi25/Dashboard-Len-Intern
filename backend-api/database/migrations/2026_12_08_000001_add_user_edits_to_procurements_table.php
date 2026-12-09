<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * user_edits: daftar nama field (DB) yang diedit user via API,
     * dipertahankan oleh GoogleSheetSyncService::populateProcurements
     * agar tidak tertimpa nilai sheet saat sinkronisasi penuh.
     */
    public function up(): void
    {
        Schema::table('procurements', function (Blueprint $table) {
            if (! Schema::hasColumn('procurements', 'user_edits')) {
                $table->json('user_edits')->nullable()->after('payment_status');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('procurements', function (Blueprint $table) {
            if (Schema::hasColumn('procurements', 'user_edits')) {
                $table->dropColumn('user_edits');
            }
        });
    }
};
