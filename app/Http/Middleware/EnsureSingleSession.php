<?php

namespace App\Http\Middleware;

use App\Support\SingleSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EnsureSingleSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        if (!$user || $user->role === 'admin') {
            return $next($request);
        }

        // Sesi baru tanpa token (misal dari "remember me") boleh masuk
        // hanya jika tidak ada sesi lain yang aktif
        if (!$request->session()->has(SingleSession::KEY) && !SingleSession::isActive($user)) {
            SingleSession::claim($request, $user);

            return $next($request);
        }

        if (!SingleSession::owns($request, $user)) {
            $message = 'Akun Anda login di perangkat lain, jadi sesi di perangkat ini diakhiri.';

            // JANGAN pakai LoginController::logout, itu akan melepas timbangan perangkat baru
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['code' => 'session_replaced', 'message' => $message], 401);
            }

            return redirect()->route('login')->with('error', $message);
        }

        // Heartbeat, paling sering tiap 30 detik
        if (!SingleSession::isActive($user) || now()->diffInSeconds($user->active_login_at, true) > 30) {
            DB::table('users')->where('id', $user->id)->update(['active_login_at' => now()]);
        }

        return $next($request);
    }
}