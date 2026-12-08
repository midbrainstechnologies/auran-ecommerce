<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ProductReviewController extends Controller
{
    public function store(Request $request, int $productId): JsonResponse
    {
        $customerId = (int) $request->session()->get('legacy_customer_id', 0);
        if ($customerId < 1) {
            return response()->json(['message' => 'Please sign in to write a review.'], 401);
        }

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'review' => ['required', 'string', 'min:10', 'max:3000'],
            'photos' => ['sometimes', 'array', 'max:5'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'videos' => ['sometimes', 'array', 'max:1'],
            'videos.*' => ['file', 'mimetypes:video/mp4,video/quicktime', 'mimes:mp4,mov', 'max:30720'],
        ]);

        $db = DB::connection('mysql');
        $productExists = $db->table('product')->where('id', $productId)->where('status', '1')->exists();
        if (!$productExists) return response()->json(['message' => 'This product is no longer available.'], 404);

        $purchase = $db->table('order_table as o')
            ->join('cart as c', 'c.order_id', '=', DB::raw('CAST(o.id AS CHAR)'))
            ->join('stock_table as st', 'st.id', '=', 'c.product_id')
            ->where('o.user_id', (string) $customerId)->where('o.status', '4')
            ->where(function ($q) { $q->whereNull('o.is_cancelled')->orWhere('o.is_cancelled', '!=', '1'); })
            ->where(function ($q) { $q->whereNull('c.is_cancelled')->orWhere('c.is_cancelled', '!=', '1'); })
            ->where('st.product_id', $productId)->orderByDesc('o.id')->select('o.id')->first();

        if (!$purchase) {
            return response()->json(['message' => 'You can review this product after an order containing it has been delivered.'], 403);
        }

        $existing = $db->table('product_reviews')->where('product_id', $productId)->where('user_id', $customerId)->first();
        if ($existing && $existing->status === 'approved') {
            return response()->json(['message' => 'You have already submitted a review for this product.'], 409);
        }

        $photos = $request->file('photos', []);
        $videos = $request->file('videos', []);
        $existingMediaCount = $existing ? $db->table('product_review_media')->where('review_id', $existing->id)->count() : 0;
        if ($existingMediaCount + count($photos) + count($videos) > 6) {
            return response()->json(['message' => 'A review can contain up to 5 photos and 1 video. Remove existing attachments before adding more.'], 422);
        }
        $existingVideo = $existing ? $db->table('product_review_media')->where('review_id', $existing->id)->where('media_type', 'video')->exists() : false;
        if ($existingVideo && count($videos)) {
            return response()->json(['message' => 'Only one video is allowed per review.'], 422);
        }
        $existingPhotos = $existing ? $db->table('product_review_media')->where('review_id', $existing->id)->where('media_type', 'image')->count() : 0;
        if ($existingPhotos + count($photos) > 5) {
            return response()->json(['message' => 'A review can contain up to 5 photos.'], 422);
        }

        $values = [
            'order_table_id' => (int) $purchase->id,
            'rating' => (int) $data['rating'],
            'title' => trim((string) ($data['title'] ?? '')) ?: null,
            'review' => trim($data['review']),
            'status' => 'pending',
            'updated_at' => now(),
        ];

        if ($existing) {
            $reviewId = (int) $existing->id;
            $db->table('product_reviews')->where('id', $reviewId)->update($values);
        } else {
            $reviewId = (int) $db->table('product_reviews')->insertGetId($values + [
                'product_id' => $productId, 'user_id' => $customerId, 'created_at' => now(),
            ]);
        }

        foreach ($photos as $file) {
            $this->saveMedia($db, $reviewId, $file, 'image');
        }
        foreach ($videos as $file) {
            $this->saveMedia($db, $reviewId, $file, 'video');
        }

        return response()->json(['message' => 'Thank you! Your review and attachments have been submitted for approval.']);
    }

    private function saveMedia($db, int $reviewId, $file, string $type): void
    {
        $directory = public_path('reviews/' . $reviewId);
        File::ensureDirectoryExists($directory);
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $filename = Str::uuid()->toString() . '.' . $extension;
        $file->move($directory, $filename);
        $path = 'reviews/' . $reviewId . '/' . $filename;
        $db->table('product_review_media')->insert([
            'review_id' => $reviewId,
            'media_type' => $type,
            'file_path' => $path,
            'mime_type' => $file->getMimeType() ?: $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
