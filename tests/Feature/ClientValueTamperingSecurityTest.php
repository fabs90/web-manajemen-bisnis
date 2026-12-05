<?php

use App\Models\Account;
use App\Models\Barang;
use App\Models\JenisPembayaran;
use App\Models\JournalEntry;
use App\Models\JournalItem;
use App\Models\KartuGudang;
use App\Models\KasirTransactionLog;
use App\Models\PaketDiskon;
use App\Models\User;
use Database\Seeders\DefaultAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create([
        'role' => 'ukm',
        'is_verified' => true,
        'alamat' => 'Jl. Keamanan No. 1',
        'nomor_telepon' => '081234567890',
    ]);

    DefaultAccountSeeder::seedForUser($this->user->id);

    $this->tunai = JenisPembayaran::create(['nama' => 'tunai']);
    $this->qris = JenisPembayaran::create(['nama' => 'qris']);

    $this->barang = Barang::create([
        'user_id' => $this->user->id,
        'kode_barang' => 'BRG-SEC-01',
        'nama' => 'Barang Aman',
        'jumlah_max' => 100,
        'jumlah_min' => 1,
        'jumlah_unit_per_kemasan' => 10,
        'harga_beli_per_kemas' => 400000,
        'harga_beli_per_unit' => 40000,
        'harga_jual_per_unit' => 50000,
    ]);

    KartuGudang::create([
        'barang_id' => $this->barang->id,
        'user_id' => $this->user->id,
        'tanggal' => now()->format('Y-m-d'),
        'uraian' => 'Stok Awal',
        'diterima' => 10,
        'dikeluarkan' => 0,
        'saldo_persatuan' => 10,
        'saldo_perkemasan' => 1,
    ]);
});

test('kasir rejects manipulated grand_total and diskon_total from client', function () {
    // 2 * 50.000 = 100.000, attacker sends grand_total = 1000
    $this->actingAs($this->user)
        ->post(route('keuangan.kasir.store'), [
            'jenis_pembayaran_id' => $this->tunai->id,
            'id_barang_terjual' => [$this->barang->id],
            'jumlah_barang_dijual' => [2],
            'grand_total' => 1000,
            'uang_bayar' => 1000,
            'uang_kembalian' => 0,
        ])
        ->assertSessionHasErrors(['uang_bayar']);

    // Even if uang_bayar is sufficient or non-tunai, tampered grand_total is rejected
    $this->actingAs($this->user)
        ->post(route('keuangan.kasir.store'), [
            'jenis_pembayaran_id' => $this->qris->id,
            'id_barang_terjual' => [$this->barang->id],
            'jumlah_barang_dijual' => [2],
            'grand_total' => 1000,
        ])
        ->assertSessionHasErrors(['grand_total']);

    // Tampered diskon_total without paket_diskon_id is rejected
    $this->actingAs($this->user)
        ->post(route('keuangan.kasir.store'), [
            'jenis_pembayaran_id' => $this->qris->id,
            'id_barang_terjual' => [$this->barang->id],
            'jumlah_barang_dijual' => [2],
            'diskon_total' => 90000,
        ])
        ->assertSessionHasErrors(['diskon_total']);

    expect(KasirTransactionLog::where('user_id', $this->user->id)->count())->toBe(0);
});

test('kasir calculates grand_total, diskon_total, and uang_kembalian on server without hidden client fields', function () {
    $paketDiskon = PaketDiskon::create([
        'user_id' => $this->user->id,
        'nama_paket' => 'Diskon 10%',
        'jenis_diskon' => 'persentase',
        'nilai_diskon' => 10,
        'minimal_pembelian' => 50000,
        'is_active' => true,
    ]);

    // 2 * 50.000 = 100.000, diskon 10% = 10.000, grand_total = 90.000
    $this->actingAs($this->user)
        ->post(route('keuangan.kasir.store'), [
            'jenis_pembayaran_id' => $this->tunai->id,
            'id_barang_terjual' => [$this->barang->id],
            'jumlah_barang_dijual' => [2],
            'paket_diskon_id' => $paketDiskon->id,
            'uang_bayar' => 100000,
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Transaksi berhasil');

    $log = KasirTransactionLog::where('user_id', $this->user->id)->latest('id')->firstOrFail();
    expect((float) $log->jumlah)->toBe(90000.0)
        ->and((float) $log->diskon)->toBe(10000.0)
        ->and((float) $log->bayar)->toBe(100000.0)
        ->and((float) $log->kembalian)->toBe(10000.0);

    $kasAccount = Account::where('user_id', $this->user->id)->where('code', '1101')->firstOrFail();
    $diskonAccount = Account::where('user_id', $this->user->id)->where('code', '4102')->firstOrFail();
    $pendapatanAccount = Account::where('user_id', $this->user->id)->where('code', '4101')->firstOrFail();

    expect((float) JournalItem::where('journal_entry_id', $log->journal_entry_id)->where('account_id', $kasAccount->id)->sum('debit'))->toBe(90000.0)
        ->and((float) JournalItem::where('journal_entry_id', $log->journal_entry_id)->where('account_id', $diskonAccount->id)->sum('debit'))->toBe(10000.0)
        ->and((float) JournalItem::where('journal_entry_id', $log->journal_entry_id)->where('account_id', $pendapatanAccount->id)->sum('credit'))->toBe(100000.0);
});

test('neraca awal rejects manipulated total_persediaan hidden field', function () {
    // Actual inventory: 10 * 40.000 = 400.000, attacker sends total_persediaan = 999999999
    $this->actingAs($this->user)
        ->post(route('laporan-keuangan.neraca-awal.store'), [
            'kas' => 1000000,
            'uraian_kas' => 'Saldo Awal',
            'barang_ids' => [$this->barang->id],
            'total_persediaan' => 999999999,
            'tanah_bangunan' => 0,
            'kendaraan' => 0,
            'meubel_peralatan' => 0,
            'tidak_ada_piutang' => '1',
            'tidak_ada_hutang' => '1',
        ])
        ->assertSessionHasErrors(['total_persediaan']);

    expect(JournalEntry::where('user_id', $this->user->id)->where('transaction_type', 'neraca_awal')->count())->toBe(0);
});

test('neraca awal calculates total_persediaan strictly on server when hidden field is omitted', function () {
    // Actual inventory: 10 * 40.000 = 400.000
    $this->actingAs($this->user)
        ->post(route('laporan-keuangan.neraca-awal.store'), [
            'kas' => 1000000,
            'uraian_kas' => 'Saldo Awal',
            'barang_ids' => [$this->barang->id],
            'tanah_bangunan' => 0,
            'kendaraan' => 0,
            'meubel_peralatan' => 0,
            'tidak_ada_piutang' => '1',
            'tidak_ada_hutang' => '1',
        ])
        ->assertRedirect(route('laporan-keuangan.neraca-awal.index'))
        ->assertSessionHasNoErrors();

    $entry = JournalEntry::where('user_id', $this->user->id)
        ->where('transaction_type', 'neraca_awal')
        ->firstOrFail();

    $persediaanAccount = Account::where('user_id', $this->user->id)->where('code', '1105')->firstOrFail();
    $modalAccount = Account::where('user_id', $this->user->id)->where('code', '3100')->firstOrFail();

    expect((float) JournalItem::where('journal_entry_id', $entry->id)->where('account_id', $persediaanAccount->id)->sum('debit'))->toBe(400000.0)
        ->and((float) JournalItem::where('journal_entry_id', $entry->id)->where('account_id', $modalAccount->id)->sum('credit'))->toBe(1400000.0);
});
