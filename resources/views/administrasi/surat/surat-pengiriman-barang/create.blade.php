@extends('layouts.partial.layouts')
@section('page-title', 'Input Surat Pengiriman Barang (SPB) ke Pelanggan | TRANSDIGITAL')

@section('section-row')
    <div class="container mt-4">
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show">
                <strong>Sukses!</strong> {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show">
                <strong>Gagal!</strong> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-primary">
                <h5 class="mb-0 text-white">Buat Surat Pengiriman Barang (SPB)</h5>
            </div>

            <div class="card-body py-4">
                <form action="{{ route('administrasi.spb.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf

                    {{-- ── 1. Pilih SPP & Nomor SPB ── --}}
                    <div class="row g-3 mb-4">
                        <div class="col-md-8">
                            <label class="form-label fw-bold">
                                Pilih Pesanan Penjualan (SPP) <span class="text-danger">*</span>
                            </label>
                            <select name="spp_id" id="spp_id" class="form-select @error('spp_id') is-invalid @enderror"
                                required>
                                <option value="">-- Pilih Nomor Pesanan --</option>
                                @foreach ($dataSpp as $spp)
                                    @php
                                        $pelangganNama = $spp->pelanggan?->nama ?? 'Pelanggan tidak tersedia';
                                        $pelangganAlamat = $spp->pelanggan?->alamat ?? '-';
                                        $detailsJson = $spp->pesananPembelianDetail
                                            ->map(
                                                fn($d) => [
                                                    'id' => $d->id,
                                                    'nama_barang' => $d->nama_barang,
                                                    'kuantitas' => $d->kuantitas,
                                                    'satuan' => $d->satuan ?? '',
                                                ],
                                            )
                                            ->toJson();
                                    @endphp
                                    <option value="{{ $spp->id }}" data-pelanggan="{{ $pelangganNama }}"
                                        data-alamat="{{ $pelangganAlamat }}"
                                        data-nomor="{{ $spp->nomor_pesanan_pembelian }}"
                                        data-tanggal="{{ $spp->tanggal_kirim_pesanan_pembelian }}"
                                        data-details="{{ $detailsJson }}"
                                        {{ old('spp_id') == $spp->id ? 'selected' : '' }}>
                                        {{ $spp->nomor_pesanan_pembelian }} – {{ $pelangganNama }}
                                    </option>
                                @endforeach
                            </select>
                            @error('spp_id')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                            <div class="mt-2 text-end">
                                <a href="{{ route('administrasi.spb.spp-pelanggan.create') }}"
                                    class="text-decoration-none small text-success fw-bold">
                                    Belum ada pesanan? <i class="bi bi-plus-circle"></i> Buat Pesanan Pelanggan Baru
                                </a>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-bold">
                                Nomor SPB <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="nomor_pengiriman_barang"
                                value="{{ old('nomor_pengiriman_barang') }}"
                                class="form-control @error('nomor_pengiriman_barang') is-invalid @enderror" required>
                            @error('nomor_pengiriman_barang')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>

                    {{-- ── 2. Info Pelanggan (auto-fill) ── --}}
                    <div class="alert alert-info mb-4">
                        <strong>Kepada&nbsp;&nbsp;:</strong> <span id="kepada">-</span><br>
                        <strong>Alamat&nbsp;&nbsp;&nbsp;:</strong> <span id="alamat">-</span><br>
                        <strong>No. Pesanan:</strong> <span id="nomor_pesanan">-</span>
                    </div>

                    {{-- ── 3. Tanggal Pengiriman & Status ── --}}
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">
                                Tanggal Pengiriman <span class="text-danger">*</span>
                            </label>
                            <input type="date" id="tanggal_pengiriman" name="tanggal_pengiriman"
                                value="{{ old('tanggal_pengiriman', date('Y-m-d')) }}"
                                class="form-control @error('tanggal_pengiriman') is-invalid @enderror" required>
                            @error('tanggal_pengiriman')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">
                                Status Pengiriman <span class="text-danger">*</span>
                            </label>
                            <select name="status_pengiriman" id="status_pengiriman"
                                class="form-select @error('status_pengiriman') is-invalid @enderror" required>
                                @php
                                    $statusList = [
                                        'diproses' => '🕐 Diproses',
                                        'dikirim' => '🚚 Dikirim',
                                        'diterima' => '✅ Diterima',
                                        'dibatalkan' => '❌ Dibatalkan',
                                    ];
                                @endphp
                                @foreach ($statusList as $val => $label)
                                    <option value="{{ $val }}"
                                        {{ old('status_pengiriman', 'diproses') === $val ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            @error('status_pengiriman')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>

                    {{-- ── 4. Jenis Pengiriman & Pengirim ── --}}
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">
                                Jenis Pengiriman <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="jenis_pengiriman" value="{{ old('jenis_pengiriman') }}"
                                class="form-control @error('jenis_pengiriman') is-invalid @enderror"
                                placeholder="Contoh: Darat (JNT), Kargo" required>
                            @error('jenis_pengiriman')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">Nama Pengirim Barang</label>
                            <input type="text" name="nama_pengirim" value="{{ old('nama_pengirim') }}"
                                class="form-control @error('nama_pengirim') is-invalid @enderror"
                                placeholder="Contoh: John Doe" required>
                            @error('nama_pengirim')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror

                            <label class="form-label fw-bold small">Tanda Tangan Pengirim Brang</label>
                            <input type="file" name="ttd_pengirim"
                                class="form-control @error('ttd_pengirim') is-invalid @enderror" accept="image/*">
                            <small class="text-danger d-block mt-1">* Tanda tangan yang diupload harus transparan</small>
                            @error('ttd_pengirim')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>

                    {{-- ── 5. Tabel Barang ── --}}
                    <h6 class="fw-bold text-primary mb-3">Barang yang Dikirim (Sesuai Pesanan)</h6>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-sm align-middle">
                            <thead class="table-light text-center">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Barang</th>
                                    <th>Jumlah Dipesan</th>
                                    <th width="150px">Jumlah Dikirim</th>
                                    <th width="80px">Sesuai</th>
                                    <th width="180px">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody id="tabel-barang">
                                <tr>
                                    <td colspan="6" class="text-center text-muted fst-italic">
                                        Pilih SPP terlebih dahulu...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {{-- ── 6. Section Konfirmasi (muncul saat diterima / dikembalikan) ── --}}
                    <div id="section-konfirmasi" class="card mb-4" style="display:none;">
                        <div class="card-header" id="konfirmasi-header">
                            <h6 class="mb-0" id="konfirmasi-judul"></h6>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Tanggal Terima</label>
                                    <input type="date" name="tanggal_terima" id="tanggal_terima"
                                        value="{{ old('tanggal_terima') }}"
                                        class="form-control @error('tanggal_terima') is-invalid @enderror">
                                    @error('tanggal_terima')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Keadaan Barang</label>
                                    <select name="keadaan" id="keadaan"
                                        class="form-select @error('keadaan') is-invalid @enderror">
                                        <option value="">-- Pilih Keadaan --</option>
                                        <option value="baik" {{ old('keadaan', 'baik') === 'baik' ? 'selected' : '' }}>
                                            Baik</option>
                                        <option value="rusak_ringan"
                                            {{ old('keadaan') === 'rusak_ringan' ? 'selected' : '' }}>Rusak Ringan</option>
                                        <option value="rusak_berat"
                                            {{ old('keadaan') === 'rusak_berat' ? 'selected' : '' }}>Rusak Berat</option>
                                    </select>
                                    @error('keadaan')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Nama Penerima</label>
                                    <input type="text" name="nama_penerima" id="nama_penerima"
                                        value="{{ old('nama_penerima') }}"
                                        class="form-control mb-2 @error('nama_penerima') is-invalid @enderror">
                                    @error('nama_penerima')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror

                                    <label class="form-label fw-bold small">Tanda Tangan Penerima</label>
                                    <input type="file" name="ttd_penerima" id="ttd_penerima"
                                        class="form-control @error('ttd_penerima') is-invalid @enderror"
                                        accept="image/*">
                                    <small class="text-danger d-block mt-1">* Tanda tangan yang diupload harus
                                        transparan</small>
                                    @error('ttd_penerima')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- ── 7. Keterangan ── --}}
                    <div class="mb-4">
                        <label class="form-label fw-bold">Keterangan <span
                                class="text-muted fw-normal">(Opsional)</span></label>
                        <textarea name="keterangan" class="form-control" rows="2">{{ old('keterangan') }}</textarea>
                    </div>

                    {{-- ── 8. Action Button ── --}}
                    <div class="text-end">
                        <a href="{{ route('administrasi.spb.index') }}" class="btn btn-secondary me-2">
                            Kembali
                        </a>
                        <button type="submit" class="btn btn-primary px-5">
                            Simpan SPB
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <script>
        // ── Konstanta ────────────────────────────────────────────────────────
        const STATUS_KONFIRMASI = ['diterima', 'dikembalikan'];

        const konfirmasiConfig = {
            diterima: {
                judul: '✅ Konfirmasi Penerimaan Barang',
                border: 'border-success',
                header: 'bg-success text-white',
            },
            dikembalikan: {
                judul: '↩️ Detail Pengembalian Barang',
                border: 'border-warning',
                header: 'bg-warning text-dark',
            },
        };

        // ── Elemen ───────────────────────────────────────────────────────────
        const statusEl = document.getElementById('status_pengiriman');
        const sectionEl = document.getElementById('section-konfirmasi');
        const headerEl = document.getElementById('konfirmasi-header');
        const judulEl = document.getElementById('konfirmasi-judul');
        const tglTerima = document.getElementById('tanggal_terima');
        const keadaanEl = document.getElementById('keadaan');
        const namaPenerimaEl = document.getElementById('nama_penerima');

        // ── Toggle section konfirmasi ────────────────────────────────────────
        function toggleKonfirmasi() {
            const status = statusEl.value;
            const butuhKonfirmasi = STATUS_KONFIRMASI.includes(status);

            sectionEl.style.display = butuhKonfirmasi ? 'block' : 'none';

            if (butuhKonfirmasi) {
                const cfg = konfirmasiConfig[status];

                // Reset class border
                sectionEl.className = `card mb-4 ${cfg.border}`;
                headerEl.className = `card-header ${cfg.header}`;
                judulEl.textContent = cfg.judul;
            }
        }

        statusEl.addEventListener('change', toggleKonfirmasi);
        toggleKonfirmasi(); // jalankan saat load untuk handle old() value

        // ── SPP Change ───────────────────────────────────────────────────────
        document.getElementById('spp_id').addEventListener('change', function() {
            const opt = this.options[this.selectedIndex];

            if (!this.value) {
                document.getElementById('kepada').textContent = '-';
                document.getElementById('alamat').textContent = '-';
                document.getElementById('nomor_pesanan').textContent = '-';
                document.getElementById('tanggal_pengiriman').value = '';
                const tabelBarang = document.getElementById('tabel-barang');
                const emptyRow = document.createElement('tr');
                const emptyCell = document.createElement('td');
                emptyCell.colSpan = 6;
                emptyCell.className = 'text-center text-muted fst-italic';
                emptyCell.textContent = 'Pilih SPP terlebih dahulu...';
                emptyRow.appendChild(emptyCell);
                tabelBarang.replaceChildren(emptyRow);
                return;
            }

            document.getElementById('kepada').textContent = opt.dataset.pelanggan;
            document.getElementById('alamat').textContent = opt.dataset.alamat;
            document.getElementById('nomor_pesanan').textContent = opt.dataset.nomor;
            document.getElementById('tanggal_pengiriman').value = opt.dataset.tanggal ?? '';

            const details = JSON.parse(opt.dataset.details || '[]');
            const tabelBarang = document.getElementById('tabel-barang');
            const fragment = document.createDocumentFragment();

            details.forEach((item, i) => {
                const tr = document.createElement('tr');

                const tdNo = document.createElement('td');
                tdNo.className = 'text-center';
                tdNo.textContent = String(i + 1);

                const tdNama = document.createElement('td');
                const spanNama = document.createElement('span');
                spanNama.textContent = item.nama_barang ?? '';
                const hiddenId = document.createElement('input');
                hiddenId.type = 'hidden';
                hiddenId.name = `items[${i}][spp_detail_id]`;
                hiddenId.value = String(item.id ?? '');
                tdNama.append(spanNama, hiddenId);

                const tdQty = document.createElement('td');
                tdQty.className = 'text-center';
                tdQty.textContent = `${item.kuantitas ?? 0} ${item.satuan ?? ''}`.trim();

                const tdDikirim = document.createElement('td');
                tdDikirim.className = 'text-center';
                const inputDikirim = document.createElement('input');
                inputDikirim.type = 'number';
                inputDikirim.className = 'form-control form-control-sm text-center jumlah-dikirim';
                inputDikirim.name = `items[${i}][jumlah_dikirim]`;
                inputDikirim.min = '0';
                inputDikirim.value = String(item.kuantitas ?? 0);
                tdDikirim.appendChild(inputDikirim);

                const tdSesuai = document.createElement('td');
                tdSesuai.className = 'text-center';
                const inputSesuai = document.createElement('input');
                inputSesuai.type = 'checkbox';
                inputSesuai.className = 'form-check-input checkbox-sesuai';
                inputSesuai.checked = true;
                inputSesuai.dataset.index = String(i);
                inputSesuai.dataset.kuantitas = String(item.kuantitas ?? 0);
                tdSesuai.appendChild(inputSesuai);

                const tdKet = document.createElement('td');
                const inputKet = document.createElement('input');
                inputKet.type = 'text';
                inputKet.className = 'form-control form-control-sm';
                inputKet.name = `items[${i}][keterangan]`;
                inputKet.placeholder = 'Opsional';
                tdKet.appendChild(inputKet);

                tr.append(tdNo, tdNama, tdQty, tdDikirim, tdSesuai, tdKet);
                fragment.appendChild(tr);
            });

            tabelBarang.replaceChildren(fragment);

            document.querySelectorAll('.checkbox-sesuai').forEach(chk => {
                chk.addEventListener('change', function() {
                    const input = document.querySelector(
                        `input[name="items[${this.dataset.index}][jumlah_dikirim]"]`
                    );
                    if (this.checked) {
                        input.value = this.dataset.kuantitas;
                        input.setAttribute('readonly', true);
                    } else {
                        input.removeAttribute('readonly');
                    }
                });
                chk.dispatchEvent(new Event('change'));
            });
        });

        // Trigger change event on load if spp_id has value (from old input)
        if (document.getElementById('spp_id').value) {
            document.getElementById('spp_id').dispatchEvent(new Event('change'));
        }
    </script>
@endsection
