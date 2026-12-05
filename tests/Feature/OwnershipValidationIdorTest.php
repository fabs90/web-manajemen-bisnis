<?php

use App\Models\Barang;
use App\Models\Faktur\FakturPenjualan;
use App\Models\JenisPembayaran;
use App\Models\JournalEntry;
use App\Models\JournalItem;
use App\Models\PaketDiskon;
use App\Models\Pelanggan;
use App\Models\SPB\SuratPengirimanBarang;
use App\Models\SPB\SuratPengirimanBarangDetail;
use App\Models\SPP\SuratPesananPembelian;
use App\Models\SPP\SuratPesananPembelianDetail;
use App\Models\SPP\SuratPesananPenjualan;
use App\Models\SPP\SuratPesananPenjualanDetail;
use App\Models\User;
use Database\Seeders\DefaultAccountSeeder;

beforeEach(function () {
    $this->userA = User::factory()->create([
        'email' => 'tenant_a@example.com',
        'role' => 'ukm',
        'is_verified' => true,
        'alamat' => 'Jl. Tenant A No. 1',
        'nomor_telepon' => '081111111111',
    ]);

    $this->userB = User::factory()->create([
        'email' => 'tenant_b@example.com',
        'role' => 'ukm',
        'is_verified' => true,
        'alamat' => 'Jl. Tenant B No. 2',
        'nomor_telepon' => '082222222222',
    ]);

    DefaultAccountSeeder::seedForUser($this->userA->id);
    DefaultAccountSeeder::seedForUser($this->userB->id);

    $this->barangB = Barang::create([
        'user_id' => $this->userB->id,
        'kode_barang' => 'BRG-B-001',
        'nama' => 'Barang Rahasia B',
        'satuan' => 'Pcs',
        'harga_beli_per_kemas' => 10000,
        'harga_beli_per_unit' => 10000,
        'harga_jual_per_unit' => 15000,
        'jumlah_unit_per_kemasan' => 1,
        'jumlah_max' => 100,
        'jumlah_min' => 5,
    ]);

    $this->debiturB = Pelanggan::create([
        'user_id' => $this->userB->id,
        'nama' => 'Debitur Rahasia B',
        'jenis' => 'debitur',
        'alamat' => 'Jl. Debitur B',
        'kontak' => '083333333333',
    ]);

    $this->krediturB = Pelanggan::create([
        'user_id' => $this->userB->id,
        'nama' => 'Kreditur Rahasia B',
        'jenis' => 'kreditur',
        'alamat' => 'Jl. Kreditur B',
        'kontak' => '084444444444',
    ]);
});

test('tenant cannot access or mutate another tenants resources via URL identifiers', function () {
    // 1. Kartu Gudang store with another tenant's barang_id in URL
    $this->actingAs($this->userA)
        ->post(route('kartu-gudang.store', $this->barangB->id), [
            'tanggal' => now()->format('Y-m-d'),
            'uraian' => 'Stok Masuk Ilegal',
            'diterima' => 10,
            'dikeluarkan' => 0,
        ])
        ->assertNotFound();

    $this->assertDatabaseMissing('kartu_gudang', [
        'barang_id' => $this->barangB->id,
        'user_id' => $this->userA->id,
    ]);

    // 2. Pernyataan Piutang PDF with another tenant's pelangganId in URL
    $this->actingAs($this->userA)
        ->get(route('administrasi.pernyataan-piutang.generatePdf', $this->debiturB->id))
        ->assertNotFound();

    // 3. Debitur destroy with another tenant's pelanggan in URL
    $this->actingAs($this->userA)
        ->delete(route('debitur-kreditur.destroy', $this->debiturB->id))
        ->assertNotFound();

    $this->assertDatabaseHas('pelanggan', ['id' => $this->debiturB->id]);

    // 4. Pengeluaran destroyHutang with another tenant's journal item ID in URL
    $utangAccountB = $this->userB->accounts()->where('code', '2101')->first();
    $entryB = JournalEntry::create([
        'user_id' => $this->userB->id,
        'reference_number' => 'EXP-B-001',
        'date' => now()->format('Y-m-d'),
        'description' => 'Hutang Tenant B',
        'transaction_type' => 'pengeluaran',
    ]);
    $itemB = JournalItem::create([
        'user_id' => $this->userB->id,
        'journal_entry_id' => $entryB->id,
        'account_id' => $utangAccountB->id,
        'debit' => 0,
        'credit' => 50000,
        'sub_ledger_type' => Pelanggan::class,
        'sub_ledger_id' => $this->krediturB->id,
    ]);

    $this->actingAs($this->userA)
        ->delete(route('keuangan.hutang.destroy', $itemB->id))
        ->assertNotFound();

    $this->assertDatabaseHas('journal_items', ['id' => $itemB->id]);
});

