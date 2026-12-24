@extends('pegawai.layouts.app')

@section('title', 'Detail Pesanan ' . $checkout->order_id . ' - ' . $namaToko)
@php $activ = 'pesanan'; @endphp

@section('content')
    <div class="d-flex" style="flex: 1">
        <div class="main-content">
            <div class="mb-3">
                <a href="{{ route('pegawai.pesanan') }}" class="btn btn-pink-outline btn-sm">
                    <i class="fa-solid fa-arrow-left"></i> Kembali
                </a>
            </div>

            <div class="card-pink p-4">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 gap-2">
                    <h1 class="h4 mb-0">Pesanan {{ $checkout->order_id }}</h1>
                    <span class="badge rounded-pill text-bg-{{ $checkout->statusColor() }}">
                        {{ $checkout->statusLabel() }}
                    </span>
                </div>

                @if ($checkout->status === 'pending')
                    <div class="alert alert-warning">
                        <i class="fa-solid fa-clock"></i> Pesanan otomatis dibatalkan pada
                        <strong>{{ $checkout->created_at->addHours(24)->format('d M Y H:i') }}</strong>
                        jika pembayaran belum diterima.
                    </div>
                @elseif ($checkout->status === 'paid')
                    <div class="alert alert-warning">
                        <i class="fa-solid fa-clock"></i> Pesanan otomatis dibatalkan (dana dikembalikan) pada
                        <strong>{{ optional($checkout->paid_at)->addDays(3)->format('d M Y H:i') }}</strong>
                        jika belum diproses.
                    </div>
                @elseif ($checkout->status === 'processed')
                    <div class="alert alert-warning">
                        <i class="fa-solid fa-clock"></i> Pesanan otomatis dibatalkan (dana dikembalikan) pada
                        <strong>{{ $checkout->updated_at->addDays(3)->format('d M Y H:i') }}</strong>
                        jika tidak ada tanggapan.
                    </div>
                @endif

                @if (in_array($checkout->status, ['refunded', 'partially_refunded', 'cancelled'], true) && $checkout->cancel_reason)
                    <div class="summary-box mb-3">
                        <div class="form-label-pink">Alasan Pembatalan</div>
                        <div>{{ $checkout->cancel_reason }}</div>
                        <div class="small text-muted">
                            Diajukan oleh: {{ $checkout->cancel_from === 'customer' ? 'Customer' : 'Pegawai' }}
                        </div>
                    </div>
                @endif

                <div class="summary-box mb-3">
                    <div class="form-label-pink">Customer</div>
                    <div>{{ $checkout->customer_name }} · {{ $checkout->customer_telp }}</div>
                    <div class="small text-muted">{{ $checkout->customer_email }}</div>
                    @if ($checkout->pegawai)
                        <div class="small text-muted mt-1">Diproses oleh: {{ $checkout->pegawai->nama_pegawai }}
                            @if ($checkout->pegawai->trashed())
                                <span class="fst-italic">(akun sudah dihapus)</span>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="summary-box mb-3">
                    <div class="form-label-pink">Alamat Pengiriman</div>
                    <div>{{ $checkout->shipping_address }}</div>
                    <div class="small text-muted">
                        {{ $checkout->shipping_courier }} {{ $checkout->shipping_service }}
                        @if ($checkout->berat_total > 0)
                            · {{ rtrim(rtrim(number_format($checkout->berat_total, 1, ',', '.'), '0'), ',') }} kg
                        @endif
                    </div>
                </div>

                @if (($trackingFake || $fakeResi) && $checkout->no_resi
                    && in_array($checkout->status, ['shipping', 'delivered', 'completed'], true))
                    <div class="alert alert-warning py-2 px-3 mb-3 d-flex align-items-center gap-2" role="alert">
                        <i class="fa-solid fa-flask"></i>
                        <span class="small">
                            @if ($fakeResi)
                                Pesanan ini memakai <strong>resi palsu (test)</strong> yang tidak valid di tracking asli.
                            @elseif ($trackingFake)
                                Mode <code>TRACKING_FAKE</code> aktif: resi ini valid dan dicek via <strong>API asli</strong>.
                            @endif
                        </span>
                    </div>
                @endif

                @if ($tracking)
                    @include('components.tracking-timeline')
                @endif

                @if ($trackingFake && $checkout->status === 'shipping' && $checkout->no_resi)
                    <div class="mb-3 p-3 rounded-3 text-bg-warning border border-warning-subtle"
                        style="--bs-bg-opacity:.15">
                        <div class="form-label-pink fw-bold mb-2">
                            <i class="fa-solid fa-flask-vial"></i> Ubah Status Tracking
                            <span class="badge text-bg-warning">MODE UJI</span>
                        </div>
                        <div class="small text-muted mb-2">
                            Hanya simulasi karena <code>TRACKING_FAKE</code> aktif. Mengubah resi ke kata kunci
                            <code>DEL</code>/<code>TRK</code>/<code>PIC</code> untuk memicu progress palsu.
                        </div>
                        <form method="POST" action="{{ route('pegawai.ubahtracking', $checkout->id_checkout) }}">
                            @csrf
                            @php $resiUpper = strtoupper((string) $checkout->no_resi); @endphp
                            <div class="d-flex gap-2">
                                <select name="tracking_status"
                                    class="form-select form-control-pink @error('tracking_status') is-invalid @enderror">
                                    <option value="picked_up" @selected(str_contains($resiUpper, 'PIC'))>Picked Up</option>
                                    <option value="in_transit" @selected(str_contains($resiUpper, 'TRK'))>In Transit</option>
                                    <option value="delivered" @selected(str_contains($resiUpper, 'DEL'))>Delivered</option>
                                </select>
                                <button type="submit" class="btn btn-warning flex-shrink-0">
                                    <i class="fa-solid fa-arrows-rotate"></i> Ubah
                                </button>
                            </div>
                            @error('tracking_status')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </form>
                    </div>
                @endif

                <div class="summary-box mb-3">
                    <div class="form-label-pink">Barang</div>
                    @foreach ($checkout->items as $item)
                        <div class="d-flex justify-content-between mb-1">
                            <span>{{ $item->nama_barang }} @if ($item->varian_name)
                                    ({{ $item->varian_name }})
                                @endif × {{ $item->jumlah_barang }}
                                @if ($item->is_preorder)
                                    <span class="badge text-bg-warning ms-1">Preorder
                                        @if ($item->estimasi_preorder)
                                            ~{{ $item->estimasi_preorder }} hari
                                        @endif
                                    </span>
                                @endif
                            </span>
                            <span>Rp {{ number_format($item->subtotal, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="summary-box mb-3">
                    <div class="summary-row">
                        <span>Subtotal</span>
                        <span>Rp {{ number_format($checkout->subtotal, 0, ',', '.') }}</span>
                    </div>
                    <div class="summary-row">
                        <span>Diskon</span>
                        <span>- Rp {{ number_format($checkout->diskon_nominal, 0, ',', '.') }}</span>
                    </div>
                    @if ((float) $checkout->diskon_ongkir > 0)
                        <div class="summary-row">
                            <span>Diskon Ongkir</span>
                            <span>- Rp {{ number_format($checkout->diskon_ongkir, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    <div class="summary-row">
                        <span>Ongkos Kirim</span>
                        <span>Rp {{ number_format($checkout->shipping_cost, 0, ',', '.') }}</span>
                    </div>
                    <div class="summary-row total">
                        <span>Total</span>
                        <span>Rp {{ number_format($checkout->total_amount, 0, ',', '.') }}</span>
                    </div>
                </div>

                @if ($checkout->kritik_saran)
                    <div class="summary-box mb-3">
                        <div class="form-label-pink">Kritik & Saran</div>
                        <div>{{ $checkout->kritik_saran }}</div>
                    </div>
                @endif

                @if ($checkout->status === 'cancel_pending')
                    <div class="summary-box mb-3">
                        <div class="form-label-pink">Permintaan Pembatalan</div>
                        <div>Alasan customer: {{ $checkout->cancel_reason ?? '-' }}</div>
                        <div class="small text-muted">
                            Diajukan {{ optional($checkout->cancel_requested_at)->format('d M Y H:i') ?? '-' }} ·
                            Status sebelumnya: {{ $checkout->cancel_from ?? '-' }}
                            @if ($checkout->cancel_from === 'paid' || $checkout->cancel_from === 'processed')
                                (akan refund)
                            @endif
                        </div>
                    </div>

                    @if (auth('pegawai')->user()->canInventory())
                        <button type="button" class="btn btn-delete w-100 mb-2" data-bs-toggle="modal"
                            data-bs-target="#cancelModal">
                            <i class="fa-solid fa-xmark"></i> Proses Pembatalan
                        </button>
                    @else
                        <div class="alert alert-secondary mb-0">
                            <i class="fa-solid fa-lock"></i> Pemrosesan pembatalan & refund hanya dapat dilakukan
                            pegawai dengan akses <strong>Inventaris</strong>. Silakan hubungi pegawai dengan akses lebih tinggi.
                        </div>
                    @endif

                    <div class="modal fade" id="cancelModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Proses Pembatalan {{ $checkout->order_id }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>

                                <div class="modal-body">
                                    <form method="POST"
                                        action="{{ route('pegawai.cancelapprovepesanan', $checkout->id_checkout) }}"
                                        id="approve-form">
                                        @csrf

                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <div>
                                                <div class="fw-bold">
                                                    @if ($checkout->cancel_from === 'paid' || $checkout->cancel_from === 'processed')
                                                        Setujui Pembatalan (Refund Dana)
                                                    @else
                                                        Setujui Pembatalan
                                                    @endif
                                                </div>
                                                @if ($checkout->cancel_from === 'paid' || $checkout->cancel_from === 'processed')
                                                    <div class="small text-muted">
                                                        Dana dikembalikan ke customer ({{ $checkout->cancel_from === 'paid' ? 'Pembayaran Berhasil' : 'Diproses' }}
                                                        → pengembalian dana).
                                                    </div>
                                                @endif
                                            </div>
                                            <button type="submit" class="btn btn-delete">
                                                <i class="fa-solid fa-check"></i> Setujui
                                            </button>
                                        </div>
                                    </form>

                                    <hr>

                                    <form method="POST"
                                        action="{{ route('pegawai.cancelrejectpesanan', $checkout->id_checkout) }}"
                                        id="reject-form">
                                        @csrf
                                        <label class="form-label-pink">Tolak Pembatalan</label>
                                        <textarea name="cancel_response" rows="2" maxlength="255"
                                            class="form-control form-control-pink mb-2 @error('cancel_response') is-invalid @enderror"
                                            placeholder="Alasan menolak pembatalan (wajib)">{{ old('cancel_response') }}</textarea>
                                        @error('cancel_response')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                        <button type="submit" class="btn btn-delete-outline w-100">
                                            <i class="fa-solid fa-ban"></i> Tolak
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                @if ($checkout->status === 'paid')
                    <form method="POST" action="{{ route('pegawai.prosespesanan', $checkout->id_checkout) }}">
                        @csrf
                        <button type="submit" class="btn btn-pink w-100">
                            <i class="fa-solid fa-check"></i> Konfirmasi & Proses Pesanan
                        </button>
                    </form>
                @endif

                @if ($checkout->status === 'processed' || $checkout->status === 'shipping')
                    <form method="POST" action="{{ route('pegawai.kirimpesanan', $checkout->id_checkout) }}">
                        @csrf
                        <label class="form-label-pink mt-2">No Resi</label>
                        <input type="text" name="no_resi" value="{{ old('no_resi', $checkout->no_resi) }}"
                            class="form-control form-control-pink @error('no_resi') is-invalid @enderror"
                            placeholder="Masukkan no resi pengiriman" maxlength="50" @disabled($checkout->status === 'shipping') />
                        @error('no_resi')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        @if ($checkout->status === 'processed')
                            <button type="submit" class="btn btn-pink w-100 mt-2">
                                <i class="fa-solid fa-truck"></i> Konfirmasi Pesanan Dikirim
                            </button>
                        @endif
                    </form>
                @endif

                @if (in_array($checkout->status, ['paid', 'processed'], true))
                    @if (auth('pegawai')->user()->canInventory())
                        <button type="button" class="btn btn-delete w-100 mt-3" data-bs-toggle="modal"
                            data-bs-target="#refundModal">
                            <i class="fa-solid fa-ban"></i> Batalkan Pesanan & Refund
                        </button>

                        <div class="modal fade" id="refundModal" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Batalkan Pesanan {{ $checkout->order_id }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <form method="POST"
                                            action="{{ route('pegawai.cancelpesanan', $checkout->id_checkout) }}"
                                            id="refund-form">
                                            @csrf
                                            <p class="mb-2">
                                                Pesanan dibatalkan dan dana dikembalikan ke customer
                                                (Rp {{ number_format($checkout->total_amount, 0, ',', '.') }}).
                                            </p>
                                            <label class="form-label-pink">Alasan Pembatalan <span class="text-danger">*</span></label>
                                            <textarea name="cancel_reason" rows="2" maxlength="255" required
                                                class="form-control form-control-pink mb-2 @error('cancel_reason') is-invalid @enderror"
                                                placeholder="Alasan pembatalan (wajib)">{{ old('cancel_reason') }}</textarea>
                                            @error('cancel_reason')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <button type="submit" form="refund-form" class="btn btn-delete w-100">
                                                <i class="fa-solid fa-check"></i> Ya, Batalkan & Refund
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="alert alert-secondary mb-0 mt-3">
                            <i class="fa-solid fa-lock"></i> Pembatalan & refund hanya dapat dilakukan pegawai dengan
                            akses <strong>Inventaris</strong>. Silakan hubungi pegawai dengan akses lebih tinggi.
                        </div>
                    @endif
                @endif

                @if ($checkout->status !== 'paid' && $checkout->status !== 'processed' && $checkout->status !== 'shipping')
                    <div class="alert alert-success mb-0 mt-3">
                        <i class="fa-solid fa-circle-check"></i> Status pesanan: {{ $checkout->statusLabel() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
