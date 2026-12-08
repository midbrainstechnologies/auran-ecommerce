<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $db = DB::connection('mysql');
        $categories = $db->table('category')
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%' . trim($request->q) . '%'))
            ->orderBy('seq_no')->orderBy('name')->paginate(15)->withQueryString();

        $subCategoryCount = $db->table('sub_category')->count();
        $childCategoryCount = $db->table('child_category')->count();

        return view('admin.categories.index', compact(
            'categories', 'subCategoryCount', 'childCategoryCount'
        ));
    }



    public function subcategories(Request $request)
    {
        $db = DB::connection('mysql');
        $subCategories = $db->table('sub_category as s')
            ->leftJoin('category as c', 'c.id', '=', 's.cat_id')
            ->select('s.*', 'c.name as category_name')
            ->when($request->filled('q'), fn ($query) => $query->where('s.name', 'like', '%' . trim($request->q) . '%'))
            ->orderBy('c.name')->orderBy('s.name')
            ->paginate(15)->withQueryString();
        $allCategories = $db->table('category')->orderBy('name')->get(['id', 'name']);

        return view('admin.categories.subcategories', compact('subCategories', 'allCategories'));
    }

    public function childCategories(Request $request)
    {
        $db = DB::connection('mysql');
        $childCategories = $db->table('child_category as ch')
            ->leftJoin('category as c', 'c.id', '=', 'ch.cat_id')
            ->leftJoin('sub_category as s', 's.id', '=', 'ch.subcat_id')
            ->select('ch.*', 'c.name as category_name', 's.name as subcategory_name')
            ->when($request->filled('q'), fn ($query) => $query->where('ch.name', 'like', '%' . trim($request->q) . '%'))
            ->orderBy('c.name')->orderBy('s.name')->orderBy('ch.name')
            ->paginate(15)->withQueryString();
        $allCategories = $db->table('category')->orderBy('name')->get(['id', 'name']);
        $allSubCategories = $db->table('sub_category')->orderBy('name')->get(['id', 'cat_id', 'name']);

        return view('admin.categories.child-categories', compact('childCategories', 'allCategories', 'allSubCategories'));
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:1111'],
            'status' => ['required', 'in:1,0'],
            'home_cat' => ['required', 'in:1,0'],
            'seq_no' => ['required', 'integer', 'min:0'],
            'disc' => ['nullable', 'string'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ]);
        $data['disc'] = $data['disc'] ?? '';
        $data['photo'] = $request->file('photo')
            ? $this->savePublicImage($request->file('photo'), 'categories') : '';
        $data['date'] = now();

        DB::connection('mysql')->table('category')->insert($data);
        return back()->with('success', 'Category created successfully.');
    }

    public function updateCategory(Request $request, int $id)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:1111'],
            'status' => ['required', 'in:1,0'],
            'home_cat' => ['required', 'in:1,0'],
            'seq_no' => ['required', 'integer', 'min:0'],
            'disc' => ['nullable', 'string'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ]);
        $db = DB::connection('mysql');
        $category = $db->table('category')->where('id', $id)->first();
        abort_unless($category, 404);

        unset($data['photo']);
        if ($request->hasFile('photo')) {
            $this->deleteLocalImage($category->photo);
            $data['photo'] = $this->savePublicImage($request->file('photo'), 'categories');
        }
        $data['disc'] = $data['disc'] ?? '';
        $db->table('category')->where('id', $id)->update($data);
        return back()->with('success', 'Category updated successfully.');
    }

    public function destroyCategory(int $id)
    {
        $db = DB::connection('mysql');
        $category = $db->table('category')->where('id', $id)->first();
        abort_unless($category, 404);

        $hasSubcategories = $db->table('sub_category')->where('cat_id', (string) $id)->exists();
        $hasProducts = $db->table('product')->where('catagory_id', (string) $id)->exists() || $db->table('product_categories')->where('category_id', $id)->exists();
        if ($hasSubcategories || $hasProducts) {
            throw ValidationException::withMessages([
                'category' => 'This category is in use. Move or remove its products and subcategories before deleting it.',
            ]);
        }

        $db->table('category')->where('id', $id)->delete();
        $this->deleteLocalImage($category->photo);
        return back()->with('success', 'Category deleted successfully.');
    }

    public function storeSubcategory(Request $request)
    {
        $data = $request->validate([
            'cat_id' => ['required', 'integer', 'exists:category,id'],
            'name' => ['required', 'string', 'max:1111'],
            'status' => ['required', 'in:1,0'],
            'home_cat' => ['sometimes', 'nullable', 'in:1,0'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ]);
        $data['home_cat'] = (int) ($data['home_cat'] ?? 0);
        $data['photo'] = $request->file('photo')
            ? $this->savePublicImage($request->file('photo'), 'subcategories') : '';
        $data['date'] = now();
        DB::connection('mysql')->table('sub_category')->insert($data);
        return back()->with('success', 'Subcategory created successfully.');
    }

    public function updateSubcategory(Request $request, int $id)
    {
        $data = $request->validate([
            'cat_id' => ['required', 'integer', 'exists:category,id'],
            'name' => ['required', 'string', 'max:1111'],
            'status' => ['required', 'in:1,0'],
            'home_cat' => ['sometimes', 'nullable', 'in:1,0'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ]);
        $db = DB::connection('mysql');
        $subcategory = $db->table('sub_category')->where('id', $id)->first();
        abort_unless($subcategory, 404);

        unset($data['photo']);
        if (!$request->exists('home_cat')) {
            unset($data['home_cat']);
        } else {
            $data['home_cat'] = (int) $data['home_cat'];
        }
        if ($request->hasFile('photo')) {
            $this->deleteLocalImage($subcategory->photo);
            $data['photo'] = $this->savePublicImage($request->file('photo'), 'subcategories');
        }
        $db->table('sub_category')->where('id', $id)->update($data);
        return back()->with('success', 'Subcategory updated successfully.');
    }

    public function destroySubcategory(int $id)
    {
        $db = DB::connection('mysql');
        $subcategory = $db->table('sub_category')->where('id', $id)->first();
        abort_unless($subcategory, 404);

        $hasChildren = $db->table('child_category')->where('subcat_id', (string) $id)->exists();
        $hasProducts = $db->table('product')->where('sub_catagory_id', (string) $id)->exists();
        if ($hasChildren || $hasProducts) {
            throw ValidationException::withMessages([
                'subcategory' => 'This subcategory is in use. Move or remove its products and child categories before deleting it.',
            ]);
        }

        $db->table('sub_category')->where('id', $id)->delete();
        $this->deleteLocalImage($subcategory->photo);
        return back()->with('success', 'Subcategory deleted successfully.');
    }

    public function storeChildCategory(Request $request)
    {
        $data = $request->validate([
            'cat_id' => ['required', 'integer', 'exists:category,id'],
            'subcat_id' => ['required', 'integer', 'exists:sub_category,id'],
            'name' => ['required', 'string', 'max:1111'],
            'status' => ['required', 'in:1,0'],
        ]);
        $belongs = DB::connection('mysql')->table('sub_category')
            ->where('id', $data['subcat_id'])->where('cat_id', (string) $data['cat_id'])->exists();
        if (!$belongs) {
            throw ValidationException::withMessages(['subcat_id' => 'Choose a subcategory that belongs to the selected category.']);
        }
        $data['date'] = now();
        DB::connection('mysql')->table('child_category')->insert($data);
        return back()->with('success', 'Child category created successfully.');
    }

    public function updateChildCategory(Request $request, int $id)
    {
        $data = $request->validate([
            'cat_id' => ['required', 'integer', 'exists:category,id'],
            'subcat_id' => ['required', 'integer', 'exists:sub_category,id'],
            'name' => ['required', 'string', 'max:1111'],
            'status' => ['required', 'in:1,0'],
        ]);
        $belongs = DB::connection('mysql')->table('sub_category')
            ->where('id', $data['subcat_id'])->where('cat_id', (string) $data['cat_id'])->exists();
        if (!$belongs) {
            throw ValidationException::withMessages(['subcat_id' => 'Choose a subcategory that belongs to the selected category.']);
        }
        $exists = DB::connection('mysql')->table('child_category')->where('id', $id)->exists();
        abort_unless($exists, 404);
        DB::connection('mysql')->table('child_category')->where('id', $id)->update($data);
        return back()->with('success', 'Child category updated successfully.');
    }

    private function savePublicImage($file, string $folder): string
    {
        $directory = public_path('uploads/' . $folder);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create upload directory.');
        }
        $name = Str::uuid()->toString() . '.' . $file->getClientOriginalExtension();
        $file->move($directory, $name);
        return 'uploads/' . $folder . '/' . $name;
    }

    private function deleteLocalImage(?string $path): void
    {
        if (!$path || preg_match('/^https?:\\/\\//i', $path)) return;
        $full = public_path(ltrim($path, '/'));
        if (is_file($full)) @unlink($full);
    }

    public function destroyChildCategory(int $id)
    {
        $db = DB::connection('mysql');
        $exists = $db->table('child_category')->where('id', $id)->exists();
        abort_unless($exists, 404);
        if ($db->table('product')->where('child_catagory_id', (string) $id)->exists()) {
            throw ValidationException::withMessages([
                'child_category' => 'This child category is assigned to products and cannot be deleted yet.',
            ]);
        }
        $db->table('child_category')->where('id', $id)->delete();
        return back()->with('success', 'Child category deleted successfully.');
    }
}
