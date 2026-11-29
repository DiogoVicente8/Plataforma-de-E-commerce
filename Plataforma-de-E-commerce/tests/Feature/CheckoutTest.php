<?php

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\StripeCheckout;
use App\Support\Shipping;
use Illuminate\Support\Facades\Notification;
use Stripe\Checkout\Session;

beforeEach(function () {
    config(['shipping.cost_cents' => 490, 'shipping.free_from_cents' => 7500]);
    Notification::fake();
    $this->mock(StripeCheckout::class)->shouldReceive('create')->andReturn(
        Session::constructFrom(['id' => 'cs_test_checkout', 'url' => 'https://checkout.stripe.com/test'])
    );
});

/** @return array{customer: User, address: Address, variant: ProductVariant} */
function checkoutFixture(): array
{
    $customer = User::factory()->create();
    $address = Address::factory()->for($customer)->create(['recipient_name' => 'Ana Silva']);
    $variant = ProductVariant::factory()->create(['stock' => 5, 'price_cents' => null]);

    return compact('customer', 'address', 'variant');
}

it('places an order, takes the stock and empties the cart', function () {
    ['customer' => $customer, 'address' => $address, 'variant' => $variant] = checkoutFixture();

    $this->actingAs($customer)
        ->withSession(['cart' => [$variant->id => 2]])
        ->post(route('checkout.store'), ['address_id' => $address->id])
        ->assertRedirect('https://checkout.stripe.com/test')
        ->assertSessionMissing('cart');

    $order = $customer->orders()->sole();

    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->total_cents)->toBe($variant->product->price_cents * 2 + Shipping::cost($variant->product->price_cents * 2))
        ->and($order->shipping_address)->toContain('Ana Silva')
        ->and($order->items()->sole()->quantity)->toBe(2)
        ->and($variant->fresh()->stock)->toBe(3);
});

it('always redirects to Stripe even if an old pay later option is submitted', function () {
    ['customer' => $customer, 'address' => $address, 'variant' => $variant] = checkoutFixture();

    $response = $this->actingAs($customer)
        ->withSession(['cart' => [$variant->id => 1]])
        ->post(route('checkout.store'), ['address_id' => $address->id, 'payment_timing' => 'later']);

    $order = $customer->orders()->sole();
    $response->assertRedirect('https://checkout.stripe.com/test')->assertSessionMissing('cart');
    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->stripe_checkout_session_id)->toBe('cs_test_checkout');
});

it('redirects directly to Stripe when paying now', function () {
    ['customer' => $customer, 'address' => $address, 'variant' => $variant] = checkoutFixture();

    $this->actingAs($customer)
        ->withSession(['cart' => [$variant->id => 1]])
        ->post(route('checkout.store'), ['address_id' => $address->id, 'payment_timing' => 'now'])
        ->assertRedirect('https://checkout.stripe.com/test');
});

it('does not accept another customers address', function () {
    ['customer' => $customer, 'address' => $address, 'variant' => $variant] = checkoutFixture();

    $otherAddress = Address::factory()->create();

    $this->actingAs($customer)
        ->withSession(['cart' => [$variant->id => 1]])
        ->post(route('checkout.store'), ['address_id' => $otherAddress->id])
        ->assertSessionHasErrors('address_id');

    expect($customer->orders()->count())->toBe(0);
});

it('sends an empty cart back to the cart page', function () {
    ['customer' => $customer, 'address' => $address, 'variant' => $variant] = checkoutFixture();

    $this->actingAs($customer)
        ->get(route('checkout.create'))
        ->assertRedirect(route('cart.index'));
});

it('includes shipping in the checkout and saved total without trusting submitted prices', function (int $subtotal, int $shipping) {
    ['customer' => $customer, 'address' => $address, 'variant' => $variant] = checkoutFixture();

    $variant->update(['price_cents' => $subtotal]);
    $this->actingAs($customer)->withSession(['cart' => [$variant->id => 1]])
        ->get(route('checkout.create'))
        ->assertOk()->assertViewHas('shipping', $shipping)->assertViewHas('total', $subtotal + $shipping);
    $this->post(route('checkout.store'), [
        'address_id' => $address->id, 'shipping_cents' => 0, 'total_cents' => 1,
    ])->assertRedirect('https://checkout.stripe.com/test');
    $order = $customer->orders()->sole();
    expect($order->shipping_cents)->toBe($shipping)->and($order->total_cents)->toBe($subtotal + $shipping);
    config(['shipping.cost_cents' => 900]);
    expect($order->fresh()->shipping_cents)->toBe($shipping);
})->with([[7499, 490], [7500, 0], [9000, 0]]);
