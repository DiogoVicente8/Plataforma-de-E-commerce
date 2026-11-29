<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Models\Order;
use App\Notifications\OrderStatusChanged;
use App\Services\StripeCheckout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Stripe\Exception\ApiErrorException;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $currentStatus = is_string($status) ? OrderStatus::tryFrom($status) : null;
        $archived = $request->boolean('archived');

        $orders = Order::query()
            ->when($archived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->when($currentStatus, fn ($query) => $query->where('status', $currentStatus->value))
            ->with('user')
            ->withCount('items')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'statuses' => OrderStatus::cases(),
            'currentStatus' => $currentStatus,
            'archived' => $archived,
        ]);
    }

    public function show(Order $order): View
    {
        $order->load(['user', 'items']);

        return view('admin.orders.show', [
            'order' => $order,
            'statuses' => match ($order->status) {
                OrderStatus::Pending => [OrderStatus::Pending, OrderStatus::Cancelled],
                OrderStatus::Paid => [OrderStatus::Paid, OrderStatus::Shipped],
                default => [$order->status],
            },
        ]);
    }

    public function update(UpdateOrderStatusRequest $request, Order $order, StripeCheckout $stripe): RedirectResponse
    {
        $target = OrderStatus::from($request->validated('status'));
        if ($target === OrderStatus::Refunded) {
            return $this->refund($order, $stripe);
        }
        $previousStatus = $order->status;
        try {
            if ($target === OrderStatus::Cancelled && $previousStatus !== $target) {
                $stripe->cancel($order);
            } else {
                DB::transaction(function () use ($order, $target, &$previousStatus) {
                    $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                    $previousStatus = $locked->status;
                    if ($target === $previousStatus) {
                        return;
                    }
                    if ($previousStatus === OrderStatus::Paid && $target === OrderStatus::Shipped) {
                        $locked->update(['status' => $target]);
                    } else {
                        throw ValidationException::withMessages(['status' => __('Esta alteração de estado não é permitida. O pagamento é confirmado pelo Stripe.')]);
                    }
                    $locked->user?->notify(new OrderStatusChanged($locked, $previousStatus));
                });
            }
        } catch (ApiErrorException $exception) {
            report($exception);

            return back()->withErrors(['status' => __('Não foi possível atualizar a encomenda no Stripe. Tenta novamente.')]);
        }
        $order->refresh();

        Log::channel('audit')->info('Estado da encomenda alterado.', [
            'order_id' => $order->id,
            'previous_status' => $previousStatus->value,
            'new_status' => $order->status->value,
            'user_id' => $request->user()->id,
        ]);

        return redirect()->route('admin.orders.show', $order)->with('success', __('Estado da encomenda atualizado.'));
    }

    public function refund(Order $order, StripeCheckout $stripe): RedirectResponse
    {
        if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::Shipped], true)) {
            return redirect()->route('admin.orders.show', $order)
                ->withErrors(['refund' => __('Só é possível reembolsar encomendas pagas ou enviadas.')]);
        }

        try {
            $stripe->refund($order);
        } catch (ApiErrorException $exception) {
            report($exception);

            return back()->withErrors(['refund' => __('Não foi possível efetuar o reembolso no Stripe. Tenta novamente.')]);
        }

        Log::channel('audit')->info('Encomenda reembolsada.', [
            'order_id' => $order->id,
            'user_id' => auth()->id(),
        ]);

        return redirect()->route('admin.orders.show', $order)->with('success', __('Reembolso efetuado no Stripe.'));
    }

    public function archive(Order $order): RedirectResponse
    {
        DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $lockedOrder->canBeArchived()) {
                throw ValidationException::withMessages([
                    'archive' => __('Só é possível arquivar encomendas canceladas ou reembolsadas. Cancela ou reembolsa a encomenda primeiro.'),
                ]);
            }
            if (! $lockedOrder->archived_at) {
                $lockedOrder->archived_at = now();
                $lockedOrder->save();
            }
        });

        Log::channel('audit')->info('Encomenda arquivada.', [
            'order_id' => $order->id,
            'user_id' => auth()->id(),
        ]);

        return redirect()->route('admin.orders.index')->with('success', __('Encomenda arquivada.'));
    }

    public function restore(Order $order): RedirectResponse
    {
        DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedOrder->archived_at = null;
            $lockedOrder->save();
        });

        Log::channel('audit')->info('Encomenda retirada do arquivo.', [
            'order_id' => $order->id,
            'user_id' => auth()->id(),
        ]);

        return redirect()->route('admin.orders.show', $order)->with('success', __('Encomenda retirada do arquivo.'));
    }
}
