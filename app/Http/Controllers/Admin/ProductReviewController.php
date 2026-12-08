<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductReviewController extends Controller
{
    public function index(Request $request)
    {
        $query = DB::connection('mysql')->table('product_reviews as r')
            ->join('product as p', 'p.id', '=', 'r.product_id')
            ->leftJoin('user as u', 'u.id', '=', 'r.user_id')
            ->select('r.*', 'p.product_name', 'u.name as customer_name', 'u.email as customer_email');

        if ($request->filled('status') && in_array($request->status, ['pending','approved','rejected','hidden'], true)) {
            $query->where('r.status', $request->status);
        }
        if ($request->filled('q')) {
            $term = '%' . trim($request->q) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('p.product_name', 'like', $term)
                    ->orWhere('r.review', 'like', $term)
                    ->orWhere('u.name', 'like', $term)
                    ->orWhere('u.email', 'like', $term);
            });
        }

        $reviews = $query->orderByRaw("CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('r.created_at')->paginate(20)->withQueryString();

        $counts = DB::connection('mysql')->table('product_reviews')
            ->selectRaw("COUNT(*) as total, SUM(status = 'pending') as pending, SUM(status = 'approved') as approved")
            ->first();

        return view('admin.reviews.index', compact('reviews', 'counts'));
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected,hidden,pending']]);
        DB::connection('mysql')->table('product_reviews')->where('id', $id)->update([
            'status' => $data['status'],
            'updated_at' => now(),
        ]);
        return back()->with('success', 'Review status updated.');
    }

    public function updateMedia(Request $request, int $mediaId)
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected,pending']]);
        DB::connection('mysql')->table('product_review_media')->where('id', $mediaId)->update([
            'status' => $data['status'], 'updated_at' => now(),
        ]);
        return back()->with('success', 'Review attachment status updated.');
    }

    public function destroy(int $id)
    {
        $media = DB::connection('mysql')->table('product_review_media')->where('review_id', $id)->get();
        foreach ($media as $file) {
            \Illuminate\Support\Facades\File::delete(public_path($file->file_path));
        }
        DB::connection('mysql')->table('product_review_media')->where('review_id', $id)->delete();
        DB::connection('mysql')->table('product_reviews')->where('id', $id)->delete();
        return back()->with('success', 'Review deleted.');
    }
}
