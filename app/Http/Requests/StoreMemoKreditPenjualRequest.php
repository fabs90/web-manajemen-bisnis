<?php

namespace App\Http\Requests;

use App\Models\SPP\SuratPesananPembelianDetail;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMemoKreditPenjualRequest extends FormRequest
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

        return [
            'spp_id' => [
                'required',
                'integer',
                Rule::exists('surat_pesanan_pembelian', 'id')->where(fn ($query) => $query->where('user_id', $userId)),
            ],
            'nomor_retur' => ['required', 'string', 'max:100'],
            'tanggal' => ['required', 'date'],
            'alasan_pengembalian' => ['nullable', 'string'],
            'barang_id' => ['required', 'array', 'min:1'],
            'barang_id.*' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($userId): void {
                    $exists = SuratPesananPembelianDetail::query()
                        ->where('id', $value)
                        ->where('spp_id', $this->input('spp_id'))
                        ->whereHas('pesananPembelian', fn ($query) => $query->where('user_id', $userId))
                        ->exists();

                    if (! $exists) {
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
            'spp_id.required' => 'Surat Pesanan Pembelian wajib dipilih.',
            'spp_id.exists' => 'Surat Pesanan Pembelian tidak valid atau bukan milik Anda.',
            'nomor_retur.required' => 'Nomor retur pembelian wajib diisi.',
            'tanggal.required' => 'Tanggal retur pembelian wajib diisi.',
            'barang_id.required' => 'Minimal satu barang harus dipilih.',
            'barang_id.*.exists' => 'Detail barang tidak valid atau bukan milik Anda.',
        ];
    }
}
