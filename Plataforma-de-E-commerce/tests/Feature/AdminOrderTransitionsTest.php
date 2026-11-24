<?php

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\OrderStatusChanged;
use App\Services\StripeCheckout;
use Illuminate\Support\Facades\Notification;
use Stripe\ApiRequestor;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;

beforeEach(function () {
    Notification::fake();
    config(['cashier.secret' => 'sk_test_transitions']);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);
});

/** @return array{customer: User, variant: ProductVariant, order: Order} */
function adminOrderTransitionFixture(): array
{
    $customer = User::factory()->create();
    $variant = ProductVariant::factory()->create(['stock' => 3]);
    $order = $customer->orders()->create([
        'status' => OrderStatus::Pending, 'total_cents' => 1490,
        'shipping_cents' => 490, 'stripe_checkout_session_id' => 'cs_admin',
    ]);
    $order->items()->create([
        'product_variant_id' => $variant->id, 'product_id' => $variant->product_id,
        'product_name' => 'Artigo', 'quantity' => 2, 'unit_price_cents' => 500,
    ]);

    return compact('customer', 'variant', 'order');
}

afterEach(function () {
    ApiRequestor::setHttpClient(new CurlClient);
});

it('blocks archiving active orders even with a direct request', function (OrderStatus $status) {
    ['order' => $order, 'variant' => $variant] = adminOrderTransitionFixture();
    $order->update(['status' => $status]);

    $this->get(route('admin.orders.show', $order))->assertOk()
        ->assertDontSee('action="'.route('admin.orders.archive', $order).'"', false);
    $this->from(route('admin.orders.show', $order))
        ->patch(route('admin.orders.archive', $order))
        ->assertRedirect(route('admin.orders.show', $order))
        ->assertSessionHasErrors('archive');

    expect($order->fresh()->status)->toBe($status)
        ->and($order->fresh()->archived_at)->toBeNull()
        ->and($order->items()->count())->toBe(1)
        ->and($variant->fresh()->stock)->toBe(3);
    Notification::assertNothingSent();
})->with([OrderStatus::Pending, OrderStatus::Paid, OrderStatus::Shipped]);

it('archives cancelled or refunded orders without deleting their history', function (OrderStatus $status) {
    ['order' => $order, 'variant' => $variant] = adminOrderTransitionFixture();
    $order->update(['status' => $status]);

    $this->get(route('admin.orders.show', $order))->assertOk()
        ->assertSee('action="'.route('admin.orders.archive', $order).'"', false);
    $this->patch(route('admin.orders.archive', $order))
        ->assertRedirect(route('admin.orders.index'))->assertSessionHasNoErrors();

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => $status->value, 'stripe_checkout_session_id' => 'cs_admin']);
    $this->assertDatabaseHas('order_items', ['order_id' => $order->id]);
    expect($order->fresh()->archived_at)->not->toBeNull()
        ->and($variant->fresh()->stock)->toBe(3);
    $this->get(route('admin.orders.index'))->assertViewHas('orders', fn ($orders) => ! $orders->contains('id', $order->id));
    $this->get(route('admin.orders.index', ['archived' => 1, 'status' => $status->value]))
        ->assertOk()->assertViewHas('orders', fn ($orders) => $orders->contains('id', $order->id));
    $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Encomenda arquivada');
})->with([OrderStatus::Cancelled, OrderStatus::Refunded]);

it('restores archived orders to the main list', function () {
    ['order' => $order] = adminOrderTransitionFixture();
    $order->update(['status' => OrderStatus::Cancelled]);
    $this->patch(route('admin.orders.archive', $order))->assertSessionHasNoErrors();
    $archivedAt = $order->fresh()->archived_at;
    $this->patch(route('admin.orders.archive', $order))->assertSessionHasNoErrors();
    expect($order->fresh()->archived_at->equalTo($archivedAt))->toBeTrue();
    $this->patch(route('admin.orders.restore', $order))->assertSessionHasNoErrors();
    expect($order->fresh()->archived_at)->toBeNull();
    $this->get(route('admin.orders.index'))->assertViewHas('orders', fn ($orders) => $orders->contains('id', $order->id));
    $this->get(route('admin.orders.index', ['archived' => 1]))->assertViewHas('orders', fn ($orders) => ! $orders->contains('id', $order->id));
});

it('denies customers access to archiving and restoring and preserves their order history', function () {
    ['customer' => $customer, 'order' => $order] = adminOrderTransitionFixture();
    $order->update(['status' => OrderStatus::Cancelled]);
    $this->patch(route('admin.orders.archive', $order))->assertSessionHasNoErrors();
    $this->actingAs($customer);
    $this->patch(route('admin.orders.archive', $order))->assertForbidden();
    $this->patch(route('admin.orders.restore', $order))->assertForbidden();
    $this->get(route('account.orders.index'))->assertOk()->assertViewHas('orders', fn ($orders) => $orders->contains('id', $order->id));
    $this->get(route('account.orders.show', $order))->assertOk();
});

it('no longer exposes an endpoint to delete orders permanently', function () {
    ['order' => $order] = adminOrderTransitionFixture();
    $order->update(['status' => OrderStatus::Refunded]);
    $this->delete('/admin/orders/'.$order->id)->assertStatus(405);
    $this->assertDatabaseHas('orders', ['id' => $order->id]);
    $this->assertDatabaseHas('order_items', ['order_id' => $order->id]);
});

