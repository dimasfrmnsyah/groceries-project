@extends('layouts.app')

@section('content')
    <h4>Hapus Satuan</h4>
    <div class="card">
        <div class="card-body">
            <p>Hapus satuan <strong>{{ $unit->unit_name }}</strong>?</p>
            <p class="text-muted">Satuan akan dinonaktifkan dari daftar pilihan. Data produk dan riwayat transaksi tetap tersimpan.</p>
            <form method="POST" action="{{ route('master-unit.delete', $unit->id) }}">
                @csrf
                @method('DELETE')
                <a href="{{ route('master-unit.index') }}" class="btn btn-secondary">Batal</a>
                <button type="submit" class="btn btn-danger">Ya, hapus</button>
            </form>
        </div>
    </div>
@endsection
