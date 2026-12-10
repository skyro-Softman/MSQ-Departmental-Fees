<?php

namespace App\Http\Controllers;

use App\Exceptions\GatewayException;
use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The system trusts the gateway's signed server message, never the browser, and even a valid
 * signature only triggers a verify-API call. Success comes from that call, not from the payload.
 */
class WebhookController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        $raw = $request->getContent();
        $secret = (string) config('services.paystack.secret');

        // Paystack signs the raw body with HMAC-SHA512 using the secret key (x-paystack-signature).
        $expected = $secret === '' ? '' : hash_hmac('sha512', $raw, $secret);
        $given = (string) $request->header('x-paystack-signature');

        if ($expected === '' || ! hash_equals($expected, $given)) {
            Log::warning('Webhook rejected: bad signature', ['ip' => $request->ip()]);

            return response()->json(['status' => 'invalid signature'], 401);
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload) || ! isset($payload['event'])) {
            return response()->json(['status' => 'malformed'], 400);
        }

        if ($payload['event'] !== 'charge.success') {
            return response()->json(['status' => 'ignored']);
        }

        $data = $payload['data'] ?? [];
        $reference = (string) ($data['reference'] ?? '');

        // Paystack does not document a unique event id, so the key is event + transaction id.
        $event = WebhookEvent::firstOrCreate(
            ['gateway_event_id' => 'charge.success:'.($data['id'] ?? $reference)],
            ['event' => 'charge.success', 'reference' => $reference ?: null, 'payload' => $payload],
        );

        if ($event->processed_at) {
            return response()->json(['status' => 'duplicate']);
        }

        $payment = Payment::where('reference', $reference)->first();

        if (! $payment) {
            // Not ours (the Paystack account may serve other apps). Acknowledge so it stops retrying.
            Log::info('Webhook for unknown reference', ['reference' => $reference]);
            $event->update(['processed_at' => now()]);

            return response()->json(['status' => 'unknown reference']);
        }

        try {
            $outcome = $payments->handleVerified($payment);
        } catch (GatewayException $e) {
            report($e);

            // Not acknowledged: Paystack retries, and the re-verify job is the backstop.
            return response()->json(['status' => 'retry later'], 503);
        }

        $event->update(['processed_at' => now()]);

        return response()->json(['status' => $outcome ?? 'pending']);
    }
}
