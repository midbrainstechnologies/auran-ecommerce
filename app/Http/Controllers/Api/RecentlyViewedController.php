<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Legacy\LegacyProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecentlyViewedController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'max:12'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        if (!$ids) {
            return response()->json(['products' => []]);
        }

        $products = LegacyProduct::query()
            ->select([
                'id', 'product_name', 'product_photo', 'mrp', 'selling',
                'status', 'is_featured', 'is_bestseller', 'is_new',
            ])
            ->where('status', '1')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $imageUrl = static function ($path) {
            $path = trim((string) $path);
            if ($path === '') return null;

            return preg_match('/^https?:\\/\\//i', $path)
                ? $path
                : asset(ltrim($path, '/'));
        };

        // Preserve the browser's most-recent-first ordering.
        $items = collect($ids)
            ->map(fn ($id) => $products->get($id))
            ->filter()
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
            ])
            ->values();

        return response()->json(['products' => $items]);
    }
}