test('tenant cannot reference another tenants records in keuangan and master data requests', function () {
    // 1. Paket Diskon with another tenant's barang_id
    $this->actingAs($this->userA)
        ->post(route('keuangan.paket-diskon.store'), [
            'nama_paket' => 'Diskon Ilegal',
            'jenis_diskon' => 'nominal',
            'nilai_diskon' => 5000,
            'barang_id' => $this->barangB->id,
        ])
        ->assertSessionHasErrors(['barang_id']);

    // 2. Kasir with another tenant's id_barang_terjual[] and paket_diskon_id
    $jenisPembayaran = JenisPembayaran::firstOrCreate(['nama' => 'Tunai']);
    $paketB = PaketDiskon::create([
        'user_id' => $this->userB->id,
        'nama_paket' => 'Paket B',
        'jenis_diskon' => 'nominal',
        'nilai_diskon' => 1000,
        'minimal_pembelian' => 0,
        'is_active' => true,
    ]);

    $this->actingAs($this->userA)
        ->post(route('keuangan.kasir.store'), [
            'jenis_pembayaran_id' => $jenisPembayaran->id,
            'grand_total' => 15000,
            'id_barang_terjual' => [$this->barangB->id],
            'jumlah_barang_dijual' => [1],
            'uang_bayar' => 20000,
            'uang_kembalian' => 5000,
            'paket_diskon_id' => $paketB->id,
        ])
        ->assertSessionHasErrors(['id_barang_terjual.0', 'paket_diskon_id']);

    // 3. Neraca Awal with another tenant's debitur, kreditur, and barang_ids
    $this->actingAs($this->userA)
        ->post(route('laporan-keuangan.neraca-awal.store'), [
            'kas' => 100000,
            'uraian_kas' => 'Kas Awal',
            'piutang' => [[
                'nama' => $this->debiturB->id,
                'jumlah' => 10000,
                'uraian' => 'Piutang',
                'jatuh_tempo_piutang' => now()->addDays(7)->format('Y-m-d'),
            ]],
            'hutang' => [[
                'nama' => $this->krediturB->id,
                'jumlah' => 10000,
                'uraian' => 'Hutang',
                'jatuh_tempo_hutang' => now()->addDays(7)->format('Y-m-d'),
            ]],
            'barang_ids' => [$this->barangB->id],
            'total_persediaan' => 10000,
            'tanah_bangunan' => 0,
            'kendaraan' => 0,
            'meubel_peralatan' => 0,
        ])
        ->assertSessionHasErrors(['piutang.0.nama', 'hutang.0.nama', 'barang_ids.0']);

    // 4. Pendapatan with another tenant's nama_pelanggan and barang_terjual
    $this->actingAs($this->userA)
        ->post(route('keuangan.pendapatan.store'), [
            'uraian_pendapatan' => 'Penjualan Ilegal',
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pendapatan' => 'piutang',
            'jumlah' => 15000,
            'nama_pelanggan' => $this->debiturB->id,
            'barang_terjual' => [$this->barangB->id],
            'jumlah_barang_dijual' => [1],
        ])
        ->assertSessionHasErrors(['nama_pelanggan', 'barang_terjual.0']);

    // 5. Pengeluaran with another tenant's nama_kreditur and barang_dibeli
    $this->actingAs($this->userA)
        ->post(route('keuangan.pengeluaran.store'), [
            'uraian_pengeluaran' => 'Pembelian Ilegal',
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pengeluaran' => 'kredit',
            'jenis_keperluan' => 'membeli_barang',
            'jumlah' => 10000,
            'nama_kreditur' => $this->krediturB->id,
            'barang_dibeli' => [$this->barangB->id],
            'jumlah_barang_dibeli' => [1],
        ])
        ->assertSessionHasErrors(['nama_kreditur', 'barang_dibeli.0']);
});

