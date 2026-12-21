<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Billing\FiscalDocumentViewPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Invoice::class);

        $search = trim((string) $request->string('search', ''));
        $paymentMethod = (string) $request->string('payment_method', '');
        $sort = (string) $request->string('sort', 'created_at');
        $direction = strtolower((string) $request->string('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['invoice_number', 'control_number', 'exempt_amount', 'taxable_base', 'subtotal', 'tax', 'igtf_amount', 'tip', 'total', 'created_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'created_at';

        $query = Invoice::query()
            ->with(['order.diningTable', 'customer']);

        if ($paymentMethod !== '') {
            $query->where('payment_method', $paymentMethod);
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('control_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_identification', 'like', "%{$search}%")
                    ->orWhereHas('order', fn (Builder $oq) => $oq->where('code', 'like', "%{$search}%"));
            });
        }

        $invoices = $query
            ->orderBy($sortColumn, $direction)
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'control_number' => $invoice->control_number ?: ('00-'.str_pad((string) $invoice->id, 8, '0', STR_PAD_LEFT)),
                'order_code' => $invoice->order->code ?? 'N/A',
                'table_identifier' => $invoice->order->diningTable->identifier ?? 'Barra / Llevar',
                'customer_name' => $invoice->customer_name ?: ($invoice->customer?->name ?: 'Consumidor Final'),
                'customer_identification' => $invoice->customer_identification ?: ($invoice->customer?->identification_number ?: 'V-00000000'),
                'payment_method' => $invoice->payment_method,
                'payment_method_label' => FiscalDocumentViewPresenter::paymentMethodLabel($invoice->payment_method),
                'exempt_amount' => round((float) $invoice->exempt_amount, 2),
                'taxable_base' => round((float) $invoice->taxable_base, 2),
                'subtotal' => round((float) $invoice->subtotal, 2),
                'tax' => round((float) $invoice->tax, 2),
                'igtf_amount' => round((float) $invoice->igtf_amount, 2),
                'tip' => round((float) $invoice->tip, 2),
                'total' => round((float) $invoice->total, 2),
                'created_at' => $invoice->created_at?->format('d/m/Y H:i'),
                'print_url' => route('pos.invoices.print', ['invoice' => $invoice->id, 'format' => 'pdf']),
            ]);

        return Inertia::render('Admin/Invoices/Index', [
            'invoices' => $invoices,
            'paymentMethods' => FiscalDocumentViewPresenter::paymentMethodOptions(),
            'filters' => [
                'search' => $search,
                'payment_method' => $paymentMethod,
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
        ]);
    }

    public function show(Invoice $invoice, FiscalDocumentViewPresenter $presenter): Response
    {
        Gate::authorize('view', $invoice);

        return Inertia::render('Admin/Invoices/Show', [
            'document' => $presenter->presentInvoice($invoice),
        ]);
    }
}
