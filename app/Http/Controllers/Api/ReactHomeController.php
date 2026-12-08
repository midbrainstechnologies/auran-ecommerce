<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Legacy\LegacyProduct;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReactHomeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $products = LegacyProduct::query()
            ->select(['id', 'product_name', 'product_photo', 'mrp', 'selling', 'status', 'is_featured', 'is_bestseller', 'is_new'])
            ->where('status', '1')
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(function ($product) {
                $photo = trim((string) $product->product_photo);
                $imageUrl = null;

                if ($photo !== '') {
                    $imageUrl = preg_match('/^https?:\/\//i', $photo)
                        ? $photo
                        : asset(ltrim($photo, '/'));
                }

                $mrp = is_numeric($product->mrp) ? (float) $product->mrp : null;
                $selling = is_numeric($product->selling) ? (float) $product->selling : null;

                return [
                    'id' => (int) $product->id,
                    'name' => (string) $product->product_name,
                    'image' => $imageUrl,
                    'price' => $selling,
                    'mrp' => $mrp,
                    'has_discount' => $mrp !== null && $selling !== null && $mrp > $selling,
                    'is_featured' => (int) $product->is_featured === 1,
                    'is_bestseller' => (int) $product->is_bestseller === 1,
                    'is_new' => (int) $product->is_new === 1,
                    'badges' => array_values(array_filter([
                        (int) $product->is_featured === 1 ? ['type' => 'featured', 'label' => 'Featured'] : null,
                        (int) $product->is_bestseller === 1 ? ['type' => 'bestseller', 'label' => 'Bestseller'] : null,
                        (int) $product->is_new === 1 ? ['type' => 'new', 'label' => 'New arrival'] : null,
                    ])),
                    'url' => route('storefront.products.show', $product->id),
                ];
            })
            ->values();

        $featuredCollections = DB::connection('mysql')->table('homepage_featured_collections')
            ->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn ($item) => [
                'id' => (int) $item->id,
                'image' => asset(ltrim($item->image_path, '/')),
                'url' => match ($item->destination_type ?? 'category') {
                    'child_category' => '/shop?child_category=' . (int) $item->child_category_id,
                    'subcategory' => '/shop?subcategory=' . (int) $item->subcategory_id,
                    'all' => '/shop',
                    default => $item->category_id ? '/shop?category=' . (int) $item->category_id : '/shop',
                },
            ])->values();
        $featuredCollectionTitle = DB::connection('mysql')->table('homepage_featured_collections')
            ->orderBy('id')->value('section_title') ?: 'Featured Collections';

        $homepageSections = DB::connection('mysql')->table('homepage_sections')
            ->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(function ($section) {
                $query = DB::connection('mysql')->table('product')
                    ->select(['id', 'product_name', 'product_photo', 'mrp', 'selling', 'is_featured', 'is_bestseller', 'is_new'])
                    ->where('status', '1');

                if ($section->section_type === 'category') {
                    $categoryId = (int) $section->category_id;
                    $query->where(function ($q) use ($categoryId) {
                        $q->where('catagory_id', (string) $categoryId)
                            ->orWhereExists(function ($direct) use ($categoryId) { $direct->selectRaw('1')->from('product_categories as pc')->whereColumn('pc.product_id', 'product.id')->where('pc.category_id', $categoryId); })
                            ->orWhereExists(function ($pivot) use ($categoryId) {
                                $pivot->selectRaw('1')->from('product_sub_categories as psc')
                                    ->join('sub_category as sc', 'sc.id', '=', 'psc.sub_category_id')
                                    ->whereColumn('psc.product_id', 'product.id')->where('sc.cat_id', (string) $categoryId);
                            });
                    });
                } elseif ($section->section_type === 'subcategory') {
                    $subId = (int) $section->subcategory_id;
                    $query->where(function ($q) use ($subId) {
                        $q->where('sub_catagory_id', (string) $subId)
                            ->orWhereExists(function ($pivot) use ($subId) {
                                $pivot->selectRaw('1')->from('product_sub_categories as psc')
                                    ->whereColumn('psc.product_id', 'product.id')->where('psc.sub_category_id', $subId);
                            });
                    });
                } elseif ($section->section_type === 'child_category') {
                    $query->where('child_catagory_id', (string) $section->child_category_id);
                }

                $manualIds = $section->manual_product_ids ? (json_decode($section->manual_product_ids, true) ?: []) : [];
                if ($section->section_type === 'products' && $section->product_source === 'manual') {
                    $query->whereIn('id', $manualIds)->orderByRaw('FIELD(id,'.implode(',', array_map('intval', $manualIds)).')');
                } else {
                    if ($section->product_source === 'bestseller') $query->where('is_bestseller', 1)->orderByDesc('id');
                    elseif ($section->product_source === 'new') $query->where('is_new', 1)->orderByDesc('id');
                    elseif ($section->product_source === 'featured') $query->where('is_featured', 1)->orderByDesc('featured_order')->orderByDesc('id');
                    else $query->orderByDesc('id');
                }

                $items = $query->limit((int) $section->product_limit)->get()->map(function ($product) {
                    $photo = trim((string) $product->product_photo);
                    $image = $photo === '' ? null : (preg_match('/^https?:\/\//i', $photo) ? $photo : asset(ltrim($photo, '/')));
                    $mrp = is_numeric($product->mrp) ? (float) $product->mrp : null;
                    $selling = is_numeric($product->selling) ? (float) $product->selling : null;
                    return [
                        'id' => (int) $product->id, 'name' => (string) $product->product_name,
                        'image' => $image, 'price' => $selling, 'mrp' => $mrp,
                        'has_discount' => $mrp !== null && $selling !== null && $mrp > $selling,
                        'is_featured' => (int) $product->is_featured === 1,
                        'is_bestseller' => (int) $product->is_bestseller === 1,
                        'is_new' => (int) $product->is_new === 1,
                        'badges' => array_values(array_filter([
                            (int) $product->is_featured === 1 ? ['type' => 'featured', 'label' => 'Featured'] : null,
                            (int) $product->is_bestseller === 1 ? ['type' => 'bestseller', 'label' => 'Bestseller'] : null,
                            (int) $product->is_new === 1 ? ['type' => 'new', 'label' => 'New arrival'] : null,
                        ])),
                        'url' => route('storefront.products.show', $product->id),
                    ];
                })->values();

                $params = [];
                if ($section->section_type === 'category') $params['category'] = (int) $section->category_id;
                if ($section->section_type === 'subcategory') $params['subcategory'] = (int) $section->subcategory_id;
                if ($section->section_type === 'child_category') $params['child_category'] = (int) $section->child_category_id;
                if ($section->product_source === 'bestseller') $params['sort'] = 'bestseller';
                elseif ($section->product_source === 'new') $params['sort'] = 'latest';
                elseif ($section->product_source === 'featured') $params['sort'] = 'featured';
                elseif ($section->product_source === 'manual') $params['ids'] = implode(',', $manualIds);
                return [
                    'id' => (int) $section->id, 'title' => $section->title, 'description' => $section->description ?? null,
                    'products' => $items, 'url' => '/shop'.(count($params) ? '?'.http_build_query($params) : ''),
                ];
            })->values();

        $cart = $request->session()->get('cart', []);
        $cartCount = collect($cart)->sum(fn ($line) => (int) ($line['quantity'] ?? 0));

        $banners = DB::connection('mysql')->table('homepage_banners')
            ->where('is_active', true)->where('page_type', 'home')->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn ($banner) => ['id' => (int) $banner->id, 'image' => asset(ltrim($banner->image_path, '/')), 'autoplay' => (bool) $banner->autoplay, 'interval_ms' => (int) $banner->interval_ms])->values();

        return response()->json([
            'banners' => $banners,
            'banner' => $banners->first(),
            'hero_product' => $products->first(),
            'products' => $products,
            'featured_collections' => $featuredCollections,
            'featured_collections_title' => $featuredCollectionTitle,
            'homepage_sections' => $homepageSections,
            'cart_count' => $cartCount,
        ]);
    }
}
