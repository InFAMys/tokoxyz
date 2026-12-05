@if ($diskon->isEmpty())
    <div class="text-center py-4 text-muted">Tidak ada hasil</div>
@else
    <div class="table-responsive mobile-card-responsive">
        <table class="table table-pink table-borderless text-center mobile-card-table mb-0">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Diskon</th>
                    <th>Kode Diskon</th>
                    <th>Jumlah Diskon</th>
                    <th>Mulai-Akhir Diskon</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($diskon as $ds)
                    <tr>
                        <td data-label="No">{{ $diskon->firstItem() + $loop->index }}</td>
                        <td data-label="Nama Diskon">
                            {{ $ds->nama_diskon }}
                            @if ($ds->notified_at)
                                <span class="badge rounded-pill text-bg-success ms-1">Terkirim</span>
                            @endif
                        </td>
                        <td data-label="Kode Diskon">{{ $ds->kode_diskon }}</td>
                        <td data-label="Jumlah Diskon" class="text-center">
                            {{ (int) $ds->jumlah_diskon }}%
                            <div><small class="text-muted">{{ \App\Models\Diskon::TARGETS[$ds->target_diskon] ?? $ds->target_diskon }}</small></div>
                        </td>
                        <td data-label="Periode">
                            <div class="d-flex flex-column flex-sm-row justify-content-center align-items-center gap-1">
                                <span class="badge rounded-pill text-bg-success"
                                    style="font-size: 0.7rem; white-space: normal; overflow-wrap: anywhere">{{ \Carbon\Carbon::parse($ds->mulai_diskon)->format('d-m-Y H:i') }}</span>
                                <span>-</span>
                                <span class="badge rounded-pill text-bg-warning"
                                    style="font-size: 0.7rem; white-space: normal; overflow-wrap: anywhere">{{ \Carbon\Carbon::parse($ds->akhir_diskon)->format('d-m-Y H:i') }}</span>
                            </div>
                        </td>
                        <td data-label="Status">
                            @php
                                $now = now();
                                $expired =
                                    $ds->status_diskon == 'aktif' &&
                                    ($now < $ds->mulai_diskon || $now > $ds->akhir_diskon);
                            @endphp
                            @if ($expired)
                                <span class="badge rounded-pill text-bg-danger">Kadaluarsa</span>
                            @elseif ($ds->status_diskon == 'aktif')
                                <span class="badge rounded-pill text-bg-primary">Aktif</span>
                            @elseif ($ds->status_diskon == 'nonaktif')
                                <span class="badge rounded-pill text-bg-secondary">Nonaktif</span>
                            @elseif ($ds->status_diskon == 'kadaluarsa')
                                <span class="badge rounded-pill text-bg-danger">Kadaluarsa</span>
                            @endif
                        </td>
                        <td data-label="Aksi" class="mobile-card-actions">
                            <form action="{{ route('owner.senddiskon', $ds->id_diskon) }}" method="post"
                                class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-green btn-sm me-1"
                                    @disabled($ds->status_diskon !== 'aktif' || $expired || $ds->notified_at)>
                                    <i class="fa-solid fa-bell"></i> Kirim
                                </button>
                            </form>
                            <a href="{{ route('owner.ediskon', $ds->id_diskon) }}"
                                class="btn btn-edit-outline btn-sm me-1">
                                <i class="fa-solid fa-pen-to-square"></i> Edit
                            </a>
                            <button class="btn btn-delete-outline btn-sm" data-bs-toggle="modal"
                                data-bs-target="#deleteModal-{{ $ds->id_diskon }}">
                                <i class="fa-solid fa-trash"></i> Hapus
                            </button>
                            <div class="modal fade" id="deleteModal-{{ $ds->id_diskon }}" tabindex="-1"
                                aria-labelledby="deleteModal-{{ $ds->id_diskon }}Label" aria-hidden="true"
                                data-bs-backdrop="static">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content bg-pink">
                                        <div class="modal-header">
                                            <h1 class="modal-title fs-4" id="deleteModal-{{ $ds->id_diskon }}Label">
                                                Hapus Diskon ?
                                            </h1>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body text-center my-4">
                                            Hapus Diskon {{ $ds->nama_diskon }} ?
                                        </div>
                                        <div class="modal-footer mx-auto">
                                            <form action="{{ route('owner.deldiskon', $ds->id_diskon) }}"
                                                method="post">
                                                @csrf
                                                <button class="btn btn-delete btn-sm" type="submit">
                                                    <i class="fa-solid fa-trash"></i> HAPUS
                                                </button>
                                            </form>
                                            <button class="btn btn-green btn-sm" data-bs-dismiss="modal">
                                                <i class="fa-solid fa-xmark"></i> BATAL
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($diskon->hasPages())
        <nav class="mt-3">{{ $diskon->links() }}</nav>
    @endif
@endif
