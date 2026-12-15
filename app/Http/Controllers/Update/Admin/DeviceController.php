<?php

namespace App\Http\Controllers\Update\Admin;

use App\Http\Controllers\Controller;
use App\Models\Update\Device_update;
use App\Models\Update\Device;
use App\Models\Update\Firmwares;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DeviceController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');
        $entries = $request->input('entries', 10);

        $query = Device::with('user', 'firmware', 'update')
            ->where('user_id', Auth::id());

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('device_id', 'LIKE', "%{$search}%")
                    ->orWhere('name', 'LIKE', "%{$search}%")
                    ->orWhere('device_type', 'LIKE', "%{$search}%")
                    ->orWhere('ip_address', 'LIKE', "%{$search}%")
                    ->orWhere('firmware_version', 'LIKE', "%{$search}%")
                    ->orWhere('last_online_at', 'LIKE', "%{$search}%")
                    ->orWhereHas('user', fn($q2) => $q2->where('username', 'LIKE', "%{$search}%"));
            });
        }

        $devices = $query->paginate($entries);
        $devices->appends($request->query());

        $latestFirmware = Firmwares::orderBy('id', 'desc')->first();

        return view('admin.master.view', compact('devices', 'search', 'entries', 'latestFirmware'));
    }

    /**
     * Identitas device = esp_id (prefix, misal "Timbangan 09").
     * MAC adalah pembeda hardware.
     *
     *  - esp_id sama, MAC beda  → hardware pengganti: MAC lama diganti MAC baru
     *                             (user_id, status, wifi, histori OTA tetap terbawa)
     *  - esp_id beda, MAC sama  → hardware yang sama dipakai ulang dengan prefix baru:
     *                             record lama dihapus, user_id diwariskan
     */
    public function heartbeat(Request $request)
    {
        $request->merge([
            'device_type' => $request->device_type ?: 'timbangan'
        ]);

        $request->validate([
            'esp_id'        => 'required|string',
            'mac_esp'       => 'required|string',
            'device_type'   => 'required|string',
            'user_id'       => 'nullable|integer',
            'name'          => 'nullable|string',
            'wifi_ssid'     => 'nullable|string',
            'wifi_password' => 'nullable|string',
        ]);

        // Log::info("heartbeat : {$request->esp_id} mac={$request->mac_esp} gw={$request->ip()}");

        // Ambil atau buat device berdasarkan esp_id (prefix)
        $device = Device::firstOrNew(
            ['esp_id' => $request->esp_id],
            [
                'device_type' => $request->device_type,
                'name'        => $request->name,
                'mac_esp'     => $request->mac_esp,
            ]
        );

        // ── Kasus 1: esp_id sama, MAC berbeda → hardware diganti ─────────
        if ($device->exists && $device->mac_esp && $device->mac_esp !== $request->mac_esp) {
            Log::warning(
                "Hardware '{$device->esp_id}' diganti: MAC {$device->mac_esp} → {$request->mac_esp}"
            );
        }

        // ── Kasus 2: esp_id lain memakai MAC yang sama → lawas ───────────
        // (belum dihapus, dihapus nanti di dalam transaksi)
        $macConflicts = Device::where('mac_esp', $request->mac_esp)
            ->where('esp_id', '!=', $request->esp_id)
            ->get();

        // Warisi user dari record lawas jika device ini belum punya user
        if (!$device->user_id) {
            $inherit = $macConflicts->firstWhere(fn($o) => !empty($o->user_id));
            if ($inherit) {
                $device->user_id = $inherit->user_id;
            }
        }

        // ── Update data ──────────────────────────────────────────────────
        $device->mac_esp     = $request->mac_esp;   // MAC baru menggantikan MAC lama
        $device->device_type = $request->device_type;

        if ($request->filled('version')) {
            $device->current_firmware_version = $request->version;
        }

        if ($device->exists && $device->last_seen_at) {
            $gap = (int) $device->last_seen_at->diffInSeconds(now());
            if ($gap > 150) {
                // Log::warning("Heartbeat terlambat: {$device->esp_id} jeda {$gap} detik");
            }
        }

        $device->ip_address     = $request->ip();
        $device->last_seen_at   = now();
        $device->last_online_at = now();

        // ── Tentukan user & status ───────────────────────────────────────
        $incomingUserId = $request->user_id;
        $currentUserId  = $device->user_id;

        if ($currentUserId) {
            // Heartbeat membawa user_id berbeda → tolak
            // (belum ada yang dihapus/disimpan di titik ini)
            if ($incomingUserId && $incomingUserId != $currentUserId) {
                return response()->json([
                    'status'  => 'forbidden',
                    'message' => 'Device sedang digunakan oleh pengguna lain.',
                ], 403);
            }
            $device->status = 'in_use';
        } elseif ($incomingUserId) {
            $device->user_id = $incomingUserId;
            $device->status  = 'in_use';
        } else {
            $device->status = 'online';
        }

        if ($request->filled('wifi_ssid') && $request->filled('wifi_password')) {
            $device->wifi_ssid     = $request->wifi_ssid;
            $device->wifi_password = $request->wifi_password;
        }

        // ── Hapus lawas (MAC duplikat) + simpan, atomik ──────────────────
        DB::transaction(function () use ($macConflicts, $device) {
            foreach ($macConflicts as $old) {
                Log::warning("Device duplikat MAC dihapus: {$old->esp_id} ({$old->mac_esp})");
                $old->delete();
            }
            $device->save();
        });

        return response()->json(['status' => 'ok']);
    }

    public function handleOtaStatus($espId, $payload)
    {
        $data = json_decode($payload, true);

        $device = Device::where('esp_id', $espId)->first();
        if (!$device) return;

        $update = Device_update::where('device_id', $device->id)
            ->where('status', 'pushed')
            ->latest()
            ->first();

        if (!$update) return;

        if ($data['status'] === 'success') {
            $update->update([
                'status'       => 'success',
                'installed_at' => now(),
            ]);

            $device->update([
                'current_firmware_version' => $data['version']
            ]);
        } else {
            $update->update([
                'status'        => 'failed',
                'error_message' => $data['error'] ?? null
            ]);
        }
    }
}