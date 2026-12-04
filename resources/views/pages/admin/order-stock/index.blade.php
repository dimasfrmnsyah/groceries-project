@extends('layouts.app')

@section('content')
<style>
  .order-stock-table .po-cell {
    min-width: 140px;
  }

  .order-stock-table .po-input {
    min-width: 120px;
    text-align: right;
  }
</style>
<div class="container">
  <div class="row justify-content-center">
    <div class="col-lg-10">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Order Stock</h4>
        <div class="d-flex gap-2">
          @if(session('success')) <span class="text-success fw-bold">{{ session('success') }}</span> @endif
          @if(session('warning')) <span class="text-warning fw-bold">{{ session('warning') }}</span> @endif
          @if(session('error'))   <span class="text-danger fw-bold">{{ session('error') }}</span> @endif
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <form method="GET" action="{{ route('order-stock.index') }}" class="row g-2 align-items-end">
            @if($isSuperadmin)
              <div class="col-md-6">
                <label class="form-label">Pilih Toko</label>
                <select name="store" class="form-select" onchange="this.form.submit()">
                  <option value="">-- pilih toko --</option>
                  @foreach($stores as $store)
                    <option value="{{ $store->id }}" @selected($selected == $store->id)>{{ $store->store_name }}</option>
                  @endforeach
                </select>
              </div>
            @else
              <div class="col-md-6">
                <label class="form-label">Toko</label>
                <input type="text" class="form-control" value="{{ $currentStore ?? '-' }}" disabled>
              </div>
            @endif
            <div class="col-md-6">
              <label for="order-stock-search" class="form-label">Cari Produk</label>
              <div class="input-group">
                <input type="search" id="order-stock-search" name="q" class="form-control"
                       value="{{ $search ?? '' }}" placeholder="Nama produk / scan barcode">
                <button type="submit" class="btn btn-primary">Cari</button>
              </div>
            </div>
          </form>
        </div>
      </div>

      @if(!$selected)
        <div class="alert alert-info">Pilih toko untuk melihat produk yang perlu dipesan.</div>
      @else
      @if($items->isEmpty())
        <div class="alert alert-info">{{ ($search ?? '') !== '' ? 'Tidak ada produk yang perlu dipesan sesuai pencarian.' : 'Semua stok aman.' }}</div>
      @endif
      <form method="POST" action="{{ route('order-stock.restock') }}">
        @csrf
        <input type="hidden" name="idempotency_key" id="order-stock-idempotency-key" value="">
        <input type="hidden" name="store_id" value="{{ $selected }}">
        <div class="card">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="fw-bold">Produk di bawah stok minimum</span>
              <a href="{{ route('order-stock.export', ['store' => $selected, 'q' => $search ?? '']) }}" class="btn btn-sm btn-outline-success">Export Excel</a>
            </div>
            <div class="table-responsive">
              <table class="table table-striped order-stock-table">
                <thead>
                  <tr>
                    <th style="width:30px"><input type="checkbox" id="check-all"></th>
                    <th>Kode</th>
                    <th>Produk</th>
                    <th>Stok</th>
                    <th>Min</th>
                    <th>Max</th>
                    <th>Harga Beli</th>
                    <th>PO</th>
                    <th>Total Harga</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($items as $item)
                    <tr class="order-row" data-price="{{ $item->purchase_price ?? 0 }}">
                      <td><input type="checkbox" name="items[]" value="{{ $item->id }}" class="row-check"></td>
                      <td>{{ $item->product_code }}</td>
                      <td>{{ $item->product_name }}</td>
                      <td>{{ $item->stock_system }}</td>
                      <td>{{ $item->min_stock ?? '-' }}</td>
                      <td>{{ $item->max_stock ?? '-' }}</td>
                      <td>{{ number_format($item->purchase_price ?? 0, 0, ',', '.') }}</td>
                      <td class="po-cell">
                        <input type="number"
                               name="po_qty[{{ $item->id }}]"
                               class="form-control form-control-sm po-input"
                               min="0"
                               value="{{ $item->po_qty ?? 0 }}">
                      </td>
                      <td class="row-total fw-semibold">0</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
            <div class="d-flex justify-content-end mt-2">
              <div class="fw-bold">Total Harga Hasil Pencarian: <span id="grand-total">0</span></div>
            </div>
            <div id="order-stock-hidden-items"></div>
            <div class="text-end mt-3">
              <span class="me-2">Terpilih dari semua pencarian: <strong id="order-stock-selected-count">0</strong></span>
              <button type="submit" class="btn btn-primary" id="order-stock-submit">Checklist &amp; Restock ke Max</button>
            </div>
          </div>
        </div>
      </form>
      @endif
    </div>
  </div>
