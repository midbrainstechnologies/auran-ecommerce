<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    private function db() { return DB::connection('mysql'); }

    public function index(Request $request)
    {
        $db = $this->db();
        $products = $db->table('product as p')
            ->leftJoin('category as c', 'c.id', '=', 'p.catagory_id')
            ->select('p.*', 'c.name as category_name')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim($request->q);
                $q->where(function ($w) use ($term) {
                    $w->where('p.product_name', 'like', "%{$term}%")
                      ->orWhere('p.temp_id', 'like', "%{$term}%");
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('p.status', $request->status))
            ->orderByDesc('p.id')->paginate(15)->withQueryString();

        $products->getCollection()->transform(function ($product) use ($db) {
            $names = $db->table('product_categories as pc')->join('category as c', 'c.id', '=', 'pc.category_id')->where('pc.product_id', $product->id)->pluck('c.name')->all();
            $subNames = $db->table('product_sub_categories as psc')->join('sub_category as sc', 'sc.id', '=', 'psc.sub_category_id')->join('category as c', 'c.id', '=', 'sc.cat_id')->where('psc.product_id', $product->id)->distinct()->pluck('c.name')->all();
            $product->category_name = collect(array_merge($names, $subNames))->unique()->implode(', ') ?: $product->category_name;
            $product->variant_count = $db->table('stock_table')->where('product_id', $product->id)->count();
            $product->stock_total = $db->table('stock_table')->where('product_id', $product->id)->where('status', '1')->sum('stock_left');
            return $product;
        });
        return view('admin.products.index', compact('products'));
    }

    public function browse(Request $request)
    {
        $db = $this->db();
        $selectedCategory = $request->integer('category_id') ?: null;
        $selectedSubcategory = $request->integer('subcategory_id') ?: null;
        $selectedChild = $request->integer('child_category_id') ?: null;

        $categories = $db->table('category as c')
            ->where('c.status', '1')->orderBy('c.seq_no')->orderBy('c.name')
            ->select('c.*')->get();
        foreach ($categories as $category) {
            $category->subcategories = $db->table('sub_category as s')
                ->where('s.cat_id', $category->id)->where('s.status', '1')
                ->orderBy('s.name')->get();
            $category->product_count = (int) $db->table('product as p')->where(function ($q) use ($category) { $q->where('p.catagory_id', (string) $category->id)->orWhereExists(function ($direct) use ($category) { $direct->selectRaw('1')->from('product_categories as pc')->whereColumn('pc.product_id', 'p.id')->where('pc.category_id', $category->id); })->orWhereExists(function ($sub) use ($category) { $sub->selectRaw('1')->from('product_sub_categories as psc')->join('sub_category as sc', 'sc.id', '=', 'psc.sub_category_id')->whereColumn('psc.product_id', 'p.id')->where('sc.cat_id', $category->id); }); })->distinct()->count('p.id');
            foreach ($category->subcategories as $subcategory) {
                $subcategory->children = $db->table('child_category')->where('subcat_id', $subcategory->id)
                    ->where('status', '1')->orderBy('name')->get();
                $subcategory->product_count = (int) $db->table('product_sub_categories')
                    ->where('sub_category_id', $subcategory->id)->distinct()->count('product_id');
                foreach ($subcategory->children as $child) {
                    $child->product_count = (int) $db->table('product as p')
                        ->where('p.child_catagory_id', (string) $child->id)->count();
                }
            }
        }

        $query = $db->table('product as p')
            ->leftJoin('product_sub_categories as psc', 'psc.product_id', '=', 'p.id')
            ->leftJoin('sub_category as s', 's.id', '=', 'psc.sub_category_id')
            ->select('p.*')->where('p.status', '1')->distinct();
        if ($selectedChild) {
            $query->where('p.child_catagory_id', (string) $selectedChild);
        } elseif ($selectedSubcategory) {
            $query->where('psc.sub_category_id', $selectedSubcategory);
        } elseif ($selectedCategory) {
            $query->where(function ($categoryQuery) use ($selectedCategory) {
                $categoryQuery->where('s.cat_id', $selectedCategory)->orWhere('p.catagory_id', (string) $selectedCategory)->orWhereExists(function ($sub) use ($selectedCategory) { $sub->selectRaw('1')->from('product_categories as pc')->whereColumn('pc.product_id', 'p.id')->where('pc.category_id', $selectedCategory); });
            });
        }
        if ($request->filled('q')) {
            $term = trim($request->input('q'));
            $query->where(function ($w) use ($term) {
                $w->where('p.product_name', 'like', "%{$term}%")
                  ->orWhere('p.temp_id', 'like', "%{$term}%");
            });
        }
        $products = $query->orderByDesc('p.id')->paginate(18)->withQueryString();
        $products->getCollection()->transform(function ($product) use ($db) {
            $product->subcategory_names = $db->table('product_sub_categories as psc')
                ->join('sub_category as s', 's.id', '=', 'psc.sub_category_id')
                ->where('psc.product_id', $product->id)->orderBy('s.name')->pluck('s.name')->implode(', ');
            $product->variant_count = $db->table('stock_table')->where('product_id', $product->id)->count();
            $product->stock_total = $db->table('stock_table')->where('product_id', $product->id)->where('status', '1')->sum('stock_left');
            return $product;
        });

        return view('admin.products.browse', compact('categories', 'products', 'selectedCategory', 'selectedSubcategory', 'selectedChild'));
    }

    public function create()
    {
        return view('admin.products.form', $this->formData());
    }

    public function edit(int $id)
    {
        $db = $this->db();
        $product = $db->table('product')->where('id', $id)->first();
        abort_unless($product, 404);
        $data = $this->formData();
        $data['product'] = $product;
        $data['selectedSubcategoryIds'] = $db->table('product_sub_categories')->where('product_id', $id)->orderBy('sub_category_id')->pluck('sub_category_id')->map(fn($v) => (int) $v)->all();
        $data['selectedCategoryIds'] = $db->table('product_categories')->where('product_id', $id)->orderBy('category_id')->pluck('category_id')->map(fn($v) => (int) $v)->all();
        if (empty($data['selectedCategoryIds']) && !empty($product->catagory_id)) $data['selectedCategoryIds'] = [(int) $product->catagory_id];
        if (empty($data['selectedSubcategoryIds']) && !empty($product->sub_catagory_id)) $data['selectedSubcategoryIds'] = [(int) $product->sub_catagory_id];
        $data['variants'] = $db->table('stock_table')->where('product_id', $id)->orderBy('id')->get();
        $data['gallery'] = $db->table('product_image')->where('product_id', (string) $id)->orderBy('id')->get();
        return view('admin.products.form', $data);
    }

    private function formData(): array
    {
        $db = $this->db();
        return [
            'categories' => $db->table('category')->where('status', '1')->orderBy('seq_no')->orderBy('name')->get(),
            'subcategories' => $db->table('sub_category as s')->join('category as c', 'c.id', '=', 's.cat_id')->where('s.status', '1')->select('s.*', 'c.name as category_name')->orderBy('c.seq_no')->orderBy('s.name')->get(),
            'childCategories' => $db->table('child_category')->where('status', '1')->orderBy('name')->get(),
            'brands' => $db->table('brand')->where('status', '1')->orderBy('name')->get(),
            'colors' => $db->table('color')->where('status', '1')->orderBy('name')->get(),
            'sizes' => $db->table('size')->where('status', '1')->orderBy('name')->get(),
            'product' => null, 'variants' => collect(), 'gallery' => collect(), 'selectedSubcategoryIds' => [], 'selectedCategoryIds' => [],
        ];
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $db = $this->db();
        $mainImage = $request->file('product_photo') ? $this->savePublicImage($request->file('product_photo'), 'products') : '';
        $primarySubcategoryId = (int) ($data['sub_catagory_ids'][0] ?? 0);
        $primaryCategoryId = (int) ($data['category_ids'][0] ?? 0);
        $sku = trim((string) $request->input('temp_id')) ?: $this->newSku();
        if ($db->table('product')->where('temp_id', $sku)->exists()) {
            throw ValidationException::withMessages(['temp_id' => 'This SKU/reference already exists.']);
        }

        $id = $db->transaction(function () use ($db, $data, $mainImage, $sku, $request, $primarySubcategoryId, $primaryCategoryId) {
            $productId = $db->table('product')->insertGetId([
                'date' => now(), 'status' => $data['status'], 'temp_id' => $sku,
                'catagory_id' => (string) $primaryCategoryId,
                'sub_catagory_id' => (string) $primarySubcategoryId,
                'child_catagory_id' => (string) ($data['child_catagory_id'] ?? ''),
                'brand_id' => (string) ($data['brand_id'] ?? ''), 'home_cat' => (string) $data['home_cat'],
                'is_featured' => $data['is_featured'], 'featured_order' => $data['featured_order'],
                'is_bestseller' => $data['is_bestseller'], 'is_new' => $data['is_new'],
                'product_name' => $data['product_name'], 'product_photo' => $mainImage,
                'meta_dis' => $data['meta_dis'] ?? '', 'meta_keyword' => $data['meta_keyword'] ?? '',
                'product_description' => $data['product_description'] ?? '', 'product_specifications' => json_encode($data['product_specifications'] ?? [], JSON_UNESCAPED_UNICODE), 'search_keyword' => $data['search_keyword'] ?? '',
                'mrp' => $data['mrp'], 'selling' => $data['selling'],
                'shopkeeper_mrp' => $data['shopkeeper_mrp'], 'shopkeeper_selling' => $data['shopkeeper_selling'],
            ]);
            $this->syncCategories($productId, $data['category_ids']);
            $this->syncSubcategories($productId, $data['sub_catagory_ids']);
            $this->syncVariants($productId, $request, $data);
            $this->saveGallery($productId, $request);
            return $productId;
        });
        return redirect()->route('admin.products.index')->with('success', 'Product created successfully.');
    }

    public function update(Request $request, int $id)
    {
        $db = $this->db();
        $product = $db->table('product')->where('id', $id)->first();
        abort_unless($product, 404);
        $data = $this->validated($request);
        $sku = trim((string) $request->input('temp_id')) ?: $product->temp_id;
        if ($db->table('product')->where('temp_id', $sku)->where('id', '!=', $id)->exists()) {
            throw ValidationException::withMessages(['temp_id' => 'This SKU/reference already exists.']);
        }
        $primarySubcategoryId = (int) ($data['sub_catagory_ids'][0] ?? 0);
        $primaryCategoryId = (int) ($data['category_ids'][0] ?? 0);
        $image = $product->product_photo;
        if ($request->hasFile('product_photo')) {
            $image = $this->savePublicImage($request->file('product_photo'), 'products');
            $this->deleteLocalImage($product->product_photo);
        }
        $db->transaction(function () use ($db, $id, $data, $sku, $image, $request, $primarySubcategoryId, $primaryCategoryId) {
            $db->table('product')->where('id', $id)->update([
                'status' => $data['status'], 'temp_id' => $sku,
                'catagory_id' => (string) $primaryCategoryId,
                'sub_catagory_id' => (string) $primarySubcategoryId,
                'child_catagory_id' => (string) ($data['child_catagory_id'] ?? ''),
                'brand_id' => (string) ($data['brand_id'] ?? ''), 'home_cat' => (string) $data['home_cat'],
                'is_featured' => $data['is_featured'], 'featured_order' => $data['featured_order'],
                'is_bestseller' => $data['is_bestseller'], 'is_new' => $data['is_new'],
                'product_name' => $data['product_name'], 'product_photo' => $image,
                'meta_dis' => $data['meta_dis'] ?? '', 'meta_keyword' => $data['meta_keyword'] ?? '',
                'product_description' => $data['product_description'] ?? '', 'product_specifications' => json_encode($data['product_specifications'] ?? [], JSON_UNESCAPED_UNICODE), 'search_keyword' => $data['search_keyword'] ?? '',
                'mrp' => $data['mrp'], 'selling' => $data['selling'],
                'shopkeeper_mrp' => $data['shopkeeper_mrp'], 'shopkeeper_selling' => $data['shopkeeper_selling'],
            ]);
            $this->syncCategories($id, $data['category_ids']);
            $this->syncSubcategories($id, $data['sub_catagory_ids']);
            $this->syncVariants($id, $request, $data);
            $this->saveGallery($id, $request);
        });
        return redirect()->route('admin.products.index')->with('success', 'Product updated successfully.');
    }


    /**
     * Permanently delete a product only when it has no order history.
     * Products referenced by an order must be deactivated instead so past orders remain intact.
     */
    public function destroy(int $id)
    {
        $db = $this->db();
        $product = $db->table('product')->where('id', $id)->first();
        abort_unless($product, 404);

        $variantIds = $db->table('stock_table')->where('product_id', $id)->pluck('id')->map(fn ($v) => (int) $v)->all();

        // cart.product_id stores stock_table.id. Keep all historical order lines intact.
        $hasOrderHistory = !empty($variantIds) && $db->table('cart')
            ->whereIn('product_id', $variantIds)
            ->whereNotNull('order_id')
            ->where('order_id', '!=', '')
            ->exists();

        if ($hasOrderHistory) {
            return redirect()->route('admin.products.index')
                ->with('error', 'This product has order history and cannot be permanently deleted. Deactivate it instead.');
        }

        $gallery = $db->table('product_image')->where('product_id', (string) $id)->pluck('file_path')->all();
        $reviewIds = Schema::connection('mysql')->hasTable('product_reviews')
            ? $db->table('product_reviews')->where('product_id', $id)->pluck('id')->all()
            : [];

        $db->transaction(function () use ($db, $id, $variantIds, $reviewIds) {
            if (Schema::connection('mysql')->hasTable('product_review_media') && $reviewIds) {
                $db->table('product_review_media')->whereIn('review_id', $reviewIds)->delete();
            }
            if (Schema::connection('mysql')->hasTable('product_reviews')) {
                $db->table('product_reviews')->where('product_id', $id)->delete();
            }
            if (Schema::connection('mysql')->hasTable('wishlist')) {
                $db->table('wishlist')->where('product_id', $id)->delete();
            }
            if (Schema::connection('mysql')->hasTable('cart') && $variantIds) {
                // At this point only unsubmitted cart rows can remain.
                $db->table('cart')->whereIn('product_id', $variantIds)
                    ->where(function ($q) { $q->whereNull('order_id')->orWhere('order_id', ''); })
                    ->delete();
            }
            if (Schema::connection('mysql')->hasTable('product_image')) {
                $db->table('product_image')->where('product_id', (string) $id)->delete();
            }
            if (Schema::connection('mysql')->hasTable('product_sub_categories')) {
                $db->table('product_sub_categories')->where('product_id', $id)->delete();
            }
            if (Schema::connection('mysql')->hasTable('product_categories')) {
                $db->table('product_categories')->where('product_id', $id)->delete();
            }
            if (Schema::connection('mysql')->hasTable('inventory_movements')) {
                $movementQuery = $db->table('inventory_movements');
                if (Schema::connection('mysql')->hasColumn('inventory_movements', 'product_id')) {
                    $movementQuery->where('product_id', $id)->delete();
                } elseif (Schema::connection('mysql')->hasColumn('inventory_movements', 'stock_id') && $variantIds) {
                    $movementQuery->whereIn('stock_id', $variantIds)->delete();
                }
            }
            if ($variantIds) {
                $db->table('stock_table')->whereIn('id', $variantIds)->delete();
            }
            $db->table('product')->where('id', $id)->delete();
        });

        $this->deleteLocalImage($product->product_photo ?? null);
        foreach ($gallery as $path) {
            $this->deleteLocalImage($path);
        }

        return redirect()->route('admin.products.index')->with('success', 'Product deleted successfully.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'product_name' => ['required','string','max:500'], 'temp_id' => ['nullable','string','max:100'],
            'category_ids' => ['required','array','min:1'],
            'category_ids.*' => ['required','integer','distinct','exists:category,id'],
            'sub_catagory_ids' => ['nullable','array'],
            'sub_catagory_ids.*' => ['required','integer','distinct','exists:sub_category,id'],
            'child_catagory_id' => ['nullable','integer','exists:child_category,id'],
            'brand_id' => ['nullable','integer','exists:brand,id'],
            'status' => ['required','in:1,0'], 'home_cat' => ['required','in:1,0'],
            'is_featured' => ['nullable','boolean'], 'featured_order' => ['nullable','integer','min:0'],
            'is_bestseller' => ['nullable','boolean'], 'is_new' => ['nullable','boolean'],
            'product_photo' => ['nullable','image','max:5120'], 'gallery_images.*' => ['nullable','image','max:5120'],
            'meta_dis' => ['nullable','string'], 'meta_keyword' => ['nullable','string'],
            'product_description' => ['nullable','string'], 'search_keyword' => ['nullable','string'],
            'product_specifications' => ['nullable','array'],
            'product_specifications.*.key' => ['nullable','string','max:150'],
            'product_specifications.*.value' => ['nullable','string','max:1000'],
            'mrp' => ['required','integer','min:0'], 'selling' => ['required','integer','min:0'],
            'shopkeeper_mrp' => ['nullable','integer','min:0'], 'shopkeeper_selling' => ['nullable','integer','min:0'],
            'inventory_mode' => ['required','in:simple,variants'],
            'simple_stock' => ['required_if:inventory_mode,simple','nullable','integer','min:0'],
            'simple_stock_left' => ['required_if:inventory_mode,simple','nullable','integer','min:0'],
            'variants' => ['required_if:inventory_mode,variants','array','min:1'],
            'variants.*.id' => ['nullable','integer'],
            'variants.*.color_id' => ['nullable','integer','exists:color,id'],
            'variants.*.size_id' => ['nullable','integer','min:0'],
            'variants.*.mrp_price' => ['required','integer','min:0'],
            'variants.*.selling_price' => ['required','integer','min:0'],
            'variants.*.stock' => ['required','integer','min:0'],
            'variants.*.stock_left' => ['required','integer','min:0'],
            'variants.*.status' => ['required','in:1,0'],
        ]);
        // Unticked checkboxes are not submitted, so these keys may be missing from $data.
        $data['is_featured']   = $request->boolean('is_featured') ? 1 : 0;
        $data['is_bestseller'] = $request->boolean('is_bestseller') ? 1 : 0;
        $data['is_new']        = $request->boolean('is_new') ? 1 : 0;
        $data['featured_order'] = (int) ($data['featured_order'] ?? 0);
        $data['product_specifications'] = collect($data['product_specifications'] ?? [])
            ->map(fn ($row) => [
                'key' => trim((string) ($row['key'] ?? '')),
                'value' => trim((string) ($row['value'] ?? '')),
            ])
            ->filter(fn ($row) => $row['key'] !== '' && $row['value'] !== '')
            ->values()->all();

        if (($data['inventory_mode'] ?? 'variants') === 'simple') {
            if ((int) $data['simple_stock_left'] > (int) $data['simple_stock']) {
                throw ValidationException::withMessages([
                    'simple_stock_left' => 'Available stock cannot exceed total stock.',
                ]);
            }
            $data['variants'] = [];
        } else {
            foreach (($data['variants'] ?? []) as $i => $variant) {
                if ((int) $variant['stock_left'] > (int) $variant['stock']) {
                    throw ValidationException::withMessages([
                        "variants.$i.stock_left" => 'Available stock cannot exceed total stock.',
                    ]);
                }
            }
            $sizeIds = collect($data['variants'] ?? [])
                ->pluck('size_id')
                ->filter(fn ($sizeId) => (int) $sizeId > 0)
                ->unique()
                ->values();
            if ($sizeIds->isNotEmpty() && $this->db()->table('size')->whereIn('id', $sizeIds)->count() !== $sizeIds->count()) {
                throw ValidationException::withMessages(['variants' => 'One or more selected sizes are invalid.']);
            }
        }
        $validCategories = $this->db()->table('category')->whereIn('id', $data['category_ids'])->count();
        if ($validCategories !== count($data['category_ids'])) {
            throw ValidationException::withMessages(['category_ids' => 'One or more selected main categories are invalid.']);
        }
        $data['sub_catagory_ids'] = $data['sub_catagory_ids'] ?? [];
        $validSubcategories = $data['sub_catagory_ids'] ? $this->db()->table('sub_category')->whereIn('id', $data['sub_catagory_ids'])->count() : 0;
        if ($validSubcategories !== count($data['sub_catagory_ids'])) {
            throw ValidationException::withMessages(['sub_catagory_ids' => 'One or more selected subcategories are invalid.']);
        }
        if (!empty($data['child_catagory_id']) && !$this->db()->table('child_category')
            ->where('id', $data['child_catagory_id'])
            ->whereIn('subcat_id', $data['sub_catagory_ids'])
            ->exists()) {
            throw ValidationException::withMessages(['child_catagory_id' => 'The child category must belong to one of the selected subcategories.']);
        }
        return $data;
    }

    private function syncCategories(int $productId, array $categoryIds): void
    {
        $db = $this->db();
        $db->table('product_categories')->where('product_id', $productId)->delete();
        $rows = collect($categoryIds)->unique()->map(fn ($id) => ['product_id' => $productId, 'category_id' => (int) $id, 'created_at' => now(), 'updated_at' => now()])->all();
        if ($rows) $db->table('product_categories')->insert($rows);
    }

    private function syncSubcategories(int $productId, array $subcategoryIds): void
    {
        $db = $this->db();
        $rows = collect($subcategoryIds)->map(fn ($id) => [
            'product_id' => $productId,
            'sub_category_id' => (int) $id,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all();

        $db->table('product_sub_categories')->where('product_id', $productId)->delete();
        if ($rows) $db->table('product_sub_categories')->insert($rows);
    }

    private function syncVariants(int $productId, Request $request, array $data): void
    {
        $db = $this->db();
        $existingRows = $db->table('stock_table')->where('product_id', $productId)->orderBy('id')->get();

        // A simple product still needs one stock_table row because cart.product_id
        // stores the stock_table.id rather than the product.id.
        if (($data['inventory_mode'] ?? 'variants') === 'simple') {
            $keepId = $existingRows->first()->id ?? null;
            $removeIds = $existingRows->skip(1)->pluck('id')->all();

            if ($removeIds && $db->table('cart')->whereIn('product_id', $removeIds)->exists()) {
                throw ValidationException::withMessages([
                    'inventory_mode' => 'A variant in the cart cannot be removed. Remove it from the cart or deactivate it instead.',
                ]);
            }

            $payload = [
                'status' => '1',
                'product_id' => $productId,
                'color_id' => null,
                'size_id' => 0,
                'mrp_price' => (int) $data['mrp'],
                'selling_price' => (int) $data['selling'],
                'stock' => (int) $data['simple_stock'],
                'stock_left' => (int) $data['simple_stock_left'],
                'shopkeeper_mrp_price' => (int) ($data['shopkeeper_mrp'] ?? 0),
                'shopkeeper_selling_price' => (int) ($data['shopkeeper_selling'] ?? 0),
            ];

            if ($keepId) {
                $db->table('stock_table')->where('id', $keepId)->update($payload);
            } else {
                $payload['date'] = now();
                $keepId = $db->table('stock_table')->insertGetId($payload);
            }

            if ($removeIds) {
                $db->table('stock_table')->whereIn('id', $removeIds)->update(['status' => '0']);
            }

            return;
        }

        $keep = [];
        foreach ($request->input('variants', []) as $variant) {
            $payload = [
                'status' => $variant['status'], 'product_id' => $productId,
                'color_id' => $variant['color_id'] ?: null, 'size_id' => (int) ($variant['size_id'] ?? 0),
                'mrp_price' => (int) $variant['mrp_price'], 'selling_price' => (int) $variant['selling_price'],
                'stock' => (int) $variant['stock'], 'stock_left' => (int) $variant['stock_left'],
                'shopkeeper_mrp_price' => 0, 'shopkeeper_selling_price' => 0,
            ];
            if (!empty($variant['id'])) {
                $exists = $db->table('stock_table')->where('id', $variant['id'])->where('product_id', $productId)->exists();
                if (!$exists) {
                    throw ValidationException::withMessages(['variants' => 'Invalid variant row submitted.']);
                }
                $db->table('stock_table')->where('id', $variant['id'])->update($payload);
                $keep[] = (int) $variant['id'];
            } else {
                $payload['date'] = now();
                $keep[] = $db->table('stock_table')->insertGetId($payload);
            }
        }

        $remove = $db->table('stock_table')->where('product_id', $productId)
            ->when($keep, fn ($q) => $q->whereNotIn('id', $keep))
            ->pluck('id')->all();

        if ($remove) {
            if ($db->table('cart')->whereIn('product_id', $remove)->exists()) {
                throw ValidationException::withMessages([
                    'variants' => 'A variant in the cart cannot be removed. Deactivate it instead.',
                ]);
            }
            $db->table('stock_table')->whereIn('id', $remove)->update(['status' => '0']);
        }
    }

    private function saveGallery(int $productId, Request $request): void
    {
        foreach ($request->file('gallery_images', []) as $file) {
            if (!$file) continue;
            $path = $this->savePublicImage($file, 'products/gallery');
            $this->db()->table('product_image')->insert([
                'status' => '1', 'date' => now(), 'product_id' => (string)$productId,
                'stock_id' => '0', 'file_name' => basename($path), 'file_path' => $path,
            ]);
        }
    }

    public function deactivate(int $id)
    {
        $exists = $this->db()->table('product')->where('id',$id)->exists();
        abort_unless($exists,404);
        $this->db()->table('product')->where('id',$id)->update(['status'=>'0']);
        $this->db()->table('stock_table')->where('product_id',$id)->update(['status'=>'0']);
        return back()->with('success','Product and its variants have been deactivated. Existing order history is preserved.');
    }

    private function savePublicImage($file, string $folder): string
    {
        $directory = public_path('uploads/'.$folder);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) throw new \RuntimeException('Unable to create upload directory.');
        $name = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->move($directory, $name);
        return 'uploads/'.$folder.'/'.$name;
    }

    private function deleteLocalImage(?string $path): void
    {
        if (!$path || preg_match('/^https?:\/\//i', $path)) return;
        $full = public_path(ltrim($path, '/'));
        if (is_file($full)) @unlink($full);
    }

    private function newSku(): string
    {
        do { $sku = 'AUR'.now()->format('ymd').strtoupper(Str::random(5)); }
        while ($this->db()->table('product')->where('temp_id',$sku)->exists());
        return $sku;
    }
}
