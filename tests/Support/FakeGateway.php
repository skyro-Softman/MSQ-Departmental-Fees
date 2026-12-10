<?php

namespace Tests\Support;

use App\Exceptions\GatewayException;
use App\Models\Payment;
use App\Services\Gateway\GatewayClient;

/** Stands in for Paystack: records what was sent and answers verify() as the test dictates. */
class FakeGateway implements GatewayClient
{
    /** @var array<int,array> every payload passed to initialize() */
    public array $initialized = [];

    /** @var array<string,array> reference => verify() result */
    public array $verifications = [];

    public ?\Throwable $failInitialize = null;
    public ?\Throwable $failVerify = null;

    public int $verifyCalls = 0;

    public function initialize(array $params): array
    {
        if ($this->failInitialize) {
            throw $this->failInitialize;
        }

        $this->initialized[] = $params;

        return [
            'authorization_url' => 'https://checkout.test/'.$params['reference'],
            'access_code' => 'ac_'.$params['reference'],
            'reference' => $params['reference'],
        ];
    }

    public function verify(string $reference): array
    {
        $this->verifyCalls++;

        if ($this->failVerify) {
            throw $this->failVerify;
        }

        return $this->verifications[$reference]
            ?? ['status' => 'pending', 'amount' => 0, 'currency' => 'NGN', 'reference' => $reference, 'gateway_id' => null];
    }

    public function succeed(Payment $payment, ?int $amount = null, string $currency = 'NGN'): void
    {
        $this->verifications[$payment->reference] = [
            'status' => 'success',
            'amount' => $amount ?? $payment->total_kobo,
            'currency' => $currency,
            'reference' => $payment->reference,
            'gateway_id' => random_int(1000000, 9999999),
        ];
    }

    public function fail(Payment $payment): void
    {
        $this->verifications[$payment->reference] = [
            'status' => 'failed', 'amount' => $payment->total_kobo, 'currency' => 'NGN',
            'reference' => $payment->reference, 'gateway_id' => null,
        ];
    }

    public function unreachable(): void
    {
        $this->failVerify = new GatewayException('network down');
    }
}
