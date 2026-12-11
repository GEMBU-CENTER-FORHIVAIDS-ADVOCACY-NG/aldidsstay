<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Wallets\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Customer::class);

        $customers = Customer::query()
            ->with('wallet')
            ->withCount('orders')
            ->when($request->string('q')->toString(), function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Customer $customer) => $this->data($customer));

        return Inertia::render('admin/customers/index', [
            'customers' => $customers,
            'filters' => [
                'q' => $request->string('q')->toString(),
            ],
        ]);
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('admin/customers/form', [
            'customer' => null,
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        $data = $this->validateCustomer($request);

        $customer = Customer::query()->firstOrCreate(
            [
                'team_id' => currentHotelId(),
                'email' => $data['email'] ?: null,
                'phone' => $data['phone'] ?: null,
                'name' => $data['name'],
            ],
            $data + ['team_id' => currentHotelId()],
        );

        if (! $customer->wasRecentlyCreated) {
            $customer->fill(array_filter($data, fn ($value) => $value !== null && $value !== ''))->save();
        }

        app(WalletService::class)->walletForCustomer(currentHotel(), $customer);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Customer saved.')]);

        return to_route('admin.customers.show', [$currentTeam, $customer->id]);
    }

    public function show(string $currentTeam, string $customer): Response
    {
        $model = Customer::query()->with('wallet')->findOrFail($customer);
        Gate::authorize('view', $model);

        return Inertia::render('admin/customers/show', [
            'customer' => $this->data($model, true),
            'orders' => $model->orders()
                ->latest()
                ->paginate(10, ['*'], 'orders_page')
                ->withQueryString()
                ->through(fn (Order $order) => [
                    'id' => $order->id,
                    'orderNumber' => $order->order_number,
                    'status' => $order->status->value,
                    'total' => (float) $order->total,
                    'createdAt' => $order->created_at?->toDayDateTimeString(),
                ]),
        ]);
    }

    public function edit(string $currentTeam, string $customer): Response
    {
        $model = Customer::query()->findOrFail($customer);
        Gate::authorize('update', $model);

        return Inertia::render('admin/customers/form', [
            'customer' => $this->data($model, true),
        ]);
    }

    public function update(Request $request, string $currentTeam, string $customer): RedirectResponse
    {
        $model = Customer::query()->findOrFail($customer);
        Gate::authorize('update', $model);

        $data = $this->validateCustomer($request);
        $model->update($data);
        app(WalletService::class)->walletForCustomer(currentHotel(), $model);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Customer updated.')]);

        return to_route('admin.customers.show', [$currentTeam, $model->id]);
    }

    public function destroy(Request $request, string $currentTeam, string $customer): RedirectResponse
    {
        $model = Customer::query()->findOrFail($customer);
        Gate::authorize('delete', $model);

        abort_if($model->orders()->exists(), 422, 'Customers with order history cannot be deleted.');

        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Customer deleted.')]);

        return to_route('admin.customers.index', $currentTeam);
    }

    /** @return array<string, mixed> */
    private function validateCustomer(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function data(Customer $customer, bool $detailed = false): array
    {
        $data = [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'isActive' => $customer->is_active,
            'ordersCount' => $customer->orders_count ?? null,
            'walletBalance' => $customer->wallet ? (float) $customer->wallet->balance : null,
        ];

        if ($detailed) {
            $data['address'] = $customer->address;
            $data['notes'] = $customer->notes;
            $data['createdAt'] = $customer->created_at?->toDayDateTimeString();
        }

        return $data;
    }
}
