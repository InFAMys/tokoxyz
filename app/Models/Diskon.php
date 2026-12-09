<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Table(key: 'id_diskon')]
class Diskon extends Model
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $table = 'diskons';

    public const TARGETS = [
        'barang' => 'Harga Barang',
        'ongkir' => 'Ongkos Kirim',
        'keduanya' => 'Barang + Ongkir',
    ];

    protected $fillable = [
        'nama_diskon',
        'jumlah_diskon',
        'target_diskon',
        'kode_diskon',
        'mulai_diskon',
        'akhir_diskon',
        'status_diskon',
        'notified_at',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_diskon' => 'decimal:2',
        ];
    }

    public static function statusOptions(): array
    {
        return self::enumOptions('status_diskon');
    }

    /**
     * Diskon yang benar-benar bisa dipakai: status aktif dan dalam rentang tanggal.
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status_diskon', 'aktif')
            ->where('mulai_diskon', '<=', now())
            ->where('akhir_diskon', '>=', now());
    }

    /**
     * Hitung nominal diskon berdasarkan target.
     * Mengembalikan [diskon_barang, diskon_ongkir, total_diskon].
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public static function breakdown(string $target, float $persen, float $subtotal, float $ongkir): array
    {
        $rate = max(0.0, min(100.0, $persen)) / 100;

        $barang = in_array($target, ['barang', 'keduanya'], true)
            ? round($subtotal * $rate, 2)
            : 0.0;

        $ongkirDiskon = in_array($target, ['ongkir', 'keduanya'], true)
            ? round($ongkir * $rate, 2)
            : 0.0;

        $barang = min($barang, $subtotal);
        $ongkirDiskon = min($ongkirDiskon, $ongkir);

        return [$barang, $ongkirDiskon, round($barang + $ongkirDiskon, 2)];
    }

    protected static function enumOptions(string $column): array
    {
        $table = (new self)->getTable();
        $row = DB::selectOne('SHOW COLUMNS FROM `'.$table.'` WHERE `Field` = ?', [$column]);

        if (! $row || ! preg_match("/^enum\((.*)\)$/", $row->Type, $matches)) {
            return [];
        }

        return collect(explode(',', $matches[1]))
            ->map(fn ($value) => trim($value, "'"))
            ->values()
            ->all();
    }
}
