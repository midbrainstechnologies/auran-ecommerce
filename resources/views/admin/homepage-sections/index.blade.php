@extends('layouts.admin')
@section('title','Homepage Sections')
@push('styles')
<style>
.hs-page{max-width:1200px;margin:0 auto;color:#302824}.hs-head{margin-bottom:22px}.hs-eyebrow{font-size:10px;letter-spacing:2px;font-weight:700;color:#a27c55}.hs-head h1{font:600 30px 'Playfair Display',serif;margin:5px 0;color:#302824}.hs-head p{margin:0;color:#847a73;font-size:13px}.hs-panel{background:#fff;border:1px solid #eee7e0;border-radius:13px;padding:22px;margin-bottom:20px;box-shadow:0 5px 18px #30282408}.hs-panel h2{font:600 20px 'Playfair Display',serif;margin:0 0 6px;color:#302824}.hs-muted{font-size:12px;color:#8b817a;margin:0 0 17px}.hs-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.hs-form label{display:grid;gap:6px;font-size:12px;font-weight:700;color:#5c514a}.hs-form input:not([type=checkbox]),.hs-form select,.hs-form textarea{width:100%;min-height:40px;padding:9px 11px;border:1px solid #e7dfd8;border-radius:8px;background:#fff;color:#342d28;font:400 13px 'DM Sans',sans-serif}.hs-form textarea{min-height:72px}.hs-full{grid-column:1/-1}.hs-check{display:flex!important;align-items:center;gap:8px;padding:10px 0}.hs-btn{border:0;border-radius:8px;padding:10px 16px;background:#302824;color:#fff;font-size:12px;font-weight:700;cursor:pointer}.hs-btn-danger{background:#fff;color:#a34c4c;border:1px solid #ead7d5}.hs-actions{display:flex;gap:9px;align-items:center;flex-wrap:wrap;margin-top:14px}.hs-row{border-top:1px solid #f0ebe6;padding:18px 0}.hs-row:first-of-type{border-top:0}.hs-row-head{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:12px}.hs-row-head strong{font-size:15px}.hs-tag{display:inline-flex;padding:4px 8px;border-radius:20px;background:#edf4ed;color:#47724c;font-size:10px;font-weight:700}.hs-tag.off{background:#f7eeee;color:#a45a5a}.hs-error{padding:12px 15px;border-radius:8px;background:#fff0ef;color:#a23f3f;font-size:12px;margin-bottom:16px}.hs-hidden{display:none!important}.hs-product-picker{min-width:0}.hs-product-search{margin:2px 0 7px}.hs-product-count{font-size:11px;color:#8b817a;font-weight:500;margin:0 0 5px}.hs-product-select{min-height:150px!important}.hs-product-select option{padding:5px 7px}
@media(max-width:760px){.hs-grid{grid-template-columns:1fr}.hs-full{grid-column:auto}.hs-row-head{align-items:flex-start;flex-direction:column}}
</style>
@endpush
@section('content')
<div class="hs-page">
 <div class="hs-head"><div class="hs-eyebrow">STOREFRONT CONTENT</div><h1>Homepage Sections</h1><p>Build product and category sections in the order you want them to appear on the homepage.</p></div>
 @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="hs-error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
 <section class="hs-panel"><h2>Add section</h2><p class="hs-muted">Product sections can show all products, Bestsellers, New Arrivals, Featured products or a manual selection. Category sections can also apply those product filters.</p>
 <form method="POST" action="{{ route('admin.homepage-sections.store') }}" class="hs-form hs-section-form">@csrf
  @include('admin.homepage-sections.fields',['section'=>null])
  <div class="hs-actions"><button class="hs-btn">Create homepage section</button></div>
 </form></section>
 <section class="hs-panel"><h2>Existing sections</h2><p class="hs-muted">The lower the position number, the earlier the section appears. You can create multiple sections of the same type.</p>
 @forelse($sections as $section)
  <div class="hs-row"><div class="hs-row-head"><strong>{{ $section->title }}</strong><span class="hs-tag {{ $section->is_active ? '' : 'off' }}">{{ $section->is_active ? 'Active' : 'Inactive' }}</span></div>
   <form method="POST" action="{{ route('admin.homepage-sections.update',$section->id) }}" class="hs-form hs-section-form">@csrf @method('PUT')
    @include('admin.homepage-sections.fields',['section'=>$section])
    <div class="hs-actions"><button class="hs-btn">Save changes</button></div>
   </form>
   <form method="POST" action="{{ route('admin.homepage-sections.destroy',$section->id) }}" onsubmit="return confirm('Delete this homepage section?')" class="hs-actions">@csrf @method('DELETE')<button class="hs-btn hs-btn-danger">Delete section</button></form>
  </div>
 @empty <div class="hs-muted">No homepage sections created yet.</div> @endforelse
 </section>
</div>
<script>
(function(){
 document.querySelectorAll('.hs-section-form').forEach(form=>{
  const type=form.querySelector('[name=section_type]'), source=form.querySelector('[name=product_source]');
  const cat=form.querySelector('[name=category_id]'), sub=form.querySelector('[name=subcategory_id]'), child=form.querySelector('[name=child_category_id]');
  const manual=form.querySelector('.hs-product-select'), search=form.querySelector('.hs-product-search'), count=form.querySelector('.hs-product-count');
  const catWrap=cat.closest('label'),subWrap=sub.closest('label'),childWrap=child.closest('label'),sourceWrap=source.closest('label'),manualWrap=manual.closest('label');
  const subs=@json($subcategoryOptions);
  const children=@json($childOptions);
  function fill(select,items,parentKey,parentValue,placeholder){
   const old=select.value;select.innerHTML='<option value="">'+placeholder+'</option>';
   items.filter(x=>!parentKey||x[parentKey]===parentValue).forEach(x=>{const o=document.createElement('option');o.value=x.id;o.textContent=x.name;select.appendChild(o)});
   if([...select.options].some(o=>o.value===old))select.value=old;
  }
  function filterProducts(){
   const term=(search.value||'').trim().toLowerCase();
   const useHierarchy=['category','subcategory','child_category'].includes(type.value);
   const categoryId=cat.value, subcategoryId=sub.value, childId=child.value;
   let shown=0;
   [...manual.options].forEach(option=>{
    const matchesText=!term || (option.dataset.name||'').toLowerCase().includes(term) || (option.dataset.sku||'').toLowerCase().includes(term) || option.value===term;
    const cats=(option.dataset.categories||'').split(',').filter(Boolean);
    const subsForProduct=(option.dataset.subcategories||'').split(',').filter(Boolean);
    const matchesCategory=!useHierarchy || !categoryId || cats.includes(categoryId);
    const matchesSubcategory=!useHierarchy || !subcategoryId || subsForProduct.includes(subcategoryId);
    const matchesChild=!useHierarchy || !childId || option.dataset.child===childId;
    const visible=matchesText&&matchesCategory&&matchesSubcategory&&matchesChild;
    option.hidden=!visible;
    if(visible)shown++;
   });
   count.textContent=shown+' matching products'+(source.value==='manual'?' · select one or more':' · preview only; choose Manual to select products');
  }
  function sync(){
   const t=type.value,isProduct=t==='products',needsCat=['category','subcategory','child_category'].includes(t),needsSub=['subcategory','child_category'].includes(t),needsChild=t==='child_category';
   catWrap.classList.toggle('hs-hidden',!needsCat);subWrap.classList.toggle('hs-hidden',!needsSub);childWrap.classList.toggle('hs-hidden',!needsChild);
   source.required=true;cat.required=needsCat;sub.required=needsSub;child.required=needsChild;
   const manualOption=Array.from(source.options).find(o=>o.value==='manual');
   if(manualOption){manualOption.hidden=!isProduct;manualOption.disabled=!isProduct;if(!isProduct&&source.value==='manual')source.value='all';}
   manual.disabled=!(isProduct&&source.value==='manual');
   fill(sub,subs,'cat_id',cat.value,'Select subcategory');
   fill(child,children,'subcat_id',sub.value,'Select child category');
   if(!needsCat){cat.value='';sub.value='';child.value=''}else if(!needsSub){sub.value='';child.value=''}else if(!needsChild){child.value=''}
   filterProducts();
  }
  type.addEventListener('change',sync);source.addEventListener('change',sync);
  cat.addEventListener('change',()=>{sub.value='';child.value='';sync()});
  sub.addEventListener('change',()=>{child.value='';sync()});
  child.addEventListener('change',filterProducts);
  search.addEventListener('input',filterProducts);
  sync();
 });
})();
</script>
@endsection
