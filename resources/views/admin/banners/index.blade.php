@extends('layouts.admin')
@section('title', 'Banner & Slider Management')
@section('content')
<div class="page-header"><div><h1>Banner & Slider Management</h1><p>Manage independent image-only sliders for the homepage, categories and subcategories. Subcategories inherit their parent category slider when they have no active banners of their own.</p></div></div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="admin-card" style="padding:22px;margin-bottom:24px"><h2>Add banner</h2>
<form method="POST" action="{{ route('admin.homepage-banners.store') }}" enctype="multipart/form-data" class="banner-form">@csrf
<div class="form-grid">
<label>Display on<select name="page_type" id="bannerPageType" required><option value="home">Homepage</option><option value="category">Main category</option><option value="subcategory">Subcategory</option></select></label>
<label class="category-field">Main category<select name="category_id" id="bannerCategory"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
<label class="subcategory-field">Subcategory<select name="subcategory_id" id="bannerSubcategory"><option value="">Select subcategory</option>@foreach($subcategories as $subcategory)<option value="{{ $subcategory->id }}" data-category="{{ $subcategory->cat_id }}">{{ $subcategory->name }}</option>@endforeach</select></label>
<label>Banner image (JPG, PNG, WEBP; max 10 MB)<input type="file" name="image" accept=".jpg,.jpeg,.png,.webp" required></label>
<label>Display order<input type="number" name="sort_order" value="0" min="0"></label>
<label>Autoplay interval (milliseconds)<input type="number" name="interval_ms" value="5000" min="2000" max="15000"></label>
<label class="check-label"><input type="checkbox" name="autoplay" value="1" checked> Autoplay slider</label>
<label class="check-label"><input type="checkbox" name="is_active" value="1" checked> Active</label>
</div><button class="btn btn-primary" type="submit">Add Banner</button></form></div>
<div class="admin-card" style="padding:22px"><h2>Existing banners</h2>
@forelse($banners as $banner)
<div class="banner-row" style="border:1px solid #eee5de;border-radius:12px;padding:18px;margin:16px 0"><div style="display:grid;grid-template-columns:minmax(180px,420px) 1fr;gap:20px;align-items:start">
<img src="{{ asset($banner->image_path) }}" alt="Banner preview" style="width:100%;max-height:170px;object-fit:contain;border-radius:8px;background:#f7f4f1">
<div><strong>{{ ['home'=>'Homepage','category'=>'Category','subcategory'=>'Subcategory'][$banner->page_type] ?? 'Homepage' }}</strong> · {{ $banner->category_name ?? '' }} {{ $banner->subcategory_name ? ' / '.$banner->subcategory_name : '' }}<br>
@if($banner->is_active)<span class="status-badge status-success">Active</span>@else<span class="status-badge">Inactive</span>@endif
<form method="POST" action="{{ route('admin.homepage-banners.update',$banner->id) }}" enctype="multipart/form-data" class="banner-form" style="margin-top:12px">@csrf @method('PUT')
<div class="form-grid"><label>Page<select name="page_type"><option value="home" @selected($banner->page_type==='home')>Homepage</option><option value="category" @selected($banner->page_type==='category')>Main category</option><option value="subcategory" @selected($banner->page_type==='subcategory')>Subcategory</option></select></label>
<label>Category<select name="category_id"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((int)$banner->category_id===(int)$category->id)>{{ $category->name }}</option>@endforeach</select></label>
<label>Subcategory<select name="subcategory_id"><option value="">Select subcategory</option>@foreach($subcategories as $subcategory)<option value="{{ $subcategory->id }}" @selected((int)$banner->subcategory_id===(int)$subcategory->id)>{{ $subcategory->name }} ({{ $subcategory->cat_id }})</option>@endforeach</select></label>
<label>Replace image<input type="file" name="image" accept=".jpg,.jpeg,.png,.webp"></label><label>Display order<input type="number" name="sort_order" value="{{ $banner->sort_order }}" min="0"></label><label>Interval (ms)<input type="number" name="interval_ms" value="{{ $banner->interval_ms }}" min="2000" max="15000"></label>
<label class="check-label"><input type="checkbox" name="autoplay" value="1" @checked($banner->autoplay)> Autoplay</label><label class="check-label"><input type="checkbox" name="is_active" value="1" @checked($banner->is_active)> Active</label></div><button class="btn btn-primary" type="submit">Save Changes</button></form>
<div style="display:flex;gap:10px;margin-top:10px">@unless($banner->is_active)<form method="POST" action="{{ route('admin.homepage-banners.activate',$banner->id) }}">@csrf @method('PATCH')<button class="btn" type="submit">Activate</button></form>@endunless
<form method="POST" action="{{ route('admin.homepage-banners.destroy',$banner->id) }}" onsubmit="return confirm('Delete this banner and its image?')">@csrf @method('DELETE')<button class="btn btn-danger" type="submit">Delete</button></form></div></div></div></div>
@empty<p>No banners added yet.</p>@endforelse</div>
<script>
(function(){const type=document.getElementById('bannerPageType'),cat=document.getElementById('bannerCategory'),sub=document.getElementById('bannerSubcategory');function sync(){const t=type.value;document.querySelectorAll('.category-field').forEach(e=>e.style.display=t==='category'||t==='subcategory'?'grid':'none');document.querySelectorAll('.subcategory-field').forEach(e=>e.style.display=t==='subcategory'?'grid':'none');}type.addEventListener('change',sync);sync();cat.addEventListener('change',()=>{Array.from(sub.options).forEach(o=>{if(o.value)o.hidden=o.dataset.category!==cat.value;});});})();
</script>
<style>.banner-form .form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:16px}.banner-form label{display:grid;gap:6px;font-size:13px;font-weight:600}.banner-form input:not([type=checkbox]),.banner-form select{width:100%;padding:10px 12px;border:1px solid #e4dcd5;border-radius:8px;background:#fff;font:inherit;font-weight:400}.banner-form .check-label{display:flex;align-items:center;gap:8px}@media(max-width:700px){.banner-form .form-grid{grid-template-columns:1fr}.banner-row>div{grid-template-columns:1fr!important}}</style>
@endsection
