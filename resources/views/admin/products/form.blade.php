@extends('layouts.admin')
@section('title', $product ? 'Edit product' : 'Add product') @section('heading', $product ? 'Edit product' : 'Add
product')
@section('content')
@php
    $savedSpecifications = [];

    if (!empty($product?->product_specifications)) {
        $savedSpecifications = is_array($product->product_specifications)
            ? $product->product_specifications
            : (json_decode($product->product_specifications, true) ?: []);
    }

    $specificationRows = old('product_specifications', $savedSpecifications);

    if (empty($specificationRows)) {
        $specificationRows = [
            ['key' => '', 'value' => '']
        ];
    }

    $hasConfiguredVariants = $variants->count() > 1 || $variants->contains(function ($variant) {
        return $variant->color_id !== null || (int) $variant->size_id !== 0;
    });
    $inventoryMode = old('inventory_mode', $hasConfiguredVariants ? 'variants' : 'simple');
    $simpleInventoryRow = $variants->first();
@endphp
    <style>
        .pf-category-picker {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            border: 1px solid #eadfdb;
            border-radius: 10px;
            padding: 12px;
            background: #fff
        }

        .pf-category-option {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 9px 13px;
            border: 1px solid #eee5e8;
            border-radius: 8px;
            background: #fff;
            cursor: pointer;
            font-size: 12px
        }

        .pf-category-option:has(input:checked) {
            background: #f8eef2;
            border-color: #c99eae;
            color: #71384f;
            font-weight: 700
        }

        .pf-category-option input {
            accent-color: #82465f;
            width: 16px;
            height: 16px
        }

        .pf-subcategory-picker {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 10px;
            border: 1px solid #eadfdb;
            border-radius: 10px;
            padding: 12px;
            background: #fff;
            max-height: 340px;
            overflow: auto
        }

        .pf-subcategory-group {
            border: 1px solid #f0e8e4;
            border-radius: 8px;
            padding: 10px;
            min-width: 0
        }

        .pf-subcategory-group legend {
            font-size: 11px;
            font-weight: 700;
            color: #7e435c;
            padding: 0 5px
        }

        .pf-subcategory-option {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 7px 5px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px
        }

        .pf-subcategory-option:hover {
            background: #faf3f5
        }

        .pf-subcategory-option input {
            width: 16px;
            height: 16px;
            accent-color: #82465f;
            cursor: pointer
        }

        .pf-subcategory-option:has(input:checked) {
            background: #f7edf1;
            color: #71384f;
            font-weight: 600
        }
    </style>
    <div class="pf-head">
        <div><span class="pf-kicker">PRODUCT CATALOGUE</span>
            <h1>{{ $product ? 'Edit product' : 'Create product' }}</h1>
            <p>Product details, pricing, images and inventory variants.</p>
        </div><a class="pf-back" href="{{ route('admin.products.index') }}">← Back to products</a>
    </div>
    @if ($errors->any())
        <div class="pf-errors"><b>Please correct the following:</b>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    <form method="POST" enctype="multipart/form-data"
        action="{{ $product ? route('admin.products.update', $product->id) : route('admin.products.store') }}">@csrf
        @if ($product)
            @method('PUT')
        @endif
        <section class="pf-card">
            <div class="pf-card-title">
                <h2>Basic information</h2><span>01</span>
            </div>
            <div class="pf-grid">
                <label class="pf-field pf-wide">Product name *<input name="product_name" required
                        value="{{ old('product_name', $product->product_name ?? '') }}"
                        placeholder="e.g. 18K Gold Solitaire Ring"></label>
                <label class="pf-field">SKU / Reference<input name="temp_id"
                        value="{{ old('temp_id', $product->temp_id ?? '') }}" placeholder="Auto-generated if blank"></label>
                <label class="pf-field">Brand<select name="brand_id">
                        <option value="">Select brand</option>
                        @foreach ($brands as $b)
                            <option value="{{ $b->id }}" @selected(old('brand_id', $product->brand_id ?? '') == $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="pf-field pf-wide"><strong style="display:block;margin-bottom:9px">Main categories * <span
                            style="font-weight:400;color:#8b7770">(select one or
                            more)</span></strong>@php($selectedCats = array_map('strval', old('category_ids', $selectedCategoryIds ?? [])))<div class="pf-category-picker">
                        @foreach ($categories as $category)
                            <label class="pf-category-option"><input type="checkbox" name="category_ids[]"
                                    value="{{ $category->id }}"
                                    @checked(in_array((string) $category->id, $selectedCats, true))><span>{{ $category->name }}</span></label>
                        @endforeach
                    </div>
                    <small>A product can appear directly in multiple main categories. Subcategory assignments below are
                        additional placements.</small>
                </div>
                <div class="pf-field pf-wide">
                    <strong style="display:block;margin-bottom:9px">Subcategories * <span
                            style="font-weight:400;color:#8b7770">(select one or more)</span></strong>
                    @php($selectedSubcats = array_map('strval', old('sub_catagory_ids', $selectedSubcategoryIds ?? [])))
                    <div class="pf-subcategory-picker">
                        @foreach ($subcategories->groupBy('category_name') as $categoryName => $items)
                            <fieldset class="pf-subcategory-group">
                                <legend>{{ $categoryName }}</legend>
                                @foreach ($items as $s)
                                    <label class="pf-subcategory-option"><input type="checkbox" name="sub_catagory_ids[]"
                                            value="{{ $s->id }}"
                                            @checked(in_array((string) $s->id, $selectedSubcats, true))><span>{{ $s->name }}</span></label>
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                    <small>Select the checkboxes for every collection where this product should appear. You do not need Ctrl
                        or Command.</small>
                </div>
                <label class="pf-field">Child category (optional)<select name="child_catagory_id" id="pfChild">
                        <option value="">No child category</option>
                        @foreach ($childCategories as $ch)
                            <option data-subcategory="{{ $ch->subcat_id }}" value="{{ $ch->id }}"
                                @selected(old('child_catagory_id', $product->child_catagory_id ?? '') == $ch->id)>{{ $ch->name }}</option>
                        @endforeach
                    </select>
                    <small>Choose a child category belonging to one of the selected subcategories.</small></label>
                <label class="pf-field">Status<select name="status">
                        <option value="1" @selected(old('status', $product->status ?? '1') === '1')>Active</option>
                        <option value="0" @selected(old('status', $product->status ?? '1') === '0')>Inactive</option>
                    </select></label>
            </div>
        </section>
        <section class="pf-card">
            <div class="pf-card-title">
                <h2>Pricing</h2><span>02</span>
            </div>
            <div class="pf-grid"><label class="pf-field">MRP (₹) *<input type="number" min="0" name="mrp"
                        required value="{{ old('mrp', $product->mrp ?? 0) }}"></label><label class="pf-field">Selling price
                    (₹) *<input type="number" min="0" name="selling" required
                        value="{{ old('selling', $product->selling ?? 0) }}"></label><label class="pf-field">Shopkeeper
                    MRP<input type="number" min="0" name="shopkeeper_mrp"
                        value="{{ old('shopkeeper_mrp', $product->shopkeeper_mrp ?? 0) }}"></label><label
                    class="pf-field">Shopkeeper selling<input type="number" min="0" name="shopkeeper_selling"
                        value="{{ old('shopkeeper_selling', $product->shopkeeper_selling ?? 0) }}"></label></div>
            <p class="pf-hint">Variant-level MRP and selling prices are managed separately below.</p>
        </section>
        <section class="pf-card">
            <div class="pf-card-title">
                <h2>Product images</h2><span>03</span>
            </div>
            <div class="pf-grid"><label class="pf-field">Main product image<input type="file" name="product_photo"
                        accept="image/*"><small>JPG, PNG or WebP. Maximum 5 MB.</small>
                    @if ($product && $product->product_photo)
                        <img class="pf-preview"
                            src="{{ preg_match('/^https?:\/\//i', $product->product_photo) ? $product->product_photo : asset($product->product_photo) }}"
                            alt="Current product image">
                    @endif
                </label>
                <label class="pf-field">Additional gallery images<input type="file" name="gallery_images[]"
                        accept="image/*" multiple><small>You can select multiple images.</small></label>
            </div>
            @if ($gallery->count())
                <div class="pf-gallery">
                    @foreach ($gallery as $img)
                        <img src="{{ preg_match('/^https?:\/\//i', $img->file_path) ? $img->file_path : asset($img->file_path) }}"
                            alt="Product gallery">
                    @endforeach
                </div>
            @endif
        </section>
        <section class="pf-card">
            <div class="pf-card-title">
                <h2>Inventory</h2><span>04</span>
            </div>
            <div class="pf-inventory-mode">
                <label><input type="radio" name="inventory_mode" value="simple" @checked($inventoryMode === 'simple')> Simple product (no size/colour options)</label>
                <label><input type="radio" name="inventory_mode" value="variants" @checked($inventoryMode === 'variants')> Product with variants</label>
            </div>

            <div id="pfSimpleInventory" class="pf-simple-inventory">
                <p class="pf-hint">Use this for products that have one price and one shared stock quantity.</p>
                <div class="pf-simple-grid">
                    <label>Total stock<input type="number" min="0" name="simple_stock"
                        value="{{ old('simple_stock', $simpleInventoryRow->stock ?? 0) }}" required></label>
                    <label>Available stock<input type="number" min="0" name="simple_stock_left"
                        value="{{ old('simple_stock_left', $simpleInventoryRow->stock_left ?? 0) }}" required></label>
                </div>
            </div>

            <div id="pfVariantInventory">
                <p class="pf-hint">Add one row per size/colour combination. Available stock must not exceed total stock.
                    Existing variant IDs are retained when edited.</p>
                <div class="pf-variants" id="pfVariants">
                @php($rows = old('variants', $variants->count() ? $variants->map(fn($v) => ['id' => $v->id, 'color_id' => $v->color_id, 'size_id' => $v->size_id, 'mrp_price' => $v->mrp_price, 'selling_price' => $v->selling_price, 'stock' => $v->stock, 'stock_left' => $v->stock_left, 'status' => $v->status])->toArray() : [['id' => '', 'color_id' => '', 'size_id' => '', 'mrp_price' => old('mrp', $product->mrp ?? 0), 'selling_price' => old('selling', $product->selling ?? 0), 'stock' => 0, 'stock_left' => 0, 'status' => '1']]))
                @foreach ($rows as $i => $v)
                    <div class="pf-variant-row"><input type="hidden" name="variants[{{ $i }}][id]"
                            value="{{ $v['id'] ?? '' }}"><label>Colour<select
                                name="variants[{{ $i }}][color_id]">
                                <option value="">Any / N.A.</option>
                                @foreach ($colors as $c)
                                    <option value="{{ $c->id }}" @selected(($v['color_id'] ?? '') == $c->id)>{{ $c->name }}
                                    </option>
                                @endforeach
                            </select>
                        </label><label>Size<select name="variants[{{ $i }}][size_id]">
                                <option value="0">Any / N.A.</option>
                                @foreach ($sizes as $s)
                                    <option value="{{ $s->id }}" @selected(($v['size_id'] ?? 0) == $s->id)>{{ $s->name }}
                                        {{ $s->size }}</option>
                                @endforeach
                            </select></label><label>MRP<input type="number" min="0"
                                name="variants[{{ $i }}][mrp_price]" value="{{ $v['mrp_price'] }}"
                                required></label><label>Selling<input type="number" min="0"
                                name="variants[{{ $i }}][selling_price]" value="{{ $v['selling_price'] }}"
                                required></label><label>Total stock<input type="number" min="0"
                                name="variants[{{ $i }}][stock]" value="{{ $v['stock'] }}"
                                required></label><label>Available<input type="number" min="0"
                                name="variants[{{ $i }}][stock_left]" value="{{ $v['stock_left'] }}"
                                required></label><label>Status<select name="variants[{{ $i }}][status]">
                                <option value="1" @selected($v['status'] === '1')>Active</option>
                                <option value="0" @selected($v['status'] === '0')>Inactive</option>
                            </select></label><button type="button" class="pf-remove"
                            onclick="if(variantContainer.querySelectorAll('.pf-variant-row').length > 1){this.closest('.pf-variant-row').remove();reindexVariants()}else{alert('Keep at least one variant row, or switch to Simple product.')}">Remove</button></div>
                @endforeach
                </div><button type="button" class="pf-add" id="pfAddVariant">＋ Add variant</button>
            </div>
        </section>
        <section class="pf-card">
            <div class="pf-card-title">
                <h2>Storefront visibility & SEO</h2><span>05</span>
            </div>
            <div class="pf-checks"><label><input type="hidden" name="home_cat" value="0"><input type="checkbox"
                        name="home_cat" value="1" @checked(old('home_cat', $product->home_cat ?? '0') === '1')> Show on
                    homepage</label><label><input type="hidden" name="is_featured" value="0"><input
                        type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured ?? 0))>
                    Featured</label><label><input type="hidden" name="is_bestseller" value="0"><input
                        type="checkbox" name="is_bestseller" value="1" @checked(old('is_bestseller', $product->is_bestseller ?? 0))>
                    Bestseller</label><label><input type="hidden" name="is_new" value="0"><input type="checkbox"
                        name="is_new" value="1" @checked(old('is_new', $product->is_new ?? 0))> New arrival</label></div>
            <div class="pf-grid"><label class="pf-field">Featured order<input type="number" min="0"
                        name="featured_order"
                        value="{{ old('featured_order', $product->featured_order ?? 0) }}"></label><label
                    class="pf-field">Search keywords
                    <textarea name="search_keyword">{{ old('search_keyword', $product->search_keyword ?? '') }}</textarea>
                </label><label class="pf-field pf-wide">Product description
                    <textarea name="product_description" rows="5">{{ old('product_description', $product->product_description ?? '') }}</textarea><small>Existing product description is retained as-is.</small>
                </label>
                <div class="pf-field pf-wide">
                    <strong>Product specifications <span style="font-weight:400;color:#8b7770">(optional key-value
                            pairs)</span></strong>
                    <small>Add details such as Material, Weight, Colour, Dimensions, Warranty, etc. Both fields are required
                        for a row to be saved.</small>

                    <div id="pfSpecifications" class="pf-specifications">
                        @foreach ($specificationRows as $i => $spec)
                            <div class="pf-specification-row">
                                <label>Key<input type="text" name="product_specifications[{{ $i }}][key]"
                                        value="{{ $spec['key'] ?? '' }}" maxlength="150"
                                        placeholder="e.g. Material"></label>
                                <label>Value<input type="text"
                                        name="product_specifications[{{ $i }}][value]"
                                        value="{{ $spec['value'] ?? '' }}" maxlength="1000"
                                        placeholder="e.g. 925 Sterling Silver"></label>
                                <button type="button" class="pf-remove"
                                    onclick="this.closest('.pf-specification-row').remove();reindexSpecifications()">Remove</button>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="pf-add" id="pfAddSpecification">＋ Add specification</button>
                </div><label class="pf-field">Meta description
                    <textarea name="meta_dis">{{ old('meta_dis', $product->meta_dis ?? '') }}</textarea>
                </label><label class="pf-field">Meta keywords
                    <textarea name="meta_keyword">{{ old('meta_keyword', $product->meta_keyword ?? '') }}</textarea>
                </label>
            </div>
        </section>
        <div class="pf-submit"><a class="pf-back" href="{{ route('admin.products.index') }}">Cancel</a><button
                class="pf-save" type="submit">{{ $product ? 'Save changes' : 'Create product' }}</button></div>
    </form>
