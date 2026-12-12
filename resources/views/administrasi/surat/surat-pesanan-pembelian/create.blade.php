@extends('layouts.partial.layouts')

@section('page-title', 'Input Surat Pesanan Pembelian ke Supplier/Pemasok | TRANSDIGITAL')
@section('section-row')
    <div class="container mt-4">
        <form action="{{ route('administrasi.spp.store') }}" method="POST" enctype="multipart/form-data" id="form-spp">
            @csrf
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white fw-bold">
                    Input Surat Pesanan Pembelian (SPP) kepada Supplier/Pemasok
                </div>
                <div class="card-body mt-3">
                    {{-- DATA SUPPLIER/PEMASOK --}}
                    <h6 class="fw-bold">Data Supplier/Pemasok</h6>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Pilih Perusahaan</label>
                            <select name="supplier_id" id="supplierSelect" class="form-select" required>
                                <option value="">-- Pilih Perusahaan --</option>
                                @foreach ($suppliers as $s)
                                    <option value="{{ $s->id }}" data-alamat="{{ $s->alamat }}"
                                        data-email="{{ $s->email }}">
                                        {{ $s->nama }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Alamat Perusahaan</label>
                            <input type="text" name="alamat_supplier" id="alamatSupplier" class="form-control" readonly>
                        </div>
                        <div class="col-md-6 mt-3">
                            <label class="form-label">Email Perusahaan (Dapat diubah)<span
                                    class="text-danger">*</span></label>
                            <input type="email" name="email_supplier" id="emailSupplier" class="form-control" required>
                            <small class="form-text text-muted">Email digunakan untuk mengirimkan surat pesanan pembelian
                                kepada Supplier/Pemasok</small>
                        </div>

                        <div class="col-md-6 mt-3">
                            <label class="form-label">Nama Perwakilan Supplier/Pemasok<span
                                    class="text-danger">*</span></label>
                            <input type="text" name="nama_pimpinan_supplier" class="form-control" required>
                        </div>
                    </div>

                    {{-- DATA SPP --}}
                    <h6 class="fw-bold mt-4">Informasi SPP</h6>
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Nomor SPP<span class="text-danger">*</span></label>
                            <input type="text" name="nomor_pesanan_pembelian" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Tanggal SPP<span class="text-danger">*</span></label>
                            <input type="date" name="tanggal_pesanan_pembelian" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Rencana Tanggal Kirim<span class="text-danger">*</span></label>
                            <input type="date" name="tanggal_kirim_pesanan_pembelian" class="form-control" required>
                        </div>
                    </div>

                    {{-- DETAIL BARANG --}}
                    <h6 class="fw-bold">Detail Barang<span class="text-danger">*</span></h6>

                    <table class="table table-bordered align-middle text-center" id="table-detail">
                        <thead class="table-light">
                            <tr>
                                <th width="5%">No</th>
                                <th width="30%">Nama Barang</th>
                                <th width="10%">Stok</th>
                                <th width="15%">Kuantitas</th>
                                <th width="15%">Harga</th>
                                <th width="20%">Total</th>
                                <th width="5%">#</th>
                            </tr>
                        </thead>

                        <tbody id="tbody-detail">
                            <tr>
                                <td class="row-index text-center">1</td>
                                <td>
                                    <select name="detail[0][barang_id]" class="form-select barang-select" required>
                                        <option value="">-- Pilih Barang --</option>
                                        @foreach ($barang as $b)
                                            <option value="{{ $b->id }}"
                                                data-stok="{{ number_format($b->getSaldoAkhir(), 0, '.', '') }}"
                                                data-harga="{{ number_format($b->harga_beli_per_unit, 0, '.', '') }}"
                                                data-nama="{{ $b->nama }}">
                                                {{ $b->nama }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <input type="hidden" name="detail[0][nama_barang]" class="nama-barang">
                                </td>
                                <td><input type="text" class="form-control stok" readonly></td>
                                <td><input type="text" name="detail[0][kuantitas]" class="form-control qty" required>
                                </td>
                                <td><input type="text" name="detail[0][harga]" class="form-control harga" required></td>
                                <td><input type="text" name="detail[0][total]" class="form-control total" readonly></td>
                                <td><button type="button" class="btn btn-danger btn-sm remove-row">&times;</button></td>
                            </tr>
                        </tbody>
                    </table>

                    <button type="button" class="btn btn-success btn-sm" id="add-row">
                        + Tambah Barang
                    </button>
                </div>

                <div class="card-footer text-end">
                    <a href="{{ route('administrasi.spp.index') }}" class="btn btn-secondary me-2">
                        <i class="bi bi-arrow-left"></i> Kembali
                    </a>
                    <input type="hidden" name="jenis" value="transaksi_masuk">
                    <button type="submit" class="btn btn-primary" id="btn-submit">
                        <span class="btn-text">Simpan SPP</span>
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    </button>
                </div>

            </div>
        </form>
    </div>
@endsection

@push('script')
    <script>
        // Inisialisasi Select2
        $(document).ready(function() {
            $('.barang-select').select2({
                placeholder: '-- Pilih Barang --',
                allowClear: true,
                width: '100%'
            });
        });

        // Fungsi format angka menjadi format rupiah (tanpa Rp)
        function formatRupiah(angka) {
            let numberString = angka.replace(/[^,\d]/g, '').toString();
            let split = numberString.split(',');
            let sisa = split[0].length % 3;
            let rupiah = split[0].substr(0, sisa);
            let ribuan = split[0].substr(sisa).match(/\d{3}/g);

            if (ribuan) {
                let separator = sisa ? '.' : '';
                rupiah += separator + ribuan.join('.');
            }

            rupiah = split[1] !== undefined ? rupiah + ',' + split[1] : rupiah;
            return rupiah;
        }

        // Fungsi ambil angka numerik dari input rupiah
        function getNumericValue(value) {
            return parseInt(value.replace(/\./g, '').replace(/,/g, '')) || 0;
        }

        @php
            $barangItems = $barang->map(fn ($b) => [
                'id' => $b->id,
                'nama' => (string) $b->nama,
                'stok' => number_format($b->getSaldoAkhir(), 0, '.', ''),
                'harga' => number_format($b->harga_beli_per_unit, 0, '.', ''),
            ])->values();
        @endphp
        const barangItems = @js($barangItems);

        let index = 1;

        function createDetailRow(rowIndex) {
            const row = document.createElement('tr');

            const tdIndex = document.createElement('td');
            tdIndex.className = 'row-index text-center';
            tdIndex.textContent = String(rowIndex + 1);

            const tdBarang = document.createElement('td');
            const select = document.createElement('select');
            select.name = `detail[${rowIndex}][barang_id]`;
            select.className = 'form-select barang-select';
            select.required = true;

            const defaultOpt = document.createElement('option');
            defaultOpt.value = '';
            defaultOpt.textContent = '-- Pilih Barang --';
            select.appendChild(defaultOpt);

            barangItems.forEach(item => {
                const option = document.createElement('option');
                option.value = String(item.id);
                option.dataset.stok = String(item.stok);
                option.dataset.harga = String(item.harga);
                option.dataset.nama = item.nama;
                option.textContent = item.nama;
                select.appendChild(option);
            });

            const hiddenNama = document.createElement('input');
            hiddenNama.type = 'hidden';
            hiddenNama.name = `detail[${rowIndex}][nama_barang]`;
            hiddenNama.className = 'nama-barang';

            tdBarang.append(select, hiddenNama);

            const tdStok = document.createElement('td');
            const inputStok = document.createElement('input');
            inputStok.type = 'text';
            inputStok.className = 'form-control stok';
            inputStok.readOnly = true;
            tdStok.appendChild(inputStok);

            const tdQty = document.createElement('td');
            const inputQty = document.createElement('input');
            inputQty.type = 'text';
            inputQty.name = `detail[${rowIndex}][kuantitas]`;
            inputQty.className = 'form-control qty';
            inputQty.required = true;
            tdQty.appendChild(inputQty);

            const tdHarga = document.createElement('td');
            const inputHarga = document.createElement('input');
            inputHarga.type = 'text';
            inputHarga.name = `detail[${rowIndex}][harga]`;
            inputHarga.className = 'form-control harga';
            inputHarga.required = true;
            tdHarga.appendChild(inputHarga);

            const tdTotal = document.createElement('td');
            const inputTotal = document.createElement('input');
            inputTotal.type = 'text';
            inputTotal.name = `detail[${rowIndex}][total]`;
            inputTotal.className = 'form-control total';
            inputTotal.readOnly = true;
            inputTotal.required = true;
            tdTotal.appendChild(inputTotal);

            const tdAction = document.createElement('td');
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn btn-danger btn-sm remove-row';
            removeBtn.textContent = '×';
            tdAction.appendChild(removeBtn);

            row.append(tdIndex, tdBarang, tdStok, tdQty, tdHarga, tdTotal, tdAction);
            return row;
        }

        // Tambah baris
        document.getElementById('add-row').addEventListener('click', function() {
            let tbody = document.getElementById('tbody-detail');
            let row = createDetailRow(index);

            tbody.appendChild(row);

            // Re-inisialisasi Select2 untuk baris baru
            $(`.barang-select[name="detail[${index}][barang_id]"]`).select2({
                placeholder: '-- Pilih Barang --',
                allowClear: true,
                width: '100%'
            });

            index++;
        });

        // Event listener untuk perubahan barang
        $(document).on('change', '.barang-select', function() {
            let row = $(this).closest('tr');
            let selectedOption = $(this).find('option:selected');

            let stok = selectedOption.data('stok') || 0;
            let harga = selectedOption.data('harga') || 0;
            let nama = selectedOption.data('nama') || '';

            row.find('.stok').val(formatRupiah(stok.toString()));
            row.find('.harga').val(formatRupiah(harga.toString()));
            row.find('.nama-barang').val(nama);

            // Trigger input event to recalculate total
            row.find('.qty').trigger('input');
        });

        // Format & Hitung Total
        $(document).on('input', '.harga, .qty', function() {
            let val = $(this).val();
            $(this).val(formatRupiah(val));

            let row = $(this).closest('tr');
            let harga = getNumericValue(row.find('.harga').val());
            let qty = getNumericValue(row.find('.qty').val());

            let total = harga * qty;
            row.find('.total').val(total ? formatRupiah(total.toString()) : '0');
        });

        // Hapus baris
        $(document).on('click', '.remove-row', function() {
            $(this).closest('tr').remove();
        });

        // Auto set alamat dari supplier
        document.getElementById('supplierSelect').addEventListener('change', function() {
            let alamat = this.options[this.selectedIndex].dataset.alamat ?? "";
            let email = this.options[this.selectedIndex].dataset.email ?? "";
            document.getElementById('alamatSupplier').value = alamat;
            document.getElementById('emailSupplier').value = email;
        });

        @if (session('success'))
            Swal.fire({
                icon: 'success',
                title: 'Sukses!',
                text: "{{ session('success') }}",
            });
        @endif

        @if (session('error'))
            Swal.fire({
                icon: 'error',
                title: 'Gagal!',
                text: "{{ session('error') }}",
            });
        @endif

        @if ($errors->any())
            Swal.fire({
                icon: 'error',
                title: 'Oops! Ada kesalahan:',
                html: '<ul class="text-start">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>',
            });
        @endif

        // Loading state on submit
        document.getElementById('form-spp').addEventListener('submit', function() {
            let btnSubmit = document.getElementById('btn-submit');
            let btnText = btnSubmit.querySelector('.btn-text');
            let spinner = btnSubmit.querySelector('.spinner-border');

            btnSubmit.disabled = true;
            btnText.textContent = 'Menyimpan...';
            spinner.classList.remove('d-none');
        });
    </script>
@endpush
