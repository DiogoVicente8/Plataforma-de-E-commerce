<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\OrderStatusChanged;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    config(['cashier.webhook.secret' => 'whsec_test']);
});

/** @return array{variant: ProductVariant, order: Order, sendStripeEvent: Closure} */
function stripeWebhookFixture(): array
{
    $variant = ProductVariant::factory()->create(['stock' => 3]);
    $order = User::factory()->create()->orders()->create([
        'status' => OrderStatus::Pending, 'total_cents' => 2500, 'stripe_checkout_session_id' => 'cs_test',
    ]);
    $order->items()->create([
        'product_id' => $variant->product_id, 'product_variant_id' => $variant->id,
        'product_name' => 'Produto', 'quantity' => 2, 'unit_price_cents' => 1250,
    ]);
    $sendStripeEvent = function (string $type, array $overrides = []) {
        $payload = json_encode(['id' => 'evt_test', 'object' => 'event', 'type' => $type, 'data' => ['object' => array_merge([
            'id' => 'cs_test', 'object' => 'checkout.session', 'payment_status' => 'paid',
            'currency' => 'eur', 'amount_total' => 2500, 'payment_intent' => 'pi_test',
        ], $overrides)]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        return test()->call('POST', '/api/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    };

    return compact('variant', 'order', 'sendStripeEvent');
}

it('confirms a signed payment once', function () {
    ['variant' => $variant, 'order' => $order, 'sendStripeEvent' => $sendStripeEvent] = stripeWebhookFixture();

    ($sendStripeEvent)('checkout.session.completed')->assertOk();
    ($sendStripeEvent)('checkout.session.completed')->assertOk();
    Notification::assertSentToTimes($order->user, OrderStatusChanged::class, 1);
    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->fresh()->stripe_payment_intent_id)->toBe('pi_test')
        ->and($variant->fresh()->stock)->toBe(3);
});

it('restores reserved stock only once on expiration', function () {
    ['variant' => $variant, 'order' => $order, 'sendStripeEvent' => $sendStripeEvent] = stripeWebhookFixture();

    ($sendStripeEvent)('checkout.session.expired')->assertOk();
    ($sendStripeEvent)('checkout.session.expired')->assertOk();
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($variant->fresh()->stock)->toBe(5);
});

it('rejects invalid signatures', function () {
    ['variant' => $variant, 'order' => $order, 'sendStripeEvent' => $sendStripeEvent] = stripeWebhookFixture();

    $this->postJson('/api/stripe/webhook', [])->assertStatus(400);
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('rejects incorrect payment totals', function () {
    ['variant' => $variant, 'order' => $order, 'sendStripeEvent' => $sendStripeEvent] = stripeWebhookFixture();

    ($sendStripeEvent)('checkout.session.completed', ['amount_total' => 1])->assertStatus(422);
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});
