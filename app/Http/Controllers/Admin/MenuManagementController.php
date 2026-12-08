<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MenuManagementController extends Controller
{
    public function index()
    {
        $db = DB::connection('mysql');
        $categories = $db->table('category')->orderBy('seq_no')->orderBy('name')->get();
        $subcategories = $db->table('sub_category as s')->leftJoin('category as c','c.id','=','s.cat_id')->select('s.*','c.name as parent_name')->orderBy('c.name')->orderBy('s.name')->get();
        $children = $db->table('child_category as ch')->leftJoin('category as c','c.id','=','ch.cat_id')->leftJoin('sub_category as s','s.id','=','ch.subcat_id')->select('ch.*','c.name as parent_name','s.name as subcategory_name')->orderBy('c.name')->orderBy('s.name')->orderBy('ch.name')->get();
        $settings = $db->table('storefront_menu_settings')->get()->keyBy(fn($r) => $r->entity_type.':'.$r->entity_id);
        return view('admin.menu.index', compact('categories','subcategories','children','settings'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'items' => ['required','array'],
            'items.*.type' => ['required','in:category,subcategory,child,collection'],
            'items.*.id' => ['required','integer','min:1'],
            'items.*.visible' => ['required','in:0,1'],
            'items.*.sort_order' => ['required','integer','min:0','max:9999'],
            'items.*.mega_enabled' => ['nullable','in:0,1'],
            'items.*.mega_layout' => ['nullable','in:auto,1x1,2x2,3x2,3x3,4x2'],
        ]);
        $db = DB::connection('mysql');
        $tables = ['category'=>'category','subcategory'=>'sub_category','child'=>'child_category'];
        $collections = [1, 2, 3, 4];
        $db->transaction(function () use ($data,$db,$tables,$collections) {
            foreach ($data['items'] as $item) {
                if ($item['type'] === 'collection') {
                    abort_unless(in_array((int) $item['id'], $collections, true), 422, 'Invalid collection menu item.');
                } else {
                    abort_unless($db->table($tables[$item['type']])->where('id',$item['id'])->exists(), 422, 'A selected category no longer exists.');
                }
                $db->table('storefront_menu_settings')->updateOrInsert(
                    ['entity_type'=>$item['type'],'entity_id'=>$item['id']],
                    ['is_visible'=>(int)$item['visible'],'sort_order'=>(int)$item['sort_order'],'mega_enabled'=>(int)($item['mega_enabled'] ?? 0),'mega_layout'=>$item['mega_layout'] ?? 'auto','updated_at'=>now(),'created_at'=>now()]
                );
            }
        });
        return back()->with('success','Storefront menu settings saved successfully.');
    }
}
