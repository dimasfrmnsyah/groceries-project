@extends('layouts.app')

@section('content')
    <div class="page-breadcrumb d-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Lihat Pembelian</div>
        <div class="ms-auto">
            <a href="{{ route('purchase.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h5>Detail Pembelian #{{ $purchase->id }}</h5>
            <dl class="row mb-4">
                <dt class="col-sm-3">Supplier</dt>
                <dd class="col-sm-9">{{ $purchase->supplier?->code === 'SO-ADJ' ? '-' : ($purchase->supplier?->name ?? '-') }}</dd>
                <dt class="col-sm-3">Toko</dt>
                <dd class="col-sm-9">{{ $purchase->store?->store_name ?? '-' }}</dd>
                <dt class="col-sm-3">Dilakukan Oleh</dt>
                <dd class="col-sm-9">{{ $purchase->creator?->name ?? '-' }}</dd>
                <dt class="col-sm-3">Dibuat Pada</dt>
                <dd class="col-sm-9">{{ $purchase->created_at?->format('d/m/Y H:i') ?? '-' }}</dd>
                <dt class="col-sm-3">Total Harga Pembelian</dt>
                <dd class="col-sm-9">Rp {{ number_format($purchase->total_price, 0, ',', '.') }}</dd>
            </dl>

            <h6>Daftar Produk</h6>
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="table-light">
                        <tr><th>No</th><th>Kode</th><th>Produk</th><th>Jumlah</th><th>Deskripsi</th></tr>
                    </thead>
                    <tbody>
                        @forelse($purchase->incomingGoods as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $item->product?->product_code ?? '-' }}</td>
                                <td>{{ $item->product?->product_name ?? 'Produk tidak ditemukan' }}</td>
                                <td>{{ number_format($item->stock, 0, ',', '.') }}</td>
                                <td>{{ $item->description ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center">Tidak ada produk pada pembelian ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
