<?php

namespace App\Http\Controllers;

use App\Http\Requests\NeracaAwalRequest;
use App\Models\Account;
use App\Models\Barang;
use App\Models\JournalEntry;
use App\Models\JournalItem;
use App\Models\KartuGudang;
use App\Models\Pelanggan;
use App\Rules\AccountingAmount;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class NeracaAwalController extends Controller
{
    public function index()
    {
        $userId = Auth::id();
        // Tampilkan daftar Jurnal Entry yang bertipe 'neraca_awal'
        $entries = JournalEntry::where('user_id', $userId)
            ->where('transaction_type', 'neraca_awal')
            ->latest('date')
            ->get();

        return view('keuangan.neraca-awal.list', compact('entries'));
    }

    public function create()
    {
        $userId = Auth::id();
        $user = Auth::user()->name;
        $userRole = Auth::user()?->role ?? 'ukm';
        $debitur = Pelanggan::where('user_id', $userId)
            ->where('jenis', 'debitur')
            ->get();
        $kreditur = Pelanggan::where('user_id', $userId)
            ->where('jenis', 'kreditur')
            ->get();
        $barang = Barang::where('user_id', $userId)
            ->with('kartuGudang')
            ->get()
            ->each(function (Barang $b) use ($userRole) {
                $b->setAttribute('saldo_akhir', $b->getSaldoAkhir());
                $b->setAttribute('harga_persediaan', $b->hargaPersediaan($userRole));
                $b->setAttribute('nilai_persediaan', $b->nilaiPersediaan($userRole));
            });
        $kartuGudang = KartuGudang::where('user_id', $userId)
            ->latest()
            ->get();

        return view(
            'keuangan.neraca-awal.create',
            compact('user', 'debitur', 'barang', 'kartuGudang', 'kreditur'),
        );
    }

    public function store(NeracaAwalRequest $request)
    {
        $validated = $request->validated();
        $userId = Auth::id();
        $scale = AccountingAmount::SCALE;
        DB::beginTransaction();

        try {
            // 1. Ambil Akun-Akun yang diperlukan
            $accounts = Account::where('user_id', $userId)->get()->keyBy('code');

            // 2. Hitung total hutang & piutang dengan presisi desimal tetap
            $kas = AccountingAmount::normalize($validated['kas']);
            $tanahBangunan = AccountingAmount::normalize($validated['tanah_bangunan'] ?? 0);
            $kendaraan = AccountingAmount::normalize($validated['kendaraan'] ?? 0);
            $meubelPeralatan = AccountingAmount::normalize($validated['meubel_peralatan'] ?? 0);

            $totalHutang = '0.00';
            foreach ($validated['hutang'] ?? [] as $h) {
                $totalHutang = bcadd($totalHutang, AccountingAmount::normalize($h['jumlah']), $scale);
            }

            $totalPiutang = '0.00';
            foreach ($validated['piutang'] ?? [] as $p) {
                $totalPiutang = bcadd($totalPiutang, AccountingAmount::normalize($p['jumlah']), $scale);
            }

            // 3. Hitung total persediaan langsung dari database via NeracaAwalRequest (abaikan input client)
            $totalPersediaan = $request->calculatedTotalPersediaanDecimal();

            $totalDebit = '0.00';
            foreach ([$kas, $totalPiutang, $totalPersediaan, $tanahBangunan, $kendaraan, $meubelPeralatan] as $component) {
                $totalDebit = bcadd($totalDebit, $component, $scale);
            }

            $modal = bcsub($totalDebit, $totalHutang, $scale);

            // 3. Simpan Header Jurnal
            $entry = JournalEntry::create([
                'user_id' => $userId,
                'reference_number' => 'NA-'.now()->format('YmdHis'),
                'date' => now(),
                'description' => 'Saldo Awal - Neraca Awal',
                'transaction_type' => 'neraca_awal',
            ]);

            // 4. Simpan Detail Jurnal (Journal Items)

            // A. Kas Utama (1101)
            if (bccomp($kas, '0.00', $scale) > 0) {
                $accounts['1101']->update(['opening_balance' => $kas]);
                JournalItem::create([
                    'user_id' => $userId,
                    'journal_entry_id' => $entry->id,
                    'account_id' => $accounts['1101']->id,
                    'debit' => $kas,
                    'credit' => 0,
                ]);
            }

            // B. Piutang Usaha (1104) - Per Pelanggan
            if (! empty($validated['piutang']) && ! $request->boolean('tidak_ada_piutang')) {
                $accounts['1104']->update(['opening_balance' => $totalPiutang]);
                foreach ($validated['piutang'] as $p) {
                    $jumlahPiutang = AccountingAmount::normalize($p['jumlah']);
                    if (bccomp($jumlahPiutang, '0.00', $scale) > 0) {
                        JournalItem::create([
                            'user_id' => $userId,
                            'journal_entry_id' => $entry->id,
                            'account_id' => $accounts['1104']->id,
                            'sub_ledger_type' => Pelanggan::class,
                            'sub_ledger_id' => $p['nama'], // 'nama' di form adalah ID pelanggan
                            'debit' => $jumlahPiutang,
                            'credit' => 0,
                        ]);
                    }
                }
            }

            // C. Persediaan Barang Dagang (1105)
            if (bccomp($totalPersediaan, '0.00', $scale) > 0) {
                $accounts['1105']->update(['opening_balance' => $totalPersediaan]);
                JournalItem::create([
                    'user_id' => $userId,
                    'journal_entry_id' => $entry->id,
                    'account_id' => $accounts['1105']->id,
                    'debit' => $totalPersediaan,
                    'credit' => 0,
                ]);

                // Link Kartu Gudang yang dipilih ke Journal Entry ini
                if (! empty($validated['barang_ids'])) {
                    KartuGudang::whereIn('barang_id', $validated['barang_ids'])
                        ->where('user_id', $userId)
                        ->update(['journal_entry_id' => $entry->id]);
                }
            }

            // D. Aset Tetap
            $fixedAssets = [
                '1203' => $tanahBangunan,
                '1202' => $kendaraan,
                '1201' => $meubelPeralatan,
            ];

            foreach ($fixedAssets as $code => $amount) {
                if (bccomp($amount, '0.00', $scale) > 0) {
                    $accounts[$code]->update(['opening_balance' => $amount]);
                    JournalItem::create([
                        'user_id' => $userId,
                        'journal_entry_id' => $entry->id,
                        'account_id' => $accounts[$code]->id,
                        'debit' => $amount,
                        'credit' => 0,
                    ]);
                }
            }

            // E. Utang Usaha (2101) - Per Pelanggan/Supplier
            if (! empty($validated['hutang']) && ! $request->boolean('tidak_ada_hutang')) {
                $accounts['2101']->update(['opening_balance' => $totalHutang]);
                foreach ($validated['hutang'] as $h) {
                    $jumlahHutang = AccountingAmount::normalize($h['jumlah']);
                    if (bccomp($jumlahHutang, '0.00', $scale) > 0) {
                        JournalItem::create([
                            'user_id' => $userId,
                            'journal_entry_id' => $entry->id,
                            'account_id' => $accounts['2101']->id,
                            'sub_ledger_type' => Pelanggan::class,
                            'sub_ledger_id' => $h['nama'],
                            'debit' => 0,
                            'credit' => $jumlahHutang,
                        ]);
                    }
                }
            }

            // F. Modal Pemilik (3100)
            if (bccomp($modal, '0.00', $scale) > 0) {
                $accounts['3100']->update(['opening_balance' => $modal]);
                JournalItem::create([
                    'user_id' => $userId,
                    'journal_entry_id' => $entry->id,
                    'account_id' => $accounts['3100']->id,
                    'debit' => 0,
                    'credit' => $modal,
                ]);
            }

            DB::commit();

            return redirect()
                ->route('laporan-keuangan.neraca-awal.index')
                ->with('success', 'Neraca Awal berhasil disimpan ke jurnal.');
        } catch (Throwable $e) {
            DB::rollBack();
            $correlationId = (string) Str::uuid();

            Log::error('Error saving Neraca Awal', [
                'correlation_id' => $correlationId,
                'user_id' => $userId,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            if ($e instanceof QueryException && (string) $e->getCode() === '22003') {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => AccountingAmount::OUT_OF_RANGE_MESSAGE,
                        'correlation_id' => $correlationId,
                    ], 422);
                }

                return redirect()
                    ->route('laporan-keuangan.neraca-awal.create')
                    ->withInput()
                    ->withErrors(['neraca_awal' => AccountingAmount::OUT_OF_RANGE_MESSAGE]);
            }

            $safeMessage = 'Gagal menyimpan neraca awal. Silakan coba lagi.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $safeMessage,
                    'correlation_id' => $correlationId,
                ], 500);
            }

            return redirect()
                ->route('laporan-keuangan.neraca-awal.create')
                ->withInput()
                ->withErrors(['neraca_awal' => $safeMessage.' (Ref: '.$correlationId.')']);
        }
    }

    public function show($id)
    {
        $userId = Auth::id();
        $entry = JournalEntry::with(['items.account', 'items.subLedger'])
            ->where('user_id', $userId)
            ->findOrFail($id);

        return view('keuangan.neraca-awal.show', compact('entry'));
    }

    public function destroy($id)
    {
        $userId = Auth::id();
        $entry = JournalEntry::where('user_id', $userId)
            ->where('transaction_type', 'neraca_awal')
            ->findOrFail($id);

        DB::beginTransaction();
        try {
            // Unlink Kartu Gudang
            KartuGudang::where('journal_entry_id', $entry->id)
                ->where('user_id', $userId)
                ->update(['journal_entry_id' => null]);

            // Hapus Jurnal Header (Cascade will delete items)
            $entry->delete();

            DB::commit();

            return redirect()
                ->route('laporan-keuangan.neraca-awal.index')
                ->with('success', 'Neraca Awal berhasil dihapus.');
        } catch (Throwable $e) {
            DB::rollBack();
            $correlationId = (string) Str::uuid();

            Log::error('Error deleting Neraca Awal', [
                'correlation_id' => $correlationId,
                'user_id' => $userId,
                'journal_entry_id' => $entry->id,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            $safeMessage = 'Gagal menghapus neraca awal. Silakan coba lagi.';

            if (request()->expectsJson()) {
                return response()->json([
                    'message' => $safeMessage,
                    'correlation_id' => $correlationId,
                ], 500);
            }

            return redirect()
                ->route('laporan-keuangan.neraca-awal.index')
                ->withErrors(['neraca_awal' => $safeMessage.' (Ref: '.$correlationId.')']);
        }
    }
}
