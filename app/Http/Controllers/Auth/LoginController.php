<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Update\Device;
use App\Models\User;
use App\Support\SingleSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class LoginController extends Controller
{
    public function lupa()
    {
        return view('auth.password.lupa-password');
    }

    public function checkSession(Request $request)
    {
        $data = $request->validate(['username' => 'required|string', 'password' => 'required|string']);

        // validate() hanya mengecek password, tidak me-login-kan
        if (!Auth::validate($data)) {
            return response()->json(['conflict' => false]);
        }

        $user = User::where('username', $data['username'])->first();

        if (!SingleSession::conflict($request, $user)) {
            return response()->json(['conflict' => false]);
        }

        return response()->json(['conflict' => true] + SingleSession::info($user));
    }

    public function store(Request $request)
    {
        // Log::info('Proses Login Dimulai', $request->only('username', 'esp_id'));

        // =========================
        // 1. VALIDASI DASAR
        // =========================
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $target = User::where('username', $request->username)->first();
        // Password baru dicek di sini kalau memang ada sesi lain yang aktif
        if ($target && !$request->boolean('force')
            && SingleSession::conflict($request, $target)
            && Auth::validate($request->only('username', 'password'))) {
            return back()
                ->withErrors(['username' => 'Akun ini sedang login di perangkat lain.'])
                ->withInput($request->except('password'));
        }

        // =========================
        // 2. AUTH USER
        // =========================
        if (!Auth::attempt(
            $request->only('username', 'password'),
            $request->boolean('remember')
        )) {
            Log::warning('Login gagal (password): username/password salah', $request->only('username'));
            return back()->withErrors([
                'password' => 'Username atau password salah!',
            ])->withInput($request->except('password'));
        }

        $user = Auth::user();

        // =========================
        // 3. ADMIN (tidak butuh esp_id)
        // =========================
        if ($user->role === 'admin') {
            $request->session()->regenerate();
            return redirect()->route('admin.view');
        }

        // =========================
        // 4. VALIDASI esp_id (non-admin)
        // Dilakukan manual supaya bisa logout kalau gagal;
        // validate() biasa akan meninggalkan user dalam keadaan login.
        // =========================
        $validator = Validator::make($request->only('esp_id'), [
            'esp_id' => 'required|string|exists:devices,esp_id',
        ], [
            'esp_id.required' => 'Pilih timbangan terlebih dahulu.',
            'esp_id.exists'   => 'Timbangan tidak ditemukan di database.',
        ]);

        if ($validator->fails()) {
            return $this->failLogin($request, 'esp_id', $validator->errors()->first('esp_id'));
        }

        $device = Device::where('esp_id', $request->esp_id)->first();
        if (!$device) {
            return $this->failLogin($request, 'esp_id', 'Timbangan tidak ditemukan di database.');
        }

        // =========================
        // 5. TENTUKAN TUJUAN SEBELUM MENGUNCI DEVICE
        // Format nama: Timbangan-O<nomor> (Order) atau Timbangan-P<nomor> (Package)
        // Angka 0 di posisi tipe dianggap huruf O (Order), karena prefix di
        // beberapa node tertulis "Timbangan-04" dan firmware tidak diubah.
        // Dicek SEBELUM device dikunci, supaya nama salah tidak meninggalkan kunci
        // =========================
        $redirectRoute = null;
        if ($user->role === 'user' && preg_match('/Timbangan-([OP0]?)\d+/', $device->esp_id, $m)) {
            $redirectRoute = $m[1] === 'P' ? 'package.view' : 'order.view';
        }

        if (!$redirectRoute) {
            Log::warning("Login ditolak: esp_id '{$device->esp_id}' / role '{$user->role}' tidak sesuai format Timbangan-O<nomor> / Timbangan-P<nomor>");
            return $this->failLogin($request, 'esp_id', "Nama timbangan '{$device->esp_id}' tidak valid. Harus Timbangan-O<nomor> atau Timbangan-P<nomor>.");
        }

        // =========================
        // 6. LEPAS KUNCI BASI MILIK USER LAIN (> 5 menit tanpa heartbeat)
        // =========================
        if (
            $device->status === 'in_use' &&
            $device->user_id &&
            (int) $device->user_id !== (int) $user->id &&
            Carbon::parse($device->lock_active_at ?? $device->last_seen_at ?? now()->subYear())
                ->lt(now()->subMinutes(15))
        ) {
            Log::info("Resetting device {$device->esp_id}: tidak ada aktivitas operator 15 menit.");
            $device->update(['user_id' => null, 'status' => 'online']);
        }

        // =========================
        // 7. KUNCI DEVICE SECARA ATOMIK
        // Berhasil hanya jika device kosong atau memang milik user ini
        // =========================
        $apiKey = bin2hex(random_bytes(32));

        $locked = Device::where('id', $device->id)
            ->where(function ($q) use ($user) {
                $q->whereNull('user_id')->orWhere('user_id', $user->id);
            })
            ->update([
                'user_id'              => $user->id,
                'status'               => 'in_use',
                'api_key'              => $apiKey,
                'api_key_generated_at' => now(),
                'last_online_at'       => now(),
                'last_seen_at'         => now(),
                'lock_active_at'       => now(),
            ]);

        if (!$locked) {
            return $this->failLogin($request, 'esp_id', 'Timbangan ini sedang digunakan oleh user lain.');
        }

        // =========================
        // 8. LEPAS DEVICE LAMA MILIK USER INI (setelah yang baru berhasil dikunci)
        // =========================
        Device::where('user_id', $user->id)
            ->where('id', '!=', $device->id)
            ->update(['user_id' => null, 'status' => 'online']);

        // =========================
        // 9. SESSION
        // =========================
        session([
            'selected_device' => $device->id,
            'selected_esp_id' => $device->esp_id,
            'device_api_key'  => $apiKey,
        ]);

        $request->session()->regenerate();
        // Log::info("User {$user->username} berhasil login menggunakan {$device->esp_id}");

        SingleSession::claim($request, $user);

        return redirect()->route($redirectRoute);
    }

    /**
     * Gagal login: logout, pastikan tidak ada kunci device tertinggal,
     * lalu kembali ke form dengan pesan yang tampil di view.
     */
    private function failLogin(Request $request, string $field, string $message)
    {
        Log::warning("Login gagal ({$field}): {$message}", $request->only('username', 'esp_id'));
        Auth::logout();

        return back()
            ->withErrors([$field => $message])
            ->withInput($request->except('password'));
    }

    public function logout(Request $request)
    {
        // Lepaskan semua device milik user ini
        // Jangan lepas timbangan kalau akun sudah diambil alih perangkat lain
        $diambilAlih = Auth::check()
            && Auth::user()->active_login_token
            && !SingleSession::owns($request, Auth::user());

        if (Auth::check() && !$diambilAlih) {
            Device::where('user_id', Auth::id())->update([
                'user_id'        => null,
                'status'         => 'online',
                'last_online_at' => now(),
            ]);
            SingleSession::release(Auth::user());
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Cookie::queue(Cookie::forget('last_esp_id'));

        return redirect()->route('login');
    }
}