</div>
@endsection

@section('scripts')
<script>
  // Keep the draft across GET searches, isolated to this tab, user and store.
  const draftKey = 'order-stock-selection:' + @json((string) auth()->id()) + ':' + @json($selected);
  let selectedItems = {};
  try {
    if (@json(session('success') !== null)) window.sessionStorage.removeItem(draftKey);
    const saved = JSON.parse(window.sessionStorage.getItem(draftKey) || '{}');
    if (saved && typeof saved === 'object' && !Array.isArray(saved)) {
      for (const [id, qty] of Object.entries(saved)) {
        if (/^\d+$/.test(id) && typeof qty === 'string') selectedItems[id] = qty;
      }
    }
  } catch (error) {
    // Storage may be unavailable; the current page can still be submitted.
  }
  const orderRows = Array.from(document.querySelectorAll('.order-row'));
  const checkAll = document.getElementById('check-all');
  function saveSelection() {
    try { window.sessionStorage.setItem(draftKey, JSON.stringify(selectedItems)); } catch (error) {}
    const count = document.getElementById('order-stock-selected-count');
    if (count) count.textContent = String(Object.keys(selectedItems).length);
    if (checkAll) {
      const checked = orderRows.filter(row => row.querySelector('.row-check').checked).length;
      checkAll.checked = orderRows.length > 0 && checked === orderRows.length;
      checkAll.indeterminate = checked > 0 && checked < orderRows.length;
    }
  }
  function rememberRow(row) {
    const checkbox = row.querySelector('.row-check');
    if (checkbox.checked) selectedItems[checkbox.value] = row.querySelector('input[name^="po_qty"]').value;
    else delete selectedItems[checkbox.value];
  }
  orderRows.forEach(row => {
    const checkbox = row.querySelector('.row-check');
    const input = row.querySelector('input[name^="po_qty"]');
    if (Object.prototype.hasOwnProperty.call(selectedItems, checkbox.value)) {
      checkbox.checked = true;
      input.value = selectedItems[checkbox.value];
    }
    const update = () => { rememberRow(row); saveSelection(); };
    checkbox.addEventListener('change', update);
    input.addEventListener('input', update);
    input.addEventListener('change', update);
  });
  if (checkAll) {
    checkAll.addEventListener('change', (e) => {
      orderRows.forEach(row => {
        row.querySelector('.row-check').checked = e.target.checked;
        rememberRow(row);
      });
      saveSelection();
    });
  }
  saveSelection();

  function formatRupiah(num) {
    const n = Number(num || 0);
    return n.toLocaleString('id-ID', { minimumFractionDigits: 0 });
  }

  function recalcTotals() {
    let grand = 0;
    document.querySelectorAll('.order-row').forEach(row => {
      const price = Number(row.getAttribute('data-price') || 0);
      const input = row.querySelector('input[name^="po_qty"]');
      const qty = Number(input?.value || 0);
      const total = price * qty;
      grand += total;
      const cell = row.querySelector('.row-total');
      if (cell) cell.textContent = formatRupiah(total);
    });
    const grandEl = document.getElementById('grand-total');
    if (grandEl) grandEl.textContent = formatRupiah(grand);
  }

  // initial calc
  recalcTotals();
  document.querySelectorAll('input[name^="po_qty"]').forEach(inp => {
    inp.addEventListener('input', recalcTotals);
    inp.addEventListener('change', recalcTotals);
  });

  const orderStockForm = document.querySelector('form[action="{{ route('order-stock.restock') }}"]');
  const orderStockKey = document.getElementById('order-stock-idempotency-key');
  const orderStockSubmit = document.getElementById('order-stock-submit');
  if (orderStockForm && orderStockKey && orderStockSubmit) {
    orderStockKey.value = window.crypto?.randomUUID
      ? window.crypto.randomUUID()
      : ('order-stock-' + Date.now() + '-' + Math.random().toString(36).slice(2));

    orderStockForm.addEventListener('submit', () => {
      orderRows.forEach(rememberRow);
      saveSelection();
      const hiddenItems = document.getElementById('order-stock-hidden-items');
      hiddenItems.replaceChildren();
      const visibleIds = new Set(orderRows.map(row => row.querySelector('.row-check').value));
      for (const [id, qty] of Object.entries(selectedItems)) {
        if (visibleIds.has(id)) continue;
        for (const [name, value] of [['items[]', id], ['po_qty[' + id + ']', qty]]) {
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = name;
          input.value = value;
          hiddenItems.appendChild(input);
        }
      }
      orderStockSubmit.disabled = true;
      orderStockSubmit.textContent = 'Memproses...';
    });
  }
</script>
@endsection
