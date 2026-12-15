<?php

use App\Models\Alamat;
use App\Models\Barang;
use App\Models\Brand;
use App\Models\Checkout;
use App\Models\CheckoutItem;
use App\Models\Customer;
use App\Models\Kategori;
use App\Models\Keranjang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function cartCustomer(): Customer
{
    return Customer::create([
        'nama' => 'Cart Test',
        'username' => 'carttest',
        'email' => 'carttest@example.com',
        'no_telp' => '08123400088',
        'password' => Hash::make('password123'),
    ]);
}

function cartBarang(float $harga): Barang
{
    $brand = Brand::create(['nama_brand' => 'Brand Test', 'logo' => 'brands/test.png']);
    $kategori = Kategori::create(['nama_kategori' => 'Kategori Test']);

    return Barang::factory()->create([
        'id_brand' => $brand->id_brand,
        'id_kategori' => $kategori->id_kategori,
        'harga' => $harga,
        'berat' => 1.0,
        'stok' => 10,
        'status' => 'Ditampilkan',
        'preorder' => 'Tidak Tersedia',
    ]);
}

it('does not flag a price change right after adding to cart', function () {
    $barang = cartBarang(100000);

    $keranjang = Keranjang::create([
        'id_cst' => cartCustomer()->id_cst,
        'id_barang' => $barang->id_barang,
        'jumlah_barang' => 1,
        'harga_saat_ditambah' => $barang->harga,
    ]);

    expect($keranjang->fresh()->hargaBerubah())->toBeFalse();
});

it('flags a price change when the live product price differs from the snapshot', function () {
    $barang = cartBarang(100000);

    $keranjang = Keranjang::create([
        'id_cst' => cartCustomer()->id_cst,
        'id_barang' => $barang->id_barang,
        'jumlah_barang' => 1,
        'harga_saat_ditambah' => $barang->harga,
    ]);

    $barang->update(['harga' => 125000]);

    $fresh = $keranjang->fresh();
    expect($fresh->hargaBerubah())->toBeTrue();
    expect($fresh->hargaSekarang())->toBe(125000.0);
});

it('flags a price drop as a change too', function () {
    $barang = cartBarang(100000);

    $keranjang = Keranjang::create([
        'id_cst' => cartCustomer()->id_cst,
        'id_barang' => $barang->id_barang,
        'jumlah_barang' => 1,
        'harga_saat_ditambah' => $barang->harga,
    ]);

    $barang->update(['harga' => 80000]);

    expect($keranjang->fresh()->hargaBerubah())->toBeTrue();
});

it('keeps the frozen unit price on an existing order when the product price changes', function () {
    $barang = cartBarang(100000);

    $customer = cartCustomer();

    $alamat = Alamat::create([
        'id_cst' => $customer->id_cst,
        'nama_alamat' => 'Rumah',
        'nama_penerima' => $customer->nama,
        'telp_penerima' => $customer->no_telp,
        'detail_alamat' => 'Jl. Test No. 1',
        'kecamatan' => 'Test',
        'kelurahan' => 'Test',
        'kota' => 'Test',
        'provinsi' => 'Test',
        'kode_pos' => '12345',
    ]);

    $checkout = Checkout::create([
        'id_cst' => $customer->id_cst,
        'id_alamat' => $alamat->id_alamat,
        'order_id' => 'ORD-TEST-1',
        'customer_name' => $customer->nama,
        'customer_email' => $customer->email,
        'customer_telp' => $customer->no_telp,
        'subtotal' => 100000,
        'diskon_nominal' => 0,
        'diskon_ongkir' => 0,
        'shipping_cost' => 0,
        'total_amount' => 100000,
        'berat_total' => 1,
        'shipping_courier' => 'jnt',
        'shipping_service' => 'reg',
        'shipping_address' => 'Test',
        'status' => 'pending',
    ]);

    CheckoutItem::create([
        'id_checkout' => $checkout->id_checkout,
        'id_barang' => $barang->id_barang,
        'nama_barang' => $barang->nama_barang,
        'varian_name' => null,
        'unit_price' => 100000,
        'jumlah_barang' => 1,
        'subtotal' => 100000,
        'berat' => 1,
        'is_preorder' => false,
    ]);

    $barang->update(['harga' => 150000]);

    expect((float) $checkout->items()->first()->unit_price)->toBe(100000.0);
    expect((float) $checkout->fresh()->total_amount)->toBe(100000.0);
});
