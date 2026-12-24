<?php

namespace App\Http\Controllers\MobileApi;

use App\Support\MobileApi\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends BaseController
{
    /**
     * POST|GET /api/products
     * - product_id            → full product detail (images, variants, reviews, related)
     * - otherwise             → paginated list. Filters: q, category_id, subcategory_id,
     *                           child_category_id, brand_id, min_price, max_price, in_stock,
     *                           sort (featured|bestseller|latest|name|price_low|price_high|discount),
     *                           page, per_page (max 50)
     */
    public function products(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'product_id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'subcategory_id' => ['nullable', 'integer', 'min:1'],
            'child_category_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'in_stock' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:featured,bestseller,latest,newest,popular,name,price_low,price_high,price_asc,price_desc,discount'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        if (isset($data['min_price'], $data['max_price']) && (float) $data['min_price'] > (float) $data['max_price']) {
            return $this->fail('Minimum price cannot be greater than maximum price.');
        }

        return !empty($data['product_id'])
            ? $this->detail($request, (int) $data['product_id'])
            : $this->listing($request, $data);
    }


    /**
     * GET /api/search-suggest?q=
     * Returns matching products and categories after 2 characters.
     */
    public function searchSuggest(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $term = trim((string) ($data['q'] ?? ''));

        if (mb_strlen($term) < 2) {
            return $this->ok('Enter at least 2 characters.', [
                'products' => [],
                'categories' => [],
            ]);
        }

        $like = '%' . $term . '%';
        $db = $this->db();

        $products = $db->table('product')
            ->where('status', '1')
            ->where(function ($q) use ($like) {
                $q->where('product_name', 'like', $like)
                    ->orWhere('search_keyword', 'like', $like)
                    ->orWhere('temp_id', 'like', $like);
            })
            ->orderBy('product_name')
            ->limit(5)
            ->get(['id', 'product_name', 'product_photo'])
            ->map(fn($p) => [
                'id' => (int) $p->id,
                'name' => trim((string) $p->product_name),
                'image' => $this->imageUrl($p->product_photo),
            ])
            ->values();

        $categories = $db->table('category')
            ->where('status', '1')
            ->where('name', 'like', $like)
            ->orderBy('name')
            ->limit(5)
            ->get(['id', 'name', 'photo'])
            ->map(fn($c) => [
                'id' => (int) $c->id,
                'name' => trim((string) $c->name),
                'image' => $this->imageUrl($c->photo ?? ''),
            ])
            ->values();

        return $this->ok('Search suggestions fetched successfully.', [
            'products' => $products,
            'categories' => $categories,
        ]);
    }


    private function listing(Request $request, array $f): JsonResponse
    {
        $db = $this->db();

        $user = $this->user($request);
        $userId = $user ? (int) $user->id : null;

        $variantPrices = $db->table('stock_table')
            ->selectRaw('
        product_id,
        MIN(selling_price) as min_price,
        MIN(mrp_price) as min_mrp,
        MAX(
            CASE
                WHEN mrp_price > selling_price AND mrp_price > 0
                THEN ((mrp_price - selling_price) / mrp_price) * 100
                ELSE 0
            END
        ) as max_discount
    ')
            ->where('status', '1')
            ->where('stock_left', '>', 0)
            ->groupBy('product_id');

        $query = $db->table('product')
            ->leftJoinSub($variantPrices, 'vp', 'vp.product_id', '=', 'product.id')
            ->where('product.status', '1')
            ->select([
                'product.id',
                'product.product_name',
                'product.product_photo',
                'product.mrp',
                'product.selling',
                'product.is_featured',
                'product.is_bestseller',
                'product.is_new',
            ]);

        if (!empty($f['q'])) {
            $term = '%' . trim($f['q']) . '%';
            $query->where(fn($q) => $q->where('product.product_name', 'like', $term)
                ->orWhere('product.search_keyword', 'like', $term)->orWhere('product.temp_id', 'like', $term));
        }

        if (!empty($f['category_id'])) {
            $id = (int) $f['category_id'];
            $query->where(function ($q) use ($id) {
                $q->where('product.catagory_id', (string) $id)
                    ->orWhereExists(fn($s) => $s->selectRaw('1')->from('product_categories as pc')
                        ->whereColumn('pc.product_id', 'product.id')->where('pc.category_id', $id))
                    ->orWhereExists(fn($s) => $s->selectRaw('1')->from('product_sub_categories as psc')
                        ->join('sub_category as sc', 'sc.id', '=', 'psc.sub_category_id')
                        ->whereColumn('psc.product_id', 'product.id')->where('sc.cat_id', (string) $id));
            });
        }
        if (!empty($f['subcategory_id'])) {
            $id = (int) $f['subcategory_id'];
            $query->where(fn($q) => $q->where('product.sub_catagory_id', (string) $id)
                ->orWhereExists(fn($s) => $s->selectRaw('1')->from('product_sub_categories as psc')
                    ->whereColumn('psc.product_id', 'product.id')->where('psc.sub_category_id', $id)));
        }
        if (!empty($f['child_category_id'])) {
            $query->where('product.child_catagory_id', (string) $f['child_category_id']);
        }
        if (!empty($f['brand_id'])) {
            $query->where('product.brand_id', (string) $f['brand_id']);
        }

        $price = 'COALESCE(vp.min_price, product.selling)';
        $mrp = 'COALESCE(vp.min_mrp, product.mrp)';
        if (isset($f['min_price'])) {
            $query->whereRaw("{$price} >= ?", [(float) $f['min_price']]);
        }
        if (isset($f['max_price'])) {
            $query->whereRaw("{$price} <= ?", [(float) $f['max_price']]);
        }
        if (isset($f['in_stock'])) {
            if ((bool) $f['in_stock']) {
                $query->whereNotNull('vp.product_id');
            } else {
                $query->whereNull('vp.product_id');
            }
        }

        match ($f['sort'] ?? 'featured') {
            'price_low', 'price_asc' => $query->orderByRaw("{$price} ASC"),
            'price_high', 'price_desc' => $query->orderByRaw("{$price} DESC"),
            'name' => $query->orderByRaw('LOWER(TRIM(product.product_name)) ASC')
                ->orderBy('product.id'),
            'discount' => $query->orderByRaw('COALESCE(vp.max_discount, 0) DESC'),
            'bestseller', 'popular' => $query->orderByDesc('product.is_bestseller')
                ->orderByDesc('product.is_featured')->orderByDesc('product.id'),
            'latest', 'newest' => $query->orderByDesc('product.id'),
            default => $query->orderByDesc('product.is_featured')->orderByDesc('product.is_bestseller')
                ->orderBy('product.featured_order')->orderByDesc('product.id'),
        };

        $filterBase = $db->table('product')
            ->leftJoinSub($variantPrices, 'vp', 'vp.product_id', '=', 'product.id')
            ->where('product.status', '1');

        $filterPrice = 'COALESCE(vp.min_price, product.selling)';

        $priceRange = (clone $filterBase)
            ->selectRaw("MIN({$filterPrice}) as price_min, MAX({$filterPrice}) as price_max")
            ->first();

        $variantIds = $db->table('stock_table')
            ->where('status', '1')
            ->where('stock_left', '>', 0)
            ->select('product_id')
            ->distinct();

        $sizes = $db->table('stock_table as st')
            ->join('size as sz', 'sz.id', '=', 'st.size_id')
            ->where('st.status', '1')
            ->where('st.stock_left', '>', 0)
            ->where('sz.status', '1')
            ->whereIn('st.product_id', $variantIds)
            ->distinct()
            ->orderBy('sz.size')
            ->pluck('sz.size')
            ->values();

        $colors = $db->table('stock_table as st')
            ->join('color as cl', 'cl.id', '=', 'st.color_id')
            ->where('st.status', '1')
            ->where('st.stock_left', '>', 0)
            ->where('cl.status', '1')
            ->whereIn('st.product_id', $variantIds)
            ->distinct()
            ->orderBy('cl.name')
            ->pluck('cl.name')
            ->values();

        $paginator = $query->paginate((int) ($f['per_page'] ?? 12));

        return $this->ok($paginator->total() ? 'Products fetched successfully.' : 'No products found.', [
            'products' => Catalog::cards(collect($paginator->items()), $userId),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'filters' => [
                'price_min' => round((float) ($priceRange->price_min ?? 0), 2),
                'price_max' => round((float) ($priceRange->price_max ?? 0), 2),
                'sizes' => $sizes,
                'colors' => $colors,
            ],
        ]);
    }

    private function detail(Request $request, int $id): JsonResponse
    {
        $db = $this->db();
        $user = $this->user($request);
        $userId = $user ? (int) $user->id : null;

        $p = $db->table('product')->where('id', $id)->where('status', '1')->first();
        if (!$p) {
            return $this->fail('Product not found.', 404);
        }

        $images = collect([$this->imageUrl($p->product_photo)])
            ->merge($db->table('product_image')->where('product_id', $p->id)->orderBy('id')
                ->get()->map(fn($i) => $this->imageUrl($i->file_path ?: $i->file_name)))
            ->filter()->unique()->values();

        $variants = Catalog::variants($p->id);
        $card = Catalog::cards(collect([$p]), $userId)[0];

        $categoryIds = $db->table('product_categories')->where('product_id', $p->id)->pluck('category_id')->map(fn($i) => (string) $i)->all();
        if ((int) $p->catagory_id > 0) {
            $categoryIds[] = (string) $p->catagory_id;
        }
        $related = collect();
        if ($categoryIds) {
            $related = $db->table('product')->select(['id', 'product_name', 'product_photo', 'mrp', 'selling', 'is_featured', 'is_bestseller', 'is_new'])
                ->where('status', '1')->where('id', '!=', $p->id)
                ->where(fn($q) => $q->whereIn('catagory_id', array_unique($categoryIds))
                    ->orWhereExists(fn($s) => $s->selectRaw('1')->from('product_categories as pc')
                        ->whereColumn('pc.product_id', 'product.id')->whereIn('pc.category_id', array_unique($categoryIds))))
                ->orderByDesc('is_bestseller')->orderByDesc('id')->limit(8)->get();
        }


        $reviews = $db->table('product_reviews as r')
            ->leftJoin('user as u', 'u.id', '=', 'r.user_id')
            ->where('r.product_id', $p->id)
            ->where('r.status', 'approved')
            ->orderByDesc('r.created_at')
            ->limit(20)
            ->get([
                'r.id',
                'r.rating',
                'r.title',
                'r.review',
                'r.created_at',
                'u.name as customer_name',
            ]);

        $reviewIds = $reviews->pluck('id')->all();

        $reviewMedia = $reviewIds
            ? $db->table('product_review_media')
            ->whereIn('review_id', $reviewIds)
            ->where('status', 'approved')
            ->orderBy('id')
            ->get([
                'id',
                'review_id',
                'media_type',
                'file_path',
            ])
            ->groupBy('review_id')
            : collect();


        return $this->ok('Product fetched successfully.', [
            'product' => $card + [
                'description' => trim(strip_tags((string) $p->product_description)),
                'specifications' => $this->decodeSpecifications($p->product_specifications ?? null),
                'images' => $images,
                'variants' => $variants->all(),

                'reviews' => $reviews->map(fn($r) => [
                    'id' => (int) $r->id,
                    'rating' => (int) $r->rating,
                    'title' => $r->title,
                    'review' => $r->review,
                    'customer_name' => $r->customer_name ?: 'Verified customer',
                    'created_at' => $r->created_at,
                    'media' => ($reviewMedia->get($r->id) ?? collect())
                        ->map(fn($m) => [
                            'id' => (int) $m->id,
                            'media_type' => $m->media_type,
                            'url' => $this->imageUrl($m->file_path),
                        ])->values(),
                ])->values(),

            ],
            'related_products' => Catalog::cards($related, $userId),
        ]);
    }

    private function decodeSpecifications($value): array
    {
        $rows = json_decode((string) $value, true);
        if (!is_array($rows)) {
            return [];
        }

        return collect($rows)->filter(fn($row) => is_array($row)
            && trim((string) ($row['key'] ?? '')) !== ''
            && trim((string) ($row['value'] ?? '')) !== '')
            ->map(fn($row) => [
                'key' => trim((string) $row['key']),
                'value' => trim((string) $row['value']),
            ])->values()->all();
    }
}
