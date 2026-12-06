<?php

namespace App\Http\Requests;

use App\Models\Barang;
use App\Models\JenisPembayaran;
use App\Models\PaketDiskon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class KasirRequest extends FormRequest
{
    private ?float $clientGrandTotal = null;

    private ?float $clientDiskonTotal = null;

    /**
     * @var array{subtotal: float, diskon_total: float, grand_total: float}
     */
    private array $calculatedTotals = [
        'subtotal' => 0.0,
        'diskon_total' => 0.0,
        'grand_total' => 0.0,
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Set to true because authorization is handled via middleware or policies
        return true;
    }

    /**
     * Mengambil hasil perhitungan resmi dari server (subtotal, diskon_total, grand_total).
     * Dipakai oleh KasirController::store() dan KasirController::update() agar tidak percaya input client.
     *
     * @return array{subtotal: float, diskon_total: float, grand_total: float}
     */
    public function calculatedTotals(): array
    {
        return $this->calculatedTotals;
    }

    /**
     * Alur 1 (Sebelum rules dijalankan):
     * - Simpan sementara nilai grand_total & diskon_total mentah dari client (jika ada) untuk dicek di after().
     * - Hitung ulang total transaksi resmi dari database melalui calculateServerTotals().
     * - Timpa nilai grand_total, diskon_total, uang_bayar (untuk non-tunai), dan uang_kembalian dengan hasil server
     *   agar validasi rules() (seperti gte:grand_total) memakai angka asli dari database.
     */
    protected function prepareForValidation(): void
    {
        // Simpan input mentah dari client jika disisipkan secara manual (misalnya lewat DevTools / Burp Suite)
        $this->clientGrandTotal = $this->filled('grand_total')
            ? $this->parseNominal($this->input('grand_total'))
            : null;

        $this->clientDiskonTotal = $this->filled('diskon_total')
            ? $this->parseNominal($this->input('diskon_total'))
            : null;

        // Hitung ulang subtotal, diskon, dan grand total resmi dari database
        $this->calculatedTotals = $this->calculateServerTotals();
        $grandTotal = $this->calculatedTotals['grand_total'];
        $diskonTotal = $this->calculatedTotals['diskon_total'];

        $isNonTunai = $this->isNonTunaiPayment();

        if ($isNonTunai) {
            // Non-tunai (QRIS / Transfer): uang bayar dipaksa lunas sesuai grand_total server & kembalian selalu 0
            $this->merge([
                'grand_total' => $grandTotal,
                'diskon_total' => $diskonTotal,
                'uang_bayar' => $grandTotal,
                'uang_kembalian' => 0.0,
            ]);
        } else {
            // Tunai: uang bayar di-parse dari format Rupiah, kembalian dihitung di server (uang_bayar - grand_total)
            $uangBayar = $this->filled('uang_bayar')
                ? $this->parseNominal($this->input('uang_bayar'))
                : null;

            $this->merge([
                'grand_total' => $grandTotal,
                'diskon_total' => $diskonTotal,
                'uang_bayar' => $uangBayar,
                'uang_kembalian' => $uangBayar !== null ? max(0.0, $uangBayar - $grandTotal) : null,
            ]);
        }
    }

    /**
     * Mengecek apakah jenis pembayaran yang dipilih termasuk non-tunai (Transfer Bank / QRIS).
     */
    private function isNonTunaiPayment(): bool
    {
        $jenisPembayaran = $this->filled('jenis_pembayaran_id')
            ? JenisPembayaran::find($this->input('jenis_pembayaran_id'))
            : null;
        $namaMetode = $jenisPembayaran ? strtolower(str_replace([' ', '-'], '_', $jenisPembayaran->nama)) : '';

        return in_array($namaMetode, ['transfer_bank', 'qris', 'transfer'], true);
    }

    /**
     * Inti perhitungan server-side untuk transaksi Kasir.
     * Sumber data:
     * - Harga jual diambil langsung dari tabel `barang` milik user yang login.
     * - Aturan diskon diambil langsung dari tabel `paket_diskons` milik user yang login.
     *
     * @return array{subtotal: float, diskon_total: float, grand_total: float}
     */
    private function calculateServerTotals(): array
    {
        $userId = auth()->id();
        $barangIds = $this->input('id_barang_terjual', []);
        $quantities = $this->input('jumlah_barang_dijual', []);

        if (! $userId || ! is_array($barangIds) || ! is_array($quantities) || $barangIds === []) {
            return [
                'subtotal' => 0.0,
                'diskon_total' => 0.0,
                'grand_total' => 0.0,
            ];
        }

        // Ambil semua barang milik user yang dipilih di keranjang
        $numericBarangIds = array_values(array_unique(array_filter(
            $barangIds,
            static fn (mixed $id): bool => is_numeric($id)
        )));

        $barangMap = Barang::whereIn('id', $numericBarangIds)
            ->where('user_id', $userId)
            ->get()
            ->keyBy('id');

        // 1. Hitung subtotal dari harga_jual_per_unit * qty setiap baris keranjang
        $subtotal = 0.0;
        $items = [];

        foreach ($barangIds as $index => $barangId) {
            if (! is_numeric($barangId)) {
                continue;
            }

            $barang = $barangMap->get((int) $barangId);
            if (! $barang) {
                continue;
            }

            $qty = isset($quantities[$index]) && is_numeric($quantities[$index])
                ? (float) $quantities[$index]
                : 0.0;

            if ($qty <= 0) {
                continue;
            }

            $rowSubtotal = (float) $barang->harga_jual_per_unit * $qty;
            $subtotal += $rowSubtotal;
            $items[] = [
                'barang_id' => (int) $barang->id,
                'qty' => $qty,
                'subtotal' => $rowSubtotal,
            ];
        }

        // 2. Hitung diskon berdasarkan paket_diskon_id dari database (jika dipilih & memenuhi minimal pembelian)
        $diskonTotal = 0.0;
        if ($this->filled('paket_diskon_id') && is_numeric($this->input('paket_diskon_id'))) {
            $paketDiskon = PaketDiskon::where('id', (int) $this->input('paket_diskon_id'))
                ->where('user_id', $userId)
                ->first();

            if ($paketDiskon && $subtotal >= (float) $paketDiskon->minimal_pembelian) {
                if ($paketDiskon->barang_id) {
                    // Diskon khusus untuk 1 barang tertentu
                    foreach ($items as $item) {
                        if ($item['barang_id'] === (int) $paketDiskon->barang_id) {
                            if ($paketDiskon->jenis_diskon === 'persentase') {
                                $diskonTotal += ($item['subtotal'] * (float) $paketDiskon->nilai_diskon) / 100;
                            } else {
                                $diskonTotal += (float) $paketDiskon->nilai_diskon * $item['qty'];
                            }
                        }
                    }
                } else {
                    // Diskon global untuk seluruh keranjang
                    if ($paketDiskon->jenis_diskon === 'persentase') {
                        $diskonTotal = ($subtotal * (float) $paketDiskon->nilai_diskon) / 100;
                    } else {
                        $diskonTotal = (float) $paketDiskon->nilai_diskon;
                    }
                }
            }
        }

        // 3. Pastikan diskon tidak melebihi subtotal dan grand_total tidak minus
        if ($diskonTotal > $subtotal) {
            $diskonTotal = $subtotal;
        }

        $diskonTotal = round($diskonTotal);
        $grandTotal = max(0.0, round($subtotal - $diskonTotal));

        return [
            'subtotal' => round($subtotal),
            'diskon_total' => $diskonTotal,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Mengubah format angka Rupiah (contoh: "Rp 50.000" atau "50.000") menjadi float (50000.0).
     */
    private function parseNominal(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $stringValue = trim((string) $value);
        if ($stringValue === '') {
            return 0.0;
        }

        // Tangani format pemisah ribuan Indonesia (contoh: "50.000" atau "1.500.000") agar tidak dianggap desimal
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $stringValue) === 1) {
            return (float) str_replace('.', '', $stringValue);
        }

        if (is_numeric($stringValue)) {
            return (float) $stringValue;
        }

        return (float) str_replace(['Rp', '.', ' '], '', $stringValue);
    }

    /**
     * Alur 2 (Validasi aturan field):
     * - Pastikan barang & paket diskon valid dan milik user yang login.
     * - Untuk pembayaran tunai, uang_bayar wajib >= grand_total hasil hitungan server.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isNonTunai = $this->isNonTunaiPayment();

        return [
            'jenis_pembayaran_id' => ['required', 'exists:jenis_pembayaran,id'],
            'grand_total' => ['required', 'numeric', 'min:0'],
            'id_barang_terjual' => ['required', 'array', 'min:1'],
            'id_barang_terjual.*' => [
                'required',
                Rule::exists('barang', 'id')->where(fn ($query) => $query->where('user_id', auth()->id())),
            ],
            'jumlah_barang_dijual' => ['required', 'array'],
            'jumlah_barang_dijual.*' => ['required', 'numeric', 'min:1'],
            'uang_bayar' => $isNonTunai ? ['nullable', 'numeric'] : ['required', 'numeric', 'gte:grand_total'],
            'uang_kembalian' => $isNonTunai ? ['nullable', 'numeric'] : ['required', 'numeric', 'min:0'],
            'diskon_total' => ['nullable', 'numeric', 'min:0'],
            'paket_diskon_id' => [
                'nullable',
                Rule::exists('paket_diskons', 'id')->where(fn ($query) => $query->where('user_id', auth()->id())),
            ],
        ];
    }

    /**
     * Alur 3 (Deteksi manipulasi setelah rules() lolos):
     * Jika client tetap mengirimkan parameter grand_total atau diskon_total secara manual
     * dan nilainya berbeda dari hasil hitungan server, tolak request dengan error validasi.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Lewati pengecekan tampering jika sudah ada error validasi dasar (misal barang tidak valid)
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (
                    $this->clientGrandTotal !== null
                    && abs($this->clientGrandTotal - $this->calculatedTotals['grand_total']) > 0.01
                ) {
                    $validator->errors()->add(
                        'grand_total',
                        'Nilai total transaksi tidak sesuai dengan perhitungan sistem.'
                    );
                }

                if (
                    $this->clientDiskonTotal !== null
                    && abs($this->clientDiskonTotal - $this->calculatedTotals['diskon_total']) > 0.01
                ) {
                    $validator->errors()->add(
                        'diskon_total',
                        'Nilai diskon tidak sesuai dengan paket diskon yang dipilih.'
                    );
                }
            },
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'jenis_pembayaran_id.required' => 'Jenis pembayaran harus dipilih.',
            'jenis_pembayaran_id.exists' => 'Jenis pembayaran tidak valid.',
            'grand_total.required' => 'Grand total tidak boleh kosong.',
            'id_barang_terjual.required' => 'Daftar barang tidak boleh kosong.',
            'id_barang_terjual.min' => 'Pilih minimal satu barang.',
            'id_barang_terjual.*.exists' => 'Barang yang dipilih tidak valid.',
            'jumlah_barang_dijual.required' => 'Jumlah barang harus diisi.',
            'jumlah_barang_dijual.*.required' => 'Jumlah barang tidak boleh kosong.',
            'jumlah_barang_dijual.*.min' => 'Jumlah barang minimal 1.',
            'uang_bayar.required' => 'Uang bayar harus diisi.',
            'uang_bayar.gte' => 'Uang bayar tidak boleh kurang dari grand total.',
            'uang_kembalian.required' => 'Uang kembalian harus dihitung dengan benar.',
        ];
    }
}
