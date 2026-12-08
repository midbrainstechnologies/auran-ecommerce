<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HomepageSectionController extends Controller
{
    public function index()
    {
        $db = DB::connection('mysql');
        $sections = $db->table('homepage_sections')->orderBy('sort_order')->orderBy('id')->get();
        $categories = $db->table('category')->orderBy('name')->get(['id', 'name']);
        $subcategories = $db->table('sub_category')->orderBy('name')->get(['id', 'cat_id', 'name']);
        $children = $db->table('child_category')->orderBy('name')->get(['id', 'cat_id', 'subcat_id', 'name']);
        $products = $db->table('product')->where('status', '1')->orderBy('product_name')
            ->get(['id', 'product_name', 'temp_id', 'catagory_id', 'sub_catagory_id', 'child_catagory_id']);

        // Include all assigned subcategories as well as the product's primary category fields.
        $productSubcategories = $db->table('product_sub_categories')
            ->select(['product_id', 'sub_category_id'])->get()->groupBy('product_id');
        $subCategoryParents = $subcategories->keyBy('id')->map(fn ($item) => (string) $item->cat_id);
        $productCategoryAssignments = $db->table('product_categories')->select(['product_id', 'category_id'])->get()->groupBy('product_id');
        $productOptions = $products->map(function ($product) use ($productSubcategories, $subCategoryParents, $productCategoryAssignments) {
            $subIds = collect($productSubcategories->get($product->id, collect()))
                ->pluck('sub_category_id')->map(fn ($id) => (string) $id);
            if (!empty($product->sub_catagory_id) && $product->sub_catagory_id !== '0') {
                $subIds->push((string) $product->sub_catagory_id);
            }
            $subIds = $subIds->unique()->values();
            $catIds = collect([(string) ($product->catagory_id ?? '')])->merge(collect($productCategoryAssignments->get($product->id, collect()))->pluck('category_id')->map(fn ($id) => (string) $id));
            foreach ($subIds as $subId) {
                if ($subCategoryParents->has((int) $subId)) $catIds->push((string) $subCategoryParents->get((int) $subId));
            }
            return [
                'id' => (string) $product->id,
                'name' => (string) $product->product_name,
                'sku' => (string) ($product->temp_id ?? ''),
                'category_ids' => $catIds->filter()->unique()->values()->all(),
                'subcategory_ids' => $subIds->all(),
                'child_category_id' => (string) ($product->child_catagory_id ?? ''),
            ];
        })->values();

        $subcategoryOptions = $subcategories->map(fn ($item) => ['id' => (string) $item->id, 'cat_id' => (string) $item->cat_id, 'name' => $item->name])->values();
        $childOptions = $children->map(fn ($item) => ['id' => (string) $item->id, 'cat_id' => (string) $item->cat_id, 'subcat_id' => (string) $item->subcat_id, 'name' => $item->name])->values();
        return view('admin.homepage-sections.index', compact('sections', 'categories', 'subcategories', 'children', 'products', 'productOptions', 'subcategoryOptions', 'childOptions'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_at'] = $data['updated_at'] = now();
        DB::connection('mysql')->table('homepage_sections')->insert($data);
        return back()->with('success', 'Homepage section created.');
    }

    public function update(Request $request, int $id)
    {
        $db = DB::connection('mysql');
        abort_unless($db->table('homepage_sections')->where('id', $id)->exists(), 404);
        $data = $this->validated($request);
        $data['updated_at'] = now();
        $db->table('homepage_sections')->where('id', $id)->update($data);
        return back()->with('success', 'Homepage section updated.');
    }

    public function destroy(int $id)
    {
        DB::connection('mysql')->table('homepage_sections')->where('id', $id)->delete();
        return back()->with('success', 'Homepage section deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'section_type' => ['required', 'in:products,category,subcategory,child_category'],
            'product_source' => ['required', 'in:all,bestseller,new,featured,manual'],
            'category_id' => ['nullable', 'integer', 'exists:mysql.category,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:mysql.sub_category,id'],
            'child_category_id' => ['nullable', 'integer', 'exists:mysql.child_category,id'],
            'manual_product_ids' => ['nullable', 'array'],
            'manual_product_ids.*' => ['integer', 'exists:mysql.product,id'],
            'product_limit' => ['required', 'integer', 'min:1', 'max:30'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $db = DB::connection('mysql');
        $type = $data['section_type'];
        $cat = $data['category_id'] ?? null;
        $sub = $data['subcategory_id'] ?? null;
        $child = $data['child_category_id'] ?? null;
        if ($type === 'category' && !$cat) throw ValidationException::withMessages(['category_id' => 'Select a category.']);
        if (in_array($type, ['subcategory', 'child_category'], true)) {
            if (!$cat || !$sub || !$db->table('sub_category')->where('id', $sub)->where('cat_id', (string) $cat)->exists()) {
                throw ValidationException::withMessages(['subcategory_id' => 'Select a subcategory belonging to the selected category.']);
            }
        }
        if ($type === 'child_category' && (!$child || !$db->table('child_category')->where('id', $child)->where('cat_id', (string) $cat)->where('subcat_id', (string) $sub)->exists())) {
            throw ValidationException::withMessages(['child_category_id' => 'Select a child category belonging to the selected subcategory.']);
        }
        if ($type !== 'products' && $data['product_source'] === 'manual') {
            throw ValidationException::withMessages(['product_source' => 'Manual product selection is available for Product Collection sections.']);
        }
        if ($type === 'products' && $data['product_source'] === 'manual') {
            $ids = collect($data['manual_product_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            if ($ids->isEmpty()) throw ValidationException::withMessages(['manual_product_ids' => 'Select at least one product.']);
            $validCount = $db->table('product')->whereIn('id', $ids)->where('status', '1')->count();
            if ($validCount !== $ids->count()) throw ValidationException::withMessages(['manual_product_ids' => 'One or more selected products are inactive.']);
            $manualIds = $ids->all();
        } else {
            $manualIds = null;
        }
        return [
            'title' => $data['title'], 'description' => $data['description'] ?? null, 'section_type' => $type,
            'product_source' => $type === 'products' ? $data['product_source'] : ($data['product_source'] ?? 'all'),
            'category_id' => in_array($type, ['category','subcategory','child_category'], true) ? $cat : null,
            'subcategory_id' => in_array($type, ['subcategory','child_category'], true) ? $sub : null,
            'child_category_id' => $type === 'child_category' ? $child : null,
            'manual_product_ids' => $manualIds ? json_encode($manualIds) : null,
            'product_limit' => (int) $data['product_limit'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
