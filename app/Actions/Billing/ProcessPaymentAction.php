<?php

namespace App\Actions\Billing;

use App\Actions\Inventory\DeductInventoryForOrderAction;
use App\Actions\Orders\CalculateOrderTotalsAction;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\FiscalDocumentService;
use App\Services\Billing\PaymentGatewayRegistry;
use App\Services\Billing\TaxCalculationService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProcessPaymentAction
{
    public function __construct(
        protected PaymentGatewayRegistry $gatewayRegistry,
        protected DeductInventoryForOrderAction $deductInventory,
        protected CalculateOrderTotalsAction $calculateTotals,
        protected FiscalDocumentService $fiscalDocumentService,
        protected TaxCalculationService $taxService
    ) {}

    /**
     * Process order payment atomically with row-level locks, generate SENIAT invoice,
     * update cash shift, free table, and deduct inventory.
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
        // Automatic inference of split method if payments array is supplied
        if (! empty($payload['payments'])) {
            $paymentMethod = Invoice::METHOD_SPLIT;
        }

        $strategy = $this->gatewayRegistry->get($paymentMethod);
        $operationId = trim((string) ($payload['operation_id'] ?? $payload['reference'] ?? $payload['auth_code'] ?? ''));

        if ($strategy->requiresReference() && $operationId === '') {
            throw new InvalidArgumentException("El ID de Operación / Folio de Referencia es obligatorio para pagos con {$paymentMethod}.");
        }

        return DB::transaction(function () use ($order, $paymentMethod, $strategy, $cashier, $payload, $customerId, $operationId): Invoice {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with(['customer', 'diningTable', 'items.product'])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === Order::STATUS_PAID) {
                throw new InvalidArgumentException("La orden #{$lockedOrder->id} ya ha sido pagada previamente.");
            }

            if ($lockedOrder->status === Order::STATUS_CANCELLED) {
                throw new InvalidArgumentException('No se puede pagar una orden cancelada.');
            }

            if ($lockedOrder->items->isEmpty()) {
                throw new InvalidArgumentException("No se puede facturar la orden #{$lockedOrder->id} porque no contiene productos.");
            }

            // 1. Fiscal customer verification
            $customer = $customerId !== null ? Customer::find($customerId) : $lockedOrder->customer;
            $customerName = trim((string) ($payload['customer_name'] ?? ($customer !== null ? $customer->name : '')));
            $customerIdentification = strtoupper(trim((string) ($payload['customer_identification'] ?? ($customer !== null ? $customer->identification_number : ''))));
            $customerAddress = trim((string) ($payload['customer_address'] ?? ($customer !== null ? $customer->address : '')));
            $customerPhone = trim((string) ($payload['customer_phone'] ?? ($customer !== null ? $customer->phone : '')));

            if ($customerName === '' || $customerIdentification === '') {
                throw new InvalidArgumentException('Los datos fiscales del cliente (Nombre y Cédula/RIF) son obligatorios para generar la factura.');
            }

            if (preg_match(Invoice::SENIAT_ID_REGEX, $customerIdentification) !== 1) {
                throw new InvalidArgumentException('La Cédula, RIF o Pasaporte del cliente no cumple con el formato válido del SENIAT (Ej: V-12345678, J-12345678-9, P-123456).');
            }

            if ($customerAddress === '') {
                $customerAddress = 'Caracas, Distrito Capital';
            }

            if ($customerPhone === '') {
                $customerPhone = 'N/A';
            }

            // 2. Recompute authoritative order totals BEFORE processing payment (preserving discount & tip)
            $tip = isset($payload['tip']) ? (float) $payload['tip'] : null;
            $discount = isset($payload['discount']) ? (float) $payload['discount'] : null;
            $lockedOrder = $this->calculateTotals->execute($lockedOrder, null, $discount, $tip);
            $lockedOrder->loadMissing(['diningTable', 'items.product.recipes.ingredient']);

            $chargeAmount = (float) $lockedOrder->total;
            if ($chargeAmount <= 0.0) {
                throw new InvalidArgumentException("El total a cobrar de la orden #{$lockedOrder->id} debe ser mayor a cero.");
            }

            // 3. Process payment via Strategy (returns strictly-typed PaymentResult)
            $result = $strategy->process($lockedOrder, $chargeAmount, $payload);

            if (! $result->success) {
                throw new InvalidArgumentException($result->message ?? 'Falló el procesamiento del pago.');
            }

            // 4. Persist customer fiscal address/phone if customer exists
            if ($customer !== null) {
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

            $itemsTaxSummary = $this->fiscalDocumentService->buildItemsSummary($lockedOrder);
            $paymentsList = $result->payments ?? (isset($payload['payments']) && is_array($payload['payments']) ? $payload['payments'] : null);

            $taxBreakdown = $this->taxService->computeTaxBreakdown(
                items: $itemsTaxSummary,
                subtotal: (float) $lockedOrder->subtotal,
                tax: (float) $lockedOrder->tax,
                discount: (float) ($lockedOrder->discount ?? 0),
                tip: (float) ($lockedOrder->tip ?? 0),
                total: $chargeAmount,
                paymentMethod: $paymentMethod,
                payments: $paymentsList,
                applyIgtf: Setting::isSpecialTaxpayer()
            );

            // 5. Lock active cash shift and generate atomic SENIAT invoice & control numbers
            $openShift = CashShift::open()->latest('id')->lockForUpdate()->first();
            $invoiceNumber = $this->fiscalDocumentService->nextInvoiceNumber();
            $controlNumber = $this->fiscalDocumentService->nextControlNumber();
            $rawCondition = strtolower(trim((string) ($payload['payment_condition'] ?? Invoice::CONDITION_CASH)));
            $paymentCondition = in_array($rawCondition, [Invoice::CONDITION_CASH, Invoice::CONDITION_CREDIT], true)
                ? $rawCondition
                : Invoice::CONDITION_CASH;

            $paymentBreakdown = [
                'transaction_id' => $result->transactionId,
                'payments' => $paymentsList,
                'details' => $payload,
            ];

            if (in_array($paymentMethod, [Invoice::METHOD_PAGO_MOVIL, Invoice::METHOD_CARD, Invoice::METHOD_TRANSFER], true)) {
                $selectedBank = trim((string) ($payload['bank'] ?? ''));
                if ($selectedBank !== '') {
                    $paymentBreakdown['bank'] = $selectedBank;
                }
            }

            $invoice = Invoice::create([
                'order_id' => $lockedOrder->id,
                'cash_shift_id' => $openShift?->id,
                'customer_id' => $customerId ?? $lockedOrder->customer_id,
                'customer_name' => $customerName,
                'customer_identification' => $customerIdentification,
                'customer_address' => $customerAddress,
                'customer_phone' => $customerPhone,
                'invoice_number' => $invoiceNumber,
                'control_number' => $controlNumber,
                'payment_method' => $paymentMethod,
                'payment_condition' => $paymentCondition,
                'currency' => $result->currency,
                'exchange_rate' => $result->exchangeRate,
                'operation_id' => $operationId !== '' ? $operationId : ($result->reference ?? $result->transactionId),
                'payment_breakdown' => $paymentBreakdown,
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
                'subtotal' => $lockedOrder->subtotal,
                'discount' => $lockedOrder->discount ?? 0,
                'tax' => $lockedOrder->tax,
                'tip' => $lockedOrder->tip,
                'igtf_amount' => $taxBreakdown['igtf_amount'],
                'total' => $chargeAmount,
                'received_amount' => $result->receivedAmount,
                'change_amount' => $result->change,
            ]);

            // 6. Update order status & release dining table
            $lockedOrder->update([
                'status' => Order::STATUS_PAID,
                'closed_at' => now(),
                'cash_shift_id' => $openShift?->id,
            ]);

            if ($lockedOrder->diningTable !== null) {
                $lockedOrder->diningTable->update([
                    'status' => DiningTable::STATUS_AVAILABLE,
                ]);
            }

            // 7. Atomically update expected cash drawer on shift via Strategy capability (OCP)
            if ($openShift !== null) {
                $localCashPortion = 0.0;

                if ($strategy->affectsLocalCashDrawer()) {
                    $localCashPortion = $chargeAmount;
                } elseif ($paymentMethod === Invoice::METHOD_SPLIT && is_array($paymentsList)) {
                    foreach ($paymentsList as $subPayment) {
                        $subMethod = (string) ($subPayment['method'] ?? '');
                        if ($this->gatewayRegistry->has($subMethod) && $this->gatewayRegistry->get($subMethod)->affectsLocalCashDrawer()) {
                            $localCashPortion += (float) ($subPayment['amount'] ?? 0);
                        }
                    }
                }

                if ($localCashPortion > 0.0) {
                    $openShift->update([
                        'expected_cash' => round($openShift->expected_cash + $localCashPortion, 2),
                    ]);
                }
            }

            // 8. Deduct inventory recursively for valid products
            $itemsToDeduct = $lockedOrder->items
                ->filter(fn ($item): bool => $item->product instanceof Product)
                ->map(function ($item): array {
                    /** @var Product $product */
                    $product = $item->product;

                    return [
                        'product' => $product,
                        'quantity' => (int) $item->quantity,
                    ];
                })
                ->values();

            $this->deductInventory->execute($itemsToDeduct, $cashier, $lockedOrder->id);

            return $invoice;
        });
    }
}
