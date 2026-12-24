<?php

use App\Models\Alamat;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Diskon;
use App\Models\Owner;
use App\Models\Pegawai;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function pemrosesOrder(int $idPegawai): Checkout
{
    $customer = Customer::create([
        'nama' => 'Pemroses Test',
        'username' => 'pemrosestest',
        'email' => 'pemroses@example.com',
        'no_telp' => '08123400088',
        'password' => Hash::make('password123'),
    ]);

    $alamat = Alamat::create([
        'id_cst' => $customer->id_cst,
        'nama_alamat' => 'Rumah',
        'nama_penerima' => 'Pemroses Test',
        'telp_penerima' => '08123400088',
        'detail_alamat' => 'Jl. Test 1',
        'kecamatan' => 'Kec',
        'kelurahan' => 'Kel',
        'kota' => 'Kota',
        'provinsi' => 'Prov',
        'kode_pos' => '12345',
    ]);

    return Checkout::create([
        'id_cst' => $customer->id_cst,
        'id_alamat' => $alamat->id_alamat,
        'id_pegawai' => $idPegawai,
        'order_id' => 'ORD-PEMROSES-1',
        'customer_name' => 'Pemroses Test',
        'subtotal' => 100000,
        'total_amount' => 100000,
        'berat_total' => 1,
        'status' => 'processed',
    ]);
}

it('keeps resolving a soft-deleted pegawai so order history keeps the processor name', function () {
    $pegawai = Pegawai::create([
        'nama_pegawai' => 'Raya',
        'username_pegawai' => 'raya',
        'password' => Hash::make('password123'),
        'akses' => 'inventaris',
    ]);

    $checkout = pemrosesOrder($pegawai->id_pegawai);
    $pegawai->delete();

    expect($pegawai->trashed())->toBeTrue();

    $fresh = Checkout::with('pegawai')->findOrFail($checkout->id_checkout);

    expect($fresh->pegawai)->not->toBeNull()
        ->and($fresh->pegawai->nama_pegawai)->toBe('Raya')
        ->and($fresh->pegawai->trashed())->toBeTrue();
});

it('allows reusing the username of a soft-deleted pegawai', function () {
    Owner::create([
        'username' => 'ownertest',
        'password' => Hash::make('password123'),
    ]);

    $deleted = Pegawai::create([
        'nama_pegawai' => 'Mantan',
        'username_pegawai' => 'sandy1',
        'password' => Hash::make('password123'),
        'akses' => 'pesanan',
    ]);
    $deleted->delete();

    $this->actingAs(Owner::first(), 'owner')
        ->from(route('owner.kpegawai'))
        ->post(route('owner.addpegawai'), [
            'nama_pegawai' => 'Sandy Baru',
            'username_pegawai' => 'sandy1',
            'password' => 'password123',
            'akses' => 'pesanan',
        ])->assertSessionHasNoErrors();

    expect(Pegawai::where('username_pegawai', 'sandy1')->count())->toBe(1)
        ->and(Pegawai::withTrashed()->where('username_pegawai', 'sandy1')->count())->toBe(2);
});

it('hard deletes a diskon so its kode can be reused', function () {
    Owner::create([
        'username' => 'ownerdelete',
        'password' => Hash::make('password123'),
    ]);

    $diskon = Diskon::create([
        'nama_diskon' => 'Ramadan',
        'jumlah_diskon' => 10,
        'target_diskon' => 'barang',
        'kode_diskon' => 'RAMADAN',
        'mulai_diskon' => now()->subDay(),
        'akhir_diskon' => now()->addDay(),
        'status_diskon' => 'aktif',
    ]);

    $this->actingAs(Owner::first(), 'owner')
        ->from(route('owner.kdiskon'))
        ->post(route('owner.deldiskon', $diskon->id_diskon))
        ->assertSessionHasNoErrors();

    expect(Diskon::where('kode_diskon', 'RAMADAN')->count())->toBe(0);

    $this->actingAs(Owner::first(), 'owner')
        ->from(route('owner.adddiskon'))
        ->post(route('owner.adddiskon'), [
            'nama_diskon' => 'Ramadan Baru',
            'jumlah_diskon' => 15,
            'target_diskon' => 'barang',
            'kode_diskon' => 'RAMADAN',
            'mulai_diskon' => now()->toDateString(),
            'akhir_diskon' => now()->addWeek()->toDateString(),
        ])->assertSessionHasNoErrors();

    expect(Diskon::where('kode_diskon', 'RAMADAN')->count())->toBe(1);
});

it('refuses deleting a pegawai that still processes active orders', function () {
    Owner::create([
        'username' => 'ownerblock',
        'password' => Hash::make('password123'),
    ]);

    $pegawai = Pegawai::create([
        'nama_pegawai' => 'Sibuk',
        'username_pegawai' => 'sibuk',
        'password' => Hash::make('password123'),
        'akses' => 'inventaris',
    ]);

    $checkout = pemrosesOrder($pegawai->id_pegawai);
    $checkout->update(['status' => 'paid']);

    $this->actingAs(Owner::first(), 'owner')
        ->from(route('owner.kpegawai'))
        ->post(route('owner.delpegawai', $pegawai->id_pegawai))
        ->assertSessionHasErrors('pegawai');

    expect(Pegawai::where('id_pegawai', $pegawai->id_pegawai)->exists())->toBeTrue();
});

it('deletes a pegawai whose orders are all final', function () {
    Owner::create([
        'username' => 'ownerfinal',
        'password' => Hash::make('password123'),
    ]);

    $pegawai = Pegawai::create([
        'nama_pegawai' => 'Selesai',
        'username_pegawai' => 'selesai',
        'password' => Hash::make('password123'),
        'akses' => 'pesanan',
    ]);

    $checkout = pemrosesOrder($pegawai->id_pegawai);
    $checkout->update(['status' => 'completed']);

    $this->actingAs(Owner::first(), 'owner')
        ->from(route('owner.kpegawai'))
        ->post(route('owner.delpegawai', $pegawai->id_pegawai))
        ->assertSessionHasNoErrors();

    expect(Pegawai::where('id_pegawai', $pegawai->id_pegawai)->exists())->toBeFalse()
        ->and(Pegawai::withTrashed()->where('id_pegawai', $pegawai->id_pegawai)->exists())->toBeTrue();
});
