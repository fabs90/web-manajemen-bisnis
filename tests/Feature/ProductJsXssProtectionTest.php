<?php

use App\Models\Barang;
use App\Models\KartuGudang;
use App\Models\Pelanggan;
use App\Models\SPP\SuratPesananPembelian;
use App\Models\SPP\SuratPesananPembelianDetail;
use App\Models\SPP\SuratPesananPenjualan;
use App\Models\SPP\SuratPesananPenjualanDetail;
use App\Models\User;
use App\Support\ProductNameSanitizer;

beforeEach(function () {
    $this->user = User::factory()->create([
        'email' => 'xss_product_test@test.com',
        'alamat' => 'Jl. Keamanan Produk No. 1',
        'nomor_telepon' => '081234567890',
        'is_verified' => 1,
        'role' => 'pengusaha',
    ]);
});

function extractInlineScripts(string $html): string
{
    preg_match_all('/<script\b(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/is', $html, $matches);

    return implode("\n", $matches[1] ?? []);
}

dataset('dangerousProductNames', [
    'template literal expression' => [
        'Produk ${alert(1)} `backtick`',
        'Produk ${alert(1)} `backtick`',
    ],
    'single and double quotes' => [
        'Baut 2" & Mur \'M6\'',
        'Baut 2\\\\u0022 \\\\u0026 Mur \\\\u0027M6\\\\u0027',
    ],
    'html and script tags' => [
        '<img src=x onerror=alert(1)><script>alert("xss")</script>',
        '\\\\u003Cimg src=x onerror=alert(1)\\\\u003E\\\\u003Cscript\\\\u003Ealert(\\\\u0022xss\\\\u0022)\\\\u003C\\\\\\/script\\\\u003E',
    ],
]);

it('safely encodes product names as JS JSON and renders via DOM API across product-list views', function (string $productName, string $expectedJsonFragment) {
    $barang = Barang::create([
        'user_id' => $this->user->id,
        'kode_barang' => 'XSS-001',
        'nama' => $productName,
        'jumlah_max' => 100,
        'jumlah_min' => 10,
        'jumlah_unit_per_kemasan' => 10,
        'harga_beli_per_kemas' => 50000,
        'harga_beli_per_unit' => 5000,
        'harga_jual_per_unit' => 7000,
    ]);

    KartuGudang::create([
        'user_id' => $this->user->id,
        'barang_id' => $barang->id,
        'tanggal' => now()->toDateString(),
        'uraian' => 'Stok awal rendah',
        'diterima' => 10,
        'dikeluarkan' => 0,
        'saldo_perkemasan' => 1,
        'saldo_persatuan' => 10,
    ]);

    $routes = [
        route('keuangan.pendapatan.create'),
        route('keuangan.pengeluaran.create'),
        route('administrasi.spp.create'),
        route('administrasi.spb.spp-pelanggan.create'),
        route('laporan-keuangan.neraca-awal.create'),
        route('dashboard'),
    ];

    foreach ($routes as $url) {
        $response = $this->actingAs($this->user)->get($url);
        $response->assertSuccessful();

        $inlineScripts = extractInlineScripts($response->getContent());

        expect($inlineScripts)
            ->toContain('JSON.parse(')
            ->toContain('document.createElement(')
            ->toContain('.textContent')
            ->not->toContain('<img src=x onerror=alert(1)>')
            ->not->toContain('<script>alert("xss")</script>');

        expect($inlineScripts)->toContain($expectedJsonFragment);
    }
})->with('dangerousProductNames');

it('uses DOM API instead of innerHTML for SPB, faktur penjualan, and kasir product rendering', function () {
    $spbResponse = $this->actingAs($this->user)->get(route('administrasi.spb.create'));
    $spbResponse->assertSuccessful();
    $spbScripts = extractInlineScripts($spbResponse->getContent());
    expect($spbScripts)
        ->toContain('document.createElement(')
        ->toContain('spanNama.textContent')
        ->not->toContain("document.getElementById('tabel-barang').innerHTML");

    $fakturResponse = $this->actingAs($this->user)->get(route('administrasi.faktur-penjualan.create'));
    $fakturResponse->assertSuccessful();
    $fakturScripts = extractInlineScripts($fakturResponse->getContent());
    expect($fakturScripts)
        ->toContain('document.createElement(')
        ->toContain('tdNama.textContent')
        ->not->toContain("document.getElementById('tabel-faktur').innerHTML");

    $kasirJs = file_get_contents(public_path('js/kasir.js'));
    expect($kasirJs)
        ->toContain('document.createElement(\'tr\')')
        ->toContain('namaSpan.textContent = nama')
        ->not->toContain('keranjangTable.insertAdjacentHTML');
});

