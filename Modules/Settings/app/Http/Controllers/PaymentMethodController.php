<?php

namespace Modules\Settings\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Settings\Models\PaymentMethod;

class PaymentMethodController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /**
     * Per live gateway: every credential it takes, which of them are secrets (never printed back
     * into the form - leaving one blank keeps the saved value) and which a method cannot do without.
     */
    public const GATEWAYS = [
        'stripe' => [
            'fields' => ['secret_key', 'publishable_key', 'webhook_secret', 'currency'],
            'secret' => ['secret_key', 'webhook_secret'],
            'required' => ['secret_key', 'publishable_key'],
        ],
        'bkash' => [
            'fields' => ['app_key', 'app_secret', 'username', 'password'],
            'secret' => ['app_secret', 'password'],
            'required' => ['app_key', 'app_secret', 'username', 'password'],
        ],
        'nagad' => [
            'fields' => ['merchant_id', 'merchant_private_key', 'pg_public_key'],
            'secret' => ['merchant_private_key'],
            'required' => ['merchant_id', 'merchant_private_key', 'pg_public_key'],
        ],
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.view', only: ['index', 'show']),
            new Middleware('permission:settings.manage', only: ['create', 'store', 'edit', 'update', 'destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return PaymentMethod::class;
    }

    public function index(Request $request)
    {
        $methods = $this->scopeTrash(PaymentMethod::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'driver']))
            ->orderBy('position')
            ->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('settings::payment-methods.index', compact('methods'));
    }

    public function show(PaymentMethod $paymentMethod)
    {
        return view('settings::payment-methods.show', ['method' => $paymentMethod]);
    }

    public function create()
    {
        return view('settings::payment-methods.form', ['method' => new PaymentMethod]);
    }

    public function store(Request $request)
    {
        PaymentMethod::create($this->validated($request));

        return redirect()->route('settings.paymentMethods.index')->with('status', __('a10.method_saved'));
    }

    public function edit(PaymentMethod $paymentMethod)
    {
        return view('settings::payment-methods.form', ['method' => $paymentMethod]);
    }

    public function update(Request $request, PaymentMethod $paymentMethod)
    {
        $paymentMethod->update($this->validated($request, $paymentMethod));

        return redirect()->route('settings.paymentMethods.index')->with('status', __('a10.method_saved'));
    }

    public function destroy(PaymentMethod $paymentMethod)
    {
        $paymentMethod->delete();

        return redirect()->route('settings.paymentMethods.index')->with('status', __('kit.trashed', ['name' => $paymentMethod->name]));
    }

    private function validated(Request $request, ?PaymentMethod $method = null): array
    {
        $driver = (string) $request->input('driver');

        $request->validate([
            // `unique` also counts trashed rows, so the message points at the Trash tab.
            'name' => ['required', 'string', 'max:80', Rule::unique('payment_methods', 'name')->ignore($method?->id)],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'driver' => ['required', 'string', Rule::in(['manual', ...array_keys(self::GATEWAYS)])],
            'is_active' => ['nullable', 'boolean'],
            'sandbox' => ['nullable', 'boolean'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'publishable_key' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'app_key' => ['nullable', 'string', 'max:255'],
            'app_secret' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'merchant_id' => ['nullable', 'string', 'max:255'],
            'merchant_private_key' => ['nullable', 'string', 'max:4000'],
            'pg_public_key' => ['nullable', 'string', 'max:4000'],
        ], [
            'name.unique' => __('a10.method_name_taken'),
            'currency.regex' => __('a10.currency_code_format'),
        ]);

        $data = [
            'name' => trim((string) $request->input('name')),
            'driver' => $driver,
            'position' => (int) $request->input('position', 0),
            'is_active' => $request->boolean('is_active'),
            'config' => $this->config($request, $driver, $method),
        ];

        // A gateway switched on without its credentials shows parents a Pay Now that can only fail.
        if ($data['is_active'] && isset(self::GATEWAYS[$driver])) {
            $missing = [];

            foreach (self::GATEWAYS[$driver]['required'] as $field) {
                if (blank(data_get($data['config'], $field))) {
                    $missing[$field] = __('a10.gateway_key_required', ['gateway' => ucfirst($driver)]);
                }
            }

            if ($missing) {
                throw ValidationException::withMessages($missing);
            }
        }

        return $data;
    }

    /**
     * The credentials of the chosen gateway. A secret left blank keeps the value already saved,
     * because the form never prints a secret back.
     *
     * @return array<string,mixed>|null
     */
    private function config(Request $request, string $driver, ?PaymentMethod $method): ?array
    {
        $gateway = self::GATEWAYS[$driver] ?? null;

        if (! $gateway) {
            return null;
        }

        // Only reuse saved credentials when the driver itself did not change.
        $saved = $method && $method->driver === $driver ? (array) $method->config : [];
        $config = [];

        foreach ($gateway['fields'] as $field) {
            $new = $request->input($field);

            $config[$field] = in_array($field, $gateway['secret'], true) && blank($new)
                ? ($saved[$field] ?? null)
                : $new;
        }

        if (filled($config['currency'] ?? null)) {
            $config['currency'] = strtolower($config['currency']); // Stripe wants "usd", not "USD"
        }

        // A blank optional field is left out, so the driver's own default (e.g. usd) applies.
        $config = array_filter($config, fn ($v) => $v !== null && $v !== '');

        if ($driver !== 'stripe') {
            $config['sandbox'] = $request->boolean('sandbox');
        }

        return $config;
    }
}
