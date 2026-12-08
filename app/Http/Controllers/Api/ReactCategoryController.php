<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ReactCategoryController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $db = DB::connection('mysql');
        $settings = $db->table('storefront_menu_settings')->get()->keyBy(fn($r) => $r->entity_type . ':' . $r->entity_id);
        $categories = $db->table('category')->where('status', '1')->orderBy('seq_no')->orderBy('name')->get();
        $subs = $db->table('sub_category')->where('status', '1')->orderBy('name')->get()->groupBy(fn($r) => (string) $r->cat_id);
        $children = $db->table('child_category')->where('status', '1')->orderBy('name')->get()->groupBy(fn($r) => (string) $r->subcat_id);

        $categoryItems = $categories->map(function ($cat) use ($subs, $children, $settings) {
            $cfg = $settings->get('category:' . $cat->id);
            $visible = $cfg ? (bool) $cfg->is_visible : (bool) ($cat->show_in_menu ?? false);
            $subItems = $subs->get((string) $cat->id, collect())->map(function ($sub) use ($children, $settings) {
                $sc = $settings->get('subcategory:' . $sub->id);
                if ($sc && !(bool) $sc->is_visible) {
                    return null;
                }
                $kids = $children->get((string) $sub->id, collect())->map(function ($child) use ($settings) {
                    $cc = $settings->get('child:' . $child->id);
                    if ($cc && !(bool) $cc->is_visible) {
                        return null;
                    }
                    return ['id' => (int) $child->id, 'name' => trim((string) $child->name), 'url' => '/shop?child_category=' . (int) $child->id, 'sort_order' => (int) $cc->sort_order];
                })->filter()->sortBy('sort_order')->values();
                return ['id' => (int) $sub->id, 'name' => trim((string) $sub->name), 'home_cat' => (int) ($sub->home_cat ?? 0), 'url' => '/shop?subcategory=' . (int) $sub->id, 'sort_order' => (int) ($sc->sort_order ?? 0), 'children' => $kids];
            })->filter()->sortBy('sort_order')->values();
            return [
                'id' => (int) $cat->id,
                'type' => 'category',
                'name' => trim((string) $cat->name),
                'photo' => !empty($cat->photo)
                    ? (preg_match('/^https?:\/\//i', $cat->photo) ? $cat->photo : asset(ltrim($cat->photo, '/')))
                    : null,
                'home_cat' => (int) ($cat->home_cat ?? 0),
                'show_in_menu' => $visible,
                'mega_enabled' => (bool) ($cfg->mega_enabled ?? false),
                'mega_layout' => (string) ($cfg->mega_layout ?? 'auto'),
                'sort_order' => (int) ($cfg->sort_order ?? 0),
                'url' => '/shop?category=' . (int) $cat->id,
                'subcategories' => $subItems
            ];
        })->values();

        // Curated collection links are managed in Menu Management, not hardcoded in React.
        $collections = [
            1 => ['name' => 'Best Sellers', 'query' => 'bestseller'],
            2 => ['name' => 'New Arrivals', 'query' => 'new'],
            3 => ['name' => 'Gifting', 'query' => 'gift'],
            4 => ['name' => 'Wedding Edit', 'query' => 'wedding'],
        ];
        $collectionItems = collect($collections)->map(function ($item, $id) use ($settings) {
            $cfg = $settings->get('collection:' . $id);
            if (!$cfg || !(bool) $cfg->is_visible) {
                return null;
            }
            return [
                'id' => (int) $id,
                'type' => 'collection',
                'name' => $item['name'],
                'url' => '/shop?q=' . urlencode($item['query']),
                'show_in_menu' => true,
                'mega_enabled' => false,
                'sort_order' => (int) $cfg->sort_order,
                'subcategories' => []
            ];
        })->filter();

        $items = $categoryItems->filter(fn($item) => $item['show_in_menu'])->concat($collectionItems)->sortBy('sort_order')->values();
        return response()->json(['categories' => $categoryItems->sortBy('sort_order')->values(), 'menu_items' => $items]);
    }
}
