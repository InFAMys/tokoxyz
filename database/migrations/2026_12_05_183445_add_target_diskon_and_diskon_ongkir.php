<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diskons', function (Blueprint $table) {
            $table->enum('target_diskon', ['barang', 'ongkir', 'keduanya'])
                ->default('barang')
                ->after('jumlah_diskon');
        });

        Schema::table('pesanan', function (Blueprint $table) {
            $table->decimal('diskon_ongkir', 12, 2)->default(0)->after('member_diskon_nominal');
        });
    }

    public function down(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->dropColumn('diskon_ongkir');
        });

        Schema::table('diskons', function (Blueprint $table) {
            $table->dropColumn('target_diskon');
        });
    }
};
