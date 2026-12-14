<?php

namespace App\Http\Controllers\MobileApi;

use App\Support\MobileApi\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Home screen payload. */
class MainController extends BaseController
{
    private const COLUMNS = ['id', 'product_name', 'product_photo', 'mrp', 'selling', 'is_featured', 'is_bestseller', 'is_new'];

    /** POST|GET /api/main */
    public function main(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $db = $this->db();

        $banners = $db->table('homepage_banners')->where('is_active', true)->where('page_type', 'home')
            ->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn ($b) => ['id' => (int) $b->id, 'image' => $this->imageUrl($b->image_path)])->values();

        $categories = $db->table('category')->where('status', '1')->orderBy('seq_no')->orderBy('name')->get()
            ->map(fn ($c) => ['id' => (int) $c->id, 'name' => trim((string) $c->name), 'image' => $this->imageUrl($c->photo ?? '')])->values();

        $products = fn () => $db->table('product')->select(self::COLUMNS)->where('status', '1');
        $userId = $user ? (int) $user->id : null;
        $section = fn ($query, int $limit = 10) => Catalog::cards($query->limit($limit)->get(), $userId);

        return $this->ok('Home data fetched successfully.', [
            'banners' => $banners,
            'categories' => $categories,
            'featured_products' => $section($products()->where('is_featured', 1)->orderByDesc('featured_order')->orderByDesc('id')),
            'bestsellers' => $section($products()->where('is_bestseller', 1)->orderByDesc('id')),
            'new_arrivals' => $section($products()->where('is_new', 1)->orderByDesc('id')),
            'latest_products' => $section($products()->orderByDesc('id'), 12),
            'cart_count' => $userId ? (int) $db->table('api_cart_items')->where('user_id', $userId)->sum('quantity') : 0,
            'wishlist_count' => $userId ? (int) $db->table('wishlist')->where('user_id', $userId)->count() : 0,
            'user' => $user ? ['id' => (int) $user->id, 'name' => (string) $user->name, 'type' => (int) $user->typ] : null,
        ]);
    }
}
