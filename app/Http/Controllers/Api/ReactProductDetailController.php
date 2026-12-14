<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Legacy\LegacyProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class ReactProductDetailController extends Controller
{
    public function __invoke(Request $request, int $product): JsonResponse
    {
        $item = LegacyProduct::query()
            ->where('status', '1')
            ->with([
                'images' => fn ($query) => $query->orderBy('id'),
                'variants' => fn ($query) => $query->orderBy('id'),
            ])
            ->findOrFail($product);

        $imageUrl = function ($path) {
            $path = trim((string) $path);
            if ($path === '') return null;

            return preg_match('/^https?:\/\//i', $path)
                ? $path
                : asset(ltrim($path, '/'));
        };

        $gallery = collect([$imageUrl($item->product_photo)])
            ->merge($item->images->map(fn ($image) => $imageUrl($image->file_path ?: $image->file_name)))
            ->filter()
            ->unique()
            ->values();

        $variants = DB::connection('mysql')->table('stock_table as st')
            ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
            ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
            ->where('st.product_id', $item->id)
            ->where('st.status', '1')
            ->orderBy('st.id')
            ->get([
                'st.id', 'st.size_id', 'st.color_id', 'st.stock_left',
                'st.selling_price', 'st.mrp_price',
                'sz.size as size_label', 'cl.name as color_label', 'cl.color_code as color_code',
            ])
            ->map(function ($variant) {
                $labels = [];
                if (!empty($variant->size_label) && strtolower(trim($variant->size_label)) !== 'free size') {
                    $labels[] = 'Size ' . trim($variant->size_label);
                }
                if (!empty($variant->color_label)) {
                    $labels[] = trim($variant->color_label);
                }
                return [
                    'id' => (int) $variant->id,
                    'label' => $labels ? implode(' · ', $labels) : 'One size',
                    'size_id' => (int) $variant->size_id,
                    'color_id' => (int) $variant->color_id,
                    'size_label' => trim((string) ($variant->size_label ?? '')),
                    'color_label' => trim((string) ($variant->color_label ?? '')),
                    'color_code' => trim((string) ($variant->color_code ?? '')) ?: '#c9a29d',
                    'price' => (float) $variant->selling_price,
                    'mrp' => (float) $variant->mrp_price,
                    'stock' => (int) $variant->stock_left,
                    'available' => (int) $variant->stock_left > 0,
                ];
            })->values();

        $relatedSubcategoryIds = DB::connection('mysql')->table('product_sub_categories')
            ->where('product_id', $item->id)
            ->pluck('sub_category_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if (!$relatedSubcategoryIds && (int) $item->sub_catagory_id > 0) {
            $relatedSubcategoryIds = [(int) $item->sub_catagory_id];
        }
        $relatedCategoryIds = DB::connection('mysql')->table('product_categories')->where('product_id', $item->id)->pluck('category_id')->map(fn ($id) => (int) $id)->all();
        if ((int) $item->catagory_id > 0) $relatedCategoryIds[] = (int) $item->catagory_id;
        $relatedCategoryIds = array_values(array_unique($relatedCategoryIds));

        $relatedQuery = LegacyProduct::query()
            ->select(['id', 'product_name', 'product_photo', 'mrp', 'selling', 'status', 'is_featured', 'is_bestseller', 'is_new'])
            ->where('status', '1')
            ->where('id', '!=', $item->id);
        if ($relatedSubcategoryIds || $relatedCategoryIds) {
            $relatedQuery->where(function ($builder) use ($relatedSubcategoryIds, $relatedCategoryIds) {
                if ($relatedSubcategoryIds) {
                    $builder->where(function ($subcategory) use ($relatedSubcategoryIds) {
                        $subcategory->whereIn('sub_catagory_id', array_map('strval', $relatedSubcategoryIds))
                            ->orWhereExists(function ($sub) use ($relatedSubcategoryIds) { $sub->selectRaw('1')->from('product_sub_categories as psc')->whereColumn('psc.product_id', 'product.id')->whereIn('psc.sub_category_id', $relatedSubcategoryIds); });
                    });
                }
                if ($relatedCategoryIds) {
                    $builder->orWhereIn('catagory_id', array_map('strval', $relatedCategoryIds))
                        ->orWhereExists(function ($direct) use ($relatedCategoryIds) { $direct->selectRaw('1')->from('product_categories as pc')->whereColumn('pc.product_id', 'product.id')->whereIn('pc.category_id', $relatedCategoryIds); });
                }
            });
        }
        $related = $relatedQuery
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn ($product) => [
                'id' => (int) $product->id,
                'name' => (string) $product->product_name,
                'image' => $imageUrl($product->product_photo),
                'price' => is_numeric($product->selling) ? (float) $product->selling : null,
                'mrp' => is_numeric($product->mrp) ? (float) $product->mrp : null,
                'is_featured' => (int) $product->is_featured === 1,
                'is_bestseller' => (int) $product->is_bestseller === 1,
                'is_new' => (int) $product->is_new === 1,
                'badges' => array_values(array_filter([
                    (int) $product->is_featured === 1 ? ['type' => 'featured', 'label' => 'Featured'] : null,
                    (int) $product->is_bestseller === 1 ? ['type' => 'bestseller', 'label' => 'Bestseller'] : null,
                    (int) $product->is_new === 1 ? ['type' => 'new', 'label' => 'New arrival'] : null,
                ])),
                'url' => route('storefront.products.show', $product->id),
            ]);

        $reviewRows = DB::connection('mysql')->table('product_reviews as r')
            ->leftJoin('user as u', 'u.id', '=', 'r.user_id')
            ->where('r.product_id', $item->id)
            ->where('r.status', 'approved')
            ->orderByDesc('r.created_at')
            ->limit(20)
            ->get(['r.id', 'r.rating', 'r.title', 'r.review', 'r.created_at', 'u.name as customer_name']);

        $reviewSummary = DB::connection('mysql')->table('product_reviews')
            ->where('product_id', $item->id)->where('status', 'approved')
            ->selectRaw('COUNT(*) as review_count, AVG(rating) as average_rating')
            ->first();

        $customerId = (int) $request->session()->get('legacy_customer_id', 0);
        $canReview = false;
        $customerReviewStatus = null;
        if ($customerId > 0) {
            $canReview = DB::connection('mysql')->table('order_table as o')
                ->join('cart as c', 'c.order_id', '=', DB::raw('CAST(o.id AS CHAR)'))
                ->join('stock_table as st', 'st.id', '=', 'c.product_id')
                ->where('o.user_id', (string) $customerId)
                ->where('o.status', '4')
                ->where('st.product_id', $item->id)
                ->where(function ($q) { $q->whereNull('o.is_cancelled')->orWhere('o.is_cancelled', '!=', '1'); })
                ->where(function ($q) { $q->whereNull('c.is_cancelled')->orWhere('c.is_cancelled', '!=', '1'); })
                ->exists();

            $customerReviewStatus = DB::connection('mysql')->table('product_reviews')
                ->where('product_id', $item->id)->where('user_id', $customerId)
                ->value('status');
        }

        $reviewRows = DB::connection('mysql')->table('product_reviews as r')
            ->leftJoin('user as u', 'u.id', '=', 'r.user_id')
            ->where('r.product_id', $item->id)->where('r.status', 'approved')
            ->orderByDesc('r.created_at')->limit(20)
            ->get(['r.id', 'r.rating', 'r.title', 'r.review', 'r.created_at', 'u.name as customer_name']);
        $reviewSummary = DB::connection('mysql')->table('product_reviews')
            ->where('product_id', $item->id)->where('status', 'approved')
            ->selectRaw('COUNT(*) as review_count, AVG(rating) as average_rating')->first();

        $customerId = (int) $request->session()->get('legacy_customer_id', 0);
        $canReview = false;
        $customerReviewStatus = null;
        if ($customerId > 0) {
            $canReview = DB::connection('mysql')->table('order_table as o')
                ->join('cart as c', 'c.order_id', '=', DB::raw('CAST(o.id AS CHAR)'))
                ->join('stock_table as st', 'st.id', '=', 'c.product_id')
                ->where('o.user_id', (string) $customerId)->where('o.status', '4')
                ->where('st.product_id', $item->id)
                ->where(function ($q) { $q->whereNull('o.is_cancelled')->orWhere('o.is_cancelled', '!=', '1'); })
                ->where(function ($q) { $q->whereNull('c.is_cancelled')->orWhere('c.is_cancelled', '!=', '1'); })
                ->exists();
            $customerReviewStatus = DB::connection('mysql')->table('product_reviews')
                ->where('product_id', $item->id)->where('user_id', $customerId)->value('status');
        }

        return response()->json([
            'product' => [
                'id' => (int) $item->id,
                'name' => (string) $item->product_name,
                'description' => trim(strip_tags((string) $item->product_description)),
                'specifications' => (function () use ($item) {
                    $raw = $item->product_specifications ?? null;
                    if (is_string($raw)) {
                        $raw = json_decode($raw, true);
                    }
                    if (!is_array($raw)) {
                        return [];
                    }
                    return collect($raw)->map(function ($spec) {
                        if (!is_array($spec)) return null;
                        $key = trim((string) ($spec['key'] ?? ''));
                        $value = trim((string) ($spec['value'] ?? ''));
                        return $key !== '' && $value !== '' ? ['key' => $key, 'value' => $value] : null;
                    })->filter()->values()->all();
                })(),
                'price' => is_numeric($item->selling) ? (float) $item->selling : null,
                'mrp' => is_numeric($item->mrp) ? (float) $item->mrp : null,
                'is_featured' => (int) $item->is_featured === 1,
                'is_bestseller' => (int) $item->is_bestseller === 1,
                'is_new' => (int) $item->is_new === 1,
                'badges' => array_values(array_filter([
                    (int) $item->is_featured === 1 ? ['type' => 'featured', 'label' => 'Featured'] : null,
                    (int) $item->is_bestseller === 1 ? ['type' => 'bestseller', 'label' => 'Bestseller'] : null,
                    (int) $item->is_new === 1 ? ['type' => 'new', 'label' => 'New arrival'] : null,
                ])),
                'images' => $gallery,
                'variants' => $variants,
                'has_variants' => $variants->isNotEmpty(),
                'stock' => (int) $variants->sum('stock'),
                'availability' => $variants->sum('stock') > 0 ? 'in_stock' : 'out_of_stock',
                'url' => route('storefront.products.show', $item->id),
            ],
            'reviews' => [
                'average' => round((float) ($reviewSummary->average_rating ?? 0), 1),
                'count' => (int) ($reviewSummary->review_count ?? 0),
                'items' => $reviewRows->map(fn ($review) => [
                    'id' => (int) $review->id,
                    'rating' => (int) $review->rating,
                    'title' => $review->title,
                    'review' => $review->review,
                    'customer_name' => $review->customer_name ?: 'Verified customer',
                    'created_at' => $review->created_at,
                    'media' => DB::connection('mysql')->table('product_review_media')->where('review_id', $review->id)->where('status', 'approved')->orderBy('id')->get()->map(fn ($media) => ['type' => $media->media_type, 'url' => asset($media->file_path)])->values(),
                ])->values(),
                'can_review' => $canReview && !in_array($customerReviewStatus, ['approved'], true),
                'review_status' => $customerReviewStatus,
            ],
            'reviews' => [
                'average' => round((float) ($reviewSummary->average_rating ?? 0), 1),
                'count' => (int) ($reviewSummary->review_count ?? 0),
                'items' => $reviewRows->map(fn ($review) => [
                    'id' => (int) $review->id, 'rating' => (int) $review->rating,
                    'title' => $review->title, 'review' => $review->review,
                    'customer_name' => $review->customer_name ?: 'Verified customer',
                    'created_at' => $review->created_at,
                    'media' => DB::connection('mysql')->table('product_review_media')->where('review_id', $review->id)->where('status', 'approved')->orderBy('id')->get()->map(fn ($media) => ['type' => $media->media_type, 'url' => asset($media->file_path)])->values(),
                ])->values(),
                'can_review' => $canReview && $customerReviewStatus !== 'approved',
                'review_status' => $customerReviewStatus,
            ],
            'related_products' => $related,
        ]);
    }
}
