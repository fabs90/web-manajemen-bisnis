<?php

namespace App\Http\Controllers;

use App\Http\Requests\DebiturRequest;
use App\Models\Pelanggan;

class DebiturController extends Controller
{
    public function list()
    {
        $pelanggan = Pelanggan::where('user_id', auth()->id())->get();

        return view('debitur.list', compact('pelanggan'));
    }

    public function store(DebiturRequest $request)
    {
        $validate = $request->validated();

        $debitur = Pelanggan::create([
            'user_id' => auth()->id(),
            'nama' => $validate['nama'],
            'kontak' => $validate['kontak'] ?? null,
            'alamat' => $validate['alamat'] ?? null,
            'email' => $validate['email'] ?? null,
            'jenis' => $validate['jenis'] ?? null,
        ]);

        return redirect()
            ->route('debitur-kreditur.list')
            ->with('success', 'Berhasil menambahkan debitur/kreditur.');
    }

    public function destroy(Pelanggan $pelanggan)
    {
        abort_unless((int) $pelanggan->user_id === (int) auth()->id(), 404);

        $pelanggan->delete();

        return redirect()
            ->route('debitur-kreditur.list')
            ->with('success', 'Berhasil menghapus debitur/kreditur.');
    }
}
