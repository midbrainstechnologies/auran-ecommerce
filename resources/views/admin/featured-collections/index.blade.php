@extends('layouts.admin')
@section('title','Featured Collections')

@push('styles')
<style>
.fc-page{max-width:1180px;margin:0 auto;color:#302824}.fc-intro{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;margin-bottom:22px}.fc-eyebrow{font-size:10px;letter-spacing:2px;font-weight:700;color:#a27c55}.fc-intro h1{font:600 30px 'Playfair Display',serif;margin:5px 0;color:#302824}.fc-intro p{margin:0;color:#847a73;font-size:13px}.fc-panel{background:#fff;border:1px solid #eee7e0;border-radius:13px;padding:22px;margin-bottom:20px;box-shadow:0 5px 18px #30282408}.fc-panel-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:17px}.fc-panel h2{font:600 20px 'Playfair Display',serif;margin:0;color:#302824}.fc-panel-head p{font-size:12px;color:#8b817a;margin:5px 0 0}.fc-form{display:grid;gap:15px}.fc-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.fc-form label{display:grid;gap:7px;font-size:12px;font-weight:700;color:#5c514a}.fc-form input:not([type=checkbox]),.fc-form select{width:100%;min-height:41px;padding:10px 12px;border:1px solid #e7dfd8;border-radius:8px;background:#fff;color:#342d28;font:400 13px 'DM Sans',sans-serif;outline:none}.fc-form input:focus,.fc-form select:focus{border-color:#b99a70;box-shadow:0 0 0 3px #b99a701c}.fc-form input[type=file]{padding:8px}.fc-check{display:flex!important;align-items:center;gap:9px;padding:10px 0}.fc-check input{accent-color:#72563b}.fc-actions{display:flex;gap:9px;align-items:center;flex-wrap:wrap}.fc-btn{border:0;border-radius:8px;padding:10px 16px;background:#302824;color:#fff;font-size:12px;font-weight:700;cursor:pointer}.fc-btn:hover{background:#514137}.fc-btn-danger{background:#fff;color:#a34c4c;border:1px solid #ead7d5}.fc-heading-form{display:grid;grid-template-columns:minmax(220px,1fr) auto;gap:12px;align-items:end}.fc-row{display:grid;grid-template-columns:190px minmax(0,1fr);gap:20px;padding:18px 0;border-top:1px solid #f0ebe6}.fc-row:first-of-type{border-top:0}.fc-row>img{width:100%;height:145px;object-fit:cover;border-radius:9px;background:#f5f1ed}.fc-row-title{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.fc-row-title strong{font-size:15px;color:#332b26}.fc-meta{font-size:11px;color:#887e77;margin:5px 0 13px}.fc-tag{display:inline-flex;padding:4px 8px;border-radius:20px;background:#edf4ed;color:#47724c;font-size:10px;font-weight:700}.fc-tag.off{background:#f7eeee;color:#a45a5a}.fc-errors{padding:12px 15px;border-radius:8px;background:#fff0ef;color:#a23f3f;font-size:12px;margin-bottom:16px}.fc-hint{font-size:11px;color:#93877f;margin-top:-5px}.fc-empty{padding:26px;text-align:center;color:#91867f;font-size:13px}.fc-internal-label{font-size:10px;color:#9a8d83;font-weight:500;margin-left:8px}
@media(max-width:760px){.fc-intro{display:block}.fc-grid{grid-template-columns:1fr}.fc-row{grid-template-columns:1fr}.fc-row>img{height:190px}.fc-heading-form{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
<div class="fc-page">
    <div class="fc-intro"><div><div class="fc-eyebrow">STOREFRONT CONTENT</div><h1>Featured Collections</h1><p>Upload image-only cards and link each one to any level of your catalogue.</p></div></div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="fc-errors">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <section class="fc-panel">
        <div class="fc-panel-head"><div><h2>Section heading</h2><p>Choose the title customers will see above these cards.</p></div></div>
        <form method="POST" action="{{ route('admin.featured-collections.heading') }}" class="fc-heading-form">@csrf @method('PUT')
            <label class="fc-form">Section title<input name="section_title" value="{{ $collections->first()->section_title ?? 'Featured Collections' }}" maxlength="120" required></label>
            <button class="fc-btn">Save heading</button>
        </form>
    </section>

    <section class="fc-panel">
        <div class="fc-panel-head"><div><h2>Add image card</h2><p>The card name is for admin reference only. Customers see only the uploaded image.</p></div></div>
        <form method="POST" action="{{ route('admin.featured-collections.store') }}" enctype="multipart/form-data" class="fc-form fc-collection-form">@csrf
            <div class="fc-grid">
                <label>Internal card name<input name="title" maxlength="120" placeholder="e.g. Summer Collection" required></label>
                <label>Destination level<select name="destination_type" class="fc-destination-type"><option value="all">All products</option><option value="category" selected>Main category</option><option value="subcategory">Subcategory</option><option value="child_category">Child category</option></select></label>
                <label>Category<select name="category_id" class="fc-category"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
                <label>Subcategory<select name="subcategory_id" class="fc-subcategory" disabled><option value="">Select subcategory</option>@foreach($subcategories as $sub)<option value="{{ $sub->id }}" data-category="{{ $sub->cat_id }}">{{ $sub->name }}</option>@endforeach</select></label>
                <label>Child category<select name="child_category_id" class="fc-child" disabled><option value="">Select child category</option>@foreach($childCategories as $child)<option value="{{ $child->id }}" data-category="{{ $child->cat_id }}" data-subcategory="{{ $child->subcat_id }}">{{ $child->name }}</option>@endforeach</select></label>
                <label>Image <span class="fc-hint">Displayed without HTML text or overlays · JPG, PNG or WEBP · Maximum 10 MB</span><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp" required></label>
                <label>Display order<input type="number" name="sort_order" value="0" min="0"></label>
                <label class="fc-check"><input type="checkbox" name="is_active" value="1" checked> Active on homepage</label>
            </div>
            <input type="hidden" name="section_title" value="{{ $collections->first()->section_title ?? 'Featured Collections' }}">
            <div class="fc-actions"><button class="fc-btn">+ Add collection card</button></div>
        </form>
    </section>

    <section class="fc-panel">
        <div class="fc-panel-head"><div><h2>Collection cards</h2><p>Update images, destinations and display order whenever needed.</p></div></div>
        @forelse($collections as $item)
            <div class="fc-row">
                <img src="{{ asset($item->image_path) }}" alt="{{ $item->title }}">
                <div>
                    <div class="fc-row-title"><strong>{{ $item->title }}</strong><small class="fc-internal-label">Internal name</small><span class="fc-tag {{ $item->is_active ? '' : 'off' }}">{{ $item->is_active ? 'Active' : 'Hidden' }}</span></div>
                    <div class="fc-meta">Destination: {{ $item->child_category_name ?? $item->subcategory_name ?? $item->category_name ?? 'All products' }} · Order: {{ $item->sort_order }}</div>
                    <form method="POST" action="{{ route('admin.featured-collections.update',$item->id) }}" enctype="multipart/form-data" class="fc-form fc-collection-form">@csrf @method('PUT')
                        <div class="fc-grid">
                            <label>Internal card name<input name="title" value="{{ $item->title }}" required></label>
                            <label>Destination level<select name="destination_type" class="fc-destination-type"><option value="all" @selected(($item->destination_type ?? 'category')==='all')>All products</option><option value="category" @selected(($item->destination_type ?? 'category')==='category')>Main category</option><option value="subcategory" @selected(($item->destination_type ?? '')==='subcategory')>Subcategory</option><option value="child_category" @selected(($item->destination_type ?? '')==='child_category')>Child category</option></select></label>
                            <label>Category<select name="category_id" class="fc-category"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((int)$item->category_id===(int)$category->id)>{{ $category->name }}</option>@endforeach</select></label>
                            <label>Subcategory<select name="subcategory_id" class="fc-subcategory"><option value="">Select subcategory</option>@foreach($subcategories as $sub)<option value="{{ $sub->id }}" data-category="{{ $sub->cat_id }}" @selected((int)$item->subcategory_id===(int)$sub->id)>{{ $sub->name }}</option>@endforeach</select></label>
                            <label>Child category<select name="child_category_id" class="fc-child"><option value="">Select child category</option>@foreach($childCategories as $child)<option value="{{ $child->id }}" data-category="{{ $child->cat_id }}" data-subcategory="{{ $child->subcat_id }}" @selected((int)$item->child_category_id===(int)$child->id)>{{ $child->name }}</option>@endforeach</select></label>
                            <label>Replace image <span class="fc-hint">Image only on storefront; no text overlay</span><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp"></label>
                            <label>Display order<input type="number" name="sort_order" value="{{ $item->sort_order }}" min="0"></label>
                            <label class="fc-check"><input type="checkbox" name="is_active" value="1" @checked($item->is_active)> Active on homepage</label>
                        </div>
                        <input type="hidden" name="section_title" value="{{ $item->section_title }}">
                        <div class="fc-actions"><button class="fc-btn">Save changes</button></div>
                    </form>
                    <form method="POST" action="{{ route('admin.featured-collections.destroy',$item->id) }}" onsubmit="return confirm('Delete this collection card?')" style="margin-top:9px">@csrf @method('DELETE')<button class="fc-btn fc-btn-danger">Delete card</button></form>
                </div>
            </div>
        @empty
            <div class="fc-empty">No collection cards yet. Add your first card above.</div>
        @endforelse
    </section>
</div>

<script>
(function () {
    document.querySelectorAll('.fc-collection-form').forEach(function (form) {
        const type = form.querySelector('.fc-destination-type');
        const category = form.querySelector('.fc-category');
        const subcategory = form.querySelector('.fc-subcategory');
        const child = form.querySelector('.fc-child');
        if (!type || !category || !subcategory || !child) return;

        function filterOptions(select, attribute, expected, placeholder) {
            const selected = select.value;
            let validSelected = false;
            Array.from(select.options).forEach(function (option, index) {
                if (index === 0) return;
                const visible = expected && option.dataset[attribute] === String(expected);
                option.hidden = !visible;
                option.disabled = !visible;
                if (visible && option.value === selected) validSelected = true;
            });
            if (!validSelected) select.value = '';
            select.options[0].textContent = placeholder;
        }
        function sync() {
            const level = type.value;
            const categoryNeeded = ['category', 'subcategory', 'child_category'].includes(level);
            const subNeeded = ['subcategory', 'child_category'].includes(level);
            const childNeeded = level === 'child_category';
            category.disabled = !categoryNeeded;
            subcategory.disabled = !subNeeded || !category.value;
            child.disabled = !childNeeded || !category.value || !subcategory.value;
            category.required = categoryNeeded;
            subcategory.required = subNeeded;
            child.required = childNeeded;
            filterOptions(subcategory, 'category', category.value, 'Select subcategory');
            filterOptions(child, 'subcategory', subcategory.value, 'Select child category');
            Array.from(child.options).forEach(function (option, index) {
                if (index === 0) return;
                const visible = option.dataset.category === String(category.value) && option.dataset.subcategory === String(subcategory.value);
                option.hidden = !visible;
                option.disabled = !visible;
            });
            if (!categoryNeeded) { category.value = ''; subcategory.value = ''; child.value = ''; }
            if (!subNeeded) { subcategory.value = ''; child.value = ''; }
            if (!childNeeded) child.value = '';
        }
        type.addEventListener('change', sync);
        category.addEventListener('change', function () { subcategory.value = ''; child.value = ''; sync(); });
        subcategory.addEventListener('change', function () { child.value = ''; sync(); });
        sync();
    });
})();
</script>
@endsection
