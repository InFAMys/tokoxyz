<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('keranjang', function (Blueprint $table) {
            $table->decimal('harga_saat_ditambah', 12, 2)->nullable()->after('jumlah_barang');
        });

        // Backfill existing rows with the current live price so old carts don't
        // show a false "harga berubah" notice on the next page load.
        DB::table('keranjang as k')
            ->join('barangs as b', 'b.id_barang', '=', 'k.id_barang')
            ->leftJoin('varians as v', 'v.id_varian', '=', 'k.id_varian')
            ->update(['k.harga_saat_ditambah' => DB::raw('COALESCE(v.harga_varian, b.harga)')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('keranjang', function (Blueprint $table) {
            $table->dropColumn('harga_saat_ditambah');
        });
    }
};
