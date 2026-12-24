<?php

namespace App\Http\Controllers\MobileApi;

use App\Http\Controllers\Controller;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Every mobile API response uses the same envelope:
 *   { "status": true|false, "message": "...", "data": {...} }
 */
abstract class BaseController extends Controller
{
    protected function db(): Connection
    {
        return DB::connection('mysql');
    }

    protected function ok(string $message, array|object $data = [], int $code = 200): JsonResponse
    {
        ini_set('serialize_precision', '-1');

        return response()->json(['status' => true, 'message' => $message, 'data' => empty($data) ? (object) [] : $data], $code);
    }

    protected function fail(string $message, int $code = 422, array|object $data = []): JsonResponse
    {
        ini_set('serialize_precision', '-1');

        return response()->json(['status' => false, 'message' => $message, 'data' => empty($data) ? (object) [] : $data], $code);
    }

    /**
     * Validate request input and return the validated array. On failure a JSON
     * envelope is returned (never a redirect, even when the client omits `Accept: application/json`).
     */
    protected function input(Request $request, array $rules, array $messages = []): array
    {
        $validator = Validator::make($request->all(), $rules, $messages);
        if ($validator->fails()) {
            throw new HttpResponseException(
                $this->fail($validator->errors()->first(), 422, ['errors' => $validator->errors()->toArray()])
            );
        }

        return $validator->validated();
    }

    /** Authenticated user row (set by the api.user middleware). */
    protected function user(Request $request): ?object
    {
        return $request->attributes->get('api_user');
    }

    protected function imageUrl(mixed $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        return preg_match('/^https?:\/\//i', $path) ? $path : asset(ltrim($path, '/'));
    }

    /** Move an uploaded file under public/<upload_dir> and return its public relative path. */
    protected function storeUpload(Request $request, string $field, string $prefix): ?string
    {
        if (!$request->hasFile($field)) {
            return null;
        }
        $file = $request->file($field);
        $dir = trim(config('mobile_api.upload_dir'), '/');
        $name = $prefix . '_' . now()->format('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . ($file->guessExtension() ?: $file->getClientOriginalExtension());
        $file->move(public_path($dir), $name);

        return $dir . '/' . $name;
    }

    /** Standard shape of a user in API responses. */
    protected function formatUser(object $user): array
    {
        return [
            'id' => (int) $user->id,
            'type' => (int) $user->typ,
            'type_label' => (string) $user->typ === '2' ? 'Shopkeeper' : 'User',
            'name' => (string) $user->name,
            'email' => (string) $user->email,
            'mobile' => (string) $user->mobile,
            'shop_name' => (string) ($user->shop_name ?? ''),
            'fssai' => (string) ($user->fssai ?? ''),
            'address' => (string) ($user->add1 ?? ''),
            'city' => (string) ($user->city ?? ''),
            'pin_zip' => (string) ($user->pin ?? ''),
            'photo' => $this->imageUrl($user->photo ?? ''),
            'aadhar' => $this->imageUrl($user->aadhar ?? ''),
            'pancard' => $this->imageUrl($user->pancard ?? ''),
            'status' => (int) $user->status,
        ];
    }

    protected function formatAddress(object $a): array
    {
        return [
            'id' => (int) $a->id,
            'name' => (string) $a->name,
            'mobile' => (string) $a->mobile,
            'email' => (string) ($a->email ?? ''),
            'address1' => (string) $a->add1,
            'address2' => (string) ($a->add2 ?? ''),
            'city' => (string) $a->city,
            'state' => (string) ($a->state_id ?? ''),
            'pincode' => (string) $a->zip,
            'is_selected' => (int) ($a->is_default ?? 0) === 1,
        ];
    }
}
