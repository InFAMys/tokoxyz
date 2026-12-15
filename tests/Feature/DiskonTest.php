<?php

use App\Models\Barang;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Diskon;
use App\Models\Kategori;
use App\Models\Keranjang;
use App\Models\Varian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function diskCustomer(): Customer
{
    return Customer::create([
        'nama' => 'Disc Test',
        'username' => 'disctest',
        'email' => 'disctest@example.com',
        'no_telp' => '08123400099',
        'password' => Hash::make('password123'),
    ]);
}

it('returns 422 json for empty kode when Accept json', function () {
    $customer = diskCustomer();
    Auth::guard('customer')->login($customer);

    $this->withHeader('Accept', 'application/json')
        ->post(route('checkout.diskon'), ['kode_diskon' => ''])
        ->assertStatus(422)
        ->assertJsonPath('errors.kode_diskon.0', 'Kode diskon wajib diisi.');
});

it('returns 302 redirect for empty kode without Accept', function () {
    $customer = diskCustomer();
    Auth::guard('customer')->login($customer);

    $this->post(route('checkout.diskon'), ['kode_diskon' => ''])
        ->assertStatus(302);
});

it('computes discount by target: barang, ongkir, keduanya', function () {
    expect(Diskon::breakdown('barang', 10, 100000, 20000))->toBe([10000.0, 0.0, 10000.0]);
    expect(Diskon::breakdown('ongkir', 50, 100000, 20000))->toBe([0.0, 10000.0, 10000.0]);
    expect(Diskon::breakdown('keduanya', 10, 100000, 20000))->toBe([10000.0, 2000.0, 12000.0]);
});

it('caps discount at subtotal/ongkir', function () {
    expect(Diskon::breakdown('keduanya', 100, 100000, 20000))->toBe([100000.0, 20000.0, 120000.0]);
});

it('preview returns barang/ongkir/nominal for each target', function () {
    $customer = diskCustomer();

    $brand = Brand::create(['nama_brand' => 'Brand Test', 'logo' => 'brands/test.png']);
    $kategori = Kategori::create(['nama_kategori' => 'Kategori Test']);
    $barang = Barang::factory()->create([
        'id_brand' => $brand->id_brand,
        'id_kategori' => $kategori->id_kategori,
        'harga' => 100000,
        'berat' => 1.0,
        'stok' => 10,
        'status' => 'Ditampilkan',
        'preorder' => 'Tidak Tersedia',
    ]);
    $varian = Varian::create([
        'id_barang' => $barang->id_barang,
        'nama_varian' => 'Ukuran',
        'varian' => 'M',
        'harga_varian' => 100000,
        'stok_varian' => 10,
    ]);

    Keranjang::create([
        'id_cst' => $customer->id_cst,
        'id_barang' => $varian->id_barang,
        'id_varian' => $varian->id_varian,
        'jumlah_barang' => 1,
        'harga_saat_ditambah' => 100000,
    ]);

    Diskon::updateOrCreate(['kode_diskon' => 'TSTKDU'], [
        'nama_diskon' => 'Test keduanya', 'jumlah_diskon' => 20, 'target_diskon' => 'keduanya',
        'mulai_diskon' => now()->subDay(), 'akhir_diskon' => now()->addDay(), 'status_diskon' => 'aktif',
    ]);

    Auth::guard('customer')->login($customer);

    $r = $this->withHeader('Accept', 'application/json')
        ->post(route('checkout.diskon'), ['kode_diskon' => 'TSTKDU', 'ongkir' => 20000])
        ->assertOk()
        ->json();

    expect($r['target'])->toBe('keduanya')
        ->and($r)->toHaveKeys(['diskon_barang', 'diskon_ongkir', 'nominal'])
        ->and((float) $r['diskon_ongkir'])->toBeGreaterThan(0);
});
