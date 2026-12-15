<?php

namespace App\Support;

use App\Models\Update\Device;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SingleSession
{
    const KEY = 'login_token';
    const ACTIVE_MINUTES = 5; // tanpa aktivitas selama ini = dianggap tidak aktif

    public static function isActive($user): bool
    {
        return $user->active_login_token
            && $user->active_login_at
            && Carbon::parse($user->active_login_at)->gt(now()->subMinutes(self::ACTIVE_MINUTES));
    }

    public static function owns(Request $request, $user): bool
    {
        $token = $request->session()->get(self::KEY);

        return $token && $token === $user->active_login_token;
    }

    /** Ada sesi aktif di tempat lain? (admin dikecualikan) */
    public static function conflict(Request $request, $user): bool
    {
        return $user->role !== 'admin'
            && self::isActive($user)
            && !self::owns($request, $user);
    }

    public static function claim(Request $request, $user): void
    {
        $token = Str::random(40);
        $request->session()->put(self::KEY, $token);

        DB::table('users')->where('id', $user->id)->update([
            'active_login_token' => $token,
            'active_login_at'    => now(),
            'active_login_ip'    => $request->ip(),
            'active_login_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);
    }

    public static function release($user): void
    {
        DB::table('users')->where('id', $user->id)
            ->update(['active_login_token' => null, 'active_login_at' => null]);
    }

    /** Info sesi lain untuk ditampilkan di popup */
    public static function info($user): array
    {
        $agent = (string) $user->active_login_agent;

        return [
            'ip'        => $user->active_login_ip,
            'perangkat' => Str::contains($agent, ['Android', 'iPhone', 'iPad']) ? 'HP/Tablet' : 'Komputer',
            'timbangan' => Device::where('user_id', $user->id)->value('esp_id'),
            'terakhir'  => Carbon::parse($user->active_login_at)->locale('id')->diffForHumans(),
        ];
    }
}