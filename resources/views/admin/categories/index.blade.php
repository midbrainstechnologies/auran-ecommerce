@extends('layouts.admin')

@section('title', 'Categories')
@section('heading', 'Categories')

@push('styles')
<style>
.cat-page{display:grid;gap:22px}.cat-intro{display:flex;justify-content:space-between;align-items:flex-end;gap:16px}.cat-intro h1{font:600 30px 'Playfair Display',serif;margin:4px 0}.cat-intro p{color:#7b7480;margin:0}.cat-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.cat-metric,.cat-panel{background:#fff;border:1px solid #eee8ec;border-radius:16px;padding:20px}.cat-metric small{color:#827985}.cat-metric strong{display:block;font-size:25px;margin-top:5px}.cat-panel{padding:0;overflow:hidden}.cat-panel-head{padding:18px 20px;border-bottom:1px solid #f0ebee;display:flex;justify-content:space-between;align-items:center;gap:12px}.cat-panel-head h2{font-size:17px;margin:0}.cat-panel-head p{font-size:12px;color:#8b818b;margin:4px 0 0}.cat-form{padding:18px 20px;background:#fcfafb;border-bottom:1px solid #f0ebee;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;align-items:end}.cat-form .wide{grid-column:span 2}.cat-form label,.cat-edit label{display:block;font-size:11px;font-weight:700;color:#706773;margin-bottom:5px}.cat-form input,.cat-form select,.cat-form textarea,.cat-edit input,.cat-edit select{width:100%;border:1px solid #e6dfe4;border-radius:8px;padding:10px;background:#fff;font:inherit;font-size:13px;min-width:0}.cat-form textarea{min-height:40px}.cat-btn{border:0;border-radius:8px;padding:10px 14px;background:#7b3f55;color:white;font-weight:700;cursor:pointer;font-size:12px}.cat-table-wrap{overflow:auto}.cat-table{width:100%;border-collapse:collapse;min-width:650px}.cat-table th{text-align:left;color:#8a8089;font-size:10px;letter-spacing:.06em;padding:12px 16px;background:#fff}.cat-table td{padding:13px 16px;border-top:1px solid #f2edf0;font-size:13px;vertical-align:middle}.cat-thumb{width:38px;height:38px;object-fit:cover;border-radius:8px;background:#f5eff2}.cat-pill{display:inline-block;padding:4px 8px;border-radius:20px;background:#edf7f0;color:#31764b;font-size:10px;font-weight:700}.cat-pill.off{background:#f6eeee;color:#9b5353}.cat-actions{display:flex;gap:8px;align-items:center}.cat-actions details{position:relative}.cat-actions summary{cursor:pointer;color:#7b3f55;font-weight:700;font-size:12px}.cat-edit{position:fixed;z-index:9999;right:24px;top:72px;width:min(360px,calc(100vw - 32px));max-height:calc(100vh - 96px);overflow-y:auto;overscroll-behavior:contain;padding:16px;background:#fff;border:1px solid #eadfe5;border-radius:12px;box-shadow:0 12px 35px #32152620;display:grid;gap:10px}.cat-delete{background:none;border:0;color:#b34d55;cursor:pointer;font-size:12px;font-weight:700}.cat-errors{padding:12px 16px;background:#fff2f1;color:#a13d3d;border-bottom:1px solid #f4d7d4;font-size:13px}.cat-empty{padding:25px;text-align:center;color:#928994}.cat-search{display:flex;gap:8px}.cat-search input{border:1px solid #e6dfe4;border-radius:8px;padding:8px 10px;width:180px}.cat-search button{border:1px solid #e6dfe4;background:#fff;border-radius:8px;padding:8px 12px;cursor:pointer}.cat-pagination{padding:12px 18px}.cat-hint{padding:10px 18px;color:#857b85;font-size:11px;background:#fff}.cat-section-title{font:600 22px 'Playfair Display',serif;margin:6px 0 0}.cat-tabs{display:flex;gap:8px;flex-wrap:wrap}.cat-tabs a{padding:9px 14px;border:1px solid #eadfe5;border-radius:9px;color:#765064;text-decoration:none;font-size:12px;font-weight:700;background:#fff}.cat-tabs a.active{background:#7b3f55;color:#fff;border-color:#7b3f55}
@media(max-width:900px){.cat-grid{grid-template-columns:1fr}.cat-form{grid-template-columns:repeat(2,minmax(0,1fr))}.cat-intro{align-items:flex-start;flex-direction:column}}
@media(max-width:520px){.cat-form{grid-template-columns:1fr}.cat-form .wide{grid-column:auto}.cat-panel-head{align-items:flex-start;flex-direction:column}.cat-edit{right:16px;left:16px;top:64px;width:auto;max-height:calc(100vh - 80px)}}
</style>
@endpush

@section('content')
<div class="cat-page">
    <div class="cat-intro">
        <div><div class="eyebrow">CATALOGUE STRUCTURE</div><h1>Categories & collections</h1><p>Organise your jewellery catalogue into categories, subcategories and child categories.</p></div>
        <form class="cat-search" method="GET" action="{{ route('admin.categories.index') }}">
            <input name="q" value="{{ request('q') }}" placeholder="Search categories">
            <button type="submit">Search</button>
            @if(request('q'))<a href="{{ route('admin.categories.index') }}" style="align-self:center;color:#7b3f55;font-size:12px">Clear</a>@endif
        </form>
    </div>

    <nav class="cat-tabs" aria-label="Category management pages">
        <a class="active" href="{{ route('admin.categories.index') }}">Main Categories</a>
        <a href="{{ route('admin.subcategories.index') }}">Subcategories ({{ $subCategoryCount }})</a>
        <a href="{{ route('admin.child-categories.index') }}">Child Categories ({{ $childCategoryCount }})</a>
    </nav>

    <div class="cat-grid">
        <div class="cat-metric"><small>Main categories on this page</small><strong>{{ $categories->total() }}</strong></div>
        <div class="cat-metric"><small>Subcategories</small><strong>{{ $subCategoryCount }}</strong></div>
        <div class="cat-metric"><small>Child categories</small><strong>{{ $childCategoryCount }}</strong></div>
    </div>

    @if($errors->any())
        <div class="cat-errors">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="cat-panel">
        <div class="cat-panel-head"><div><h2>Main categories</h2><p>Top-level catalogue groups shown across the storefront.</p></div></div>
        <form class="cat-form" method="POST" action="{{ route('admin.categories.store') }}" enctype="multipart/form-data">
            @csrf
            <div><label>Category name *</label><input name="name" required maxlength="1111" placeholder="e.g. Necklaces & Chains"></div>
            <div><label>Display order *</label><input type="number" name="seq_no" min="0" value="0" required></div>
            <div><label>Status</label><select name="status"><option value="1">Active</option><option value="0">Inactive</option></select></div>
            <div><label>Show on homepage</label><select name="home_cat"><option value="1">Yes</option><option value="0">No</option></select></div>
            <div class="wide"><label>Description</label><input name="disc" placeholder="Short category description"></div>
            <div><label>Image (optional)</label><input type="file" name="photo" accept="image/*"></div>
            <div><button class="cat-btn" type="submit">+ Add category</button></div>
        </form>
        <div class="cat-table-wrap"><table class="cat-table"><thead><tr><th>NAME</th><th>ORDER</th><th>HOMEPAGE</th><th>STATUS</th><th>ACTIONS</th></tr></thead><tbody>
        @forelse($categories as $category)
            <tr>
                <td><div style="display:flex;align-items:center;gap:10px">@if($category->photo)<img class="cat-thumb" src="{{ \Illuminate\Support\Str::startsWith($category->photo, ['http://','https://']) ? $category->photo : asset(ltrim($category->photo,'/')) }}" alt="">@else<div class="cat-thumb"></div>@endif<div><strong>{{ $category->name }}</strong><div style="font-size:11px;color:#938994">ID {{ $category->id }}</div></div></div></td>
                <td>{{ $category->seq_no }}</td><td>{{ $category->home_cat === '1' ? 'Yes' : 'No' }}</td>
                <td><span class="cat-pill {{ $category->status === '1' ? '' : 'off' }}">{{ $category->status === '1' ? 'Active' : 'Inactive' }}</span></td>
                <td><div class="cat-actions">
                    <details><summary>Edit</summary><form class="cat-edit" method="POST" action="{{ route('admin.categories.update',$category->id) }}" enctype="multipart/form-data">@csrf @method('PUT')
                        <div><label>Name</label><input name="name" value="{{ $category->name }}" required></div>
                        <div><label>Display order</label><input type="number" name="seq_no" min="0" value="{{ $category->seq_no }}" required></div>
                        <div><label>Status</label><select name="status"><option value="1" @selected($category->status==='1')>Active</option><option value="0" @selected($category->status!=='1')>Inactive</option></select></div>
                        <div><label>Show on homepage</label><select name="home_cat"><option value="1" @selected($category->home_cat==='1')>Yes</option><option value="0" @selected($category->home_cat!=='1')>No</option></select></div>
                        <div><label>Description</label><input name="disc" value="{{ $category->disc }}"></div>
                        <div><label>Replace image</label><input type="file" name="photo" accept="image/*"></div>
                        <button class="cat-btn">Save changes</button>
                    </form></details>
                    <form method="POST" action="{{ route('admin.categories.destroy',$category->id) }}" onsubmit="return confirm('Delete this category?')">@csrf @method('DELETE')<button class="cat-delete">Delete</button></form>
                </div></td>
            </tr>
        @empty<tr><td colspan="5" class="cat-empty">No categories found.</td></tr>@endforelse
        </tbody></table></div>
        <div class="cat-pagination">{{ $categories->links() }}</div>
    </section>

</div>
@endsection
