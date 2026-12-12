@extends('layouts.partial.layouts')
@section('page-title',
    'Tambah Penerimaan Kas Perusahaan | TRANSDIGITAL - Pengelolaan Administrasi dan Transaksi
    Bisnis')

@section('section-heading', 'Penerimaan Kas Perusahaan')
@section('section-row')
    <div class="card shadow-sm">
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger text-center mx-auto w-75">
                    <h6 class="fw-bold mb-2">Terjadi Kesalahan:</h6>
                    <ul class="mb-0 text-start d-inline-block">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('keuangan.pendapatan.store') }}" method="POST" id="pendapatan-form">
                @csrf

                {{-- Uraian Pendapatan --}}
                <div class="mb-3">
                    <label for="uraian_pendapatan" class="form-label">Uraian Penerimaan Kas Perusahaan<span
                            class="text-danger">*</span></label>
                    <input type="text" name="uraian_pendapatan" id="uraian_pendapatan"
                        class="form-control @error('uraian_pendapatan') is-invalid @enderror"
                        value="{{ old('uraian_pendapatan') }}" placeholder="Uraian Pendapatan" required>
                    @error('uraian_pendapatan')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                {{-- Tanggal --}}
                <div class="mb-3">
                    <label for="tanggal" class="form-label">Tanggal Transaksi<span class="text-danger">*</span></label>
                    <input type="date" name="tanggal" id="tanggal"
                        class="form-control @error('tanggal') is-invalid @enderror"
                        value="{{ old('tanggal', date('Y-m-d')) }}">
                    @error('tanggal')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                {{-- Jenis Pendapatan --}}
                <div class="mb-3">
                    <label class="form-label">Jenis Penerimaan Kas Perusahaan<span class="text-danger">*</span></label>
                    <select name="jenis_pendapatan" id="jenis_pendapatan"
                        class="form-select @error('jenis_pendapatan') is-invalid @enderror" required>
                        <option value="" disabled {{ old('jenis_pendapatan') ? '' : 'selected' }}>-- Pilih Jenis --
                        </option>
                        <option value="lain_lain" {{ old('jenis_pendapatan') == 'lain_lain' ? 'selected' : '' }}>
                            Pendapatan Lain-Lain</option>
                        <option value="piutang" {{ old('jenis_pendapatan') == 'piutang' ? 'selected' : '' }}>Piutang
                            (Menambah/Membuat Baru)
                        </option>
                        <option value="kredit" {{ old('jenis_pendapatan') == 'kredit' ? 'selected' : '' }}>Pelunasan
                            Hutang
                            dari Debitur</option>
                    </select>
                    @error('jenis_pendapatan')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                {{-- Checkbox: Apakah ada debitur? --}}
                <div id="debitur-check-container" class="mb-3 d-none">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="ada_debitur_check" name="ada_debitur_check"
                            value="1" {{ old('ada_debitur_check') ? 'checked' : '' }}>
                        <label class="form-check-label" for="ada_debitur_check">
                            Ada debitur (piutang / pelunasan)
                        </label>
                    </div>
                </div>

                {{-- Tanggal Pesan & Kirim (Untuk Kredit/Piutang) --}}
                <div id="tanggal-kredit-section" class="d-none">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="tanggal_pesan" class="form-label">Tanggal Pesan<span class="text-danger">*</span></label>
                            <input type="date" name="tanggal_pesan" id="tanggal_pesan" class="form-control" value="{{ old('tanggal_pesan', date('Y-m-d')) }}">
                        </div>
                        <div class="col-md-6">
                            <label for="tanggal_kirim" class="form-label">Tanggal Kirim<span class="text-danger">*</span></label>
                            <input type="date" name="tanggal_kirim" id="tanggal_kirim" class="form-control" value="{{ old('tanggal_kirim', date('Y-m-d')) }}">
                        </div>
                    </div>
                </div>

                {{-- Section Debitur --}}
                <div id="debitur-section" class="d-none">
                    <hr>
                    <h5 class="mb-3">Detail Debitur</h5>

                    <div class="mb-3">
                        <label for="nama_pelanggan" class="form-label">Nama Debitur<span
                                class="text-danger">*</span></label>
                        <select name="nama_pelanggan" id="nama_pelanggan"
                            class="form-control @error('nama_pelanggan') is-invalid @enderror" disabled>
                            <option value="" disabled {{ old('nama_pelanggan') ? '' : 'selected' }}>-- Pilih Debitur
                                --</option>
                            @foreach ($debitur as $pelanggan)
                                <option value="{{ $pelanggan->id }}"
                                    {{ old('nama_pelanggan') == $pelanggan->id ? 'selected' : '' }}>{{ $pelanggan->nama }}
                                </option>
                            @endforeach
                        </select>
                        @error('nama_pelanggan')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Piutang Aktif --}}
                    <div id="piutang_aktif_container" class="mb-3 d-none">
                        <label for="piutang_aktif" class="form-label">Piutang Aktif (untuk ditambah)</label>
                        <select name="piutang_aktif" id="piutang_aktif" class="form-control" disabled>
                            <option value="" disabled selected>-- Pilih Piutang Aktif --</option>
                            @foreach ($listPiutang as $piutang)
                                <option value="{{ $piutang->kode }}" data-debitur="{{ $piutang->pelanggan_id }}"
                                    data-nominal="{{ $piutang->saldo }}" class="piutang-option">
                                    {{ $piutang->pelanggan->nama }} - Rp {{ number_format($piutang->saldo, 0, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Hutang Aktif --}}
                    <div id="hutang_aktif_container" class="mb-3 d-none">
                        <label for="hutang_aktif" class="form-label">Hutang Aktif (untuk dilunasi)</label>
                        <select name="hutang_aktif" id="hutang_aktif" class="form-control" disabled>
                            <option value="" disabled selected>-- Pilih Hutang Aktif --</option>
                            @foreach ($listPiutang as $piutang)
                                <option value="{{ $piutang->kode }}" data-debitur="{{ $piutang->pelanggan_id }}"
                                    data-nominal="{{ $piutang->saldo }}" class="hutang-option">
                                    {{ $piutang->pelanggan->nama }} -
                                    Rp {{ number_format($piutang->saldo, 0, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div id="jumlah_piutang_container" class="mb-3 d-none">
                    <label for="jumlah_piutang" class="form-label rupiah">Jumlah Piutang Non-barang (Opsional)<span
                            class="text-danger">*</span></label>
                    <input type="text" class="form-control rupiah" name="jumlah_piutang" id="jumlah_piutang"
                        placeholder="Masukkan jumlah piutang" autocomplete="off">
                    <small class="text-muted">Akan ditambahkan ke total piutang.</small>
                </div>

                <div id="jumlah_kredit_container" class="mb-3 d-none">
                    <label for="jumlah_kredit" class="form-label">Jumlah Kredit</label>
                    <input type="text" class="form-control rupiah" name="jumlah_kredit" id="jumlah_kredit"
                        placeholder="Masukkan jumlah kredit/pelunasan" autocomplete="off">
                </div>


                {{-- Barang Terjual --}}
                <div class="mb-3">
                    <label class="form-label">Barang Terjual</label>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="barang_terjual_check"
                            name="barang_terjual_check" value="1"
                            {{ old('barang_terjual_check') ? 'checked' : '' }}>
                        <label class="form-check-label" for="barang_terjual_check">Tidak ada barang terjual</label>
                    </div>
                    <div id="barang-section" class="d-none">
                        <div id="barang-list">
                            <!-- Barang rows will be added here dynamically -->
                        </div>
                        <button type="button" id="tambah-barang" class="btn btn-secondary btn-sm mt-2">
                            <i class="bi bi-plus"></i> Tambah Barang
                        </button>
                    </div>
                </div>

                {{-- Jumlah Pendapatan --}}
                <div class="mb-3" id="jumlah_pendapatan_container">
                    <label for="jumlah_penjualan" class="form-label">Jumlah Pendapatan (Otomatis)<span
                            class="text-danger" id="jumlah_penjualan_asterisk">*</span></label>
                    <input type="text" id="jumlah_penjualan" name="jumlah" class="form-control rupiah"
                        value="0" readonly required>
                    @error('jumlah')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <!--Lain lain -->
                <div class="mb-3">
                    <label for="biaya_lain" class="form-label">Biaya Lain-lain</label>
                    <input type="text" name="biaya_lain" id="biaya_lain"
                        class="form-control rupiah @error('biaya_lain') is-invalid @enderror"
                        value="{{ old('biaya_lain') }}" placeholder="Biaya Lain (Opsional)">
                    @error('biaya_lain')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>


                <div class="mt-4 text-end">
                    <a href="{{ route('keuangan.pendapatan.list') }}" class="btn btn-secondary">
                        Kembali
                    </a>
                    <button type="submit" class="btn btn-primary" id="btn-submit">
                        <span class="spinner-border spinner-border-sm d-none" id="submit-spinner" role="status"
                            aria-hidden="true"></span>
                        <span id="submit-text">Simpan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const jenisSelect = document.getElementById('jenis_pendapatan');
            const debiturCheckContainer = document.getElementById('debitur-check-container');
            const adaDebiturCheck = document.getElementById('ada_debitur_check');
            const debiturSection = document.getElementById('debitur-section');
            const namaPelanggan = document.getElementById('nama_pelanggan');
            const piutangContainer = document.getElementById('piutang_aktif_container');
            const hutangContainer = document.getElementById('hutang_aktif_container');
            const piutangSelect = document.getElementById('piutang_aktif');
            const hutangSelect = document.getElementById('hutang_aktif');
            const jumlahPiutangContainer = document.getElementById('jumlah_piutang_container');
            const jumlahKreditContainer = document.getElementById('jumlah_kredit_container');

            const barangCheck = document.getElementById('barang_terjual_check');
            const barangSection = document.getElementById('barang-section');
            const barangList = document.getElementById('barang-list');
            const tambahBarangBtn = document.getElementById('tambah-barang');
            const jumlahPenjualan = document.getElementById('jumlah_penjualan');

            const piutangOptions = Array.from(document.querySelectorAll('#piutang_aktif option.piutang-option'));
            const hutangOptions = Array.from(document.querySelectorAll('#hutang_aktif option.hutang-option'));

            let barangIndex = 0;

            @php
                $barangItems = $barang->map(fn ($item) => [
                    'id' => $item->id,
                    'nama' => (string) $item->nama,
                    'harga_jual_per_unit' => (float) $item->harga_jual_per_unit,
                    'harga_formatted' => number_format($item->harga_jual_per_unit, 0, ',', '.'),
                    'saldo_akhir' => $item->getSaldoAkhir(),
                ])->values();
            @endphp
            const barangItems = @js($barangItems);

            function createBarangRow(index) {
                const row = document.createElement('div');
                row.className = 'barang-row row mb-2 align-items-end';
                row.dataset.index = String(index);

                const colBarang = document.createElement('div');
                colBarang.className = 'col-md-4';

                const labelBarang = document.createElement('label');
                labelBarang.className = 'form-label';
                labelBarang.textContent = 'Barang';
                const reqBarang = document.createElement('span');
                reqBarang.className = 'text-danger';
                reqBarang.textContent = '*';
                labelBarang.appendChild(reqBarang);

                const select = document.createElement('select');
                select.name = `barang_terjual[${index}]`;
                select.className = 'form-control barang-select';
                select.required = true;

                const defaultOption = document.createElement('option');
                defaultOption.value = '';
                defaultOption.disabled = true;
                defaultOption.selected = true;
                defaultOption.textContent = '-- Pilih Barang --';
                select.appendChild(defaultOption);

                barangItems.forEach(item => {
                    const option = document.createElement('option');
                    option.value = String(item.id);
                    option.dataset.harga = String(item.harga_jual_per_unit);
                    option.textContent = `${item.nama} - Rp ${item.harga_formatted} - Saldo: ${item.saldo_akhir}`;
                    select.appendChild(option);
                });

                colBarang.append(labelBarang, select);

                const colJumlah = document.createElement('div');
                colJumlah.className = 'col-md-2';
                const labelJumlah = document.createElement('label');
                labelJumlah.className = 'form-label';
                labelJumlah.textContent = 'Jumlah';
                const reqJumlah = document.createElement('span');
                reqJumlah.className = 'text-danger';
                reqJumlah.textContent = '*';
                labelJumlah.appendChild(reqJumlah);
                const inputJumlah = document.createElement('input');
                inputJumlah.type = 'number';
                inputJumlah.name = `jumlah_barang_dijual[${index}]`;
                inputJumlah.className = 'form-control jumlah-input';
                inputJumlah.min = '1';
                inputJumlah.required = true;
                colJumlah.append(labelJumlah, inputJumlah);

                const colPotongan = document.createElement('div');
                colPotongan.className = 'col-md-3';
                const labelPotongan = document.createElement('label');
                labelPotongan.className = 'form-label';
                labelPotongan.textContent = 'Potongan';
                const inputPotongan = document.createElement('input');
                inputPotongan.type = 'number';
                inputPotongan.name = `potongan_pembelian[${index}]`;
                inputPotongan.className = 'form-control potongan-input';
                inputPotongan.min = '0';
                colPotongan.append(labelPotongan, inputPotongan);

                const colSubtotal = document.createElement('div');
                colSubtotal.className = 'col-md-2';
                const labelSubtotal = document.createElement('label');
                labelSubtotal.className = 'form-label';
                labelSubtotal.textContent = 'Subtotal';
                const inputSubtotal = document.createElement('input');
                inputSubtotal.type = 'number';
                inputSubtotal.className = 'form-control subtotal-input';
                inputSubtotal.readOnly = true;
                colSubtotal.append(labelSubtotal, inputSubtotal);

                const colHapus = document.createElement('div');
                colHapus.className = 'col-md-1';
                const hapusBtn = document.createElement('button');
                hapusBtn.type = 'button';
                hapusBtn.className = 'btn btn-danger btn-sm hapus-barang';
                const trashIcon = document.createElement('i');
                trashIcon.className = 'bi bi-trash';
                hapusBtn.appendChild(trashIcon);
                colHapus.appendChild(hapusBtn);

                row.append(colBarang, colJumlah, colPotongan, colSubtotal, colHapus);
                return row;
            }

            function updateForm() {
                const jenis = jenisSelect.value;
                let adaDebitur = adaDebiturCheck.checked;

                // Reset semua
                debiturCheckContainer.classList.add('d-none');
                debiturSection.classList.add('d-none');
                namaPelanggan.setAttribute('disabled', 'disabled');
                namaPelanggan.removeAttribute('required');
                piutangContainer.classList.add('d-none');
                hutangContainer.classList.add('d-none');
                jumlahPiutangContainer.classList.add('d-none');
                jumlahKreditContainer.classList.add('d-none');
                piutangSelect.setAttribute('disabled', 'disabled');
                hutangSelect.setAttribute('disabled', 'disabled');
                
                const tanggalKreditSection = document.getElementById('tanggal-kredit-section');
                if (tanggalKreditSection) {
                    tanggalKreditSection.classList.add('d-none');
                    document.getElementById('tanggal_pesan').removeAttribute('required');
                    document.getElementById('tanggal_kirim').removeAttribute('required');
                }

                if (jenis === 'piutang' || jenis === 'kredit' || jenis === 'pelunasan_piutang') {
                    adaDebiturCheck.checked = true;
                    adaDebitur = true;
                    
                    if (tanggalKreditSection && (jenis === 'piutang' || jenis === 'kredit')) {
                        tanggalKreditSection.classList.remove('d-none');
                        document.getElementById('tanggal_pesan').setAttribute('required', 'required');
                        document.getElementById('tanggal_kirim').setAttribute('required', 'required');
                    }
                    // debiturCheckContainer stays hidden because it's forced
                } else if (jenis === 'tunai' || jenis === 'lain_lain') {
                    debiturCheckContainer.classList.remove('d-none');
                }

                if (adaDebitur && (jenis === 'piutang' || jenis === 'kredit' || jenis === 'pelunasan_piutang' ||
                        jenis === 'tunai' || jenis === 'lain_lain')) {
                    debiturSection.classList.remove('d-none');
                    namaPelanggan.removeAttribute('disabled');
                    namaPelanggan.setAttribute('required', 'required');

                    resetSelect(piutangSelect, '-- Pilih Piutang Aktif --');
                    resetSelect(hutangSelect, '-- Pilih Hutang Aktif --');

                    if (namaPelanggan.value) {
                        showRelatedSelect(jenis, namaPelanggan.value);
                    }
                }

                if (jenis === 'piutang') {
                    jumlahPiutangContainer.classList.remove('d-none');
                } else if (jenis === 'kredit') {
                    jumlahKreditContainer.classList.remove('d-none');
                }

                const jumlahPendapatanContainer = document.getElementById('jumlah_pendapatan_container');
                const jumlahPenjualanAsterisk = document.getElementById('jumlah_penjualan_asterisk');
                if (jenis === 'kredit') {
                    if (jumlahPendapatanContainer) jumlahPendapatanContainer.classList.add('d-none');
                    jumlahPenjualan.removeAttribute('required');
                } else {
                    if (jumlahPendapatanContainer) jumlahPendapatanContainer.classList.remove('d-none');
                    jumlahPenjualan.setAttribute('required', 'required');
                }

                hitungTotal();
            }

            function resetSelect(select, placeholder) {
                select.innerHTML = `<option value="" disabled selected>${placeholder}</option>`;
                select.setAttribute('disabled', 'disabled');
            }

            function showRelatedSelect(jenis, debiturId) {
                if (jenis === 'piutang' || jenis === 'pelunasan_piutang') {
                    piutangContainer.classList.remove('d-none');
                    filterAndPopulate(piutangSelect, piutangOptions, debiturId, '-- Pilih Piutang Aktif --');
                } else if (jenis === 'kredit') {
                    hutangContainer.classList.remove('d-none');
                    filterAndPopulate(hutangSelect, hutangOptions, debiturId, '-- Pilih Hutang Aktif --');
                }
            }

            function filterAndPopulate(select, options, debiturId, placeholder) {
                select.innerHTML = '';
                const matches = options.filter(opt => opt.getAttribute('data-debitur') === debiturId);
                if (matches.length === 0) {
                    select.innerHTML = `<option value="" disabled selected>-- Tidak ada data aktif --</option>`;
                    select.setAttribute('disabled', 'disabled');
                    return;
                }
                const placeholderOpt = document.createElement('option');
                placeholderOpt.value = '';
                placeholderOpt.text = placeholder;
                placeholderOpt.disabled = true;
                placeholderOpt.selected = true;
                select.appendChild(placeholderOpt);
                matches.forEach(opt => select.appendChild(opt.cloneNode(true)));
                select.removeAttribute('disabled');
            }

            function toggleBarangSection() {
                if (barangCheck.checked) {
                    barangSection.classList.add('d-none');
                    barangList.replaceChildren();
                    let anInstance = AutoNumeric.getAutoNumericElement(jumlahPenjualan);
                    if (anInstance) {
                        anInstance.set(0);
                    } else {
                        jumlahPenjualan.value = 0;
                    }
                    jumlahPenjualan.removeAttribute('readonly');
                    document.querySelector('label[for="jumlah_penjualan"]').innerText = 'Jumlah Pendapatan';
                } else {
                    barangSection.classList.remove('d-none');
                    jumlahPenjualan.setAttribute('readonly', 'readonly');
                    document.querySelector('label[for="jumlah_penjualan"]').innerText =
                        'Jumlah Pendapatan (Otomatis)';
                    if (barangList.children.length === 0) {
                        tambahBarang();
                    }
                }
            }

            function tambahBarang() {
                const newRow = createBarangRow(barangIndex);
                barangList.appendChild(newRow);
                attachRowEvents(newRow);
                barangIndex++;
            }

            function attachRowEvents(row) {
                const select = row.querySelector('.barang-select');
                const jumlahInput = row.querySelector('.jumlah-input');
                const potonganInput = row.querySelector('.potongan-input');
                const subtotalInput = row.querySelector('.subtotal-input');
                const hapusBtn = row.querySelector('.hapus-barang');

                function hitungSubtotal() {
                    const selectedOption = select.options[select.selectedIndex];
                    const harga = selectedOption ? parseFloat(selectedOption.getAttribute('data-harga')) || 0 : 0;
                    const qty = parseInt(jumlahInput.value) || 0;
                    const potongan = parseFloat(potonganInput.value) || 0;
                    const subtotal = Math.max((harga * qty) - potongan, 0);
                    subtotalInput.value = subtotal;
                    hitungTotal();
                }

                select.addEventListener('change', hitungSubtotal);
                jumlahInput.addEventListener('input', hitungSubtotal);
                potonganInput.addEventListener('input', hitungSubtotal);
                hapusBtn.addEventListener('click', function() {
                    row.remove();
                    hitungTotal();
                });
            }

            function hitungTotal() {
                let total = 0;
                document.querySelectorAll('.subtotal-input').forEach(input => {
                    total += parseFloat(input.value) || 0;
                });
                let anInstance = AutoNumeric.getAutoNumericElement(jumlahPenjualan);
                if (anInstance) {
                    anInstance.set(total);
                } else {
                    jumlahPenjualan.value = total;
                }

            }

            // Saat piutang aktif dipilih
            piutangSelect.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                const nominal = selectedOption ? parseFloat(selectedOption.getAttribute('data-nominal')) ||
                    0 : 0;
                if (nominal > 0) {
                    document.getElementById('jumlah_piutang').value = nominal;
                }
            });

            // Saat hutang aktif dipilih
            hutangSelect.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                const nominal = selectedOption ? parseFloat(selectedOption.getAttribute('data-nominal')) ||
                    0 : 0;
                if (nominal > 0) {
                    document.getElementById('jumlah_kredit').value = nominal;
                }
            });

            jenisSelect.addEventListener('change', updateForm);
            adaDebiturCheck.addEventListener('change', updateForm);
            namaPelanggan.addEventListener('change', function() {
                const jenis = jenisSelect.value;
                if (this.value && (jenis === 'piutang' || jenis === 'kredit' || jenis ===
                        'pelunasan_piutang')) {
                    showRelatedSelect(jenis, this.value);
                } else {
                    piutangContainer.classList.add('d-none');
                    hutangContainer.classList.add('d-none');
                }
            });

            barangCheck.addEventListener('change', toggleBarangSection);
            tambahBarangBtn.addEventListener('click', tambahBarang);

            updateForm();
            toggleBarangSection();

            // AutoNumeric
            new AutoNumeric.multiple('.rupiah', {
                digitGroupSeparator: '.',
                decimalCharacter: ',',
                decimalPlaces: 0,
                unformatOnSubmit: true,
                currencySymbol: 'Rp ',
                minimumValue: '0'
            });

            @if (session('success'))
                Swal.fire({
                    icon: 'success',
                    title: 'Sukses!',
                    text: "{{ session('success') }}",
                    showConfirmButton: false,
                    timer: 2500,
                    toast: true,
                    position: 'top-end',
                });
            @endif

            @if (session('error'))
                Swal.fire({
                    icon: 'error',
                    title: 'Oops!',
                    text: "{{ session('error') }}",
                    showConfirmButton: false,
                    timer: 5000,
                    toast: true,
                    position: 'top-end',
                });
            @endif

            // ======== Loading Setelah Submit ========
            const form = document.getElementById('pendapatan-form');
            const btnSubmit = document.getElementById('btn-submit');
            const submitSpinner = document.getElementById('submit-spinner');
            const submitText = document.getElementById('submit-text');

            if (form) {
                form.addEventListener('submit', function(e) {
                    if (btnSubmit) {
                        if (submitSpinner) submitSpinner.classList.remove('d-none');
                        if (submitText) submitText.innerText = 'Menyimpan...';
                    }
                    form.querySelectorAll('button').forEach(btn => btn.disabled = true);
                });
            }
        });
    </script>
@endpush
