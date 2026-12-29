<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShiprocketService
{
    private function baseUrl(): string
    {
        return rtrim(config('services.shiprocket.base_url'), '/');
    }

    public function getToken(): string
    {
        return Cache::remember('shiprocket_auth_token', now()->addDays(9), function () {
            $response = Http::acceptJson()
                ->timeout(30)
                ->post($this->baseUrl() . '/auth/login', [
                    'email' => config('services.shiprocket.email'),
                    'password' => config('services.shiprocket.password'),
                ]);

            if (!$response->successful() || !$response->json('token')) {
                throw new RuntimeException(
                    'Shiprocket authentication failed: ' .
                        $response->body()
                );
            }

            return $response->json('token');
        });
    }

    public function request(string $method, string $endpoint, array $data = [])
    {
        $token = $this->getToken();

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(30)
            ->send(strtoupper($method), $this->baseUrl() . '/' . ltrim($endpoint, '/'), [
                'json' => $data,
            ]);

        // Refresh token once if Shiprocket rejects authentication.
        if ($response->status() === 401) {
            Cache::forget('shiprocket_auth_token');

            $token = $this->getToken();

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->send(strtoupper($method), $this->baseUrl() . '/' . ltrim($endpoint, '/'), [
                    'json' => $data,
                ]);
        }

        return $response;
    }

    public function findOrderByChannelOrderId(string $orderId)
    {
        $token = $this->getToken();

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(30)
            ->get($this->baseUrl() . '/orders', [
                'search' => $orderId,
                'per_page' => 15,
                'page' => 1,
            ]);

        if ($response->status() === 401) {
            Cache::forget('shiprocket_auth_token');

            $token = $this->getToken();

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->get($this->baseUrl() . '/orders', [
                    'search' => $orderId,
                    'per_page' => 15,
                    'page' => 1,
                ]);
        }

        return $response;
    }
}
