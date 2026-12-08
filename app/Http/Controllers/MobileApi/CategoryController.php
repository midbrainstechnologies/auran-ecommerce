<?php

namespace App\Http\Controllers\MobileApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends BaseController
{
    /**
     * POST|GET /api/category
     * Optional: category_id (only that category), subcategory_id (only that sub-category's children).
     * Returns categories → subcategories → child categories.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'category_id' => ['nullable', 'integer', 'min:1'],
            'subcategory_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $db = $this->db();

        $categories = $db->table('category')->where('status', '1')->orderBy('seq_no')->orderBy('name');
        if (!empty($data['category_id'])) {
            $categories->where('id', $data['category_id']);
        }
        $categories = $categories->get();

        $subs = $db->table('sub_category')->where('status', '1')->orderBy('name')->get()
            ->groupBy(fn ($r) => (string) $r->cat_id);
        $children = $db->table('child_category')->where('status', '1')->orderBy('name')->get()
            ->groupBy(fn ($r) => (string) $r->subcat_id);

        $items = $categories->map(function ($cat) use ($subs, $children, $data) {
            $subItems = $subs->get((string) $cat->id, collect());
            if (!empty($data['subcategory_id'])) {
                $subItems = $subItems->where('id', $data['subcategory_id']);
            }

            return [
                'id' => (int) $cat->id,
                'name' => trim((string) $cat->name),
                'image' => $this->imageUrl($cat->photo ?? ''),
                'subcategories' => $subItems->map(fn ($sub) => [
                    'id' => (int) $sub->id,
                    'name' => trim((string) $sub->name),
                    'children' => $children->get((string) $sub->id, collect())->map(fn ($c) => [
                        'id' => (int) $c->id, 'name' => trim((string) $c->name),
                    ])->values(),
                ])->values(),
            ];
        })->values();

        if ($items->isEmpty()) {
            return $this->fail('No categories found.', 404);
        }

        return $this->ok('Categories fetched successfully.', ['categories' => $items->all()]);
    }
}