@endsection
@push('styles')
    <style>
        .pf-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px
        }

        .pf-kicker {
            font-size: 10px;
            letter-spacing: 2px;
            color: #9b7776;
            font-weight: 700
        }

        .pf-head h1 {
            font: 600 29px 'Playfair Display', serif;
            margin: 5px 0
        }

        .pf-head p,
        .pf-hint {
            color: #8c8185;
            font-size: 12px
        }

        .pf-back {
            color: #754157;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600
        }

        .pf-card {
            background: #fff;
            border: 1px solid #eee5e7;
            border-radius: 13px;
            margin-bottom: 17px;
            overflow: hidden
        }

        .pf-card-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 17px 20px;
            border-bottom: 1px solid #f0e9eb
        }

        .pf-card-title h2 {
            font-size: 15px;
            margin: 0
        }

        .pf-card-title span {
            font-size: 11px;
            color: #b69aa4
        }

        .pf-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            padding: 19px 20px
        }

        .pf-field {
            display: flex;
            flex-direction: column;
            gap: 7px;
            font-size: 11px;
            font-weight: 700;
            color: #76666d
        }

        .pf-field input,
        .pf-field select,
        .pf-field textarea,
        .pf-variant-row input,
        .pf-variant-row select {
            width: 100%;
            box-sizing: border-box;
            border: 1px solid #e7dfe2;
            border-radius: 7px;
            padding: 10px 11px;
            font: 12px 'DM Sans', sans-serif;
            color: #30282c;
            background: #fff
        }

        .pf-field small {
            font-weight: 400;
            color: #a09499
        }

        .pf-field select[multiple] {
            min-height: 150px;
            padding: 8px
        }

        .pf-field select[multiple] option {
            padding: 6px
        }

        .pf-wide {
            grid-column: 1/-1
        }

        .pf-hint {
            margin: 0;
            padding: 13px 20px 0
        }

        .pf-preview {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 8px
        }

        .pf-gallery {
            display: flex;
            gap: 9px;
            padding: 0 20px 18px;
            flex-wrap: wrap
        }

        .pf-gallery img {
            width: 65px;
            height: 65px;
            object-fit: cover;
            border-radius: 7px
        }

        .pf-variants {
            padding: 16px 20px 0;
            display: grid;
            gap: 10px
        }
        .pf-inventory-mode {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            padding: 16px 20px 4px;
            font-size: 12px;
            color: #65565c
        }

        .pf-inventory-mode label {
            display: flex;
            align-items: center;
            gap: 7px;
            cursor: pointer
        }

        .pf-inventory-mode input {
            accent-color: #82445c
        }

        .pf-simple-inventory {
            padding-bottom: 16px
        }

        .pf-simple-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            padding: 16px 20px 0
        }

        .pf-simple-grid label {
            display: grid;
            gap: 6px;
            font-size: 11px;
            font-weight: 700;
            color: #806e75
        }

        .pf-simple-grid input {
            width: 100%;
            box-sizing: border-box;
            border: 1px solid #e7dfe2;
            border-radius: 7px;
            padding: 10px 11px;
            font: 12px 'DM Sans', sans-serif;
            color: #30282c;
            background: #fff
        }

        .pf-specifications {
            display: grid;
            gap: 9px;
            margin-top: 10px
        }

        .pf-specification-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr) auto;
            gap: 9px;
            align-items: end;
            padding: 11px;
            background: #fcf9fa;
            border: 1px solid #f0e8eb;
            border-radius: 9px
        }

        .pf-specification-row label {
            display: grid;
            gap: 5px;
            font-size: 10px;
            color: #806e75
        }

        .pf-specification-row input {
            width: 100%;
            box-sizing: border-box;
            border: 1px solid #e7dfe2;
            border-radius: 7px;
            padding: 10px 11px;
            font: 12px 'DM Sans', sans-serif;
            color: #30282c;
            background: #fff
        }

        .pf-variant-row {
            display: grid;
            grid-template-columns: 1.1fr 1fr .8fr .8fr .8fr .8fr .8fr auto;
            gap: 8px;
            align-items: end;
            padding: 12px;
            background: #fcf9fa;
            border: 1px solid #f0e8eb;
            border-radius: 9px
        }

        .pf-variant-row label {
            font-size: 10px;
            color: #806e75;
            display: grid;
            gap: 5px
        }

        .pf-remove {
            border: 0;
            background: #f5e8eb;
            color: #9c455c;
            border-radius: 6px;
            padding: 9px;
            cursor: pointer
        }

        .pf-add {
            margin: 14px 20px 18px;
            border: 1px dashed #b58c9c;
            color: #754157;
            background: #fff;
            border-radius: 7px;
            padding: 9px 13px;
            cursor: pointer
        }

        .pf-checks {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            padding: 17px 20px 0;
            font-size: 12px;
            color: #65565c
        }

        .pf-checks label {
            display: flex;
            gap: 7px;
            align-items: center
        }

        .pf-submit {
            display: flex;
            justify-content: flex-end;
            gap: 18px;
            align-items: center;
            margin: 20px 0 35px
        }

        .pf-save {
            border: 0;
            background: #82445c;
            color: #fff;
            border-radius: 8px;
            padding: 12px 20px;
            font-weight: 700;
            cursor: pointer
        }

        .pf-errors {
            background: #fff0f0;
            border: 1px solid #f1cccc;
            color: #9b3838;
            padding: 12px 18px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 12px
        }

        .pf-errors ul {
            margin: 7px 0 0
        }

        .pf-errors li {
            margin: 3px 0
        }

        @media(max-width:900px) {
            .pf-variant-row {
                grid-template-columns: repeat(2, minmax(0, 1fr))
            }

            .pf-specification-row {
                grid-template-columns: 1fr 1fr auto
            }

            .pf-grid,
            .pf-simple-grid {
                grid-template-columns: 1fr
            }

            .pf-wide {
                grid-column: auto
            }
        }

        @media(max-width:600px) {
            .pf-head {
                align-items: flex-start;
                flex-direction: column
            }

            .pf-specification-row {
                grid-template-columns: 1fr
            }

            .pf-specification-row .pf-remove {
                justify-self: start
            }
        }
    </style>
