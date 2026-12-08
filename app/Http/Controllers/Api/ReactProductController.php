<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Legacy\LegacyProduct;
use App\Models\Legacy\LegacyStock;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReactProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'ids' => ['nullable', 'string', 'max:2000'],
            'sort' => ['nullable', 'in:featured,bestseller,latest,name,price_low,price_high,discount'],
            'page' => ['nullable', 'integer', 'min:1'],
            'category' => ['nullable', 'integer', 'min:1'],
            'subcategory' => ['nullable', 'integer', 'min:1'],
            'child_category' => ['nullable', 'integer', 'min:1'],
            'brand' => ['nullable', 'array'],
            'brand.*' => ['integer', 'min:1'],
            'size' => ['nullable', 'array'],
            'size.*' => ['integer', 'min:1'],
            'color' => ['nullable', 'array'],
            'color.*' => ['integer', 'min:1'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'availability' => ['nullable', 'in:in_stock,out_of_stock'],
            'discount' => ['nullable', 'boolean'],
        ]);

        if (isset($validated['min_price'], $validated['max_price'])
            && (float) $validated['min_price'] > (float) $validated['max_price']) {
            return response()->json([
                'message' => 'Minimum price cannot be greater than maximum price.',
                'errors' => ['max_price' => ['Maximum price must be greater than or equal to minimum price.']],
            ], 422);
        }

        $connection = DB::connection('mysql');
        $variantPrices = $connection->table('stock_table')
            ->selectRaw('product_id, MIN(selling_price) as min_variant_price, MIN(mrp_price) as min_variant_mrp')
            ->where('status', '1')
            ->where('stock_left', '>', 0)
            ->groupBy('product_id');

        $reviewStats = $connection->table('product_reviews')
            ->selectRaw('product_id, AVG(rating) as average_rating, COUNT(*) as reviews_count')
            ->where('status', 'approved')->groupBy('product_id');

        $query = LegacyProduct::query()
            ->leftJoinSub($variantPrices, 'variant_prices', function ($join) {
                $join->on('product.id', '=', 'variant_prices.product_id');
            })
            ->leftJoinSub($reviewStats, 'review_stats', function ($join) {
                $join->on('product.id', '=', 'review_stats.product_id');
            })
            ->select([
                'product.id', 'product.product_name', 'product.product_photo',
                'product.mrp', 'product.selling', 'product.status', 'product.date',
                'product.catagory_id', 'product.sub_catagory_id',
                'product.child_catagory_id', 'product.brand_id',
                'product.is_featured', 'product.featured_order',
                'product.is_bestseller', 'product.is_new',
                'variant_prices.min_variant_price', 'review_stats.average_rating', 'review_stats.reviews_count',
            ])
            ->where('product.status', '1');

        if (!empty($validated['ids'])) {
            $manualIds = collect(explode(',', $validated['ids']))->map(fn ($id) => (int) trim($id))->filter(fn ($id) => $id > 0)->unique()->values();
            $query->whereIn('product.id', $manualIds);
            $query->orderByRaw('FIELD(product.id,'.implode(',', $manualIds->all()).')');
        }

        $term = trim((string) ($validated['q'] ?? ''));
        if ($term !== '') {
            $query->where(function ($builder) use ($term) {
                $builder->where('product.product_name', 'like', "%{$term}%")
                    ->orWhere('product.search_keyword', 'like', "%{$term}%")
                    ->orWhere('product.temp_id', 'like', "%{$term}%");
            });
        }

        if (!empty($validated['category'])) {
            $categoryId = (int) $validated['category'];
            $query->where(function ($categoryQuery) use ($categoryId) {
                $categoryQuery->where('product.catagory_id', (string) $categoryId)
                    ->orWhereExists(function ($direct) use ($categoryId) { $direct->selectRaw('1')->from('product_categories as pc')->whereColumn('pc.product_id', 'product.id')->where('pc.category_id', $categoryId); })
                    ->orWhereExists(function ($sub) use ($categoryId) {
                        $sub->selectRaw('1')->from('product_sub_categories as psc')
                            ->join('sub_category as sc', 'sc.id', '=', 'psc.sub_category_id')
                            ->whereColumn('psc.product_id', 'product.id')
                            ->where('sc.cat_id', (string) $categoryId);
                    });
            });
        }
        if (!empty($validated['subcategory'])) {
            $subcategoryId = (int) $validated['subcategory'];
            $query->where(function ($subcategoryQuery) use ($subcategoryId) {
                $subcategoryQuery->where('product.sub_catagory_id', (string) $subcategoryId)
                    ->orWhereExists(function ($sub) use ($subcategoryId) {
                        $sub->selectRaw('1')->from('product_sub_categories as psc')
                            ->whereColumn('psc.product_id', 'product.id')
                            ->where('psc.sub_category_id', $subcategoryId);
                    });
            });
        }
        if (!empty($validated['child_category'])) {
            $query->where('product.child_catagory_id', (string) $validated['child_category']);
        }
        if (!empty($validated['brand'])) {
            $query->whereIn('product.brand_id', array_map('strval', $validated['brand']));
        }

        foreach (['size' => 'size_id', 'color' => 'color_id'] as $filter => $column) {
            if (!empty($validated[$filter])) {
                $ids = array_map('intval', $validated[$filter]);
                $query->whereExists(function ($sub) use ($ids, $column) {
                    $sub->selectRaw('1')
                        ->from('stock_table as filter_stock')
                        ->whereColumn('filter_stock.product_id', 'product.id')
                        ->where('filter_stock.status', '1')
                        ->where('filter_stock.stock_left', '>', 0)
                        ->whereIn("filter_stock.{$column}", $ids);
                });
            }
        }

        $availability = $validated['availability'] ?? null;
        if ($availability === 'in_stock') {
            $query->whereExists(function ($sub) {
                $sub->selectRaw('1')->from('stock_table as available_stock')
                    ->whereColumn('available_stock.product_id', 'product.id')
                    ->where('available_stock.status', '1')
                    ->where('available_stock.stock_left', '>', 0);
            });
        } elseif ($availability === 'out_of_stock') {
            $query->whereNotExists(function ($sub) {
                $sub->selectRaw('1')->from('stock_table as available_stock')
                    ->whereColumn('available_stock.product_id', 'product.id')
                    ->where('available_stock.status', '1')
                    ->where('available_stock.stock_left', '>', 0);
            });
        }

        $effectivePrice = 'COALESCE(variant_prices.min_variant_price, product.selling)';
        $effectiveMrp = 'COALESCE(variant_prices.min_variant_mrp, product.mrp)';
        if (isset($validated['min_price'])) {
            $query->whereRaw("{$effectivePrice} >= ?", [(float) $validated['min_price']]);
        }
        if (isset($validated['max_price'])) {
            $query->whereRaw("{$effectivePrice} <= ?", [(float) $validated['max_price']]);
        }
        if (!empty($validated['discount'])) {
            $query->whereRaw("{$effectiveMrp} > {$effectivePrice}");
        }

        match ($validated['sort'] ?? 'featured') {
            'price_low' => $query->orderByRaw("{$effectivePrice} ASC"),
            'price_high' => $query->orderByRaw("{$effectivePrice} DESC"),
            'name' => $query->orderBy('product.product_name'),
            'discount' => $query->orderByRaw("({$effectiveMrp} - {$effectivePrice}) DESC"),
            'bestseller' => $query->orderByDesc('product.is_bestseller')
                ->orderByDesc('product.is_featured')->orderByDesc('product.id'),
            'latest' => $query->orderByDesc('product.id'),
            default => $query->orderByDesc('product.is_featured')
                ->orderByDesc('product.is_bestseller')
                ->orderBy('product.featured_order')
                ->orderByDesc('product.id'),
        };

        $paginator = $query->paginate(12)->withQueryString();

        $imageUrl = static function ($path) {
            $path = trim((string) $path);
            if ($path === '') return null;
            return preg_match('/^https?:\/\//i', $path) ? $path : asset(ltrim($path, '/'));
        };

        $pageProducts = $paginator->getCollection();
        $pageIds = $pageProducts->pluck('id')->map(fn ($id) => (int) $id)->all();
        $variantsByProduct = LegacyStock::query()
            ->whereIn('product_id', $pageIds)
            ->where('status', '1')
            ->get()
            ->groupBy('product_id');
        $products = $pageProducts->map(function ($product) use ($imageUrl, $variantsByProduct) {
            $variants = $variantsByProduct->get($product->id, collect());
            $availableVariants = $variants->filter(fn ($variant) => (int) $variant->stock_left > 0)->values();
            $totalStock = (int) $availableVariants->sum(fn ($variant) => max(0, (int) $variant->stock_left));
            $pricedVariant = $availableVariants->filter(fn ($variant) => (float) $variant->selling_price > 0)
                ->sortBy('selling_price')->first();
            $basePrice = is_numeric($product->selling) ? (float) $product->selling : null;
            $price = $pricedVariant ? (float) $pricedVariant->selling_price
                : (is_numeric($product->min_variant_price) ? (float) $product->min_variant_price : $basePrice);
            $mrp = $pricedVariant && (float) $pricedVariant->mrp_price > 0
                ? (float) $pricedVariant->mrp_price
                : (is_numeric($product->min_variant_mrp) && (float) $product->min_variant_mrp > 0
                    ? (float) $product->min_variant_mrp
                    : (is_numeric($product->mrp) ? (float) $product->mrp : null));
            $discountPercent = ($mrp !== null && $price !== null && $mrp > $price && $mrp > 0)
                ? (int) round((($mrp - $price) / $mrp) * 100) : 0;
            try {
                $createdAt = $product->date ? Carbon::parse($product->date) : null;
            } catch (\Throwable $e) {
                $createdAt = null;
            }
            $badges = [];
            if ((int) $product->is_featured === 1) $badges[] = ['type' => 'featured', 'label' => 'Featured'];
            if ((int) $product->is_bestseller === 1) $badges[] = ['type' => 'bestseller', 'label' => 'Bestseller'];
            if ((int) $product->is_new === 1) $badges[] = ['type' => 'new', 'label' => 'New arrival'];

            // Quick add only when exactly one active, in-stock variant is selectable.
            $quickAddVariant = $availableVariants->count() === 1 ? $availableVariants->first() : null;
            return [
                'id' => (int) $product->id,
                'name' => (string) $product->product_name,
                'rating' => $product->average_rating !== null ? round((float) $product->average_rating, 1) : null,
                'reviews_count' => (int) ($product->reviews_count ?? 0),
                'image' => $imageUrl($product->product_photo),
                'price' => $price,
                'mrp' => $mrp,
                'has_discount' => $discountPercent > 0,
                'discount_percent' => $discountPercent,
                'stock' => $totalStock,
                'availability' => $totalStock > 0 ? 'in_stock' : 'out_of_stock',
                'availability_label' => $totalStock > 0 ? 'In stock' : 'Out of stock',
                'badges' => $badges,
                'is_featured' => (int) $product->is_featured === 1,
                'is_bestseller' => (int) $product->is_bestseller === 1,
                'is_new' => (int) $product->is_new === 1,
                'quick_add' => $quickAddVariant !== null,
                'quick_add_variant_id' => $quickAddVariant ? (int) $quickAddVariant->id : null,
                'url' => route('storefront.products.show', $product->id),
            ];
        })->values();

        // Facet counts are calculated from the current filtered result set.
        // This keeps option counts in sync with search, price, stock and selected filters.
        $countBy = function (string $column) use ($query) {
            return (clone $query)->reorder()
                ->select($column)
                ->selectRaw('COUNT(DISTINCT product.id) as product_count')
                ->groupBy($column)
                ->pluck('product_count', $column);
        };

        $childCategoryCounts = $countBy('product.child_catagory_id');
        $brandCounts = $countBy('product.brand_id');

        $sizeCounts = (clone $query)->reorder()
            ->join('stock_table as facet_size_stock', function ($join) {
                $join->on('facet_size_stock.product_id', '=', 'product.id')
                    ->where('facet_size_stock.status', '=', '1')
                    ->where('facet_size_stock.stock_left', '>', 0);
            })
            ->select('facet_size_stock.size_id')
            ->selectRaw('COUNT(DISTINCT product.id) as product_count')
            ->groupBy('facet_size_stock.size_id')
            ->pluck('product_count', 'facet_size_stock.size_id');

        $colorCounts = (clone $query)->reorder()
            ->join('stock_table as facet_color_stock', function ($join) {
                $join->on('facet_color_stock.product_id', '=', 'product.id')
                    ->where('facet_color_stock.status', '=', '1')
                    ->where('facet_color_stock.stock_left', '>', 0);
            })
            ->select('facet_color_stock.color_id')
            ->selectRaw('COUNT(DISTINCT product.id) as product_count')
            ->groupBy('facet_color_stock.color_id')
            ->pluck('product_count', 'facet_color_stock.color_id');

        $categories = $connection->table('category')->select(['id', 'name'])
            ->where('status', '1')->orderBy('seq_no')->orderBy('name')->get()
            ->map(function ($item) use ($query) {
                $count = (clone $query)->reorder()->where(function ($categoryQuery) use ($item) {
                    $categoryQuery->where('product.catagory_id', (string) $item->id)
                        ->orWhereExists(function ($direct) use ($item) { $direct->selectRaw('1')->from('product_categories as pc')->whereColumn('pc.product_id', 'product.id')->where('pc.category_id', (int) $item->id); })
                        ->orWhereExists(function ($sub) use ($item) {
                            $sub->selectRaw('1')->from('product_sub_categories as psc')
                                ->join('sub_category as sc', 'sc.id', '=', 'psc.sub_category_id')
                                ->whereColumn('psc.product_id', 'product.id')
                                ->where('sc.cat_id', (string) $item->id);
                        });
                })->distinct()->count('product.id');

                return ['id' => (int) $item->id, 'name' => $item->name, 'count' => (int) $count];
            });
        $subcategories = $connection->table('sub_category')->select(['id', 'cat_id', 'name'])
            ->where('status', '1')->orderBy('name')->get()
            ->map(function ($item) use ($query) {
                $count = (clone $query)->reorder()->where(function ($subcategoryQuery) use ($item) {
                    $subcategoryQuery->where('product.sub_catagory_id', (string) $item->id)
                        ->orWhereExists(function ($sub) use ($item) {
                            $sub->selectRaw('1')->from('product_sub_categories as psc')
                                ->whereColumn('psc.product_id', 'product.id')
                                ->where('psc.sub_category_id', (int) $item->id);
                        });
                })->distinct()->count('product.id');

                return ['id' => (int) $item->id, 'cat_id' => $item->cat_id, 'name' => $item->name, 'count' => (int) $count];
            });
        $childCategories = $connection->table('child_category')->select(['id', 'cat_id', 'subcat_id', 'name'])
            ->where('status', '1')->orderBy('name')->get()
            ->map(fn ($item) => ['id' => (int) $item->id, 'cat_id' => $item->cat_id, 'subcat_id' => $item->subcat_id, 'name' => $item->name, 'count' => (int) ($childCategoryCounts[$item->id] ?? 0)]);
        $brands = $connection->table('brand')->select(['id', 'name'])
            ->where('status', '1')->orderBy('name')->get()
            ->map(fn ($item) => ['id' => (int) $item->id, 'name' => $item->name, 'count' => (int) ($brandCounts[$item->id] ?? 0)]);
        $sizes = $connection->table('size')->select(['id', 'name', 'size'])
            ->where('status', '1')->orderBy('size')->get()
            ->map(fn ($item) => ['id' => (int) $item->id, 'name' => $item->name, 'size' => $item->size, 'count' => (int) ($sizeCounts[$item->id] ?? 0)]);
        $colors = $connection->table('color')->select(['id', 'name', 'color_code'])
            ->where('status', '1')->orderBy('name')->get()
            ->map(fn ($item) => ['id' => (int) $item->id, 'name' => $item->name, 'color_code' => $item->color_code, 'count' => (int) ($colorCounts[$item->id] ?? 0)]);

        return response()->json([
            'products' => $products,
            'facets' => [
                'categories' => $categories,
                'subcategories' => $subcategories,
                'child_categories' => $childCategories,
                'brands' => $brands,
                'sizes' => $sizes,
                'colors' => $colors,
            ],
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
            'filters' => [
                'q' => $term,
                'sort' => $validated['sort'] ?? 'featured',
                'category' => $validated['category'] ?? null,
                'subcategory' => $validated['subcategory'] ?? null,
                'child_category' => $validated['child_category'] ?? null,
                'brand' => $validated['brand'] ?? [],
                'size' => $validated['size'] ?? [],
                'color' => $validated['color'] ?? [],
                'min_price' => $validated['min_price'] ?? null,
                'max_price' => $validated['max_price'] ?? null,
                'availability' => $availability,
                'discount' => (bool) ($validated['discount'] ?? false),
            ],
        ]);
    }
}
