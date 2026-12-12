@extends('layouts.partial.layouts')
@section('page-title', 'Buat Faktur Penjualan')

@section('section-row')
    <div class="container mt-4">

        {{-- Alert sukses --}}
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show">
                <strong>Sukses!</strong> {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- Alert Error --}}
        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show">
                <strong>Gagal!</strong> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">Buat Faktur Penjualan</h5>
            </div>

            <div class="card-body py-4">
                <form action="{{ route('administrasi.faktur-penjualan.store') }}" method="POST">
                    @csrf

                    <!-- Pilih SPB -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-12">
                            <label class="form-label fw-bold">Pilih Surat Pengiriman Barang (SPB) <span
                                    class="text-danger">*</span></label>
                            <select name="spb_id" id="spb_id" class="form-select @error('spb_id') is-invalid @enderror"
                                required>
                                <option value="">-- Pilih Nomor SPB --</option>
                                @foreach ($dataSpb as $spb)
                                    @php
                                        $details = $spb['surat_pengiriman_barang_detail'];
                                        $namaPihak = $spb['pesanan_penjualan']['pelanggan']['nama'] ?? '-';
                                        $alamatPihak = $spb['pesanan_penjualan']['pelanggan']['alamat'] ?? '-';
                                    @endphp
                                    <option value="{{ $spb['id'] }}"
                                        data-pelanggan="{{ $namaPihak }}"
                                        data-alamat="{{ $alamatPihak }}"
                                        data-nomor="{{ $spb['nomor_pengiriman_barang'] }}"
                                        data-details="{{ json_encode($details) }}">
                                        {{ $spb['nomor_pengiriman_barang'] }} - {{ $namaPihak }}
                                    </option>
                                @endforeach
                            </select>
                            @error('spb_id')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>

                    <!-- Nomor Faktur -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-8">
                            <label class="form-label fw-bold">Kode Faktur <span class="text-danger">*</span></label>
                            <input type="text" name="kode_faktur"
                                class="form-control @error('kode_faktur') is-invalid @enderror"
                                value="{{ old('kode_faktur') }}" required>
                            @error('kode_faktur')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>

                    <!-- Informasi Pelanggan -->
                    <div class="card border-0 shadow-sm mb-4">
                        <div class="card-body">
                            <h6 class="fw-bold text-primary mb-3">
                                <i class="bi bi-person-lines-fill me-1"></i> Informasi <span
                                    id="info-label">Pelanggan</span>
                            </h6>

                            <div class="row">
                                <div class="col-md-4 mb-2">
                                    <div class="small text-muted">Kepada</div>
                                    <div class="fw-semibold" id="kepada">-</div>
                                </div>

                                <div class="col-md-5 mb-2">
                                    <div class="small text-muted">Alamat</div>
                                    <div class="fw-semibold" id="alamat">-</div>
                                </div>

                                <div class="col-md-3 mb-2">
                                    <div class="small text-muted">Nomor SPB</div>
                                    <div class="fw-semibold" id="nomor_spb">-</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tanggal Faktur -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Tanggal Faktur <span class="text-danger">*</span></label>
                            <input type="date" name="tanggal_faktur" class="form-control"
                                value="{{ old('tanggal_faktur', date('Y-m-d')) }}" required>
                        </div>
                    </div>

                    <!-- Tabel Barang -->
                    <h6 class="fw-bold text-primary mb-3">Detail Barang Faktur</h6>

                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-sm">
                            <thead class="table-light text-center">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Barang</th>
                                    <th>Dipesan</th>
                                    <th>Dikirim</th>
                                    <th>Harga</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody id="tabel-faktur">
                                <tr>
                                    <td colspan="6" class="text-center text-muted">Pilih SPB terlebih dahulu...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Total -->
                    <div class="text-end mb-4">
                        <h5>Total Faktur: <strong>Rp <span id="grand_total">0</span></strong></h5>
                    </div>

                    <div class="mt-4 text-end">
                        <a href="{{ route('administrasi.faktur-penjualan.index') }}" class="btn btn-secondary">Kembali</a>
                        <button type="submit" class="btn btn-primary px-5">Simpan Faktur</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Handle SPB selection change
        document.getElementById('spb_id').addEventListener('change', function() {
            const opt = this.options[this.selectedIndex];

            if (!this.value) {
                document.getElementById('kepada').textContent = '-';
                document.getElementById('alamat').textContent = '-';
                document.getElementById('nomor_spb').textContent = '-';
                const tabelFaktur = document.getElementById('tabel-faktur');
                const emptyRow = document.createElement('tr');
                const emptyCell = document.createElement('td');
                emptyCell.colSpan = 6;
                emptyCell.className = 'text-center text-muted';
                emptyCell.textContent = 'Pilih SPB terlebih dahulu...';
                emptyRow.appendChild(emptyCell);
                tabelFaktur.replaceChildren(emptyRow);
                return;
            }

            document.getElementById('kepada').textContent = opt.dataset.pelanggan;
            document.getElementById('alamat').textContent = opt.dataset.alamat;
            document.getElementById('nomor_spb').textContent = opt.dataset.nomor;

            const details = JSON.parse(opt.dataset.details || '[]');
            const tabelFaktur = document.getElementById('tabel-faktur');
            const fragment = document.createDocumentFragment();
            let grandTotal = 0;

            details.forEach((item, i) => {
                const itemDetails = item.pesanan_penjualan_detail;
                const total = itemDetails.harga * item.jumlah_dikirim;
                grandTotal += total;

                const tr = document.createElement('tr');

                const tdNo = document.createElement('td');
                tdNo.className = 'text-center';
                tdNo.textContent = String(i + 1);

                const tdNama = document.createElement('td');
                tdNama.textContent = itemDetails.nama_barang ?? '';

                const tdQty = document.createElement('td');
                tdQty.className = 'text-center';
                tdQty.textContent = String(itemDetails.kuantitas ?? 0);

                const tdDikirim = document.createElement('td');
                tdDikirim.className = 'text-center';
                tdDikirim.textContent = String(item.jumlah_dikirim ?? 0);

                const tdHarga = document.createElement('td');
                tdHarga.className = 'text-end';
                tdHarga.textContent = `Rp ${Number(itemDetails.harga || 0).toLocaleString()}`;

                const tdTotal = document.createElement('td');
                tdTotal.className = 'text-end';
                tdTotal.textContent = `Rp ${total.toLocaleString()}`;

                const hiddenFields = [
                    [`items[${i}][spb_detail_id]`, item.id],
                    [`items[${i}][harga]`, itemDetails.harga],
                    [`items[${i}][jumlah_dipesan]`, itemDetails.kuantitas],
                    [`items[${i}][jumlah_dikirim]`, item.jumlah_dikirim],
                    [`items[${i}][total]`, total],
                ];

                hiddenFields.forEach(([name, value]) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = String(value ?? '');
                    tdTotal.appendChild(input);
                });

                tr.append(tdNo, tdNama, tdQty, tdDikirim, tdHarga, tdTotal);
                fragment.appendChild(tr);
            });

            tabelFaktur.replaceChildren(fragment);
            document.getElementById('grand_total').textContent = grandTotal.toLocaleString();
        });
    </script>

@endsection
