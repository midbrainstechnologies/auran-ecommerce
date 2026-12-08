<?php

namespace App\Http\Controllers\MobileApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends BaseController
{
    /**
     * POST /api/profile
     * With no fields: returns the profile. With any field (name, mobile, shop_name, fssai,
     * address, city, pin_zip, photo, aadhar, pancard): updates and returns the profile.
     * Email cannot be changed here because it is the OTP channel.
     */
    public function profile(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $db = $this->db();

        $data = $this->input($request, [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'mobile' => ['sometimes', 'required', 'regex:/^[6-9][0-9]{9}$/'],
            'shop_name' => ['sometimes', 'nullable', 'string', 'max:190'],
            'fssai' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'required', 'string', 'max:1000'],
            'city' => ['sometimes', 'required', 'string', 'max:150'],
            'pin_zip' => ['sometimes', 'required', 'regex:/^[0-9]{6}$/'],
            'photo' => ['nullable', 'file', 'image', 'max:5120'],
            'aadhar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'pancard' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], ['mobile.regex' => 'Enter a valid 10 digit mobile number.', 'pin_zip.regex' => 'Enter a valid 6 digit pin code.']);

        $updates = [];
        $map = ['name' => 'name', 'mobile' => 'mobile', 'address' => 'add1', 'city' => 'city', 'pin_zip' => 'pin'];
        if ((string) $user->typ === '2') {
            $map += ['shop_name' => 'shop_name', 'fssai' => 'fssai'];
        }
        foreach ($map as $input => $column) {
            if (array_key_exists($input, $data)) {
                $updates[$column] = trim((string) ($data[$input] ?? ''));
            }
        }

        if (isset($updates['mobile']) && $updates['mobile'] !== (string) $user->mobile) {
            $taken = $db->table('user')->where('mobile', $updates['mobile'])->whereIn('typ', ['2', '3'])->where('id', '<>', $user->id)->exists();
            if ($taken) {
                return $this->fail('This mobile number is already used by another account.', 409);
            }
        }

        foreach (['photo', 'aadhar', 'pancard'] as $file) {
            if ($path = $this->storeUpload($request, $file, $file)) {
                $updates[$file] = $path;
            }
        }

        if ($updates) {
            $db->table('user')->where('id', $user->id)->update($updates);
        }

        $fresh = $db->table('user')->where('id', $user->id)->first();
        $location = $db->table('api_user_locations')->where('user_id', $user->id)->first();

        return $this->ok($updates ? 'Profile updated successfully.' : 'Profile fetched successfully.', [
            'user' => $this->formatUser($fresh),
            'location' => $location ? $this->formatLocation($location) : null,
            'counts' => [
                'cart_items' => (int) $db->table('api_cart_items')->where('user_id', $user->id)->sum('quantity'),
                'wishlist' => (int) $db->table('wishlist')->where('user_id', $user->id)->count(),
                'orders' => (int) $db->table('order_table')->where('user_id', (string) $user->id)->count(),
            ],
        ]);
    }

    private function formatLocation(object $l): array
    {
        return [
            'latitude' => $l->latitude !== null ? (float) $l->latitude : null,
            'longitude' => $l->longitude !== null ? (float) $l->longitude : null,
            'address' => $l->address, 'city' => $l->city, 'state' => $l->state, 'pin_zip' => $l->pin_zip,
        ];
    }
}
