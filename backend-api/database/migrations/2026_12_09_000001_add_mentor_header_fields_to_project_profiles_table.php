<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah field header proyek sesuai revisi mentor:
     * project_analyst, sumber_dana, dan status.
     */
    public function up(): void
    {
        Schema::table('project_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('project_profiles', 'project_analyst')) {
                $table->string('project_analyst')->nullable()->after('report_pic');
            }
            if (! Schema::hasColumn('project_profiles', 'sumber_dana')) {
                $table->string('sumber_dana')->nullable()->after('project_analyst');
            }
            if (! Schema::hasColumn('project_profiles', 'status')) {
                $table->string('status')->nullable()->after('sumber_dana');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_profiles', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('project_profiles', 'project_analyst') ? 'project_analyst' : null,
                Schema::hasColumn('project_profiles', 'sumber_dana') ? 'sumber_dana' : null,
                Schema::hasColumn('project_profiles', 'status') ? 'status' : null,
            ]));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
