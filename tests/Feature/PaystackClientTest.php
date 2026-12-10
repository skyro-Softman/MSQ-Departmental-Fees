<?php

namespace Tests\Feature;

use App\Exceptions\GatewayException;
use App\Services\Gateway\PaystackClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaystackClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.paystack.secret' => 'sk_test_x', 'services.paystack.base_url' => 'https://api.paystack.co']);
    }

    public function test_initialize_sends_the_split_and_returns_the_checkout_url(): void
    {
        Http::fake(['api.paystack.co/transaction/initialize' => Http::response([
            'status' => true,
            'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'access_code' => 'abc', 'reference' => 'FP-1'],
        ])]);

        $result = (new PaystackClient)->initialize([
            'email' => 'a@example.test', 'amount' => 223351, 'currency' => 'NGN', 'reference' => 'FP-1',
            'split' => ['type' => 'flat', 'bearer_type' => 'account', 'subaccounts' => [['subaccount' => 'ACCT_x', 'share' => 100000]]],
        ]);

        $this->assertSame('https://checkout.paystack.com/abc', $result['authorization_url']);

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk_test_x')
            && $r->url() === 'https://api.paystack.co/transaction/initialize'
            && $r['amount'] === 223351
            && $r['split']['type'] === 'flat'
            && $r['split']['bearer_type'] === 'account'
            && $r['split']['subaccounts'][0]['subaccount'] === 'ACCT_x');
    }

    public function test_initialize_errors_become_gateway_exceptions(): void
    {
        Http::fake(['api.paystack.co/*' => Http::response(['status' => false, 'message' => 'Invalid key'], 401)]);

        $this->expectException(GatewayException::class);
        (new PaystackClient)->initialize(['reference' => 'FP-1']);
    }

    public function test_verify_normalises_statuses(): void
    {
        $body = fn (string $status) => Http::response(['status' => true, 'data' => [
            'status' => $status, 'amount' => 223351, 'currency' => 'NGN', 'reference' => 'FP-1', 'id' => 42,
        ]]);

        Http::fake([
            'api.paystack.co/transaction/verify/OK' => $body('success'),
            'api.paystack.co/transaction/verify/BAD' => $body('failed'),
            'api.paystack.co/transaction/verify/REV' => $body('reversed'),
            'api.paystack.co/transaction/verify/ABN' => $body('abandoned'),
            'api.paystack.co/transaction/verify/ONG' => $body('ongoing'),
        ]);

        $client = new PaystackClient;

        $ok = $client->verify('OK');
        $this->assertSame('success', $ok['status']);
        $this->assertSame(223351, $ok['amount']);
        $this->assertSame('NGN', $ok['currency']);
        $this->assertSame(42, $ok['gateway_id']);

        $this->assertSame('failed', $client->verify('BAD')['status']);
        $this->assertSame('failed', $client->verify('REV')['status']);
        $this->assertSame('pending', $client->verify('ABN')['status']);
        $this->assertSame('pending', $client->verify('ONG')['status']);
    }

    public function test_verify_treats_an_unknown_reference_as_pending(): void
    {
        Http::fake(['api.paystack.co/*' => Http::response(['status' => false, 'message' => 'Transaction reference not found'], 404)]);

        $this->assertSame('pending', (new PaystackClient)->verify('NOPE')['status']);
    }

    public function test_verify_server_errors_are_not_mistaken_for_an_answer(): void
    {
        Http::fake(['api.paystack.co/*' => Http::response('boom', 500)]);

        $this->expectException(GatewayException::class);
        (new PaystackClient)->verify('FP-1');
    }

    public function test_a_missing_secret_key_is_reported(): void
    {
        config(['services.paystack.secret' => '']);

        $this->expectException(GatewayException::class);
        (new PaystackClient)->verify('FP-1');
    }
}
