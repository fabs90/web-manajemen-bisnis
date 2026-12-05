<?php

namespace App\Http\Requests;

use App\Models\Faktur\FakturPenjualan;
use App\Models\SPP\SuratPesananPenjualanDetail;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMemoKreditRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = auth()->id();
        $faktur = $this->filled('faktur_id')
            ? FakturPenjualan::query()
                ->with('suratPengirimanBarang')
                ->where('user_id', $userId)
                ->find($this->input('faktur_id'))
            : null;
        $expectedPesananPenjualanId = $faktur?->suratPengirimanBarang?->pesanan_penjualan_id;

        return [
            'faktur_id' => [
                'required',
                'integer',
                Rule::exists('faktur_penjualan', 'id')->where(fn ($query) => $query->where('user_id', $userId)),
            ],
            'pelanggan_id' => [
                'required',
                'integer',
                Rule::exists('pelanggan', 'id')->where(fn ($query) => $query->where('user_id', $userId)),
            ],
            'nomor_memo' => ['required', 'string', 'max:100'],
            'tanggal' => ['required', 'date'],
            'alasan_pengembalian' => ['nullable', 'string'],
            'barang_id' => ['required', 'array', 'min:1'],
            'barang_id.*' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($userId, $expectedPesananPenjualanId): void {
                    $query = SuratPesananPenjualanDetail::query()
                        ->where('id', $value)
                        ->whereHas('pesananPenjualan', fn ($q) => $q->where('user_id', $userId));

                    if ($expectedPesananPenjualanId !== null) {
                        $query->where('pesanan_penjualan_id', $expectedPesananPenjualanId);
                    }

                    if (! $query->exists()) {
                        $fail('Detail barang tidak valid atau bukan milik Anda.');
                    }
                },
            ],
            'jumlah_dikembalikan' => ['required', 'array', 'min:1'],
            'jumlah_dikembalikan.*' => ['required', 'integer', 'min:0'],
            'harga' => ['required', 'array', 'min:1'],
            'total' => ['required', 'array', 'min:1'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'faktur_id.required' => 'Faktur penjualan wajib dipilih.',
            'faktur_id.exists' => 'Faktur penjualan tidak valid atau bukan milik Anda.',
            'pelanggan_id.required' => 'Pelanggan wajib dipilih.',
            'pelanggan_id.exists' => 'Pelanggan tidak valid atau bukan milik Anda.',
            'nomor_memo.required' => 'Nomor memo kredit wajib diisi.',
            'tanggal.required' => 'Tanggal memo kredit wajib diisi.',
            'barang_id.required' => 'Minimal satu barang harus dipilih.',
        ];
    }
}