@endpush
@push('scripts')
    <script>
        const variantContainer = document.getElementById('pfVariants');
        const variantInventory = document.getElementById('pfVariantInventory');
        const simpleInventory = document.getElementById('pfSimpleInventory');
        const simpleInventoryInputs = simpleInventory.querySelectorAll('input');
        let variantIndex = variantContainer.querySelectorAll('.pf-variant-row').length;

        function setInventoryMode(mode) {
            const simple = mode === 'simple';
            simpleInventory.hidden = !simple;
            variantInventory.hidden = simple;
            simpleInventoryInputs.forEach(input => {
                input.disabled = !simple;
            });
            variantContainer.querySelectorAll('input, select').forEach(input => {
                input.disabled = simple;
            });
            document.getElementById('pfAddVariant').disabled = simple;
        }

        document.querySelectorAll('input[name="inventory_mode"]').forEach(input => {
            input.addEventListener('change', () => setInventoryMode(input.value));
        });
        setInventoryMode(document.querySelector('input[name="inventory_mode"]:checked')?.value || 'simple');

        function reindexVariants() {
            variantContainer.querySelectorAll('.pf-variant-row').forEach((row, i) => row.querySelectorAll('[name]').forEach(
                el => {
                    el.name = el.name.replace(/variants\[\d+\]/, 'variants[' + i + ']')
                }));
            variantIndex = variantContainer.querySelectorAll('.pf-variant-row').length;
        }
        document.getElementById('pfAddVariant').addEventListener('click', () => {
            const first = variantContainer.querySelector('.pf-variant-row');
            const clone = first.cloneNode(true);
            clone.querySelectorAll('input').forEach(el => {
                if (el.type === 'hidden') el.value = '';
                else el.value = '0'
            });
            clone.querySelectorAll('select').forEach(el => el.selectedIndex = 0);
            clone.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/variants\[\d+\]/,
                'variants[' + variantIndex + ']'));
            variantContainer.appendChild(clone);
            variantIndex++;
        });
        const specificationContainer = document.getElementById('pfSpecifications');

        function reindexSpecifications() {
            specificationContainer.querySelectorAll('.pf-specification-row').forEach((row, i) => row.querySelectorAll(
                '[name]').forEach(el => {
                el.name = el.name.replace(/product_specifications\[\d+\]/, 'product_specifications[' + i + ']')
            }));
        }
        document.getElementById('pfAddSpecification').addEventListener('click', () => {
            const index = specificationContainer.querySelectorAll('.pf-specification-row').length;
            const row = document.createElement('div');
            row.className = 'pf-specification-row';
            row.innerHTML =
                '<label>Key<input type="text" maxlength="150" placeholder="e.g. Material"></label><label>Value<input type="text" maxlength="1000" placeholder="e.g. 925 Sterling Silver"></label><button type="button" class="pf-remove">Remove</button>';
            row.querySelectorAll('input')[0].name = `product_specifications[${index}][key]`;
            row.querySelectorAll('input')[1].name = `product_specifications[${index}][value]`;
            row.querySelector('button').addEventListener('click', () => {
                row.remove();
                reindexSpecifications();
            });
            specificationContainer.appendChild(row);
        });
        const subPicker = document.querySelector('.pf-subcategory-picker'),
            child = document.getElementById('pfChild');

        function filterChildOptions() {
            const selected = [...document.querySelectorAll('input[name="sub_catagory_ids[]"]:checked')].map(o => String(o
                .value));
            [...child.options].forEach(o => {
                if (!o.value) return;
                const allowed = selected.includes(String(o.dataset.subcategory));
                o.hidden = !allowed;
                if (!allowed && o.selected) child.value = '';
            });
        }
        if (subPicker) {
            subPicker.addEventListener('change', filterChildOptions);
            filterChildOptions();
        }
    </script>
@endpush
