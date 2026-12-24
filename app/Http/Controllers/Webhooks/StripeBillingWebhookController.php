<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\PlanBillingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;

/**
 * Stripe → artist plan billing (subscriptions, invoices, card setup). Endpoint: POST /webhooks/stripe-billing.
 * Signed with STRIPE_BILLING_WEBHOOK_SECRET. A 500 makes Stripe retry later.
 */
class StripeBillingWebhookController extends Controller
{
    public function handle(Request $request, PlanBillingService $billing): Response
    {
        $secret = (string) config('services.stripe.billing_webhook_secret');
        if ($secret === '') {
            Log::error('Plan billing webhook: STRIPE_BILLING_WEBHOOK_SECRET is not set');

            return response('Webhook not configured', 500);
        }

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (\UnexpectedValueException|SignatureVerificationException) {
            return response('Invalid signature', 400);
        }

        try {
            $billing->handleEvent($event);
        } catch (\Throwable $e) {
            Log::error('Plan billing webhook failed', ['event' => $event->id, 'type' => $event->type, 'error' => $e->getMessage()]);

            return response('Error', 500);
        }

        return response('OK', 200);
    }
}
