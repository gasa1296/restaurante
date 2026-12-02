<?php

namespace App\Actions\Billing;

use App\Actions\Inventory\DeductInventoryForOrderAction;
use App\Actions\Orders\CalculateOrderTotalsAction;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\Billing\PaymentGatewayRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ProcessPaymentAction
{
    public function __construct(
        protected PaymentGatewayRegistry $gatewayRegistry,
        protected DeductInventoryForOrderAction $deductInventory
    ) {}

    /**
     * Process order payment, generate invoice, free table, and deduct inventory.
     *
     * @param  array<string, mixed>  $payload
     */
    public function execute(
        Order $order,
        string $paymentMethod,
        float $amount,
        User $cashier,
        array $payload = [],
        ?int $customerId = null
    ): Invoice {
        if ($order->status === Order::STATUS_PAID) {
            throw new InvalidArgumentException("La orden #{$order->id} ya ha sido pagada previamente.");
        }

        if ($order->status === Order::STATUS_CANCELLED) {
            throw new InvalidArgumentException('No se puede pagar una orden cancelada.');
        }

        // 1. Fiscal customer verification
        $customer = $customerId ? Customer::find($customerId) : $order->customer;
        $customerName = trim((string) ($payload['customer_name'] ?? $customer?->name ?? ''));
        $customerIdentification = trim((string) ($payload['customer_identification'] ?? $customer?->identification_number ?? ''));
        $customerAddress = trim((string) ($payload['customer_address'] ?? $customer?->address ?? ''));
        $customerPhone = trim((string) ($payload['customer_phone'] ?? $customer?->phone ?? ''));

        if (empty($customerName) || empty($customerIdentification)) {
            throw new InvalidArgumentException('Los datos fiscales del cliente (Nombre y Cédula/RIF) son obligatorios para generar la factura.');
        }

        if (empty($customerAddress)) {
            $customerAddress = 'Caracas, Distrito Capital';
        }

        if (empty($customerPhone)) {
            $customerPhone = 'N/A';
        }

        // Automatic inference of split method if payments array is supplied
        if (! empty($payload['payments'])) {
            $paymentMethod = Invoice::METHOD_SPLIT;
        }

        // 2. Non-cash payment methods require operation ID / reference
        $isCashMethod = in_array($paymentMethod, [Invoice::METHOD_CASH, Invoice::METHOD_CASH_USD, Invoice::METHOD_CASH_EUR, Invoice::METHOD_SPLIT], true);
        $operationId = trim((string) ($payload['operation_id'] ?? $payload['reference'] ?? $payload['auth_code'] ?? ''));

        if (! $isCashMethod && empty($operationId)) {
            throw new InvalidArgumentException("El ID de Operación / Folio de Referencia es obligatorio para pagos con {$paymentMethod}.");
        }

        return DB::transaction(function () use ($order, $paymentMethod, $amount, $cashier, $payload, $customer, $customerId, $customerName, $customerIdentification, $customerAddress, $customerPhone, $operationId) {
            $strategy = $this->gatewayRegistry->get($paymentMethod);
            $result = $strategy->process($order, $amount, $payload);

            if (! ($result['success'] ?? false)) {
                throw new InvalidArgumentException($result['message'] ?? 'Falló el procesamiento del pago.');
            }

            // Persist customer fiscal address/phone if customer exists
            if ($customer) {
                $updates = [];
                if (empty($customer->address) && $customerAddress !== 'Caracas, Distrito Capital') {
                    $updates['address'] = $customerAddress;
                }
                if (empty($customer->phone) && $customerPhone !== 'N/A') {
                    $updates['phone'] = $customerPhone;
                }
                if (! empty($updates)) {
                    $customer->update($updates);
                }
            }

            $changeAmount = (float) ($result['change'] ?? 0.0);
            $receivedAmount = (float) (
                $paymentMethod === Invoice::METHOD_SPLIT
                    ? ($payload['received_amount'] ?? ($amount + $changeAmount))
                    : ($payload['received_usd']
                        ?? $payload['received_eur']
                        ?? $payload['received_amount']
                        ?? $amount)
            );

            // Ensure order totals reflect individual product IVA
            app(CalculateOrderTotalsAction::class)->execute($order);
            $order->refresh();

            $itemsTaxSummary = $order->items()->with('product')->get()->map(function ($item) {
                $rate = (float) ($item->tax_rate ?? $item->product?->tax_rate ?? 16.0);

                return [
                    'product_id' => $item->product_id,
                    'sku' => $item->product?->sku ?? 'ITEM',
                    'name' => $item->product->name,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'subtotal' => (float) $item->subtotal,
                    'tax_rate' => $rate,
                    'tax_code' => Invoice::resolveTaxCode($rate),
                    'tax' => (float) ($item->tax ?? round($item->subtotal * ($rate / 100), 2)),
                ];
            })->toArray();

            $paymentsList = $result['payments'] ?? ($payload['payments'] ?? null);
            $taxBreakdown = Invoice::computeTaxBreakdown(
                items: $itemsTaxSummary,
                subtotal: (float) $order->subtotal,
                tax: (float) $order->tax,
                discount: (float) ($order->discount ?? 0),
                tip: (float) ($order->tip ?? 0),
                total: (float) $order->total,
                paymentMethod: $paymentMethod,
                payments: is_array($paymentsList) ? $paymentsList : null
            );

            // Active cash shift
            $openShift = CashShift::open()->latest()->first();
            $nextSeq = Invoice::count() + 1;

            $invoice = Invoice::create([
                'order_id' => $order->id,
                'cash_shift_id' => $openShift?->id,
                'customer_id' => $customerId ?? $order->customer_id,
                'customer_name' => $customerName,
                'customer_identification' => $customerIdentification,
                'customer_address' => $customerAddress,
                'customer_phone' => $customerPhone,
                'invoice_number' => 'FAC-'.date('Ymd').'-'.strtoupper(Str::random(6)),
                'control_number' => '00-'.str_pad((string) $nextSeq, 8, '0', STR_PAD_LEFT),
                'payment_method' => $paymentMethod,
                'payment_condition' => Invoice::CONDITION_CASH,
                'currency' => $result['currency'] ?? $payload['currency'] ?? 'VES',
                'exchange_rate' => $result['exchange_rate'] ?? $payload['exchange_rate'] ?? null,
                'operation_id' => ! empty($operationId) ? $operationId : ($result['reference'] ?? $result['transaction_id'] ?? null),
                'payment_breakdown' => [
                    'transaction_id' => $result['transaction_id'] ?? null,
                    'payments' => $paymentsList,
                    'details' => $payload,
                ],
                'fiscal_data' => [
                    'customer_name' => $customerName,
                    'customer_identification' => $customerIdentification,
                    'customer_address' => $customerAddress,
                    'customer_phone' => $customerPhone,
                    'tax_breakdown' => $taxBreakdown,
                    'items_tax_summary' => $itemsTaxSummary,
                ],
                'exempt_amount' => $taxBreakdown['exempt_amount'],
                'taxable_base' => $taxBreakdown['taxable_base_total'],
                'subtotal' => $order->subtotal,
                'discount' => $order->discount ?? 0,
                'tax' => $order->tax,
                'tip' => $order->tip,
                'igtf_amount' => $taxBreakdown['igtf_amount'],
                'total' => $order->total,
                'received_amount' => $receivedAmount,
                'change_amount' => $changeAmount,
            ]);

            // Update order status
            $order->update([
                'status' => Order::STATUS_PAID,
                'closed_at' => now(),
                'cash_shift_id' => $openShift?->id,
            ]);

            // Free the table
            if ($order->diningTable) {
                $order->diningTable->update([
                    'status' => DiningTable::STATUS_AVAILABLE,
                ]);
            }

            // Update expected cash on shift if paid in cash
            if ($openShift) {
                if ($paymentMethod === Invoice::METHOD_CASH) {
                    $openShift->update([
                        'expected_cash' => round($openShift->expected_cash + $amount, 2),
                    ]);
                } elseif ($paymentMethod === Invoice::METHOD_SPLIT) {
                    $cashPortion = 0.0;
                    foreach ($result['payments'] ?? ($payload['payments'] ?? []) as $subPayment) {
                        if (($subPayment['method'] ?? '') === Invoice::METHOD_CASH) {
                            $cashPortion += (float) ($subPayment['amount'] ?? 0);
                        }
                    }
                    if ($cashPortion > 0) {
                        $openShift->update([
                            'expected_cash' => round($openShift->expected_cash + $cashPortion, 2),
                        ]);
                    }
                }
            }

            // Prepare items for inventory deduction
            $itemsToDeduct = $order->items()
                ->with('product.recipes.ingredient')
                ->get()
                ->map(fn ($item) => [
                    'product' => $item->product,
                    'quantity' => $item->quantity,
                ]);

            $this->deductInventory->execute($itemsToDeduct, $cashier, $order->id);

            return $invoice;
        });
    }
}
