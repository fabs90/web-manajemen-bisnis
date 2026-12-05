<?php

namespace App\Services;

use App\Jobs\SendSuratPengirimanBarangJob;
use App\Models\Barang;
use App\Models\KartuGudang;
use App\Models\SPB\SuratPengirimanBarang;
use App\Models\SPB\SuratPengirimanBarangDetail;
use App\Models\SPP\SuratPesananPenjualan;
use App\Models\SPP\SuratPesananPenjualanDetail;
use Barryvdh\DomPDF\Facade\Pdf;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SuratPengirimanBarangService
{
    public function __construct(protected FileUploadService $fileUploadService) {}

    public function store($data)
    {
        DB::beginTransaction();
        try {
            $userEmail = Auth::user()->email ?? 'system@email.com';

            // Handle TTD Pengirim
            $ttdPengirimPath = null;
            if (request()->hasFile('ttd_pengirim')) {
                $ttdPengirimPath = $this->fileUploadService->upload(
                    request()->file('ttd_pengirim'),
                    'surat/spb/ttd_pengirim',
                    $userEmail
                );
            }

            // Handle TTD Penerima
            $ttdPenerimaPath = null;
            if (request()->hasFile('ttd_penerima')) {
                $ttdPenerimaPath = $this->fileUploadService->upload(
                    request()->file('ttd_penerima'),
                    'surat/spb/ttd_penerima',
                    $userEmail
                );
            }

            $spp = SuratPesananPenjualan::query()
                ->where('user_id', auth()->id())
                ->findOrFail($data['spp_id']);

            // Simpan header SPB
            $spb = SuratPengirimanBarang::create([
                'spp_id' => null,
                'pesanan_penjualan_id' => $spp->id,
                'nomor_pengiriman_barang' => $data['nomor_pengiriman_barang'],
                'tanggal_terima' => $data['tanggal_terima'],
                'status_pengiriman' => $data['status_pengiriman'],
                'jenis_pengiriman' => $data['jenis_pengiriman'],
                'keadaan' => $data['keadaan'],
                'keterangan' => $data['keterangan'],
                'nama_penerima' => $data['nama_penerima'],
                'nama_pengirim' => $data['nama_pengirim'],
                'ttd_pengirim' => $ttdPengirimPath,
                'ttd_penerima' => $ttdPenerimaPath,
                'user_id' => auth()->user()->id,
            ]);

            // Simpan detail barang
            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    $sppDetail = SuratPesananPenjualanDetail::query()
                        ->where('pesanan_penjualan_id', $spp->id)
                        ->findOrFail($item['spp_detail_id']);

                    $spbDetail = SuratPengirimanBarangDetail::create([
                        'spb_id' => $spb->id,
                        'spp_detail_id' => null,
                        'pesanan_penjualan_detail_id' => $sppDetail->id,
                        'jumlah_dikirim' => $item['jumlah_dikirim'] ?? 0,
                        'keterangan' => $item['keterangan'] ?? null,
                    ]);

                    // Pengurangan stok (Kartu Gudang)
                    $qtyDikirim = $item['jumlah_dikirim'] ?? 0;
                    if ($qtyDikirim > 0) {
                        if ($sppDetail) {
                            $barang = null;
                            if ($sppDetail->barang_id) {
                                $barang = Barang::where('id', $sppDetail->barang_id)->where('user_id', auth()->id())->first();
                            } else {
                                $barang = Barang::where('nama', $sppDetail->nama_barang)->where('user_id', auth()->id())->first();
                            }

                            if ($barang) {
                                $lastKartu = KartuGudang::where('barang_id', $barang->id)
                                    ->where('user_id', auth()->id())
                                    ->latest()
                                    ->first();

                                $saldoPersatuanSebelumnya = $lastKartu->saldo_persatuan ?? 0;
                                $saldoPerKemasanSebelumnya = $lastKartu->saldo_perkemasan ?? 0;

                                $diterima = 0;
                                $dikeluarkan = $qtyDikirim;

                                $saldoPersatuanBaru = $saldoPersatuanSebelumnya + $diterima - $dikeluarkan;

                                $pcsPerKemasan = $barang->jumlah_unit_per_kemasan ?: 1;
                                $saldoPerKemasanBaru = $saldoPerKemasanSebelumnya +
                                    round(($diterima - $dikeluarkan) / $pcsPerKemasan, 0);

                                KartuGudang::create([
                                    'barang_id' => $barang->id,
                                    'tanggal' => $data['tanggal_pengiriman'] ?? now(),
                                    'diterima' => $diterima,
                                    'dikeluarkan' => $dikeluarkan,
                                    'uraian' => 'Pengiriman Penjualanan Barang - '.$spb->nomor_pengiriman_barang,
                                    'saldo_persatuan' => $saldoPersatuanBaru,
                                    'saldo_perkemasan' => $saldoPerKemasanBaru,
                                    'user_id' => auth()->id(),
                                ]);
                            }
                        }
                    }
                }
            }

            DB::commit();

            // Dispatch job email
            SendSuratPengirimanBarangJob::dispatch($spb, auth()->user());

            return $spb;
        } catch (Exception $e) {
            DB::rollback();
            Log::error('Error creating Surat Pengiriman Barang', [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function generatePdf($id)
    {
        try {
            $data = SuratPengirimanBarang::with([
                'pesananPembelian.pelanggan',
                'pesananPembelian',
                'pesananPenjualan.pelanggan',
                'pesananPenjualan',
                'suratPengirimanBarangDetail.pesananPembelianDetail',
                'suratPengirimanBarangDetail.pesananPenjualanDetail',
            ])
                ->where('user_id', auth()->id())
                ->findOrFail($id);
            $profileUser = Auth::user();

            $pdf = Pdf::loadView(
                'administrasi.surat.surat-pengiriman-barang.template-pdf',
                compact('data', 'profileUser'),
            )->setPaper('A4', 'portrait');

            return $pdf->download(
                Str::slug('Surat Pengiriman Barang-'.
                    $data->nomor_pengiriman_barang)
                .'.pdf',
            );
        } catch (Exception $e) {
            Log::error('Error generate SPB PDF', [
                'id' => $id,
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Gagal mendownload PDF SPB!');
        }
    }

    public function update($id, $data)
    {
        DB::beginTransaction();
        try {
            $spb = SuratPengirimanBarang::where('id', $id)
                ->where('user_id', auth()->id())
                ->firstOrFail();

            $userEmail = Auth::user()->email ?? 'system@email.com';

            // Jangan update foreign key SPP yang tidak boleh berubah
            unset($data['spp_id']);
            unset($data['pesanan_penjualan_id']);

            // Handle TTD Pengirim
            if (request()->hasFile('ttd_pengirim')) {
                if ($spb->ttd_pengirim) {
                    $this->fileUploadService->delete($spb->ttd_pengirim);
                }
                $data['ttd_pengirim'] = $this->fileUploadService->upload(
                    request()->file('ttd_pengirim'),
                    'surat/spb/ttd_pengirim',
                    $userEmail
                );
            } else {
                unset($data['ttd_pengirim']);
            }

            // Handle TTD Penerima
            if (request()->hasFile('ttd_penerima')) {
                if ($spb->ttd_penerima) {
                    $this->fileUploadService->delete($spb->ttd_penerima);
                }
                $data['ttd_penerima'] = $this->fileUploadService->upload(
                    request()->file('ttd_penerima'),
                    'surat/spb/ttd_penerima',
                    $userEmail
                );
            } else {
                unset($data['ttd_penerima']);
            }

            $spb->update($data);

            // Update detail barang
            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    if (isset($item['spb_detail_id'])) {
                        $detail = SuratPengirimanBarangDetail::query()
                            ->where('spb_id', $spb->id)
                            ->find($item['spb_detail_id']);
                        if ($detail) {
                            $oldJumlahDikirim = $detail->jumlah_dikirim;
                            $newJumlahDikirim = $item['jumlah_dikirim'] ?? 0;

                            $detail->update([
                                'jumlah_dikirim' => $newJumlahDikirim,
                                'keterangan' => $item['keterangan'] ?? null,
                            ]);

                            // Penyesuaian stok jika jumlah berubah
                            if ($oldJumlahDikirim != $newJumlahDikirim) {
                                $sppDetail = $detail->pesananPenjualanDetail;
                                if ($sppDetail) {
                                    $barang = null;
                                    if ($sppDetail->barang_id) {
                                        $barang = Barang::where('id', $sppDetail->barang_id)->where('user_id', auth()->id())->first();
                                    } else {
                                        $barang = Barang::where('nama', $sppDetail->nama_barang)->where('user_id', auth()->id())->first();
                                    }

                                    if ($barang) {
                                        $lastKartu = KartuGudang::where('barang_id', $barang->id)
                                            ->where('user_id', auth()->id())
                                            ->latest()
                                            ->first();

                                        $saldoPersatuanSebelumnya = $lastKartu->saldo_persatuan ?? 0;
                                        $saldoPerKemasanSebelumnya = $lastKartu->saldo_perkemasan ?? 0;

                                        $selisih = $newJumlahDikirim - $oldJumlahDikirim;

                                        if ($selisih > 0) {
                                            $diterima = 0;
                                            $dikeluarkan = $selisih;
                                        } else {
                                            $diterima = abs($selisih);
                                            $dikeluarkan = 0;
                                        }

                                        $saldoPersatuanBaru = $saldoPersatuanSebelumnya + $diterima - $dikeluarkan;

                                        $pcsPerKemasan = $barang->jumlah_unit_per_kemasan ?: 1;
                                        $saldoPerKemasanBaru = $saldoPerKemasanSebelumnya +
                                            round(($diterima - $dikeluarkan) / $pcsPerKemasan, 0);

                                        KartuGudang::create([
                                            'barang_id' => $barang->id,
                                            'tanggal' => now(),
                                            'diterima' => $diterima,
                                            'dikeluarkan' => $dikeluarkan,
                                            'uraian' => 'Penyesuaian Pengiriman Barang - '.$spb->nomor_pengiriman_barang,
                                            'saldo_persatuan' => $saldoPersatuanBaru,
                                            'saldo_perkemasan' => $saldoPerKemasanBaru,
                                            'user_id' => auth()->id(),
                                        ]);
                                    }
                                }
                            }
                        }
                    }
                }
            }

            DB::commit();

            return true;
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Failed updating SPB: ', [
                'spb_id' => $id,
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);
            throw $e;
        }
    }

    public function destroy($id)
    {
        DB::beginTransaction();
        try {
            $spb = SuratPengirimanBarang::with('suratPengirimanBarangDetail')->where('id', $id)
                ->where('user_id', auth()->id())
                ->firstOrFail();

            // Reversal Stok
            foreach ($spb->suratPengirimanBarangDetail as $item) {
                if ($item->jumlah_dikirim > 0) {
                    $sppDetail = $item->pesananPenjualanDetail;
                    if ($sppDetail) {
                        $barang = null;
                        if ($sppDetail->barang_id) {
                            $barang = Barang::where('id', $sppDetail->barang_id)->where('user_id', auth()->id())->first();
                        } else {
                            $barang = Barang::where('nama', $sppDetail->nama_barang)->where('user_id', auth()->id())->first();
                        }

                        if ($barang) {
                            $lastKartu = KartuGudang::where('barang_id', $barang->id)
                                ->where('user_id', auth()->id())
                                ->latest()
                                ->first();

                            $saldoPersatuanSebelumnya = $lastKartu->saldo_persatuan ?? 0;
                            $saldoPerKemasanSebelumnya = $lastKartu->saldo_perkemasan ?? 0;

                            $diterima = $item->jumlah_dikirim;
                            $dikeluarkan = 0;

                            $saldoPersatuanBaru = $saldoPersatuanSebelumnya + $diterima - $dikeluarkan;

                            $pcsPerKemasan = $barang->jumlah_unit_per_kemasan ?: 1;
                            $saldoPerKemasanBaru = $saldoPerKemasanSebelumnya +
                                round(($diterima - $dikeluarkan) / $pcsPerKemasan, 0);

                            KartuGudang::create([
                                'barang_id' => $barang->id,
                                'tanggal' => now(),
                                'diterima' => $diterima,
                                'dikeluarkan' => $dikeluarkan,
                                'uraian' => 'Pembatalan Pengiriman Barang - '.$spb->nomor_pengiriman_barang,
                                'saldo_persatuan' => $saldoPersatuanBaru,
                                'saldo_perkemasan' => $saldoPerKemasanBaru,
                                'user_id' => auth()->id(),
                            ]);
                        }
                    }
                }
            }

            // Faktur Penjualan otomatis terhapus jika kita set cascade di DB atau manual di controller
            if ($spb->fakturPenjualan) {
                app(AdministrasiFakturService::class)->destroy($spb->fakturPenjualan->id);
            }

            $spb->suratPengirimanBarangDetail()->delete();
            $spb->delete();
            DB::commit();

            return true;
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Gagal menghapus SPB', [
                'spb_id' => $id,
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }
}
