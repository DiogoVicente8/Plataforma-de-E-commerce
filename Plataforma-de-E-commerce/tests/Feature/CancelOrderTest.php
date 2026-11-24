<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\StripeCheckout;
use Stripe\Checkout\Session;

/** @return array{customer: User, variant: ProductVariant, order: Order} */
function cancelOrderFixture(): array
{
    $customer = User::factory()->create();
    $variant = ProductVariant::factory()->create(['stock' => 3]);
    $order = $customer->orders()->create([
        'status' => OrderStatus::Pending, 'total_cents' => 1000, 'stripe_checkout_session_id' => 'cs_cancel',
    ]);
    $order->items()->create([
        'product_variant_id' => $variant->id, 'product_id' => $variant->product_id,
        'product_name' => 'Artigo', 'quantity' => 2, 'unit_price_cents' => 500,
    ]);

    return compact('customer', 'variant', 'order');
}

it('expires Stripe checkout and restores stock when cancelling', function () {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = cancelOrderFixture();

    $stripe = $this->partialMock(StripeCheckout::class);
    $stripe->shouldReceive('resume')->once()->andReturn(Session::constructFrom(['status' => 'open']));
    $stripe->shouldReceive('expire')->once()->andReturn(Session::constructFrom(['status' => 'expired']));
    $this->actingAs($customer)->post(route('account.orders.cancel', $order))
        ->assertRedirect(route('account.orders.show', $order));
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($variant->fresh()->stock)->toBe(5);
    $this->post(route('account.orders.cancel', $order))->assertSessionHasErrors('order');
    expect($variant->fresh()->stock)->toBe(5);
});

it('forbids cancelling another customers order', function () {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = cancelOrderFixture();

    $this->actingAs(User::factory()->create())->post(route('account.orders.cancel', $order))->assertForbidden();
    expect($variant->fresh()->stock)->toBe(3);
});

it('does not cancel paid orders', function () {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = cancelOrderFixture();

    $order->update(['status' => OrderStatus::Paid]);
    $this->actingAs($customer)->post(route('account.orders.cancel', $order))->assertSessionHasErrors('order');
    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($variant->fresh()->stock)->toBe(3);
});
