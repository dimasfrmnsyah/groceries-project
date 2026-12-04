@extends('layouts.app')

@section('css')
    <link href="{{ asset('assets/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />

@endsection

@section('content')
    <div class="page-breadcrumb d-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Pembelian</div>
        <div class="ms-auto">
            <div class="btn-group">
                <a href="{{ route('purchase.create') }}" class="btn btn-success">+ Tambah</a>
            </div>
        </div>
    </div>

    <h6 class="mb-0 text-uppercase">Data Pembelian</h6>
    <hr />
    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('purchase.index') }}" class="row g-2 align-items-end mb-3">
                <div class="col-sm-4 col-md-3">
                    <label for="purchase-date" class="form-label">Tanggal Pembelian</label>
                    <input type="date" id="purchase-date" name="date" class="form-control"
                           value="{{ $date ?? '' }}">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="{{ route('purchase.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
            <div class="table-responsive">
                <table id="table-purchase" class="table table-striped table-bordered" style="width:100%">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Supplier</th>
                            <th>Total Harga</th>
                            <th>Toko</th>
                            <th>Dilakukan Oleh</th>
                            <th>Dibuat Pada</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script src="{{ asset('assets/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>
    <script src="https://cdn.datatables.net/plug-ins/1.11.5/dataRender/datetime.js"></script>

    <script>
        $(document).ready(function () {
            $('#table-purchase').DataTable({
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ route('purchase.index') }}",
                    data: function (data) {
                        data.date = @json($date ?? '');
                    }
                },
                columns: [
                    {
                        data: null,
                        render: function (data, type, row, meta) {
                            return meta.row + meta.settings._iDisplayStart + 1;
                        }
                    },
                    { data: 'supplier_name', name: 'supplier_name' },
                    { data: 'total_price', name: 'total_price' },
                    { data: 'store_name', name: 'store_name' },
                    { data: 'creator_name', name: 'creator_name' },
                    {
                        data: 'created_at',
                        name: 'created_at',
                        render: function (data) {
                            return moment(data).format('DD MMM YYYY');
                        }
                    },
                    { data: 'action', name: 'action', orderable: false, searchable: false, className: 'text-center align-self-center' }
                ]
            });
        });
    </script>
@endsection
