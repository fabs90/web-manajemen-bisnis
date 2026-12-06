<?php

namespace App\Http\Requests;

use App\Models\Barang;
use App\Rules\AccountingAmount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class NeracaAwalRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Menghitung total nilai persediaan langsung di server dari tabel `barang` + `kartu_gudang`.
     * Dipakai oleh after() untuk deteksi manipulasi dan oleh NeracaAwalController::store() untuk mencatat jurnal.
     */
    public function calculatedTotalPersediaan(): float
    {
        $userId = auth()->id();
        $barangIds = $this->input('barang_ids', []);

        if (! $userId || ! is_array($barangIds) || $barangIds === []) {
            return 0.0;
        }

        // Ambil hanya ID barang yang valid dan milik user yang login
        $numericBarangIds = array_values(array_unique(array_filter(
            $barangIds,
            static fn (mixed $id): bool => is_numeric($id)
        )));

        if ($numericBarangIds === []) {
            return 0.0;
        }

        // Hitung total persediaan: UKM pakai harga_beli_per_unit * saldo, Nelayan pakai harga_jual_per_unit * saldo
        $userRole = auth()->user()?->role;
        $barangList = Barang::whereIn('id', $numericBarangIds)
            ->where('user_id', $userId)
            ->with('kartuGudang')
            ->get();

        return (float) $barangList->sum(function (Barang $b) use ($userRole): float {
            return $b->nilaiPersediaan($userRole);
        });
    }

    public function calculatedTotalPersediaanDecimal(): string
    {
        $total = $this->calculatedTotalPersediaan();

        if (! is_finite($total)) {
            return bcadd(AccountingAmount::MAX_VALUE, '1', AccountingAmount::SCALE);
        }

        return number_format($total, AccountingAmount::SCALE, '.', '');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Aset Lancar
            'kas' => ['required', new AccountingAmount],
            'uraian_kas' => ['required', 'string', 'max:255'],

            // Piutang (bisa dikosongkan jika checkbox tidak_ada_piutang dicentang)
            'tidak_ada_piutang' => ['nullable', 'boolean'],
            'piutang' => ['exclude_if:tidak_ada_piutang,1', 'array', 'min:1'],
            'piutang.*.nama' => [
                'exclude_if:tidak_ada_piutang,1',
                'required',
                Rule::exists('pelanggan', 'id')->where(
                    fn ($q) => $q->where('jenis', 'debitur')->where('user_id', auth()->id()),
                ),
            ],
            'piutang.*.jumlah' => [
                'exclude_if:tidak_ada_piutang,1',
                'required',
                new AccountingAmount,
            ],
            'piutang.*.uraian' => [
                'exclude_if:tidak_ada_piutang,1',
                'required',
                'string',
                'max:255',
            ],
            'piutang.*.jatuh_tempo_piutang' => [
                'exclude_if:tidak_ada_piutang,1',
                'required',
                'date',
            ],

            // Hutang (bisa dikosongkan jika checkbox tidak_ada_hutang dicentang)
            'tidak_ada_hutang' => ['nullable', 'boolean'],
            'hutang' => ['exclude_if:tidak_ada_hutang,1', 'array', 'min:1'],
            'hutang.*.nama' => [
                'exclude_if:tidak_ada_hutang,1',
                'required',
                Rule::exists('pelanggan', 'id')->where(
                    fn ($q) => $q->where('jenis', 'kreditur')->where('user_id', auth()->id()),
                ),
            ],
            'hutang.*.jumlah' => [
                'exclude_if:tidak_ada_hutang,1',
                'required',
                new AccountingAmount,
            ],
            'hutang.*.uraian' => [
                'exclude_if:tidak_ada_hutang,1',
                'required',
                'string',
                'max:255',
            ],
            'hutang.*.jatuh_tempo_hutang' => [
                'exclude_if:tidak_ada_hutang,1',
                'required',
                'date',
            ],

            // Barang
            'barang_ids' => ['required', 'array'],
            'barang_ids.*' => [
                Rule::exists('barang', 'id')->where(fn ($q) => $q->where('user_id', auth()->id())),
            ],

            // Persediaan (opsional dari client; selalu dihitung ulang di server)
            'total_persediaan' => ['nullable', new AccountingAmount],

            // Aset Tetap
            'tanah_bangunan' => ['required', new AccountingAmount],
            'kendaraan' => ['required', new AccountingAmount],
            'meubel_peralatan' => ['required', new AccountingAmount],
        ];
    }

    /**
     * Deteksi manipulasi hidden field dan validasi batas total saldo sesuai DECIMAL(15, 2)
     * sebelum controller melakukan perhitungan atau pembaruan database.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $scale = AccountingAmount::SCALE;
                $max = AccountingAmount::MAX_VALUE;
                $serverPersediaan = $this->calculatedTotalPersediaanDecimal();

                if ($this->filled('total_persediaan')) {
                    $clientTotal = AccountingAmount::normalize($this->input('total_persediaan'));
                    $diff = bcsub($clientTotal, $serverPersediaan, $scale);
                    if (str_starts_with($diff, '-')) {
                        $diff = substr($diff, 1);
                    }

                    if (bccomp($diff, '0.01', $scale) > 0) {
                        $validator->errors()->add(
                            'total_persediaan',
                            'Nilai total persediaan tidak sesuai dengan perhitungan sistem.'
                        );

                        return;
                    }
                }

                if (bccomp($serverPersediaan, $max, $scale) > 0) {
                    $validator->errors()->add('barang_ids', AccountingAmount::OUT_OF_RANGE_MESSAGE);

                    return;
                }

                $totalPiutang = '0.00';
                if (! $this->boolean('tidak_ada_piutang') && is_array($this->input('piutang'))) {
                    foreach ($this->input('piutang') as $item) {
                        $totalPiutang = bcadd($totalPiutang, AccountingAmount::normalize($item['jumlah']), $scale);
                    }

                    if (bccomp($totalPiutang, $max, $scale) > 0) {
                        $validator->errors()->add('piutang', AccountingAmount::OUT_OF_RANGE_MESSAGE);

                        return;
                    }
                }

                $totalHutang = '0.00';
                if (! $this->boolean('tidak_ada_hutang') && is_array($this->input('hutang'))) {
                    foreach ($this->input('hutang') as $item) {
                        $totalHutang = bcadd($totalHutang, AccountingAmount::normalize($item['jumlah']), $scale);
                    }

                    if (bccomp($totalHutang, $max, $scale) > 0) {
                        $validator->errors()->add('hutang', AccountingAmount::OUT_OF_RANGE_MESSAGE);

                        return;
                    }
                }

                $totalDebit = '0.00';
                foreach ([
                    AccountingAmount::normalize($this->input('kas')),
                    $totalPiutang,
                    $serverPersediaan,
                    AccountingAmount::normalize($this->input('tanah_bangunan', 0)),
                    AccountingAmount::normalize($this->input('kendaraan', 0)),
                    AccountingAmount::normalize($this->input('meubel_peralatan', 0)),
                ] as $component) {
                    $totalDebit = bcadd($totalDebit, $component, $scale);
                }

                $modal = bcsub($totalDebit, $totalHutang, $scale);

                if (bccomp($totalDebit, $max, $scale) > 0 || bccomp($modal, $max, $scale) > 0) {
                    $validator->errors()->add('kas', AccountingAmount::OUT_OF_RANGE_MESSAGE);
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            // Aset Lancar
            'kas.required' => 'Field kas/bank wajib diisi.',
            'kas.numeric' => 'Nilai kas/bank harus berupa angka.',
            'uraian_kas.required' => 'Uraian kas wajib diisi.',
            'uraian_kas.max' => 'Uraian kas tidak boleh lebih dari 255 karakter.',

            // Piutang
            'piutang.required' => 'Data piutang wajib diisi minimal satu.',
            'piutang.array' => 'Format piutang tidak valid.',
            'piutang.*.nama.required' => 'Nama debitur pada piutang wajib diisi.',
            'piutang.*.nama.exists' => 'Debitur tidak ditemukan dalam daftar.',
            'piutang.*.jumlah.required' => 'Jumlah piutang wajib diisi.',
            'piutang.*.jumlah.numeric' => 'Jumlah piutang harus berupa angka.',
            'piutang.*.uraian.required' => 'Uraian piutang wajib diisi.',
            'piutang.*.jatuh_tempo_piutang.required' => 'Tanggal jatuh tempo piutang wajib diisi.',
            'piutang.*.jatuh_tempo_piutang.date' => 'Format tanggal jatuh tempo piutang tidak valid.',

            // Hutang
            'hutang.required' => 'Data hutang wajib diisi minimal satu.',
            'hutang.array' => 'Format hutang tidak valid.',
            'hutang.*.nama.required' => 'Nama kreditur pada hutang wajib diisi.',
            'hutang.*.nama.exists' => 'Kreditur tidak ditemukan dalam daftar.',
            'hutang.*.jumlah.required' => 'Jumlah hutang wajib diisi.',
            'hutang.*.jumlah.numeric' => 'Jumlah hutang harus berupa angka.',
            'hutang.*.uraian.required' => 'Uraian hutang wajib diisi.',
            'hutang.*.jatuh_tempo_hutang.required' => 'Tanggal jatuh tempo hutang wajib diisi.',
            'hutang.*.jatuh_tempo_hutang.date' => 'Format tanggal jatuh tempo hutang tidak valid.',

            // Barang (Persediaan Barang Dagangan)
            'barang_ids.required' => 'Minimal satu barang dagangan harus dipilih.',
            'barang_ids.array' => 'Format data barang tidak valid.',
            'barang_ids.*.exists' => 'Barang yang dipilih tidak ditemukan dalam daftar.',

            // Persediaan
            'total_persediaan.required' => 'Nilai total persediaan wajib diisi.',
            'total_persediaan.numeric' => 'Total persediaan harus berupa angka.',

            // Aset Tetap
            'tanah_bangunan.required' => 'Nilai tanah dan bangunan wajib diisi.',
            'kendaraan.required' => 'Nilai kendaraan wajib diisi.',
            'meubel_peralatan.required' => 'Nilai meubel & peralatan wajib diisi.',
        ];
    }
}
