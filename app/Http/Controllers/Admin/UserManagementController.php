<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\AgendaJanjiTemu;
use App\Models\AgendaPerjalanan;
use App\Models\Barang;
use App\Models\Faktur\FakturPenjualan;
use App\Models\JournalEntry;
use App\Models\JournalItem;
use App\Models\KartuGudang;
use App\Models\KasirTransactionLog;
use App\Models\KasKecil;
use App\Models\KasKecilDetail;
use App\Models\KasKecilFormulir;
use App\Models\MemoKredit\MemoKredit;
use App\Models\PengisianKasKecilLog;
use App\Models\SPB\SuratPengirimanBarang;
use App\Models\SPP\SuratPesananPembelian;
use App\Models\SPP\SuratPesananPenjualan;
use App\Models\SuratUndanganRapat;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class UserManagementController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $users = DB::table('users')->get();

        return view('superadmin.dashboard.manage-user.index', compact('users'));
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $user = DB::table('users')->where('id', $id)->first();

        if (! $user) {
            abort(404);
        }

        return view('superadmin.dashboard.manage-user.show', compact('user'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $user = User::findOrFail($id);

        return view('superadmin.dashboard.manage-user.edit', compact('user'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserRequest $request, string $id): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        $validated = $request->validated();

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'nomor_telepon' => $validated['nomor_telepon'] ?? null,
            'alamat' => $validated['alamat'] ?? null,
        ]);

        $user->role = $validated['role'];
        $user->is_verified = $validated['is_verified'];
        $user->save();

        return redirect()->route('superadmin.user-management.index')->with('success', 'User berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        DB::beginTransaction();
        try {
            // Hapus data journal_items terlebih dahulu agar tidak terkena constraint foreign key dari accounts
            JournalItem::where('user_id', $id)->delete();
            JournalEntry::where('user_id', $id)->delete();

            // Setelah itu baru hapus user (sebagian besar tabel lain sudah diset cascade untuk user_id)
            $user = User::query()->findOrFail($id);
            $user->delete();

            DB::commit();

            return redirect()->route('superadmin.user-management.index')->with('success', 'User berhasil dihapus.');
        } catch (\Throwable $th) {
            DB::rollBack();

            return redirect()->route('superadmin.user-management.index')->with('error', 'Gagal menghapus user: '.$th->getMessage());
        }
    }

    /**
     * Restore the financial of specified user
     */
    public function restoreUserNeracaAwal(string $id)
    {
        DB::beginTransaction();
        try {
            // Delete all operational documents
            FakturPenjualan::where('user_id', $id)->delete();
            SuratPengirimanBarang::where('user_id', $id)->delete();
            SuratPesananPembelian::where('user_id', $id)->delete();
            SuratPesananPenjualan::where('user_id', $id)->delete();
            MemoKredit::where('user_id', $id)->delete();
            KasKecilFormulir::where('user_id', $id)->delete();
            KasKecilDetail::whereHas('kasKecil', function ($q) use ($id) {
                $q->where('user_id', $id);
            })->delete();
            KasKecil::where('user_id', $id)->delete();
            PengisianKasKecilLog::where('user_id', $id)->delete();
            KasirTransactionLog::where('user_id', $id)->delete();

            // Optional: delete administrasi surat
            AgendaPerjalanan::where('user_id', $id)->delete();
            SuratUndanganRapat::where('user_id', $id)->delete();
            AgendaJanjiTemu::where('user_id', $id)->delete();

            // Delete all journal entries including neraca_awal
            JournalEntry::where('user_id', $id)->delete();

            // Delete KartuGudang and Barang
            KartuGudang::where('user_id', $id)->delete();
            Barang::where('user_id', $id)->delete();

            DB::commit();

            return redirect()->back()->with('success', 'Seluruh data finansial user berhasil dihapus.');
        } catch (\Throwable $th) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Gagal merestore data finansial: '.$th->getMessage());
        }
    }
}
