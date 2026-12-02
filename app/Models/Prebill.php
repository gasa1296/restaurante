<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use App\Services\Currency\ExchangeRateService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property int $order_id
 * @property int|null $user_id
 * @property int|null $customer_id
 * @property string|null $customer_name
 * @property string|null $customer_identification
 * @property string|null $customer_address
 * @property string|null $customer_phone
 * @property string|null $issuer_business_name
 * @property string|null $issuer_rif
 * @property string|null $issuer_address
 * @property float $exempt_amount
 * @property float $taxable_base
 * @property float $subtotal
 * @property float $discount
 * @property float $tax
 * @property float $tip
 * @property float $igtf_amount
 * @property float $total
 * @property float|null $exchange_rate
 * @property int $items_count
 * @property string|null $notes
 * @property array<int, array<string, mixed>>|null $snapshot
 * @property array<string, mixed>|null $fiscal_data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order $order
 * @property-read User|null $user
 * @property-read Customer|null $customer
 */
#[Fillable([
    'code',
    'order_id',
    'user_id',
    'customer_id',
    'customer_name',
    'customer_identification',
    'customer_address',
    'customer_phone',
    'issuer_business_name',
    'issuer_rif',
    'issuer_address',
    'exempt_amount',
    'taxable_base',
    'subtotal',
    'discount',
    'tax',
    'tip',
    'igtf_amount',
    'total',
    'exchange_rate',
    'items_count',
    'notes',
    'snapshot',
    'fiscal_data',
])]
class Prebill extends Model
{
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'user_id' => 'integer',
            'customer_id' => 'integer',
            'exempt_amount' => CentIntegerCast::class,
            'taxable_base' => CentIntegerCast::class,
            'subtotal' => CentIntegerCast::class,
            'discount' => CentIntegerCast::class,
            'tax' => CentIntegerCast::class,
            'tip' => CentIntegerCast::class,
            'igtf_amount' => CentIntegerCast::class,
            'total' => CentIntegerCast::class,
            'exchange_rate' => CentIntegerCast::class,
            'items_count' => 'integer',
            'snapshot' => 'array',
            'fiscal_data' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Prebill $prebill) {
            $issuer = Setting::getFiscalIssuerData();

            if (empty($prebill->issuer_business_name)) {
                $prebill->issuer_business_name = $issuer['business_name'];
            }

            if (empty($prebill->issuer_rif)) {
                $prebill->issuer_rif = $issuer['rif'];
            }

            if (empty($prebill->issuer_address)) {
                $prebill->issuer_address = $issuer['address'];
            }

            $order = $prebill->order_id ? Order::with(['customer', 'items.product'])->find($prebill->order_id) : null;
            $customer = $prebill->customer_id ? Customer::find($prebill->customer_id) : $order?->customer;

            if (empty($prebill->customer_id) && $customer) {
                $prebill->customer_id = $customer->id;
            }

            if (empty($prebill->customer_name)) {
                $prebill->customer_name = $customer?->name ?? 'Consumidor Final';
            }

            if (empty($prebill->customer_identification)) {
                $prebill->customer_identification = $customer?->identification_number ?? 'V-00000000';
            }

            if (empty($prebill->customer_address)) {
                $prebill->customer_address = $customer?->address ?: 'Caracas, Distrito Capital';
            }

            if (empty($prebill->customer_phone)) {
                $prebill->customer_phone = $customer?->phone ?: 'N/A';
            }

            $snapshot = is_array($prebill->snapshot) ? $prebill->snapshot : [];

            if (empty($snapshot) && $order && $order->items->isNotEmpty()) {
                $snapshot = $order->items->map(function ($item) {
                    $rate = (float) ($item->tax_rate ?? $item->product?->tax_rate ?? 16.0);

                    return [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'sku' => $item->product?->sku ?? 'ITEM',
                        'name' => $item->product?->name ?? 'Producto',
                        'quantity' => (int) $item->quantity,
                        'unit_price' => (float) $item->unit_price,
                        'tax_rate' => $rate,
                        'tax_code' => Invoice::resolveTaxCode($rate),
                        'tax' => (float) ($item->tax ?? round($item->subtotal * ($rate / 100), 2)),
                        'subtotal' => (float) $item->subtotal,
                        'modifiers' => $item->modifiers,
                    ];
                })->toArray();
            } else {
                $snapshot = array_map(function (array $item): array {
                    $rate = (float) ($item['tax_rate'] ?? 16.0);
                    $item['tax_code'] = $item['tax_code'] ?? Invoice::resolveTaxCode($rate);
                    $item['sku'] = $item['sku'] ?? 'ITEM';

                    return $item;
                }, $snapshot);
            }

            $prebill->snapshot = $snapshot;

            if (! isset($prebill->attributes['discount']) && $order) {
                $prebill->discount = (float) ($order->discount ?? 0);
            }

            if (! isset($prebill->attributes['tip']) && $order) {
                $prebill->tip = (float) ($order->tip ?? 0);
            }

            $breakdown = Invoice::computeTaxBreakdown(
                items: $snapshot,
                subtotal: (float) ($prebill->subtotal ?? 0),
                tax: (float) ($prebill->tax ?? 0),
                discount: (float) ($prebill->discount ?? 0),
                tip: (float) ($prebill->tip ?? 0),
                total: (float) ($prebill->total ?? 0),
                paymentMethod: Invoice::METHOD_CASH
            );

            // Include referential IGTF (3%) if paid in foreign currency
            $totalVes = (float) ($prebill->total ?? 0);
            $breakdown['igtf_referential_base'] = $totalVes;
            $breakdown['igtf_referential_amount'] = round($totalVes * 0.03, 2);

            if (! isset($prebill->attributes['exempt_amount']) || (int) $prebill->attributes['exempt_amount'] === 0) {
                $prebill->exempt_amount = $breakdown['exempt_amount'];
            }

            if (! isset($prebill->attributes['taxable_base']) || (int) $prebill->attributes['taxable_base'] === 0) {
                $prebill->taxable_base = $breakdown['taxable_base_total'];
            }

            if (! isset($prebill->attributes['igtf_amount']) || (int) $prebill->attributes['igtf_amount'] === 0) {
                $prebill->igtf_amount = $breakdown['igtf_referential_amount'];
            }

            $rates = app(ExchangeRateService::class)->getAllCurrentRates();
            $usdRate = (float) ($prebill->exchange_rate ?: ($rates['USD'] ?? 45.5));
            $eurRate = (float) ($rates['EUR'] ?? 49.5);

            if (empty($prebill->exchange_rate)) {
                $prebill->exchange_rate = $usdRate;
            }

            $fiscalData = is_array($prebill->fiscal_data) ? $prebill->fiscal_data : [];

            $prebill->fiscal_data = array_merge($fiscalData, [
                'document_type' => 'PRECUENTA - DOCUMENTO NO FISCAL',
                'is_non_fiscal' => true,
                'seniat_providence' => $issuer['seniat_providence'],
                'issuer' => [
                    'business_name' => $prebill->issuer_business_name,
                    'rif' => $prebill->issuer_rif,
                    'address' => $prebill->issuer_address,
                    'phone' => $issuer['phone'],
                ],
                'customer' => [
                    'name' => $prebill->customer_name,
                    'identification' => $prebill->customer_identification,
                    'address' => $prebill->customer_address,
                    'phone' => $prebill->customer_phone,
                ],
                'customer_name' => $prebill->customer_name,
                'customer_identification' => $prebill->customer_identification,
                'customer_address' => $prebill->customer_address,
                'customer_phone' => $prebill->customer_phone,
                'tax_breakdown' => $breakdown,
                'exchange_rates' => [
                    'USD' => $usdRate,
                    'EUR' => $eurRate,
                    'total_usd' => $usdRate > 0 ? round($totalVes / $usdRate, 2) : 0.0,
                    'total_eur' => $eurRate > 0 ? round($totalVes / $eurRate, 2) : 0.0,
                ],
                'items_tax_summary' => $snapshot,
            ]);
        });
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
