<?php

namespace Modules\Biometric\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Services\BiometricSyncService;
use Modules\Biometric\Support\ZktecoClient;
use Modules\Biometric\Support\ZktecoException;

class BiometricDeviceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:biometric.view', only: ['index']),
            new Middleware('permission:biometric.create', only: ['create', 'store']),
            new Middleware('permission:biometric.edit', only: ['edit', 'update', 'testConnection', 'syncNow']),
            new Middleware('permission:biometric.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('biometric::devices.index', ['devices' => BiometricDevice::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('biometric::devices.form', ['device' => new BiometricDevice]);
    }

    public function store(Request $request)
    {
        BiometricDevice::create($this->validated($request));

        return redirect()->route('biometric.devices.index')->with('status', 'Device added.');
    }

    public function edit(BiometricDevice $device)
    {
        return view('biometric::devices.form', compact('device'));
    }

    public function update(Request $request, BiometricDevice $device)
    {
        $device->update($this->validated($request));

        return redirect()->route('biometric.devices.index')->with('status', 'Device updated.');
    }

    public function destroy(BiometricDevice $device)
    {
        $device->delete();

        return redirect()->route('biometric.devices.index')->with('status', 'Device removed.');
    }

    /** Connects, reads free-size/version info, disconnects — no data import. For setup-time verification. */
    public function testConnection(BiometricDevice $device)
    {
        $client = new ZktecoClient($device->ip_address, $device->port, $device->comm_key);

        try {
            $client->connect();
            $sizes = $client->readSizes();
            $version = $client->getVersion();
            $client->disconnect();

            $message = "Connected. Firmware: ".($version ?: 'unknown').
                ". Logs on device: {$sizes['records']}, enrolled users: {$sizes['users']}, fingerprints: {$sizes['fingers']}.";

            return back()->with('status', $message);
        } catch (ZktecoException $e) {
            return back()->withErrors(['connection' => $e->getMessage()]);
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
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'                   => ['required', 'string', 'max:150'],
            'location'               => ['nullable', 'string', 'max:150'],
            'ip_address'             => ['required', 'ip'],
            'port'                   => ['required', 'integer', 'min:1', 'max:65535'],
            'comm_key'               => ['nullable', 'integer', 'min:0'],
            'sync_interval_minutes'  => ['required', 'integer', 'min:1', 'max:1440'],
        ]);

        $data['comm_key'] = $data['comm_key'] ?? 0;
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
