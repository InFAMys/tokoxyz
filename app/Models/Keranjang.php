<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table(key: 'id_keranjang')]
class Keranjang extends Model
{
    protected $table = 'keranjang';

    protected $primaryKey = 'id_keranjang';

    protected $fillable = [
        'id_cst',
        'id_barang',
        'id_varian',
        'jumlah_barang',
        'harga_saat_ditambah',
    ];

    protected $attributes = [
        'jumlah_barang' => 1,
    ];

    protected function casts(): array
    {
        return [
            'jumlah_barang' => 'integer',
            'harga_saat_ditambah' => 'decimal:2',
        ];
    }

    /**
     * Harga satuan terkini dari barang/varian (live, bisa berbeda dari snapshot).
     */
    public function hargaSekarang(): float
    {
        return (float) ($this->ukuran?->harga_varian ?? $this->barang->harga);
    }

    /**
     * True bila harga berubah sejak barang ditambahkan ke keranjang.
     */
    public function hargaBerubah(): bool
    {
        if ($this->harga_saat_ditambah === null || ! $this->barang) {
            return false;
        }

        return (float) $this->harga_saat_ditambah !== $this->hargaSekarang();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'id_cst', 'id_cst');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'id_barang', 'id_barang');
    }

    public function ukuran(): BelongsTo
    {
        return $this->belongsTo(Varian::class, 'id_varian', 'id_varian');
    }
}
