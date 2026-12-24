<?php

namespace App\Support\MobileApi;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Product card formatting shared by Main, Products and Wishlist. */
class Catalog
{
    public static function imageUrl(mixed $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        return preg_match('/^https?:\/\//i', $path) ? $path : asset(ltrim($path, '/'));
    }

    /**
     * @param Collection $products rows from `product` (needs id, product_name, product_photo, mrp, selling, is_* flags)
     * @return array<int, array>
     */
    public static function cards(Collection $products, ?int $userId = null): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $db = DB::connection('mysql');
        $ids = $products->pluck('id')->map(fn($id) => (int) $id)->all();

        $variants = $db->table('stock_table')->whereIn('product_id', $ids)->where('status', '1')
            ->get(['id', 'product_id', 'stock_left', 'selling_price', 'mrp_price'])->groupBy('product_id');

        $ratings = $db->table('product_reviews')->whereIn('product_id', $ids)->where('status', 'approved')
            ->selectRaw('product_id, AVG(rating) as average_rating, COUNT(*) as reviews_count')
            ->groupBy('product_id')->get()->keyBy('product_id');

        $wishlisted = $userId
            ? $db->table('wishlist')->where('user_id', $userId)->whereIn('product_id', $ids)->pluck('product_id')->map(fn($i) => (int) $i)->flip()
            : collect();

        return $products->map(function ($p) use ($variants, $ratings, $wishlisted) {
            $rows = $variants->get($p->id, collect());
            $available = $rows->filter(fn($v) => (int) $v->stock_left > 0)->values();
            $stock = (int) $available->sum(fn($v) => (int) $v->stock_left);
            $cheapest = $available->filter(fn($v) => (float) $v->selling_price > 0)->sortBy('selling_price')->first();

            $price = $cheapest ? (float) $cheapest->selling_price : (is_numeric($p->selling) ? (float) $p->selling : 0.0);
            $mrp = $cheapest && (float) $cheapest->mrp_price > 0
                ? (float) $cheapest->mrp_price
                : (is_numeric($p->mrp) ? (float) $p->mrp : $price);
            $discount = ($mrp > $price && $mrp > 0) ? (int) round((($mrp - $price) / $mrp) * 100) : 0;
            $rating = $ratings->get($p->id);

            return [
                'id' => (int) $p->id,
                'name' => (string) $p->product_name,
                'image' => self::imageUrl($p->product_photo),
                'price' => round($price, 2),
                'mrp' => round($mrp, 2),
                'discount_percent' => $discount,
                'stock' => $stock,
                'in_stock' => $stock > 0,
                'has_variants' => $rows->count() > 1,
                // When exactly one option exists the app can add to cart without opening the product.
                'default_stock_id' => $available->count() === 1 ? (int) $available->first()->id : null,
                'rating' => $rating ? round((float) $rating->average_rating, 1) : null,
                'reviews_count' => $rating ? (int) $rating->reviews_count : 0,
                'is_featured' => (int) ($p->is_featured ?? 0) === 1,
                'is_bestseller' => (int) ($p->is_bestseller ?? 0) === 1,
                'is_new' => (int) ($p->is_new ?? 0) === 1,
                'is_wishlisted' => $wishlisted->has((int) $p->id),
            ];
        })->values()->all();
    }

    /** Active variants of a product with size / colour labels. */
    public static function variants(int $productId): Collection
    {
        return DB::connection('mysql')->table('stock_table as st')
            ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
            ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
            ->where('st.product_id', $productId)->where('st.status', '1')
            ->orderBy('st.id')
            ->get([
                'st.id',
                'st.size_id',
                'st.color_id',
                'st.stock_left',
                'st.selling_price',
                'st.mrp_price',
                'sz.size as size_label',
                'cl.name as color_label',
                'cl.color_code'
            ])
            ->map(function ($v) {
                $parts = [];
                if (!empty($v->size_label) && strtolower(trim($v->size_label)) !== 'free size') {
                    $parts[] = 'Size ' . trim($v->size_label);
                }
                if (!empty($v->color_label)) {
                    $parts[] = trim($v->color_label);
                }

                return [
                    'stock_id' => (int) $v->id,
                    'label' => $parts ? implode(' · ', $parts) : 'One size',
                    'size' => trim((string) ($v->size_label ?? '')),
                    'color' => trim((string) ($v->color_label ?? '')),
                    'color_code' => trim((string) ($v->color_code ?? '')),
                    'price' => round((float) $v->selling_price, 2),
                    'mrp' => round((float) $v->mrp_price, 2),
                    'stock' => (int) $v->stock_left,
                    'in_stock' => (int) $v->stock_left > 0,
                ];
            });
    }
}
