<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FeaturedCollectionController extends Controller
{
    public function index()
    {
        $db = DB::connection('mysql');
        $collections = $db->table('homepage_featured_collections as f')
            ->leftJoin('category as c', 'c.id', '=', 'f.category_id')
            ->leftJoin('sub_category as s', 's.id', '=', 'f.subcategory_id')
            ->leftJoin('child_category as ch', 'ch.id', '=', 'f.child_category_id')
            ->select('f.*', 'c.name as category_name', 's.name as subcategory_name', 'ch.name as child_category_name')
            ->orderBy('f.sort_order')->orderBy('f.id')->get();

        $categories = $db->table('category')->orderBy('seq_no')->orderBy('name')->get(['id', 'name']);
        $subcategories = $db->table('sub_category')->orderBy('name')->get(['id', 'cat_id', 'name']);
        $childCategories = $db->table('child_category')->orderBy('name')->get(['id', 'cat_id', 'subcat_id', 'name']);

        return view('admin.featured-collections.index', compact('collections', 'categories', 'subcategories', 'childCategories'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        $data['image_path'] = $this->saveImage($request);
        $data['created_at'] = now();
        $data['updated_at'] = now();
        DB::connection('mysql')->table('homepage_featured_collections')->insert($data);
        return back()->with('success', 'Featured collection added.');
    }

    public function update(Request $request, int $id)
    {
        $db = DB::connection('mysql');
        $row = $db->table('homepage_featured_collections')->where('id', $id)->first();
        abort_unless($row, 404);
        $data = $this->validated($request, false);
        if ($request->hasFile('image')) {
            $newImage = $this->saveImage($request);
            $this->deleteImage($row->image_path);
            $data['image_path'] = $newImage;
        }
        $data['updated_at'] = now();
        $db->table('homepage_featured_collections')->where('id', $id)->update($data);
        return back()->with('success', 'Featured collection updated.');
    }

    public function destroy(int $id)
    {
        $db = DB::connection('mysql');
        $row = $db->table('homepage_featured_collections')->where('id', $id)->first();
        abort_unless($row, 404);
        $db->table('homepage_featured_collections')->where('id', $id)->delete();
        $this->deleteImage($row->image_path);
        return back()->with('success', 'Featured collection deleted.');
    }

    public function updateHeading(Request $request)
    {
        $data = $request->validate(['section_title' => ['required', 'string', 'max:120']]);
        DB::connection('mysql')->table('homepage_featured_collections')->update([
            'section_title' => $data['section_title'], 'updated_at' => now(),
        ]);
        return back()->with('success', 'Section heading updated.');
    }

    private function validated(Request $request, bool $imageRequired): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'section_title' => ['required', 'string', 'max:120'],
            'destination_type' => ['required', 'in:all,category,subcategory,child_category'],
            'category_id' => ['nullable', 'integer', 'exists:mysql.category,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:mysql.sub_category,id'],
            'child_category_id' => ['nullable', 'integer', 'exists:mysql.child_category,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'image' => [$imageRequired ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $db = DB::connection('mysql');
        $type = $data['destination_type'];
        $categoryId = $data['category_id'] ?? null;
        $subcategoryId = $data['subcategory_id'] ?? null;
        $childId = $data['child_category_id'] ?? null;

        if ($type === 'all') {
            $categoryId = $subcategoryId = $childId = null;
        } elseif ($type === 'category') {
            if (!$categoryId) throw ValidationException::withMessages(['category_id' => 'Choose a category destination.']);
            $subcategoryId = $childId = null;
        } elseif ($type === 'subcategory') {
            if (!$categoryId || !$subcategoryId || !$db->table('sub_category')->where('id', $subcategoryId)->where('cat_id', (string) $categoryId)->exists()) {
                throw ValidationException::withMessages(['subcategory_id' => 'Choose a subcategory belonging to the selected category.']);
            }
            $childId = null;
        } else {
            $belongs = $categoryId && $subcategoryId && $childId
                && $db->table('child_category')->where('id', $childId)->where('cat_id', (string) $categoryId)->where('subcat_id', (string) $subcategoryId)->exists();
            if (!$belongs) throw ValidationException::withMessages(['child_category_id' => 'Choose a child category belonging to the selected category and subcategory.']);
        }

        return [
            'title' => $data['title'],
            'section_title' => $data['section_title'],
            'destination_type' => $type,
            'category_id' => $categoryId,
            'subcategory_id' => $subcategoryId,
            'child_category_id' => $childId,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function saveImage(Request $request): string
    {
        $directory = public_path('images/featured-collections');
        File::ensureDirectoryExists($directory);
        $file = $request->file('image');
        $name = Str::uuid() . '.' . strtolower($file->getClientOriginalExtension());
        $file->move($directory, $name);
        return 'images/featured-collections/' . $name;
    }

    private function deleteImage(?string $path): void
    {
        if (!$path || !str_starts_with($path, 'images/featured-collections/')) return;
        $fullPath = public_path($path);
        if (File::exists($fullPath)) File::delete($fullPath);
    }
}
