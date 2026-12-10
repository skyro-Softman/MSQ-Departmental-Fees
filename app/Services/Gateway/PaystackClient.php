<?php

namespace App\Services\Gateway;

use App\Exceptions\GatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class PaystackClient implements GatewayClient
{
    public function initialize(array $params): array
    {
        try {
            // No retry here: if the first call succeeded but the reply was lost, a retry with the
            // same reference would be rejected as a duplicate.
            $response = $this->http()->post('/transaction/initialize', $params);
        } catch (ConnectionException $e) {
            throw new GatewayException('Could not reach Paystack: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful() || $response->json('status') !== true) {
            throw new GatewayException('Paystack initialize failed: '.($response->json('message') ?? 'HTTP '.$response->status()));
        }

        $data = $response->json('data');

        return [
            'authorization_url' => $data['authorization_url'],
            'access_code' => $data['access_code'] ?? null,
            'reference' => $data['reference'] ?? $params['reference'],
        ];
    }

    public function verify(string $reference): array
    {
        try {
            $response = $this->http(retry: true)->get('/transaction/verify/'.rawurlencode($reference));
        } catch (ConnectionException $e) {
            throw new GatewayException('Could not reach Paystack: '.$e->getMessage(), 0, $e);
        }

        // The customer never reached the hosted page, so Paystack has no such transaction yet.
        if ($response->status() === 404) {
            return $this->result('pending', 0, '', $reference, null);
        }

        if (! $response->successful() || $response->json('status') !== true) {
            throw new GatewayException('Paystack verify failed: '.($response->json('message') ?? 'HTTP '.$response->status()));
        }

        $data = $response->json('data');

        $status = match ($data['status'] ?? '') {
            'success' => 'success',
            'failed', 'reversed' => 'failed',
            default => 'pending',   // ongoing, pending, processing, queued, abandoned
        };

        return $this->result(
            $status,
            (int) ($data['amount'] ?? 0),
            (string) ($data['currency'] ?? ''),
            (string) ($data['reference'] ?? $reference),
            isset($data['id']) ? (int) $data['id'] : null,
        );
    }

    private function result(string $status, int $amount, string $currency, string $reference, ?int $id): array
    {
        return ['status' => $status, 'amount' => $amount, 'currency' => $currency, 'reference' => $reference, 'gateway_id' => $id];
    }

    private function http(bool $retry = false): PendingRequest
    {
        $secret = (string) config('services.paystack.secret');

        if ($secret === '') {
            throw new GatewayException('PAYSTACK_SECRET_KEY is not set.');
        }

        $request = Http::baseUrl(config('services.paystack.base_url'))
            ->withToken($secret)
            ->acceptJson()
            ->asJson()
            ->timeout(20);

        return $retry ? $request->retry(2, 300, throw: false) : $request;
    }
}
