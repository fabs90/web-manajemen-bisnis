<?php

namespace App\Http\Controllers;

use App\Http\Requests\KasirRequest;
use App\Models\Account;
use App\Models\Barang;
use App\Models\JenisPembayaran;
use App\Models\JournalEntry;
use App\Models\KartuGudang;
use App\Models\KasirTransactionLog;
use App\Models\PaketDiskon;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class KasirController extends Controller
{
    public function index()
    {
        $kasirTransactions = KasirTransactionLog::with('journalEntry.kartuGudang.barang')
            ->where('user_id', auth()->id())
            ->orderBy('created_at', 'desc')
            ->get();

        return view('keuangan.kasir.index', compact('kasirTransactions'));
    }

    public function create()
    {
        $jenisPembayaran = JenisPembayaran::select('id', 'nama')->get();
        // Ambil semua barang
        $barang = Barang::with('latestKartuGudang')
            ->where('user_id', auth()->id())
            ->orderBy('nama')
            ->get();

        $paketDiskons = PaketDiskon::where('user_id', auth()->id())
            ->where('is_active', true)
            ->get();

        return view(
            'keuangan.kasir.create',
            compact('barang', 'jenisPembayaran', 'paketDiskons'),
        );
    }

    public function store(KasirRequest $request)
    {
        DB::beginTransaction();
        try {
            $userId = auth()->id();
            $prefix = 'TRX';
            $date = Carbon::now()->format('Ymd');
            $random = strtoupper(Str::random(6));
            $kodeTransaksi = "{$prefix}-{$date}-{$random}";
            $jenisPembayaran = JenisPembayaran::findOrFail($request->jenis_pembayaran_id);
            $namaPembayaran = $jenisPembayaran ? $jenisPembayaran->nama : 'tunai';

            // Ambil akun-akun
            $accounts = Account::where('user_id', $userId)->get()->keyBy('code');

            if (! isset($accounts['1101']) || ! isset($accounts['4101'])) {
                throw new \Exception('Akun Kas Utama (1101) atau Pendapatan Penjualan (4101) tidak ditemukan.');
            }

            // Ambil hasil perhitungan resmi dari KasirRequest (sudah dihitung ulang dari DB, bukan dari client)
            $totals = $request->calculatedTotals();
            $grandTotal = $totals['grand_total'];
            $diskonTotal = $totals['diskon_total'];

            if ($diskonTotal > 0 && ! isset($accounts['4102'])) {
                $accounts['4102'] = $this->ensurePotonganPenjualanAccount($userId);
            }

            // Jurnal Entri
            $entry = JournalEntry::create([
                'user_id' => $userId,
                'reference_number' => $kodeTransaksi,
                'date' => now(),
                'description' => "Penjualan Tunai Kasir: {$kodeTransaksi}",
                'transaction_type' => 'pendapatan_tunai',
            ]);

            // Jurnal Item Debit Kas Utama
            $entry->items()->create([
                'user_id' => $userId,
                'journal_entry_id' => $entry->id,
                'account_id' => $accounts['1101']->id,
                'debit' => $grandTotal,
                'credit' => 0,
            ]);

            // Potongan Penjualan (Debit) jika ada
            if ($diskonTotal > 0) {
                $entry->items()->create([
                    'user_id' => $userId,
                    'journal_entry_id' => $entry->id,
                    'account_id' => $accounts['4102']->id,
                    'debit' => $diskonTotal,
                    'credit' => 0,
                ]);
            }

            // Jurnal Item Credit Pendapatan Penjualan
            $pendapatanTotal = $grandTotal + $diskonTotal;
            $entry->items()->create([
                'user_id' => $userId,
                'journal_entry_id' => $entry->id,
                'account_id' => $accounts['4101']->id,
                'debit' => 0,
                'credit' => $pendapatanTotal,
            ]);

            $receiptItems = [];

            // Insert barang
            if ($request->filled('id_barang_terjual')) {
                foreach ($request->id_barang_terjual as $index => $barangId) {
                    if (! $barangId) {
                        continue;
                    }

                    $detailBarang = Barang::where('id', $barangId)
                        ->where('user_id', auth()->id())
                        ->first();
                    if (! $detailBarang) {
                        throw new \Exception(
                            "Barang dengan ID {$barangId} tidak valid atau bukan milik Anda.",
                        );
                    }

                    $barangItem = KartuGudang::where('barang_id', $barangId)
                        ->where('user_id', auth()->id())
                        ->latest('id')
                        ->first();

                    if (! $barangItem) {
                        throw new \Exception(
                            "Kartu gudang untuk barang ID {$barangId} tidak ditemukan.",
                        );
                    }

                    $saldoSatuanAwal = $barangItem->saldo_persatuan; // 240
                    $saldoKemasanAwal = $barangItem->saldo_perkemasan; // 10
                    $unitPerKemasan = $detailBarang->jumlah_unit_per_kemasan; // 24
                    $jumlahDijual = $request->jumlah_barang_dijual[$index] ?? 0;
                    if ($saldoSatuanAwal < $jumlahDijual) {
                        throw new \Exception(
                            "Saldo barang {$detailBarang->nama} tidak mencukupi. Tersedia: {$saldoSatuanAwal}, Dibutuhkan: {$jumlahDijual}",
                        );
                    }

                    $saldoSatuanBaru = $saldoSatuanAwal - $jumlahDijual;

                    $saldoPerKemasanBaru = $unitPerKemasan > 0
                        ? ceil($saldoSatuanBaru / $unitPerKemasan)
                        : 0;

                    KartuGudang::create([
                        'barang_id' => $barangId,
                        'tanggal' => now(),
                        'diterima' => 0,
                        'dikeluarkan' => $jumlahDijual,
                        'uraian' => 'Pendapatan Kasir Tunai: '.
                            $detailBarang->nama.
                            ' - '.
                            Carbon::now('Asia/Jakarta')->format('d/m/Y H:i'),
                        'saldo_persatuan' => $saldoSatuanBaru,
                        'saldo_perkemasan' => $saldoPerKemasanBaru,
                        'journal_entry_id' => $entry->id,
                        'user_id' => auth()->id(),
                    ]);

                    $receiptItems[] = [
                        'nama' => $detailBarang->nama,
                        'qty' => $jumlahDijual,
                        'harga' => $detailBarang->harga_jual_per_unit,
                        'subtotal' => $jumlahDijual * $detailBarang->harga_jual_per_unit,
                    ];
                }
            }

            $isNonTunai = in_array(strtolower(str_replace([' ', '-'], '_', $namaPembayaran)), ['transfer_bank', 'qris', 'transfer'], true);
            $uangBayar = $isNonTunai ? $grandTotal : (float) $request->uang_bayar;
            $uangKembalian = $isNonTunai ? 0.0 : max(0.0, $uangBayar - $grandTotal);

            // Simpan Log Transaksi Kasir
            KasirTransactionLog::create([
                'user_id' => $userId,
                'journal_entry_id' => $entry->id,
                'uraian' => "Penjualan Kasir - Pembayaran: {$namaPembayaran}",
                'tanggal_transaksi' => now(),
                'bayar' => $uangBayar,
                'kembalian' => $uangKembalian,
                'jumlah' => $grandTotal,
                'diskon' => $diskonTotal,
                'paket_diskon_id' => $request->paket_diskon_id,
            ]);

            DB::commit();

            Cache::forget("dashboard_data_{$userId}");

            $receiptData = [
                'toko' => auth()->user()->name ?: config('app.name', 'Kasir Store'),
                'alamat' => auth()->user()->alamat ?: 'Alamat Toko',
                'no_telp' => auth()->user()->nomor_telepon ?: 'Nomor Telepon',
                'tanggal' => Carbon::now('Asia/Jakarta')->format('d/m/Y H:i'),
                'kode_transaksi' => $kodeTransaksi,
                'jenis_pembayaran' => $namaPembayaran,
                'items' => $receiptItems,
                'subtotal_keseluruhan' => $pendapatanTotal,
                'userId' => $userId,
                'diskon' => $diskonTotal,
                'total' => $grandTotal,
                'bayar' => $uangBayar,
                'kembali' => $uangKembalian,
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error occurred while processing request', [
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Terjadi Error: '.$e->getMessage());
        }

        return redirect()->back()->with('success', 'Transaksi berhasil')->with('receipt', $receiptData);
    }

    public function edit(int $id): View
    {
        $userId = auth()->id();
        $log = KasirTransactionLog::with(['journalEntry.kartuGudang.barang', 'journalEntry.items.account'])
            ->where('user_id', $userId)
            ->findOrFail($id);

        $jenisPembayaran = JenisPembayaran::select('id', 'nama')->get();
        $barang = Barang::with('latestKartuGudang')
            ->where('user_id', $userId)
            ->orderBy('nama')
            ->get();

        $paketDiskons = PaketDiskon::where('user_id', $userId)
            ->where('is_active', true)
            ->get();

        $existingItems = collect();
        $qtyByBarangId = [];
        if ($log->journalEntry && $log->journalEntry->kartuGudang) {
            foreach ($log->journalEntry->kartuGudang as $kg) {
                if ((float) $kg->dikeluarkan <= 0 || ! $kg->barang) {
                    continue;
                }

                $qty = (int) round((float) $kg->dikeluarkan);
                $harga = (float) $kg->barang->harga_jual_per_unit;
                $existingItems->push((object) [
                    'barang_id' => $kg->barang_id,
                    'nama' => $kg->barang->nama,
                    'qty' => $qty,
                    'harga' => $harga,
                    'subtotal' => $qty * $harga,
                ]);
                $qtyByBarangId[$kg->barang_id] = ($qtyByBarangId[$kg->barang_id] ?? 0) + $qty;
            }
        }

        $selectedPaymentName = 'tunai';
        if (str_contains((string) $log->uraian, 'Pembayaran: ')) {
            $parts = explode('Pembayaran: ', (string) $log->uraian);
            $selectedPaymentName = strtolower(trim($parts[1] ?? 'tunai'));
        }

        $selectedJenisPembayaranId = null;
        foreach ($jenisPembayaran as $jp) {
            if (strtolower(trim($jp->nama)) === $selectedPaymentName) {
                $selectedJenisPembayaranId = $jp->id;
                break;
            }
        }

        if ($selectedJenisPembayaranId === null && $jenisPembayaran->isNotEmpty()) {
            $selectedJenisPembayaranId = $jenisPembayaran->first()->id;
        }

        return view(
            'keuangan.kasir.edit',
            compact(
                'log',
                'barang',
                'jenisPembayaran',
                'paketDiskons',
                'existingItems',
                'qtyByBarangId',
                'selectedJenisPembayaranId',
                'selectedPaymentName'
            ),
        );
    }

    public function update(KasirRequest $request, int $id): RedirectResponse
    {
        DB::beginTransaction();
        try {
            $userId = auth()->id();
            $log = KasirTransactionLog::where('user_id', $userId)->findOrFail($id);
            $entry = JournalEntry::where('id', $log->journal_entry_id)
                ->where('user_id', $userId)
                ->firstOrFail();

            $jenisPembayaran = JenisPembayaran::findOrFail($request->jenis_pembayaran_id);
            $namaPembayaran = $jenisPembayaran ? $jenisPembayaran->nama : 'tunai';

            $accounts = Account::where('user_id', $userId)->get()->keyBy('code');

            if (! isset($accounts['1101']) || ! isset($accounts['4101'])) {
                throw new \Exception('Akun Kas Utama (1101) atau Pendapatan Penjualan (4101) tidak ditemukan.');
            }

            // Ambil hasil perhitungan resmi dari KasirRequest (sudah dihitung ulang dari DB, bukan dari client)
            $totals = $request->calculatedTotals();
            $grandTotal = $totals['grand_total'];
            $diskonTotal = $totals['diskon_total'];

            if ($diskonTotal > 0 && ! isset($accounts['4102'])) {
                $accounts['4102'] = $this->ensurePotonganPenjualanAccount($userId);
            }

            $oldKartuGudangs = KartuGudang::where('journal_entry_id', $entry->id)->get();
            $affectedBarangIds = $oldKartuGudangs->pluck('barang_id')->unique()->values();

            KartuGudang::where('journal_entry_id', $entry->id)->delete();
            foreach ($affectedBarangIds as $barangId) {
                KartuGudang::recalculateBalances((int) $barangId);
            }

            $entry->items()->delete();

            $entry->items()->create([
                'user_id' => $userId,
                'journal_entry_id' => $entry->id,
                'account_id' => $accounts['1101']->id,
                'debit' => $grandTotal,
                'credit' => 0,
            ]);

            if ($diskonTotal > 0) {
                $entry->items()->create([
                    'user_id' => $userId,
                    'journal_entry_id' => $entry->id,
                    'account_id' => $accounts['4102']->id,
                    'debit' => $diskonTotal,
                    'credit' => 0,
                ]);
            }

            $pendapatanTotal = $grandTotal + $diskonTotal;
            $entry->items()->create([
                'user_id' => $userId,
                'journal_entry_id' => $entry->id,
                'account_id' => $accounts['4101']->id,
                'debit' => 0,
                'credit' => $pendapatanTotal,
            ]);

            if ($request->filled('id_barang_terjual')) {
                foreach ($request->id_barang_terjual as $index => $barangId) {
                    if (! $barangId) {
                        continue;
                    }

                    $detailBarang = Barang::where('id', $barangId)
                        ->where('user_id', $userId)
                        ->first();
                    if (! $detailBarang) {
                        throw new \Exception(
                            "Barang dengan ID {$barangId} tidak valid atau bukan milik Anda.",
                        );
                    }

                    $barangItem = KartuGudang::where('barang_id', $barangId)
                        ->where('user_id', $userId)
                        ->latest('id')
                        ->first();

                    if (! $barangItem) {
                        throw new \Exception(
                            "Kartu gudang untuk barang ID {$barangId} tidak ditemukan.",
                        );
                    }

                    $saldoSatuanAwal = $barangItem->saldo_persatuan;
                    $unitPerKemasan = $detailBarang->jumlah_unit_per_kemasan;
                    $jumlahDijual = $request->jumlah_barang_dijual[$index] ?? 0;

                    if ($saldoSatuanAwal < $jumlahDijual) {
                        throw new \Exception(
                            "Saldo barang {$detailBarang->nama} tidak mencukupi. Tersedia: {$saldoSatuanAwal}, Dibutuhkan: {$jumlahDijual}",
                        );
                    }

                    $saldoSatuanBaru = $saldoSatuanAwal - $jumlahDijual;
                    $saldoPerKemasanBaru = $unitPerKemasan > 0
                        ? ceil($saldoSatuanBaru / $unitPerKemasan)
                        : 0;

                    KartuGudang::create([
                        'barang_id' => $barangId,
                        'tanggal' => $entry->date ?? now(),
                        'diterima' => 0,
                        'dikeluarkan' => $jumlahDijual,
                        'uraian' => 'Pendapatan Kasir Tunai: '.
                            $detailBarang->nama.
                            ' - '.
                            Carbon::now('Asia/Jakarta')->format('d/m/Y H:i'),
                        'saldo_persatuan' => $saldoSatuanBaru,
                        'saldo_perkemasan' => $saldoPerKemasanBaru,
                        'journal_entry_id' => $entry->id,
                        'user_id' => $userId,
                    ]);

                    if (! $affectedBarangIds->contains($barangId)) {
                        $affectedBarangIds->push($barangId);
                    }
                }
            }

            foreach ($affectedBarangIds as $barangId) {
                KartuGudang::recalculateBalances((int) $barangId);
            }

            $isNonTunai = in_array(strtolower(str_replace([' ', '-'], '_', $namaPembayaran)), ['transfer_bank', 'qris', 'transfer'], true);
            $uangBayar = $isNonTunai ? $grandTotal : (float) $request->uang_bayar;
            $uangKembalian = $isNonTunai ? 0.0 : max(0.0, $uangBayar - $grandTotal);

            $log->update([
                'uraian' => "Penjualan Kasir - Pembayaran: {$namaPembayaran}",
                'bayar' => $uangBayar,
                'kembalian' => $uangKembalian,
                'jumlah' => $grandTotal,
                'diskon' => $diskonTotal,
                'paket_diskon_id' => $request->paket_diskon_id,
            ]);

            $entry->touch();

            DB::commit();

            Cache::forget("dashboard_data_{$userId}");

            return redirect()
                ->route('keuangan.kasir.index')
                ->with('success', 'Transaksi kasir berhasil diperbarui.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error occurred while updating kasir transaction', [
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Terjadi Error: '.$e->getMessage());
        }
    }

    public function destroy($id)
    {
        DB::beginTransaction();
        try {
            $log = KasirTransactionLog::where('user_id', auth()->id())->findOrFail($id);
            $journalEntryId = $log->journal_entry_id;

            if ($journalEntryId) {
                $affectedBarangIds = KartuGudang::where('journal_entry_id', $journalEntryId)
                    ->pluck('barang_id')
                    ->unique();

                // Hapus kartu gudang terkait
                KartuGudang::where('journal_entry_id', $journalEntryId)->delete();
                // Hapus jurnal entry (ini akan men-cascade hapus ke journal_items dan kasir_transaction_logs)
                $journalEntry = JournalEntry::find($journalEntryId);
                if ($journalEntry) {
                    $journalEntry->delete();
                } else {
                    $log->delete();
                }

                foreach ($affectedBarangIds as $barangId) {
                    KartuGudang::recalculateBalances((int) $barangId);
                }
            } else {
                $log->delete();
            }

            DB::commit();

            return redirect()
                ->back()
                ->with('success', 'Hapus transaksi berhasil');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error occurred while deleting transaction', [
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Terjadi Error: '.$e->getMessage());
        }
    }

    private function ensurePotonganPenjualanAccount(int $userId): Account
    {
        return Account::firstOrCreate([
            'user_id' => $userId,
            'code' => '4102',
        ], [
            'name' => 'Potongan Penjualan',
            'category' => 'revenue',
            'normal_balance' => 'debit',
        ]);
    }
}
