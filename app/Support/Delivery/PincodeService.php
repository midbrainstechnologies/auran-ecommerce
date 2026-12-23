<?php

namespace App\Support\Delivery;

use Illuminate\Support\Facades\DB;

class PincodeService
{
    /**
     * Check whether a PIN code is serviceable.
     */
    public static function check(string $pincode): array
    {
        $pincode = trim($pincode);

        $result = DB::connection('mysql')
            ->table('pincode as p')
            ->join('district as d', 'd.id', '=', 'p.district_id')
            ->join('state as s', 's.id', '=', 'd.state_id')
            ->where('p.pin', $pincode)
            ->where('p.status', '1')
            ->where('d.status', '1')
            ->where('s.status', '1')
            ->select([
                'd.name as city',
                's.name as state',
            ])
            ->first();

        if (!$result) {
            return [
                'pincode' => $pincode,
                'serviceable' => false,
                'cod_available' => false,
                'eta_days' => null,
                'city' => null,
                'state' => null,
            ];
        }

        return [
            'pincode' => $pincode,
            'serviceable' => true,
            'cod_available' => true,
            'eta_days' => 7,
            'city' => $result->city,
            'state' => $result->state,
        ];
    }
}
