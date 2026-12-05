<?php

namespace App\Http\Requests;

use App\Models\SPB\SuratPengirimanBarangDetail;
use App\Models\SPP\SuratPesananPenjualanDetail;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SuratPengirimanBarangRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        $butuhKonfirmasi = in_array($this->status_pengiriman, ['diterima']);
        $id = $this->route('id');
        $userId = auth()->id();

        return [
            // ── SPB Info ────────────────────────────────────────────────
            'spp_id' => [
                'required',
                'integer',
                Rule::exists('surat_pesanan_penjualan', 'id')->where(fn ($query) => $query->where('user_id', $userId)),
            ],
            'nomor_pengiriman_barang' => [
                'required',
                'string',
                'max:100',
                Rule::unique('surat_pengiriman_barang', 'nomor_pengiriman_barang')
                    ->where(fn ($query) => $query->where('user_id', $userId))
                    ->ignore($id),
            ],
            'tanggal_pengiriman' => ['required', 'date'],
            'status_pengiriman' => ['required', 'in:diproses,dikirim,diterima,dibatalkan'],
            'jenis_pengiriman' => ['required', 'string', 'max:100'],
            'nama_pengirim' => ['required', 'string', 'max:100'],
            'ttd_pengirim' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'keterangan' => ['nullable', 'string'],

            // ── Konfirmasi (wajib saat diterima) ─────────
            'tanggal_terima' => $butuhKonfirmasi ? ['required', 'date'] : ['nullable', 'date'],
            'keadaan' => $butuhKonfirmasi ? ['required', 'in:baik,rusak_ringan,rusak_berat'] : ['nullable', 'string'],
            'nama_penerima' => $butuhKonfirmasi ? ['required', 'string', 'max:100'] : ['nullable', 'string'],
            'ttd_penerima' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],

            // ── Items ────────────────────────────────────────────────────
            'items' => ['required', 'array', 'min:1'],
            'items.*.spp_detail_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($userId): void {
                    $exists = SuratPesananPenjualanDetail::query()
                        ->where('id', $value)
                        ->where('pesanan_penjualan_id', $this->input('spp_id'))
                        ->whereHas('pesananPenjualan', fn ($query) => $query->where('user_id', $userId))
                        ->exists();

                    if (! $exists) {
                        $fail('Detail barang tidak ditemukan atau bukan milik Anda.');
                    }
                },
            ],
            'items.*.spb_detail_id' => $id
                ? [
                    'nullable',
                    'integer',
                    function (string $attribute, mixed $value, Closure $fail) use ($id, $userId): void {
                        if ($value === null || $value === '') {
                            return;
                        }

                        $exists = SuratPengirimanBarangDetail::query()
                            ->where('id', $value)
                            ->where('spb_id', $id)
                            ->whereHas('suratPengirimanBarang', fn ($query) => $query->where('user_id', $userId))
                            ->exists();

                        if (! $exists) {
                            $fail('Detail pengiriman tidak ditemukan atau bukan milik Anda.');
                        }
                    },
                ]
                : ['nullable', 'integer'],
            'items.*.jumlah_dikirim' => ['required', 'integer', 'min:0'],
            'items.*.keterangan' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            // ── SPB Info ────────────────────────────────────────────────
            'spp_id.required' => 'Pesanan Pembelian (SPP) wajib dipilih.',
            'spp_id.exists' => 'SPP yang dipilih tidak valid.',
            'nomor_pengiriman_barang.required' => 'Nomor SPB wajib diisi.',
            'nomor_pengiriman_barang.unique' => 'Nomor SPB sudah digunakan, silakan gunakan nomor yang lain.',
            'tanggal_pengiriman.required' => 'Tanggal pengiriman wajib diisi.',
            'tanggal_pengiriman.date' => 'Format tanggal pengiriman tidak valid.',
            'status_pengiriman.required' => 'Status pengiriman wajib dipilih.',
            'status_pengiriman.in' => 'Status pengiriman tidak valid.',
            'jenis_pengiriman.required' => 'Jenis pengiriman wajib diisi.',

            // ── Konfirmasi ───────────────────────────────────────────────
            'tanggal_terima.required' => 'Tanggal terima wajib diisi.',
            'tanggal_terima.date' => 'Format tanggal terima tidak valid.',
            'keadaan.required' => 'Keadaan barang wajib dipilih.',
            'keadaan.in' => 'Keadaan barang tidak valid.',
            'nama_penerima.required' => 'Nama penerima wajib diisi.',

            // ── Items ────────────────────────────────────────────────────
            'items.required' => 'Minimal satu barang harus ada.',
            'items.min' => 'Minimal satu barang harus ada.',
            'items.*.spp_detail_id.required' => 'Detail barang tidak valid.',
            'items.*.spp_detail_id.exists' => 'Detail barang tidak ditemukan atau bukan milik Anda.',
            'items.*.spb_detail_id.exists' => 'Detail pengiriman tidak ditemukan atau bukan milik Anda.',
            'items.*.jumlah_dikirim.required' => 'Jumlah dikirim wajib diisi.',
            'items.*.jumlah_dikirim.integer' => 'Jumlah dikirim harus berupa angka.',
            'items.*.jumlah_dikirim.min' => 'Jumlah dikirim tidak boleh negatif.',
        ];
    }

    public function attributes(): array
    {
        return [
            'spp_id' => 'Pesanan Pembelian',
            'nomor_pengiriman_barang' => 'Nomor SPB',
            'tanggal_pengiriman' => 'Tanggal Pengiriman',
            'status_pengiriman' => 'Status Pengiriman',
            'jenis_pengiriman' => 'Jenis Pengiriman',
            'nama_pengirim' => 'Nama Pengirim',
            'tanggal_terima' => 'Tanggal Terima',
            'keadaan' => 'Keadaan Barang',
            'nama_penerima' => 'Nama Penerima',
            'keterangan' => 'Keterangan',
        ];
    }
}
