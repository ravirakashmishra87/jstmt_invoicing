@php
    $productId = (string) ($line['product_id'] ?? '');
@endphp
<div class="grn-line border rounded p-3">
    <div class="row g-3 align-items-start">
        <div class="col-md-5">
            <label class="form-label">Product <span class="text-danger">*</span></label>
            <select name="items[{{ $index }}][product_id]" class="form-select @error('items.'.$index.'.product_id') is-invalid @enderror" data-product required>
                <option value="">Select</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" @selected($productId === (string) $product->id)>
                        {{ $product->sku }} — {{ $product->name }}
                    </option>
                @endforeach
            </select>
            @error('items.'.$index.'.product_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-2">
            <label class="form-label">Qty <span class="text-danger">*</span></label>
            <input type="number" step="0.0001" min="0.0001" name="items[{{ $index }}][quantity]" class="form-control @error('items.'.$index.'.quantity') is-invalid @enderror" value="{{ $line['quantity'] ?? 1 }}" required>
            @error('items.'.$index.'.quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-2">
            <label class="form-label">Unit cost</label>
            <input type="number" step="0.01" min="0" name="items[{{ $index }}][unit_cost]" class="form-control @error('items.'.$index.'.unit_cost') is-invalid @enderror" value="{{ $line['unit_cost'] ?? '' }}" data-unit-cost>
            @error('items.'.$index.'.unit_cost')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-2">
            <label class="form-label">Remarks</label>
            <input name="items[{{ $index }}][remarks]" class="form-control" value="{{ $line['remarks'] ?? '' }}">
        </div>
        <div class="col-md-1 d-flex align-items-end">
            <button type="button" class="btn btn-outline-danger w-100" data-remove-line title="Remove line"><i class="bi bi-trash"></i></button>
        </div>
    </div>
</div>
