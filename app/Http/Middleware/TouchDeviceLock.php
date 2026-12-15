<?php

namespace App\Http\Middleware;

use App\Models\Update\Device;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Menandai bahwa operator masih memakai device yang dikuncinya.
 * Dipasang hanya pada route aksi timbang (set-id, preview, tare, simpan),
 * bukan semua request, supaya tab yang terlupa (polling notifikasi, dsb.)
 * tidak menahan kunci selamanya.
 * Menulis paling sering sekali per menit.
 */
class TouchDeviceLock
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            Device::where('user_id', Auth::id())
                ->where('status', 'in_use')
                ->where(function ($q) {
                    $q->whereNull('lock_active_at')
                      ->orWhere('lock_active_at', '<', now()->subMinute());
                })
                ->update(['lock_active_at' => now()]);
        }

        return $next($request);
    }
}