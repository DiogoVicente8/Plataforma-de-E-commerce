<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

/** @return array{customer: User, order: Order} */
function orderReceiptFixture(): array
{
    $customer = User::factory()->create();
    $order = $customer->orders()->create([
        'status' => OrderStatus::Paid,
        'total_cents' => 2500,
        'shipping_address' => "Ana Silva\nRua de São João, 10\nPorto",
    ]);
    $order->items()->create([
        'product_name' => 'Vestido de verão (S · Azul)', 'quantity' => 2, 'unit_price_cents' => 1250,
    ]);

    return compact('customer', 'order');
}

it('downloads a real PDF for the owner of a paid order', function () {
    ['customer' => $customer, 'order' => $order] = orderReceiptFixture();

    $response = $this->actingAs($customer)->get(route('account.orders.receipt', $order));
    $response->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('comprovativo-encomenda-'.$order->id.'.pdf');
    expect($response->getContent())->toStartWith('%PDF-');
    $this->get(route('account.orders.show', $order))->assertSee('Descarregar comprovativo (PDF)');
});

it('rejects downloads by other customers', function () {
    ['order' => $order] = orderReceiptFixture();

    $this->actingAs(User::factory()->create())->get(route('account.orders.receipt', $order))->assertForbidden();
});

it('requires login to download receipts', function () {
    ['order' => $order] = orderReceiptFixture();

    $this->get(route('account.orders.receipt', $order))->assertRedirect(route('login'));
});

it('does not issue receipts for unpaid or cancelled orders', function (OrderStatus $status) {
    ['customer' => $customer, 'order' => $order] = orderReceiptFixture();

    $order->update(['status' => $status]);
    $this->actingAs($customer)->get(route('account.orders.receipt', $order))->assertForbidden();
    $this->get(route('account.orders.show', $order))->assertDontSee('Descarregar comprovativo (PDF)');
})->with([OrderStatus::Pending, OrderStatus::Cancelled]);

it('includes the purchased items and delivery details in the receipt template', function () {
    ['order' => $order] = orderReceiptFixture();

    $html = view('account.orders.receipt', ['order' => $order->load(['user', 'items'])])->render();
    expect($html)->toContain('Vestido de verão', 'Ana Silva', 'São João', '25,00', '12,50');
});
