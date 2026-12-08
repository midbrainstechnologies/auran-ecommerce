<?php

namespace App\Http\Controllers\MobileApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Selected" address = the legacy address.is_default = 1 row; checkout delivers there. */
class AddressController extends BaseController
{
    /**
     * POST /api/select-address
     *   address_id only                → mark that address as selected
     *   address1 (+ name, mobile, city, state, pincode; address2, email)
     *       without address_id         → add a new address and select it
     *       with address_id            → update that address and select it
     *   nothing                        → list the user's addresses
     */
    public function select(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $userId = (int) $user->id;
        $db = $this->db();

        $adding = $request->filled('address1');
        $id = $request->filled('address_id') ? (int) $request->input('address_id') : null;

        if (!$adding && !$id) {
            return $this->ok('Addresses fetched successfully.', $this->payload($userId));
        }

        if ($adding) {
            $data = $this->input($request, [
                'address_id' => ['nullable', 'integer', 'min:1'],
                'name' => ['required', 'string', 'max:150'],
                'mobile' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
                'email' => ['nullable', 'email', 'max:190'],
                'address1' => ['required', 'string', 'max:1000'],
                'address2' => ['nullable', 'string', 'max:1000'],
                'city' => ['required', 'string', 'max:150'],
                'state' => ['nullable', 'string', 'max:150'],
                'pincode' => ['required', 'regex:/^[0-9]{6}$/'],
            ], ['mobile.regex' => 'Enter a valid 10 digit mobile number.', 'pincode.regex' => 'Enter a valid 6 digit pin code.']);

            $fields = [
                'name' => $data['name'], 'mobile' => $data['mobile'], 'email' => $data['email'] ?? $user->email,
                'add1' => $data['address1'], 'add2' => $data['address2'] ?? '', 'city' => $data['city'],
                'state_id' => $data['state'] ?? '', 'zip' => $data['pincode'],
            ];

            if ($id) {
                $owned = $db->table('address')->where('id', $id)->where('user_id', (string) $userId)->where('status', '1')->exists();
                if (!$owned) {
                    return $this->fail('Address not found.', 404);
                }
                $db->table('address')->where('id', $id)->update($fields);
            } else {
                $id = (int) $db->table('address')->insertGetId($fields + [
                    'status' => '1', 'country_id' => 'India', 'user_id' => (string) $userId,
                    'tmp_no' => (string) random_int(100000, 999999), 'is_default' => 0,
                ]);
            }
        } else {
            $this->input($request, ['address_id' => ['required', 'integer', 'min:1']]);
            if (!$db->table('address')->where('id', $id)->where('user_id', (string) $userId)->where('status', '1')->exists()) {
                return $this->fail('Address not found.', 404);
            }
        }

        $db->transaction(function () use ($db, $userId, $id) {
            $db->table('address')->where('user_id', (string) $userId)->where('status', '1')->update(['is_default' => 0]);
            $db->table('address')->where('id', $id)->where('user_id', (string) $userId)->update(['is_default' => 1]);
        });

        return $this->ok($adding ? 'Address saved and selected.' : 'Delivery address selected.', $this->payload($userId));
    }

    /** POST /api/address-delete  { address_id } */
    public function delete(Request $request): JsonResponse
    {
        $data = $this->input($request, ['address_id' => ['required', 'integer', 'min:1']]);
        $userId = (int) $this->user($request)->id;
        $db = $this->db();

        $address = $db->table('address')->where('id', $data['address_id'])->where('user_id', (string) $userId)->where('status', '1')->first();
        if (!$address) {
            return $this->fail('Address not found.', 404);
        }

        $db->table('address')->where('id', $address->id)->update(['status' => '0', 'is_default' => 0]);

        // Keep one address selected when the selected one is removed.
        if ((int) $address->is_default === 1) {
            $next = $db->table('address')->where('user_id', (string) $userId)->where('status', '1')->orderByDesc('id')->first();
            if ($next) {
                $db->table('address')->where('id', $next->id)->update(['is_default' => 1]);
            }
        }

        return $this->ok('Address removed.', $this->payload($userId));
    }

    private function payload(int $userId): array
    {
        $rows = $this->db()->table('address')->where('user_id', (string) $userId)->where('status', '1')
            ->orderByDesc('is_default')->orderByDesc('id')->get();

        $addresses = $rows->map(fn ($a) => $this->formatAddress($a))->values();

        return ['addresses' => $addresses->all(), 'selected_address' => $addresses->firstWhere('is_selected', true)];
    }
}
