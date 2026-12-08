<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WishlistController extends Controller
{
    private const GUEST_KEY = 'guest_wishlist';

    private function customerId(Request $request): ?int
    {
        $id = $request->session()->get('legacy_customer_id');
        return $id ? (int) $id : null;
    }

    private function normalizeGuestItems(Request $request): array
    {
        $items = $request->session()->get(self::GUEST_KEY, []);
        if (!is_array($items)) return [];

        $normalized = [];
        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $stockId = (int) ($item['stock_id'] ?? 0);
            if ($productId > 0 && $stockId >= 0) {
                $normalized[$productId . ':' . $stockId] = [
                    'product_id' => $productId,
                    'stock_id' => $stockId,
                ];
            }
        }
        return $normalized;
    }

    private function mergeGuestWishlist(Request $request, int $customerId): void
    {
        $guestItems = $this->normalizeGuestItems($request);
        if (!$guestItems) return;

        $db = DB::connection('mysql');
        $db->transaction(function () use ($db, $guestItems, $customerId) {
            foreach ($guestItems as $item) {
                $product = $db->table('product')
                    ->where('id', $item['product_id'])->where('status', '1')->first(['id']);
                if (!$product) continue;

                $stockId = $item['stock_id'];
                if ($stockId > 0) {
                    $variantExists = $db->table('stock_table')
                        ->where('id', $stockId)
                        ->where('product_id', $product->id)
                        ->where('status', '1')
                        ->exists();
                    if (!$variantExists) continue;
                }

                $exists = $db->table('wishlist')
                    ->where('user_id', $customerId)
                    ->where('product_id', $product->id)
                    ->where('stock_id', $stockId)
                    ->exists();

                if (!$exists) {
                    $db->table('wishlist')->insert([
                        'user_id' => $customerId,
                        'product_id' => (int) $product->id,
                        'stock_id' => $stockId,
                        'date' => now(),
                    ]);
                }
            }
        });

        // Clear only after the merge transaction succeeds.
        $request->session()->forget(self::GUEST_KEY);
    }

    private function formatItem(object $row, $variantProductIds, bool $guest = false): array
    {
        $photo = trim((string) $row->photo);
        $image = $photo === '' ? null : (
            preg_match('/^https?:\/\//i', $photo) ? $photo : asset(ltrim($photo, '/'))
        );
        $stockId = (int) $row->stock_id;
        $variantPrice = (float) ($row->variant_price ?? 0);
        $price = $stockId > 0 && $variantPrice > 0
            ? $variantPrice : (float) $row->product_price;
        $variantLabel = collect([
            !empty($row->size_label) && strtolower(trim($row->size_label)) !== 'free size'
                ? 'Size ' . trim($row->size_label) : null,
            $row->color_label ?: null,
        ])->filter()->implode(' · ');

        return [
            'wishlist_id' => $guest
                ? 'guest-' . (int) $row->product_id . '-' . $stockId
                : (int) $row->wishlist_id,
            'product_id' => (int) $row->product_id,
            'variant_id' => $stockId > 0 ? $stockId : null,
            'name' => (string) $row->name,
            'image' => $image,
            'price' => $price,
            'mrp' => (float) ($stockId > 0 && $row->variant_mrp ? $row->variant_mrp : $row->product_mrp),
            'stock' => $stockId > 0 ? (int) ($row->stock_left ?? 0) : null,
            'variant_label' => $variantLabel ?: null,
            'has_variants' => $variantProductIds->has((int) $row->product_id),
            'url' => route('storefront.products.show', $row->product_id),
        ];
    }

    private function variantProductIds($db, $productIds)
    {
        return $productIds->isEmpty() ? collect() : $db->table('stock_table')
            ->whereIn('product_id', $productIds)->where('status', '1')
            ->distinct()->pluck('product_id')->map(fn ($id) => (int) $id)->flip();
    }

    public function index(Request $request): JsonResponse
    {
        $db = DB::connection('mysql');
        $customerId = $this->customerId($request);

        if ($customerId) {
            // This endpoint is called after every successful login. It merges
            // this browser's guest favourites into the canonical legacy user.id.
            $this->mergeGuestWishlist($request, $customerId);

            $rows = $db->table('wishlist as w')
                ->join('product as p', 'p.id', '=', 'w.product_id')
                ->leftJoin('stock_table as st', function ($join) {
                    $join->on('st.id', '=', 'w.stock_id')->where('w.stock_id', '>', 0);
                })
                ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
                ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
                ->where('w.user_id', $customerId)
                ->where('p.status', '1')
                ->orderByDesc('w.id')
                ->get([
                    'w.id as wishlist_id', 'w.product_id', 'w.stock_id',
                    'p.product_name as name', 'p.product_photo as photo',
                    'p.selling as product_price', 'p.mrp as product_mrp',
                    'st.selling_price as variant_price', 'st.mrp_price as variant_mrp',
                    'st.stock_left', 'sz.size as size_label', 'cl.name as color_label',
                ]);

            $productIds = $rows->pluck('product_id')->unique()->values();
            $variantProductIds = $this->variantProductIds($db, $productIds);
            $items = $rows->map(fn ($row) => $this->formatItem($row, $variantProductIds))->values();

            return response()->json(['items' => $items, 'authenticated' => true]);
        }

        // Guest favourites are kept in the Laravel session, not browser-only
        // storage, so they survive page navigation and can be merged at login.
        $guestItems = array_values($this->normalizeGuestItems($request));
        $items = collect();
        foreach ($guestItems as $guestItem) {
            $query = $db->table('product as p')
                ->leftJoin('stock_table as st', function ($join) use ($guestItem) {
                    $join->on('st.product_id', '=', 'p.id');
                    if ($guestItem['stock_id'] > 0) {
                        $join->where('st.id', '=', $guestItem['stock_id']);
                    } else {
                        $join->whereRaw('1 = 0');
                    }
                })
                ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
                ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
                ->where('p.id', $guestItem['product_id'])
                ->where('p.status', '1');

            $row = $query->first([
                DB::raw('0 as wishlist_id'),
                'p.id as product_id',
                DB::raw((int) $guestItem['stock_id'] . ' as stock_id'),
                'p.product_name as name', 'p.product_photo as photo',
                'p.selling as product_price', 'p.mrp as product_mrp',
                'st.selling_price as variant_price', 'st.mrp_price as variant_mrp',
                'st.stock_left', 'sz.size as size_label', 'cl.name as color_label',
            ]);
            if (!$row) continue;

            $variantProductIds = $this->variantProductIds($db, collect([(int) $row->product_id]));
            $items->push($this->formatItem($row, $variantProductIds, true));
        }

        return response()->json(['items' => $items->values(), 'authenticated' => false]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'stock_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $db = DB::connection('mysql');
        $product = $db->table('product')
            ->where('id', $data['product_id'])->where('status', '1')->first();
        if (!$product) {
            return response()->json(['message' => 'This product is no longer available.'], 404);
        }

        $stockId = (int) ($data['stock_id'] ?? 0);
        if ($stockId > 0) {
            $variant = $db->table('stock_table')
                ->where('id', $stockId)->where('product_id', $product->id)
                ->where('status', '1')->first();
            if (!$variant) {
                return response()->json(['message' => 'This product option is no longer available. Please refresh and try again.'], 422);
            }
        }

        $customerId = $this->customerId($request);
        if (!$customerId) {
            $items = $this->normalizeGuestItems($request);
            $key = (int) $product->id . ':' . $stockId;
            $existing = isset($items[$key]);
            $items[$key] = ['product_id' => (int) $product->id, 'stock_id' => $stockId];
            $request->session()->put(self::GUEST_KEY, $items);

            return response()->json([
                'message' => $existing ? 'This item is already in your wishlist.' : 'Added to your wishlist.',
                'saved' => true,
                'guest' => true,
                'product_id' => (int) $product->id,
            ]);
        }

        $existing = $db->table('wishlist')
            ->where('user_id', $customerId)
            ->where('product_id', $product->id)
            ->where('stock_id', $stockId)
            ->exists();

        if (!$existing) {
            $db->table('wishlist')->insert([
                'user_id' => $customerId,
                'product_id' => (int) $product->id,
                'stock_id' => $stockId,
                'date' => now(),
            ]);
        }

        return response()->json([
            'message' => $existing ? 'This item is already in your wishlist.' : 'Added to your wishlist.',
            'saved' => true,
            'guest' => false,
            'product_id' => (int) $product->id,
        ]);
    }

    public function destroy(Request $request, string $wishlistId): JsonResponse
    {
        $customerId = $this->customerId($request);
        if (!$customerId) {
            if (!preg_match('/^guest-(\d+)-(\d+)$/', $wishlistId, $matches)) {
                return response()->json(['message' => 'Wishlist item not found.'], 404);
            }

            $items = $this->normalizeGuestItems($request);
            $key = (int) $matches[1] . ':' . (int) $matches[2];
            if (!isset($items[$key])) {
                return response()->json(['message' => 'Wishlist item not found.'], 404);
            }
            unset($items[$key]);
            $request->session()->put(self::GUEST_KEY, $items);

            return response()->json(['message' => 'Removed from your wishlist.']);
        }

        if (!ctype_digit($wishlistId)) {
            return response()->json(['message' => 'Wishlist item not found.'], 404);
        }

        $deleted = DB::connection('mysql')->table('wishlist')
            ->where('id', (int) $wishlistId)->where('user_id', $customerId)->delete();

        if (!$deleted) {
            return response()->json(['message' => 'Wishlist item not found.'], 404);
        }

        return response()->json(['message' => 'Removed from your wishlist.']);
    }
}
