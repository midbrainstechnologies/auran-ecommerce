<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Legacy\LegacyProduct;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $query = LegacyProduct::query()
            ->select(['id', 'product_name', 'product_photo', 'mrp', 'selling', 'status'])
            ->where('status', '1');

        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $query->where(function ($builder) use ($term) {
                $builder->where('product_name', 'like', "%{$term}%")
                    ->orWhere('search_keyword', 'like', "%{$term}%");
            });
        }

        match ($request->query('sort')) {
            'price_low' => $query->orderBy('selling'),
            'price_high' => $query->orderByDesc('selling'),
            'name' => $query->orderBy('product_name'),
            default => $query->orderByDesc('id'),
        };

        return view('storefront.products.index', [
            'products' => $query->paginate(12)->withQueryString(),
            'searchTerm' => trim((string) $request->query('q', '')),
            'sort' => (string) $request->query('sort', 'latest'),
        ]);
    }

    public function show(int $product): View
    {
        $item = LegacyProduct::query()
            ->where('status', '1')
            ->with([
                'images' => fn ($query) => $query->orderBy('id'),
                'variants' => fn ($query) => $query->orderBy('id'),
            ])
            ->findOrFail($product);

        $relatedProducts = LegacyProduct::query()
            ->select(['id', 'product_name', 'product_photo', 'mrp', 'selling', 'status'])
            ->where('status', '1')
            ->where('id', '!=', $item->id)
            ->orderByDesc('id')
            ->limit(4)
            ->get();

        return view('storefront.products.show', [
            'product' => $item,
            'relatedProducts' => $relatedProducts,
        ]);
    }
}
