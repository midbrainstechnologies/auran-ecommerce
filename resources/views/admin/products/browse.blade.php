@extends('layouts.admin')
@section('title','Browse Products')
@section('heading','Browse Products')
@section('content')
<div class="cb-head"><div><span class="cb-kicker">CATALOGUE EXPLORER</span><h1>Browse by Category</h1><p>Explore products through your category hierarchy. Products assigned to multiple subcategories appear in every relevant view.</p></div><a class="cb-add" href="{{ route('admin.products.create') }}">＋ Add product</a></div>
<div class="cb-layout">
 <aside class="cb-tree">
  <div class="cb-tree-title">CATEGORY STRUCTURE</div>
  <a class="cb-tree-all {{ !$selectedCategory && !$selectedSubcategory && !$selectedChild ? 'selected' : '' }}" href="{{ route('admin.products.browse') }}">All categories <span>{{ $categories->sum('product_count') }}</span></a>
  @foreach($categories as $category)
   <details class="cb-category" @if($selectedCategory===$category->id || $category->subcategories->contains('id',$selectedSubcategory) || $category->subcategories->contains(fn($sub)=>$sub->children->contains('id',$selectedChild))) open @endif>
    <summary><span>{{ $category->name }}</span><small>{{ $category->product_count }}</small></summary>
    <a class="cb-sub {{ $selectedCategory===$category->id && !$selectedSubcategory ? 'selected' : '' }}" href="{{ route('admin.products.browse',['category_id'=>$category->id]) }}">All in {{ $category->name }}</a>
    @foreach($category->subcategories as $sub)
     <details class="cb-subgroup" @if($selectedSubcategory===$sub->id || $sub->children->contains('id',$selectedChild)) open @endif>
      <summary><span>{{ $sub->name }}</span><small>{{ $sub->product_count }}</small></summary>
      <a class="cb-child {{ $selectedSubcategory===$sub->id && !$selectedChild ? 'selected' : '' }}" href="{{ route('admin.products.browse',['subcategory_id'=>$sub->id]) }}">All in {{ $sub->name }}</a>
      @foreach($sub->children as $child)
       <a class="cb-child {{ $selectedChild===$child->id ? 'selected' : '' }}" href="{{ route('admin.products.browse',['child_category_id'=>$child->id]) }}">{{ $child->name }} <small>{{ $child->product_count }}</small></a>
      @endforeach
     </details>
    @endforeach
   </details>
  @endforeach
 </aside>
 <section class="cb-results">
  <form class="cb-search" method="GET">
   @if($selectedCategory)<input type="hidden" name="category_id" value="{{ $selectedCategory }}">@endif
   @if($selectedSubcategory)<input type="hidden" name="subcategory_id" value="{{ $selectedSubcategory }}">@endif
   @if($selectedChild)<input type="hidden" name="child_category_id" value="{{ $selectedChild }}">@endif
   <input name="q" value="{{ request('q') }}" placeholder="Search product name or SKU..."><button type="submit">Search</button>
   @if(request()->hasAny(['q','category_id','subcategory_id','child_category_id']))<a href="{{ route('admin.products.browse') }}">Clear</a>@endif
  </form>
  <div class="cb-results-head"><div><h2>@if($selectedChild)Selected child category @elseif($selectedSubcategory)Selected subcategory @elseif($selectedCategory)Selected category @else All products @endif</h2><p>{{ $products->total() }} matching products</p></div><a href="{{ route('admin.products.index') }}">Open full product list →</a></div>
  <div class="cb-grid">
   @forelse($products as $product)
    <article class="cb-card"><a class="cb-image" href="{{ route('admin.products.edit',$product->id) }}"><img src="{{ $product->product_photo ? (preg_match('/^https?:\/\//i',$product->product_photo) ? $product->product_photo : asset($product->product_photo)) : asset('images/no-image.png') }}" onerror="this.style.display='none'"></a><div class="cb-card-body"><h3>{{ $product->product_name }}</h3><p>SKU: {{ $product->temp_id ?: '—' }}</p><div class="cb-tags">{{ $product->subcategory_names ?: 'Unassigned' }}</div><div class="cb-card-foot"><strong>₹{{ number_format($product->selling) }}</strong><span>{{ $product->stock_total }} in stock</span></div><a class="cb-edit" href="{{ route('admin.products.edit',$product->id) }}">Edit product</a></div></article>
   @empty <div class="cb-empty">No active products found in this selection.</div> @endforelse
  </div>
  <div class="cb-pagination">{{ $products->links() }}</div>
 </section>
