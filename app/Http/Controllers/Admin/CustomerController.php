<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerRequest;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Customer::class);

        $search = trim((string) $request->string('search', ''));
        $sort = (string) $request->string('sort', 'name');
        $direction = strtolower((string) $request->string('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['name', 'identification_number', 'orders_count', 'invoices_count', 'created_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'name';

        $query = Customer::query()->withCount(['orders', 'invoices']);

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('identification_number', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $user = $request->user();
        $canManage = (bool) $user?->can('catalog.manage');

        $customers = $query
            ->orderBy($sortColumn, $direction)
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(function (Customer $customer) use ($canManage): array {
                $invoicesCount = (int) ($customer->getAttribute('invoices_count') ?? 0);

                return [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'identification_number' => $customer->identification_number,
                    'phone' => $customer->phone,
                    'email' => $customer->email,
                    'address' => $customer->address,
                    'orders_count' => (int) ($customer->getAttribute('orders_count') ?? 0),
                    'invoices_count' => $invoicesCount,
                    'can_delete' => $canManage && $invoicesCount === 0,
                    'created_at' => $customer->created_at?->format('d/m/Y H:i'),
                ];
            });

        return Inertia::render('Admin/Customers/Index', [
            'customers' => $customers,
            'filters' => [
                'search' => $search,
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
            'can_create' => (bool) ($user?->can('pos.register-customer') || $canManage),
            'can_manage' => $canManage,
        ]);
    }

    public function show(Request $request, Customer $customer): Response
    {
        Gate::authorize('view', $customer);

        $customer->loadCount(['orders', 'invoices']);

        return Inertia::render('Admin/Customers/Show', [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'identification_number' => $customer->identification_number,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'orders_count' => (int) ($customer->getAttribute('orders_count') ?? 0),
                'invoices_count' => (int) ($customer->getAttribute('invoices_count') ?? 0),
                'created_at' => $customer->created_at?->format('d/m/Y H:i'),
            ],
            'can_edit' => (bool) $request->user()?->can('update', $customer),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('Admin/Customers/Form', [
            'customer' => null,
        ]);
    }

    public function store(SaveCustomerRequest $request): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        Customer::create($request->validated());

        return redirect()
            ->route('admin.customers.index')
            ->with('success', 'Cliente creado correctamente.');
    }

    public function edit(Customer $customer): Response
    {
        Gate::authorize('update', $customer);

        return Inertia::render('Admin/Customers/Form', [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'identification_number' => $customer->identification_number,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
            ],
        ]);
    }

    public function update(SaveCustomerRequest $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $customer->update($request->validated());

        return redirect()
            ->route('admin.customers.index')
            ->with('success', 'Cliente actualizado correctamente.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        Gate::authorize('delete', $customer);

        $customer->delete();

        return redirect()
            ->route('admin.customers.index')
            ->with('success', 'Cliente eliminado correctamente.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('catalog.manage'), 403);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:customers,id'],
        ]);

        /** @var list<int> $ids */
        $ids = $validated['ids'];
        $deleted = 0;
        $skipped = 0;
        $user = $request->user();

        foreach (Customer::whereIn('id', $ids)->get() as $customer) {
            if ($user->can('delete', $customer)) {
                $customer->delete();
                $deleted++;
            } else {
                $skipped++;
            }
        }

        $message = "{$deleted} cliente(s) eliminado(s) correctamente.";
        if ($skipped > 0) {
            $message .= " Se omitieron {$skipped} cliente(s) con facturas emitidas.";
        }

        return redirect()
            ->route('admin.customers.index')
            ->with($deleted > 0 ? 'success' : 'warning', $message);
    }
}