it('cleans legacy product records containing HTML markup while preserving quotes and template expressions', function () {
    $dirtyBarang = Barang::create([
        'user_id' => $this->user->id,
        'kode_barang' => 'CLN-001',
        'nama' => '<b>Kopi</b> <script>alert(1)</script><img src=x onerror=alert(1)>',
        'jumlah_max' => 50,
        'jumlah_min' => 5,
        'jumlah_unit_per_kemasan' => 10,
        'harga_beli_per_kemas' => 100000,
        'harga_beli_per_unit' => 10000,
        'harga_jual_per_unit' => 12000,
    ]);

    $scriptOnlyBarang = Barang::create([
        'user_id' => $this->user->id,
        'kode_barang' => 'CLN-002',
        'nama' => '<script>alert("xss")</script>',
        'jumlah_max' => 50,
        'jumlah_min' => 5,
        'jumlah_unit_per_kemasan' => 10,
        'harga_beli_per_kemas' => 100000,
        'harga_beli_per_unit' => 10000,
        'harga_jual_per_unit' => 12000,
    ]);

    $quotesAndExprBarang = Barang::create([
        'user_id' => $this->user->id,
        'kode_barang' => 'CLN-003',
        'nama' => 'Baut 2" \'M6\' ${promo}',
        'jumlah_max' => 50,
        'jumlah_min' => 5,
        'jumlah_unit_per_kemasan' => 10,
        'harga_beli_per_kemas' => 100000,
        'harga_beli_per_unit' => 10000,
        'harga_jual_per_unit' => 12000,
    ]);

    $pelanggan = Pelanggan::create([
        'user_id' => $this->user->id,
        'nama' => 'Pelanggan Uji',
        'alamat' => 'Jl. Pelanggan No. 1',
        'kontak' => '081234567891',
        'email' => 'pelanggan@test.com',
        'jenis' => 'debitur',
    ]);

    $sppBeli = SuratPesananPembelian::create([
        'user_id' => $this->user->id,
        'supplier_id' => $pelanggan->id,
        'nomor_pesanan_pembelian' => 'SPP-CLN-001',
        'tanggal_pesanan_pembelian' => now()->toDateString(),
        'tanggal_kirim_pesanan_pembelian' => now()->toDateString(),
        'nama_bagian_pembelian' => 'Admin Pembelian',
    ]);

    $sppBeliDetail = SuratPesananPembelianDetail::create([
        'spp_id' => $sppBeli->id,
        'barang_id' => $dirtyBarang->id,
        'nama_barang' => '<i>Teh</i><svg onload=alert(1)>',
        'kuantitas' => 1,
        'harga' => 10000,
        'diskon' => 0,
        'total' => 10000,
    ]);

    $sppJual = SuratPesananPenjualan::create([
        'user_id' => $this->user->id,
        'pelanggan_id' => $pelanggan->id,
        'nomor_pesanan_penjualan' => 'SPPJ-CLN-001',
        'tanggal_pesanan_penjualan' => now()->toDateString(),
        'tanggal_kirim_pesanan_penjualan' => now()->toDateString(),
        'nama_bagian_pembelian' => 'Admin Penjualan',
    ]);

    $sppJualDetail = SuratPesananPenjualanDetail::create([
        'pesanan_penjualan_id' => $sppJual->id,
        'barang_id' => $dirtyBarang->id,
        'nama_barang' => '<b>Gula</b> <script>evil()</script>',
        'kuantitas' => 1,
        'harga' => 12000,
        'diskon' => 0,
        'total' => 12000,
    ]);

    $this->artisan('barang:clean-markup')->assertSuccessful();

    expect($dirtyBarang->fresh()->nama)->toBe('Kopi');
    expect($scriptOnlyBarang->fresh()->nama)->toBe('Barang #'.$scriptOnlyBarang->id);
    expect($quotesAndExprBarang->fresh()->nama)->toBe('Baut 2" \'M6\' ${promo}');
    expect($sppBeliDetail->fresh()->nama_barang)->toBe('Teh');
    expect($sppJualDetail->fresh()->nama_barang)->toBe('Gula');

    expect(ProductNameSanitizer::hasMarkup('Baut 2" \'M6\' ${promo}'))->toBeFalse();
    expect(ProductNameSanitizer::hasMarkup('<img src=x onerror=alert(1)>'))->toBeTrue();
});