it('expires checkout and restores stock exactly once when the administrator cancels', function () {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = adminOrderTransitionFixture();

    $stripe = $this->partialMock(StripeCheckout::class);
    $stripe->shouldReceive('resume')->once()->andReturn(Session::constructFrom(['status' => 'open']));
    $stripe->shouldReceive('expire')->once()->andReturn(Session::constructFrom(['status' => 'expired']));

    $this->patch(route('admin.orders.update', $order), ['status' => 'cancelled'])->assertSessionHasNoErrors();
    $this->patch(route('admin.orders.update', $order), ['status' => 'cancelled'])->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($variant->fresh()->stock)->toBe(5);
    Notification::assertSentToTimes($customer, OrderStatusChanged::class, 1);
});

it('preserves stock and status when Stripe cancellation fails', function () {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = adminOrderTransitionFixture();

    $this->partialMock(StripeCheckout::class)->shouldReceive('resume')
        ->once()->andThrow(new ApiConnectionException('Unavailable'));
    $this->patch(route('admin.orders.update', $order), ['status' => 'cancelled'])->assertSessionHasErrors('status');
    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($variant->fresh()->stock)->toBe(3);
    Notification::assertNothingSent();
});

it('preserves a payment discovered while attempting to cancel', function () {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = adminOrderTransitionFixture();

    $this->partialMock(StripeCheckout::class)->shouldReceive('resume')->twice()->andReturn(Session::constructFrom([
        'id' => 'cs_admin', 'status' => 'complete', 'payment_status' => 'paid',
        'currency' => 'eur', 'amount_total' => 1490, 'payment_intent' => 'pi_admin',
    ]));
    $this->patch(route('admin.orders.update', $order), ['status' => 'cancelled'])->assertSessionHasErrors('order');
    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($variant->fresh()->stock)->toBe(3);
});

it('rejects manual payment confirmation and invalid transitions', function (OrderStatus $from, OrderStatus $to) {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = adminOrderTransitionFixture();

    $order->update(['status' => $from]);
    $this->patch(route('admin.orders.update', $order), ['status' => $to->value])->assertSessionHasErrors();
    expect($order->fresh()->status)->toBe($from)
        ->and($variant->fresh()->stock)->toBe(3);
    Notification::assertNothingSent();
})->with([
    [OrderStatus::Pending, OrderStatus::Paid],
    [OrderStatus::Pending, OrderStatus::Shipped],
    [OrderStatus::Paid, OrderStatus::Pending],
    [OrderStatus::Paid, OrderStatus::Cancelled],
    [OrderStatus::Cancelled, OrderStatus::Pending],
    [OrderStatus::Refunded, OrderStatus::Paid],
    [OrderStatus::Shipped, OrderStatus::Paid],
]);

it('refunds through Stripe from either administrator endpoint and prevents duplicate refunds', function (string $endpoint) {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = adminOrderTransitionFixture();

    $order->update(['status' => OrderStatus::Paid, 'stripe_payment_intent_id' => 'pi_admin']);
    $http = Mockery::mock(ClientInterface::class);
    $http->shouldReceive('request')->once()->withArgs(function ($method, $url, $headers, $params) use ($order) {
        expect($method)->toBe('post')
            ->and($url)->toEndWith('/v1/refunds')
            ->and($params['payment_intent'])->toBe('pi_admin');
        expect(implode(' ', $headers))->toContain('order-refund-'.$order->id);

        return true;
    })->andReturn(['{"id":"re_admin","object":"refund","status":"succeeded"}', 200, []]);
    ApiRequestor::setHttpClient($http);

    $this->patch(route($endpoint, $order), ['status' => 'refunded'])->assertSessionHasNoErrors();
    $this->patch(route($endpoint, $order), ['status' => 'refunded'])->assertSessionHasErrors('refund');
    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and($variant->fresh()->stock)->toBe(3);
    Notification::assertSentToTimes($customer, OrderStatusChanged::class, 1);
})->with(['admin.orders.refund', 'admin.orders.update']);

it('does not mark refunds as complete without a Stripe payment', function () {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = adminOrderTransitionFixture();

    $order->update(['status' => OrderStatus::Paid]);
    $this->patch(route('admin.orders.refund', $order))->assertSessionHasErrors('refund');
    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
    Notification::assertNothingSent();
});

it('preserves the state when Stripe fails or has not completed the refund', function (string $result) {
    ['customer' => $customer, 'variant' => $variant, 'order' => $order] = adminOrderTransitionFixture();

    $order->update(['status' => OrderStatus::Shipped, 'stripe_payment_intent_id' => 'pi_admin']);
    $http = Mockery::mock(ClientInterface::class);
    $call = $http->shouldReceive('request')->once();
    if ($result === 'error') {
        $call->andThrow(new ApiConnectionException('Unavailable'));
    } else {
        $call->andReturn(['{"id":"re_admin","object":"refund","status":"'.$result.'"}', 200, []]);
    }
    ApiRequestor::setHttpClient($http);
    $this->patch(route('admin.orders.refund', $order))->assertSessionHasErrors('refund');
    expect($order->fresh()->status)->toBe(OrderStatus::Shipped);
    Notification::assertNothingSent();
})->with(['error', 'pending', 'failed']);
