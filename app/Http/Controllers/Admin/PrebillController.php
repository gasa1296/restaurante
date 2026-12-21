<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Prebill;
use App\Models\User;
use App\Services\Billing\FiscalDocumentViewPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PrebillController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Prebill::class);

        $search = trim((string) $request->string('search', ''));
        $userId = $request->filled('user_id') ? (int) $request->integer('user_id') : null;
        $sort = (string) $request->string('sort', 'created_at');
        $direction = strtolower((string) $request->string('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['code', 'items_count', 'exempt_amount', 'taxable_base', 'subtotal', 'tax', 'igtf_amount', 'total', 'created_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'created_at';

        $query = Prebill::query()
            ->with(['order.diningTable', 'order.customer', 'customer', 'user']);

        if ($userId !== null && $userId > 0) {
            $query->where('user_id', $userId);
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_identification', 'like', "%{$search}%")
                    ->orWhereHas('order', fn (Builder $oq) => $oq->where('code', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn (Builder $uq) => $uq->where('name', 'like', "%{$search}%"));
            });
        }

        $prebills = $query
            ->orderBy($sortColumn, $direction)
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(fn (Prebill $prebill): array => [
                'id' => $prebill->id,
                'code' => $prebill->code,
                'order_code' => $prebill->order->code ?? 'N/A',
                'table_identifier' => $prebill->order->diningTable->identifier ?? 'Barra / Llevar',
                'customer_name' => $prebill->customer_name
                    ?: ($prebill->customer?->name ?: ($prebill->order?->customer?->name ?: 'Consumidor Final')),
                'customer_identification' => $prebill->customer_identification
                    ?: ($prebill->customer?->identification_number ?: ($prebill->order?->customer?->identification_number ?: 'V-00000000')),
                'emitted_by' => $prebill->user->name ?? 'Sistema',
                'items_count' => $prebill->items_count,
                'exempt_amount' => round((float) $prebill->exempt_amount, 2),
                'taxable_base' => round((float) $prebill->taxable_base, 2),
                'subtotal' => round((float) $prebill->subtotal, 2),
                'tax' => round((float) $prebill->tax, 2),
                'igtf_amount' => round((float) $prebill->igtf_amount, 2),
                'total' => round((float) $prebill->total, 2),
                'created_at' => $prebill->created_at?->format('d/m/Y H:i'),
                'print_url' => route('pos.prebills.print', ['prebill' => $prebill->id, 'format' => 'pdf']),
            ]);

        return Inertia::render('Admin/Prebills/Index', [
            'prebills' => $prebills,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'user_id' => $userId ? (string) $userId : '',
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
        ]);
    }

    public function show(Prebill $prebill, FiscalDocumentViewPresenter $presenter): Response
    {
        Gate::authorize('view', $prebill);

        return Inertia::render('Admin/Prebills/Show', [
            'document' => $presenter->presentPrebill($prebill),
        ]);
    }
}
