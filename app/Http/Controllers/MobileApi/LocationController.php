<?php

namespace App\Http\Controllers\MobileApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends BaseController
{
    /**
     * POST /api/location
     * With latitude + longitude (and optionally address, city, state, pin_zip): saves the user's
     * current location. With no fields: returns the saved location.
     */
    public function location(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $db = $this->db();

        if (!$request->hasAny(['latitude', 'longitude', 'address', 'city', 'state', 'pin_zip'])) {
            $saved = $db->table('api_user_locations')->where('user_id', $user->id)->first();

            return $saved
                ? $this->ok('Location fetched successfully.', $this->format($saved))
                : $this->fail('No location saved yet.', 404);
        }

        $data = $this->input($request, [
            'latitude' => ['required_with:longitude', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude', 'nullable', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:150'],
            'state' => ['nullable', 'string', 'max:150'],
            'pin_zip' => ['nullable', 'regex:/^[0-9]{6}$/'],
        ], ['pin_zip.regex' => 'Enter a valid 6 digit pin code.']);

        $db->table('api_user_locations')->updateOrInsert(
            ['user_id' => $user->id],
            $data + ['updated_at' => now(), 'created_at' => now()]
        );

        return $this->ok('Location saved successfully.', $this->format($db->table('api_user_locations')->where('user_id', $user->id)->first()));
    }

    private function format(object $l): array
    {
        return [
            'latitude' => $l->latitude !== null ? (float) $l->latitude : null,
            'longitude' => $l->longitude !== null ? (float) $l->longitude : null,
            'address' => $l->address, 'city' => $l->city, 'state' => $l->state, 'pin_zip' => $l->pin_zip,
            'updated_at' => (string) $l->updated_at,
        ];
    }
}
