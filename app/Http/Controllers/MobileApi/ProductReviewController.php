<?php

namespace App\Http\Controllers\MobileApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ProductReviewController extends BaseController
{
    /**
     * POST /api/product-reviews
     * Submit a review for a product from a delivered order,
     * optionally with images and videos.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'product_id' => ['required', 'integer', 'min:1'],
            'order_id' => ['required', 'integer', 'min:1'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'review' => ['required', 'string', 'min:3', 'max:5000'],

            'images' => ['sometimes', 'array', 'max:5'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],

            'videos' => ['sometimes', 'array', 'max:1'],
            'videos.*' => ['file', 'mimes:mp4,mov', 'max:30720'],
        ]);

        $userId = (int) $this->user($request)->id;
        $db = $this->db();

        // Verify order ownership.
        $order = $db->table('order_table')
            ->where('id', $data['order_id'])
            ->where('user_id', (string) $userId)
            ->first();

        if (!$order) {
            return $this->fail('Order not found.', 404);
        }

        if ((string) ($order->is_cancelled ?? '0') === '1') {
            return $this->fail(
                'Reviews cannot be submitted for cancelled orders.',
                422
            );
        }

        if ((int) $order->status !== 4) {
            return $this->fail(
                'You can review products only after the order is delivered.',
                422
            );
        }

        // Verify that the product belongs to this order.
        $purchased = $db->table('cart as c')
            ->join('stock_table as st', 'st.id', '=', 'c.product_id')
            ->where('c.order_id', (string) $order->id)
            ->where('c.user_id', (string) $userId)
            ->where('c.is_cancelled', '0')
            ->where('st.product_id', (int) $data['product_id'])
            ->exists();

        if (!$purchased) {
            return $this->fail(
                'This product was not found in the selected order.',
                422
            );
        }

        // Prevent duplicate reviews for the same product and order.
        $existing = $db->table('product_reviews')
            ->where('user_id', $userId)
            ->where('order_table_id', $order->id)
            ->where('product_id', $data['product_id'])
            ->exists();

        if ($existing) {
            return $this->fail(
                'You have already submitted a review for this product in this order.',
                422
            );
        }

        $images = $request->file('images', []);
        $videos = $request->file('videos', []);
        $savedFiles = [];

        try {
            $result = $db->transaction(function () use (
                $db,
                $data,
                $userId,
                $order,
                $images,
                $videos,
                &$savedFiles
            ) {
                $now = now();

                $reviewId = $db->table('product_reviews')->insertGetId([
                    'product_id' => (int) $data['product_id'],
                    'user_id' => $userId,
                    'order_table_id' => (int) $order->id,
                    'rating' => (int) $data['rating'],
                    'title' => isset($data['title'])
                        ? trim($data['title'])
                        : null,
                    'review' => trim($data['review']),
                    'status' => 'pending',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $mediaResponse = [];

                $uploads = [
                    'image' => $images,
                    'video' => $videos,
                ];

                foreach ($uploads as $mediaType => $files) {
                    foreach ($files as $file) {
                        $directory = public_path(
                            'uploads/reviews/' . $reviewId
                        );

                        if (!is_dir($directory)) {
                            mkdir($directory, 0755, true);
                        }

                        $extension = strtolower($file->getClientOriginalExtension());
                        $filename = Str::uuid() . '.' . $extension;

                        $mimeType = $file->getMimeType();
                        $fileSize = $file->getSize();

                        $file->move($directory, $filename);

                        $relativePath = 'uploads/reviews/'
                            . $reviewId . '/' . $filename;

                        $savedFiles[] = public_path($relativePath);

                        $mediaId = $db->table('product_review_media')
                            ->insertGetId([
                                'review_id' => $reviewId,
                                'media_type' => $mediaType,
                                'file_path' => $relativePath,
                                'mime_type' => $mimeType,
                                'file_size' => $fileSize,
                                'status' => 'pending',
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);

                        $mediaResponse[] = [
                            'id' => (int) $mediaId,
                            'media_type' => $mediaType,
                            'file_path' => $relativePath,
                            'status' => 'pending',
                        ];
                    }
                }

                return [
                    'id' => (int) $reviewId,
                    'media' => $mediaResponse,
                ];
            });

            return $this->ok(
                'Review submitted successfully. It will appear after admin approval.',
                [
                    'review' => [
                        'id' => $result['id'],
                        'product_id' => (int) $data['product_id'],
                        'order_id' => (int) $order->id,
                        'rating' => (int) $data['rating'],
                        'title' => $data['title'] ?? null,
                        'review' => trim($data['review']),
                        'status' => 'pending',
                        'media' => $result['media'],
                    ],
                ],
                201
            );
        } catch (Throwable $e) {
            // Remove uploaded files if the database transaction fails.
            foreach ($savedFiles as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }

            throw $e;
        }
    }
}
