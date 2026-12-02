<?php

namespace Modules\Biometric\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Rules\PrivateNetworkIp;
use Modules\Biometric\Services\BiometricSyncService;
use Modules\Biometric\Support\ZktecoClient;
use Modules\Biometric\Support\ZktecoException;

class BiometricDeviceController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /**
     * "Test connection" is a quick yes/no answer for the person standing at the
     * screen, so it gives up after this many seconds (the full sync keeps the
     * client's longer default). QA GW-1: an unreachable device used to hang ~10 s.
     */
    public const TEST_TIMEOUT = 3;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:biometric.view', only: ['index', 'show']),
            new Middleware('permission:biometric.create', only: ['create', 'store']),
            new Middleware('permission:biometric.edit', only: ['edit', 'update', 'testConnection', 'syncNow']),
            new Middleware('permission:biometric.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return BiometricDevice::class;
    }

    public function index(Request $request)
    {
        $devices = $this->scopeTrash(BiometricDevice::query()->withCount('enrollments'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'location', 'ip_address']))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true),
                fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('biometric::devices.index', compact('devices'));
    }

    public function show(BiometricDevice $device)
    {
        $device->loadCount('enrollments');

        $logs = $device->logs()->with('enrollable')->orderByDesc('punch_time')
            ->paginate(10, ['*'], 'logs_page')->withQueryString();

        return view('biometric::devices.show', compact('device', 'logs'));
    }

    public function create()
    {
        return view('biometric::devices.form', ['device' => new BiometricDevice(['port' => 4370, 'comm_key' => 0, 'sync_interval_minutes' => 15, 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        BiometricDevice::create($this->validated($request));

        return redirect()->route('biometric.devices.index')->with('status', __('a8.device_added'));
    }

    public function edit(BiometricDevice $device)
    {
        return view('biometric::devices.form', compact('device'));
    }

    public function update(Request $request, BiometricDevice $device)
    {
        $device->update($this->validated($request, $device));

        return redirect()->route('biometric.devices.index')->with('status', __('a8.device_updated'));
    }

    public function destroy(BiometricDevice $device)
    {
        $device->delete();

        return redirect()->route('biometric.devices.index')->with('status', __('kit.trashed', ['name' => $device->name]));
    }

    /** Connects, reads free-size/version info, disconnects — no data import. For setup-time verification. */
    public function testConnection(BiometricDevice $device)
    {
        $client = new ZktecoClient($device->ip_address, $device->port, $device->comm_key, self::TEST_TIMEOUT);

        try {
            $client->connect();
            $sizes = $client->readSizes();
            $version = $client->getVersion();

            $message = 'Connected. Firmware: '.($version ?: 'unknown').
                ". Logs on device: {$sizes['records']}, enrolled users: {$sizes['users']}, fingerprints: {$sizes['fingers']}.";

            return back()->with('status', $message);
        } catch (ZktecoException $e) {
            return back()->withErrors(['connection' => $e->getMessage().' '.__('a8.test_failed_hint', ['seconds' => self::TEST_TIMEOUT])]);
        } catch (\Throwable $e) {
            // A malformed reply must read as "the device answered badly", not as a 500 page.
            report($e);

            return back()->withErrors(['connection' => 'The device sent a reply this system could not understand ('.$e->getMessage().').']);
        } finally {
            $client->disconnect();
        }
    }

    public function syncNow(BiometricDevice $device, BiometricSyncService $service)
    {
        try {
            $result = $service->syncDevice($device);

            return back()->with(
                'status',
                "Synced. {$result['imported']} new punch(es), ".
                "{$result['staff_written']} staff and {$result['students_written']} student attendance row(s) filled in."
            );
        } catch (ZktecoException $e) {
            return back()->withErrors(['connection' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // syncDevice() has already recorded the failure on the device row.
            Log::error('Biometric sync failed.', ['device_id' => $device->id, 'error' => $e->getMessage()]);

            return back()->withErrors(['connection' => 'Sync failed: '.$e->getMessage()]);
        }
    }

    private function validated(Request $request, ?BiometricDevice $device = null): array
    {
        $port = is_scalar($request->input('port')) ? $request->input('port') : 0;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:150'],
            // Private-network only (QA BM-1) and one device per address:port - a trashed
            // device still owns its address until it is deleted forever.
            'ip_address' => ['bail', 'required', 'ip', 'max:45', new PrivateNetworkIp,
                Rule::unique('biometric_devices', 'ip_address')->where('port', $port)->ignore($device?->id)],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            // biometric_devices.comm_key is an UNSIGNED INT: anything above this
            // is "out of range" from MySQL, i.e. a 500.
            'comm_key' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'sync_interval_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
        ], [
            'ip_address.unique' => __('a8.device_address_taken'),
        ]);

        $data['comm_key'] = $data['comm_key'] ?? 0;
        $data['is_active'] = $request->boolean('is_active', $device?->is_active ?? true);

        return $data;
    }
}