</div>
@endsection
@push('styles')
<style>
.cb-head{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:22px}.cb-kicker{font-size:10px;letter-spacing:2px;color:#9b7776;font-weight:700}.cb-head h1{font:600 29px 'Playfair Display',serif;margin:5px 0}.cb-head p{font-size:13px;color:#8a8180;margin:0;max-width:680px}.cb-add{background:#82445c;color:#fff;text-decoration:none;border-radius:8px;padding:11px 15px;font-size:12px;font-weight:700;white-space:nowrap}.cb-layout{display:grid;grid-template-columns:260px minmax(0,1fr);gap:18px;align-items:start}.cb-tree,.cb-results{background:#fff;border:1px solid #eee5e7;border-radius:12px}.cb-tree{padding:15px;max-height:calc(100vh - 170px);overflow:auto}.cb-tree-title{font-size:10px;letter-spacing:1.5px;color:#a08e92;font-weight:700;margin:2px 0 12px}.cb-tree a{color:#65565b;text-decoration:none}.cb-tree-all{display:flex;justify-content:space-between;padding:9px;border-radius:7px;font-size:12px;margin-bottom:5px}.cb-tree-all span,.cb-tree small{font-size:10px;color:#9c8d91}.cb-category{border-top:1px solid #f2edef;padding:7px 0}.cb-category summary,.cb-subgroup summary{cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 5px;font-size:12px;font-weight:700}.cb-category summary::-webkit-details-marker,.cb-subgroup summary::-webkit-details-marker{display:none}.cb-category summary:before,.cb-subgroup summary:before{content:'›';color:#a17b87;font-size:17px;width:10px}.cb-category[open]>summary:before,.cb-subgroup[open]>summary:before{content:'⌄'}.cb-category summary span,.cb-subgroup summary span{flex:1}.cb-subgroup{margin-left:12px}.cb-subgroup summary{font-weight:500;font-size:11px}.cb-sub,.cb-child{display:flex;justify-content:space-between;align-items:center;margin:2px 0 2px 25px;padding:7px 8px;border-radius:6px;font-size:11px}.cb-child{margin-left:34px}.cb-tree a:hover,.cb-tree a.selected,.cb-tree-all.selected{background:#f6edef;color:#79475a;font-weight:700}.cb-results{padding:16px}.cb-search{display:flex;gap:8px;margin-bottom:17px}.cb-search input{flex:1;min-width:0;height:39px;border:1px solid #e8dfe2;border-radius:7px;padding:0 12px}.cb-search button{border:0;border-radius:7px;background:#82445c;color:#fff;padding:0 17px;font-weight:700;cursor:pointer}.cb-search>a{align-self:center;color:#8b5365;font-size:11px}.cb-results-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;gap:10px}.cb-results-head h2{font:600 19px 'Playfair Display',serif;margin:0 0 3px}.cb-results-head p{font-size:11px;color:#998b8e;margin:0}.cb-results-head>a{font-size:11px;color:#82445c;text-decoration:none}.cb-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:13px}.cb-card{border:1px solid #f0e9eb;border-radius:9px;overflow:hidden;min-width:0}.cb-image{display:block;height:150px;background:#faf7f8;text-align:center}.cb-image img{width:100%;height:100%;object-fit:contain}.cb-card-body{padding:10px}.cb-card h3{font-size:12px;margin:0 0 4px;color:#46383d}.cb-card p{font-size:10px;color:#a09195;margin:0 0 7px}.cb-tags{font-size:9px;color:#8b6473;min-height:25px;line-height:1.4}.cb-card-foot{display:flex;justify-content:space-between;align-items:center;margin:9px 0;font-size:11px}.cb-card-foot span{color:#92858a;font-size:10px}.cb-edit{display:block;text-align:center;background:#f5edef;color:#79475a;text-decoration:none;border-radius:6px;padding:7px;font-size:10px;font-weight:700}.cb-empty{grid-column:1/-1;text-align:center;padding:50px 10px;color:#988b8f;font-size:13px}.cb-pagination{padding-top:16px}.cb-pagination nav{display:flex;justify-content:center}.cb-pagination svg{width:16px!important;height:16px!important}@media(max-width:850px){.cb-layout{grid-template-columns:1fr}.cb-tree{max-height:350px}.cb-head{align-items:flex-start;flex-direction:column}}@media(max-width:520px){.cb-results{padding:10px}.cb-results-head{align-items:flex-start;flex-direction:column}.cb-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.cb-image{height:125px}}
</style>
@endpush
