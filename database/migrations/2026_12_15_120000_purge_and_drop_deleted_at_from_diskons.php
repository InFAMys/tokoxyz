<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Diskon no longer uses soft deletes, so purge the rows previously
     * "deleted" (soft) that still held their kode_diskon via the unique index,
     * then drop the now-unused deleted_at column to free those codes.
     */
    public function up(): void
    {
        DB::table('diskons')->whereNotNull('deleted_at')->delete();

        Schema::table('diskons', function (Blueprint $table) {
            $table->dropColumn('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('diskons', function (Blueprint $table) {
            $table->softDeletes();
        });
    }
};