test('tenant cannot tamper with hidden identifiers in Memo Kredit Pelanggan, Memo Kredit Penjual, and SPB', function () {
    // Setup Tenant B's SPP Penjualan -> SPB -> Faktur
    $sppPenjualanB = SuratPesananPenjualan::create([
        'user_id' => $this->userB->id,
        'pelanggan_id' => $this->debiturB->id,
        'jenis' => 'transaksi_keluar',
        'nomor_pesanan_penjualan' => 'SPP-JUAL-B-001',
        'tanggal_pesanan_penjualan' => now()->format('Y-m-d'),
        'tanggal_kirim_pesanan_penjualan' => now()->addDays(2)->format('Y-m-d'),
        'nama_bagian_pembelian' => 'Admin B',
    ]);

    $sppPenjualanDetailB = SuratPesananPenjualanDetail::create([
        'pesanan_penjualan_id' => $sppPenjualanB->id,
        'barang_id' => $this->barangB->id,
        'nama_barang' => $this->barangB->nama,
        'kuantitas' => 1,
        'harga' => 15000,
        'diskon' => 0,
        'total' => 15000,
    ]);

    $spbB = SuratPengirimanBarang::create([
        'user_id' => $this->userB->id,
        'pesanan_penjualan_id' => $sppPenjualanB->id,
        'nomor_pengiriman_barang' => 'SPB-B-001',
        'tanggal_terima' => now()->format('Y-m-d'),
        'status_pengiriman' => 'dikirim',
        'jenis_pengiriman' => 'Kurir',
        'nama_pengirim' => 'Kurir B',
    ]);

    $spbDetailB = SuratPengirimanBarangDetail::create([
        'spb_id' => $spbB->id,
        'pesanan_penjualan_detail_id' => $sppPenjualanDetailB->id,
        'jumlah_dikirim' => 1,
        'keterangan' => 'Original B',
    ]);

    $fakturB = FakturPenjualan::create([
        'user_id' => $this->userB->id,
        'spb_id' => $spbB->id,
        'kode_faktur' => 'FKT-B-001',
        'tanggal_faktur' => now()->format('Y-m-d'),
    ]);

    // 1. Memo Kredit Pelanggan with Tenant B's hidden faktur_id, pelanggan_id, barang_id[]
    $this->actingAs($this->userA)
        ->post(route('administrasi.memo-kredit.store'), [
            'faktur_id' => $fakturB->id,
            'pelanggan_id' => $this->debiturB->id,
            'nomor_memo' => 'MK-ILEGAL-001',
            'tanggal' => now()->format('Y-m-d'),
            'alasan_pengembalian' => 'Rusak',
            'barang_id' => [$sppPenjualanDetailB->id],
            'jumlah_dikembalikan' => [1],
            'harga' => [15000],
            'total' => [15000],
        ])
        ->assertSessionHasErrors(['faktur_id', 'pelanggan_id', 'barang_id.0']);

    $this->assertDatabaseMissing('memo_kredit', ['nomor_memo' => 'MK-ILEGAL-001']);

    // 2. Memo Kredit Penjual (Retur Pembelian) with Tenant B's hidden spp_id and barang_id[]
    $sppPembelianB = SuratPesananPembelian::create([
        'user_id' => $this->userB->id,
        'supplier_id' => $this->krediturB->id,
        'jenis' => 'transaksi_masuk',
        'nomor_pesanan_pembelian' => 'SPP-BELI-B-001',
        'tanggal_pesanan_pembelian' => now()->format('Y-m-d'),
        'tanggal_kirim_pesanan_pembelian' => now()->addDays(2)->format('Y-m-d'),
        'nama_bagian_pembelian' => 'Admin B',
    ]);

    $sppPembelianDetailB = SuratPesananPembelianDetail::create([
        'spp_id' => $sppPembelianB->id,
        'barang_id' => $this->barangB->id,
        'nama_barang' => $this->barangB->nama,
        'kuantitas' => 1,
        'harga' => 10000,
        'diskon' => 0,
        'total' => 10000,
    ]);

    $this->actingAs($this->userA)
        ->post(route('administrasi.memo-kredit.store-penjual'), [
            'spp_id' => $sppPembelianB->id,
            'nomor_retur' => 'RET-ILEGAL-001',
            'tanggal' => now()->format('Y-m-d'),
            'alasan_pengembalian' => 'Rusak',
            'barang_id' => [$sppPembelianDetailB->id],
            'jumlah_dikembalikan' => [1],
            'harga' => [10000],
            'total' => [10000],
        ])
        ->assertSessionHasErrors(['spp_id', 'barang_id.0']);

    $this->assertDatabaseMissing('retur_pembelian', ['nomor_retur' => 'RET-ILEGAL-001']);

    // 3. SPB store with Tenant B's hidden spp_id and items.*.spp_detail_id
    $this->actingAs($this->userA)
        ->post(route('administrasi.spb.store'), [
            'spp_id' => $sppPenjualanB->id,
            'nomor_pengiriman_barang' => 'SPB-ILEGAL-001',
            'tanggal_pengiriman' => now()->format('Y-m-d'),
            'status_pengiriman' => 'diproses',
            'jenis_pengiriman' => 'Kurir',
            'nama_pengirim' => 'Kurir A',
            'items' => [[
                'spp_detail_id' => $sppPenjualanDetailB->id,
                'jumlah_dikirim' => 1,
            ]],
        ])
        ->assertSessionHasErrors(['spp_id', 'items.0.spp_detail_id']);

    $this->assertDatabaseMissing('surat_pengiriman_barang', ['nomor_pengiriman_barang' => 'SPB-ILEGAL-001']);

    // 4. SPB edit URL IDOR check
    $this->actingAs($this->userA)
        ->get(route('administrasi.spb.edit', $spbB->id))
        ->assertNotFound();

    // 5. SPB update with Tenant A's OWN SPB, but Tenant B's hidden spb_detail_id
    $debiturA = Pelanggan::create([
        'user_id' => $this->userA->id,
        'nama' => 'Debitur A',
        'jenis' => 'debitur',
        'kontak' => '085555555555',
    ]);
    $sppPenjualanA = SuratPesananPenjualan::create([
        'user_id' => $this->userA->id,
        'pelanggan_id' => $debiturA->id,
        'jenis' => 'transaksi_keluar',
        'nomor_pesanan_penjualan' => 'SPP-JUAL-A-001',
        'tanggal_pesanan_penjualan' => now()->format('Y-m-d'),
        'tanggal_kirim_pesanan_penjualan' => now()->addDays(2)->format('Y-m-d'),
        'nama_bagian_pembelian' => 'Admin A',
    ]);
    $sppPenjualanDetailA = SuratPesananPenjualanDetail::create([
        'pesanan_penjualan_id' => $sppPenjualanA->id,
        'nama_barang' => 'Barang A',
        'kuantitas' => 1,
        'harga' => 15000,
        'diskon' => 0,
        'total' => 15000,
    ]);
    $spbA = SuratPengirimanBarang::create([
        'user_id' => $this->userA->id,
        'pesanan_penjualan_id' => $sppPenjualanA->id,
        'nomor_pengiriman_barang' => 'SPB-A-001',
        'tanggal_terima' => now()->format('Y-m-d'),
        'status_pengiriman' => 'diproses',
        'jenis_pengiriman' => 'Kurir',
        'nama_pengirim' => 'Kurir A',
    ]);

    $this->actingAs($this->userA)
        ->put(route('administrasi.spb.update', $spbA->id), [
            'spp_id' => $sppPenjualanA->id,
            'nomor_pengiriman_barang' => 'SPB-A-001',
            'tanggal_pengiriman' => now()->format('Y-m-d'),
            'status_pengiriman' => 'dikirim',
            'jenis_pengiriman' => 'Kurir',
            'nama_pengirim' => 'Kurir A',
            'items' => [[
                'spp_detail_id' => $sppPenjualanDetailA->id,
                'spb_detail_id' => $spbDetailB->id,
                'jumlah_dikirim' => 999,
                'keterangan' => 'HACKED',
            ]],
        ])
        ->assertSessionHasErrors(['items.0.spb_detail_id']);

    expect($spbDetailB->fresh()->jumlah_dikirim)->toBe(1);
    expect($spbDetailB->fresh()->keterangan)->toBe('Original B');
});
