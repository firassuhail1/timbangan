<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Login!</title>
    <!-- <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet" /> -->
    <link href="{{ asset('assets/vendor/plus-jakarta-sans/font.css') }}" rel="stylesheet" />
    <link href="{{ asset('assets/vendor/fontawesome/css/all.min.css') }}" rel="stylesheet" />
    <link rel="shortcut icon" href="{{ asset('assets/images/logo/favicon.png') }}" type="image/png">

    <style>
        /* Reset & Base */
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            font-size: 100%;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: #0f172a;
            color: #fff;
            min-height: 100vh;
            display: grid;
            place-items: center;
            overflow-x: hidden;
        }

        /* Background Effects */
        .background {
            position: fixed;
            inset: 0;
            z-index: -1;
        }

        .noise {
            position: absolute;
            inset: 0;
            background: url('data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22100%22 height=%22100%22><filter id=%22n%22><feTurbulence type=%22fractalNoise%22 baseFrequency=%22.8%22 numOctaves=%224%22 stitchTiles=%22stitch%22/></filter><rect width=%22100%22 height=%22100%22 filter=%22url(%23n)%22 opacity=%220.1%22/></svg>') repeat;
        }

        .grid {
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(255, 255, 255, .02) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, .02) 1px, transparent 1px);
            background-size: 50px 50px;
        }

        .gradient-sphere {
            position: absolute;
            border-radius: 50%;
            filter: blur(120px);
            opacity: 0.5;
        }

        .sphere-1 {
            width: 550px;
            height: 600px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            top: -150px;
            left: -150px;
        }

        .sphere-2 {
            width: 600px;
            height: 550px;
            background: linear-gradient(135deg, #f093fb, #f5576c);
            bottom: -100px;
            right: -100px;
        }

        /* Main Layout */
        .login-wrapper {
            display: flex;
            width: 100%;
            max-width: 1400px;
            min-height: 100vh;
            margin: 0 auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.6);
            border-radius: 28px;
            overflow: hidden;
        }

        /* Left Panel */
        .left-panel {
            flex: 1;
            padding: 3rem 2.5rem;
            background: rgba(15, 15, 26, 0.85);
            backdrop-filter: blur(16px);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 100vh;
        }

        .brand .logo {
            font-size: 4.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            line-height: 1;
        }

        .logo-text {
            font-size: 1.1rem;
            margin-top: 0.5rem;
            opacity: 0.9;
            letter-spacing: 1px;
        }

        .intro-text h1 {
            font-size: 2.1rem;
            margin: 2rem 0 1rem;
            line-height: 1.3;
        }

        .intro-text p {
            font-size: 1rem;
            opacity: 0.8;
            line-height: 1.7;
        }

        .features {
            margin: 3rem 0;
        }

        .feature {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin: 2rem 0;
            font-size: 1.15rem;
        }

        .feature-icon {
            width: 56px;
            height: 56px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 14px;
            display: grid;
            place-items: center;
            font-size: 1.5rem;
            flex-shrink: 0;
        }

        .footer {
            font-size: 0.9rem;
            opacity: 0.7;
        }

        /* Right Panel - Form */
        .right-panel {
            flex: 1;
            background: rgba(20, 20, 40, 0.92);
            backdrop-filter: blur(16px);
            display: grid;
            place-items: center;
            padding: 2rem;
            min-height: 100vh;
        }

        .remember-me input[type="checkbox"] {
            vertical-align: middle;
            margin-top: -7px;
            /* angkat dikit biar sejajar */
        }

        .remember-me {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .forgot-password {
            display: flex;
            align-items: center;
        }

        .login-container {
            width: 100%;
            max-width: 500px;
            padding: 2.5rem;
            background: rgba(30, 30, 50, 0.4);
            border-radius: 20px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.05);
        }

        .login-header h2 {
            font-size: 2.4rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            text-align: center;
        }

        .login-header p {
            text-align: center;
            opacity: 0.8;
            margin-bottom: 2.5rem;
        }

        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .input-with-icon {
            position: relative;
            margin-bottom: 1rem;
        }

        .input-field {
            width: 100%;
            padding: 1rem 1rem 1rem 3rem;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            color: #fff;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .input-field:focus {
            outline: none;
            background: rgba(255, 255, 255, 0.15);
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.2);
        }

        .form-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            opacity: 0.7;
            font-size: 1.1rem;
        }

        .password-toggle {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #ccc;
            cursor: pointer;
            font-size: 1.1rem;
        }

        .form-extras {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 1.5rem 0;
            width: 100%;
            flex-wrap: nowrap;
        }

        .login-button {
            width: 100%;
            padding: 1.1rem;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border: none;
            border-radius: 12px;
            color: white;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .login-button:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }

        .signup-link {
            text-align: center;
            margin-top: 1.5rem;
            font-size: 0.95rem;
            opacity: 0.8;
        }

        .signup-link a {
            color: #a8a8ff;
            text-decoration: none;
        }

        /* RESPONSIVE - INI YANG PALING PENTING */
        @media (max-width: 1024px) {
            .login-wrapper {
                flex-direction: row;
                /* Tetap 2 kolom di tablet */
                min-height: 100vh;
            }

            .left-panel,
            .right-panel {
                padding: 2.5rem 2rem;
            }

            .brand .logo {
                font-size: 3.8rem;
            }

            .intro-text h1 {
                font-size: 1.9rem;
            }

            .login-header h2 {
                font-size: 2.1rem;
            }
        }

        @media (max-width: 768px) {
            .login-wrapper {
                flex-direction: column;
                border-radius: 0;
                min-height: 100vh;
            }

            .left-panel {
                border-radius: 0;
                padding: 3rem 2rem;
                text-align: center;
                min-height: auto;
            }

            .right-panel {
                border-radius: 0;
                padding: 2rem;
            }

            .brand .logo {
                font-size: 3.5rem;
            }

            .login-container {
                padding: 2rem;
            }
        }

        @media (max-width: 480px) {

            .left-panel,
            .right-panel {
                padding: 2rem 1.5rem;
            }

            .form-extras {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.8rem;
            }

            .forgot-password {
                margin-top: 0 !important;
            }
        }

        /* Animasi Fade In */
        .fade-in {
            opacity: 0;
            transform: translateY(30px);
            animation: fadeInUp 0.8s forwards;
        }

        .fade-in-1 {
            animation-delay: 0.2s;
        }

        .fade-in-2 {
            animation-delay: 0.4s;
        }

        .fade-in-3 {
            animation-delay: 0.6s;
        }

        .fade-in-4 {
            animation-delay: 0.8s;
        }

        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: none;
            }
        }

        .select-arrow {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            opacity: 0.7;
            font-size: 1rem;
            pointer-events: none;
            /* biar tidak ganggu klik */
            transition: transform 0.3s ease;
        }

        /* ===== Dropdown timbangan (custom) ===== */
        .dd-trigger {
            display: flex;
            align-items: center;
            width: 100%;
            text-align: left;
            cursor: pointer;
            font-family: inherit;
            padding-right: 3rem;
        }

        .dd-trigger .dd-label {
            flex: 1;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .dd-trigger .dd-label.placeholder {
            opacity: .55;
        }

        .dd.open .dd-trigger {
            background: rgba(255, 255, 255, 0.15);
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.2);
        }

        .dd.open .select-arrow {
            transform: translateY(-50%) rotate(180deg);
        }

        .dd-panel {
            display: none;
            position: fixed;
            z-index: 9999;
            background: rgba(22, 22, 44, 0.98);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 14px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.55);
            overflow: hidden;
        }

        .dd-panel.show {
            display: flex;
            flex-direction: column;
            animation: ddIn .15s ease-out;
        }

        @keyframes ddIn {
            from {
                opacity: 0;
                transform: translateY(-6px);
            }

            to {
                opacity: 1;
                transform: none;
            }
        }

        .dd-search {
            display: block;
            flex-shrink: 0;
            padding: 10px 10px 6px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }

        .dd-search input {
            width: 100%;
            padding: .6rem .9rem;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            color: #fff;
            font: inherit;
            font-size: .9rem;
        }

        .dd-search input:focus {
            outline: none;
            border-color: #667eea;
        }

        .dd-list {
            list-style: none;
            margin: 0;
            padding: 6px;
            flex: 1;
            min-height: 0;
            /* tinggi maksimal dihitung lewat JS sesuai sisa layar */
            overflow-y: auto;
            overscroll-behavior: contain;
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, .25) transparent;
        }

        .dd-list::-webkit-scrollbar {
            width: 6px;
        }

        .dd-list::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, .25);
            border-radius: 6px;
        }

        .dd-item {
            display: flex;
            align-items: center;
            gap: .75rem;
            padding: .65rem .75rem;
            border-radius: 10px;
            cursor: pointer;
            transition: background .15s;
        }

        .dd-item:hover {
            background: rgba(255, 255, 255, 0.08);
        }

        .dd-item.selected {
            background: rgba(102, 126, 234, 0.22);
        }

        .dd-item.disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .dd-item.disabled:hover {
            background: transparent;
        }

        .dd-dot {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            flex-shrink: 0;
            background: #64748b;
        }

        .dd-dot.online {
            background: #34d399;
            box-shadow: 0 0 8px rgba(52, 211, 153, .7);
        }

        .dd-dot.in_use {
            background: #fbbf24;
        }

        .dd-dot.offline {
            background: #f87171;
        }

        .dd-name {
            flex: 1;
            min-width: 0;
            font-weight: 600;
            font-size: .95rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .dd-name small {
            display: block;
            font-weight: 400;
            opacity: .6;
            font-size: .75rem;
        }

        .dd-badge {
            font-size: .68rem;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 999px;
            flex-shrink: 0;
        }

        .dd-badge.online {
            background: rgba(52, 211, 153, .15);
            color: #34d399;
        }

        .dd-badge.mine {
            background: rgba(102, 126, 234, .25);
            color: #a8b4ff;
        }

        .dd-badge.in_use {
            background: rgba(251, 191, 36, .15);
            color: #fbbf24;
        }

        .dd-badge.offline {
            background: rgba(248, 113, 113, .15);
            color: #f87171;
        }

        .dd-empty {
            padding: 1rem;
            text-align: center;
            opacity: .6;
            font-size: .9rem;
        }
        /* ===== Pesan error ===== */
        .text-danger {
            color: #f87171;
            display: block;
            margin: -.5rem 0 1rem;
            font-size: .85rem;
        }

        .alert-error {
            background: rgba(248, 113, 113, .15);
            color: #fca5a5;
            border: 1px solid rgba(248, 113, 113, .4);
            padding: .8rem 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            font-size: .9rem;
        }
        .login-button:disabled {
            opacity: .45;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .login-button:disabled:hover {
            transform: none;
            box-shadow: none;
        }

        .login-hint {
            display: none;
            text-align: center;
            margin-top: .75rem;
            font-size: .85rem;
            color: #fbbf24;
        }

        .login-hint.show {
            display: block;
        }
    </style>
</head>

<body>

    <div class="background">
        <div class="noise"></div>
        <div class="grid"></div>
        <div class="gradient-sphere sphere-1"></div>
        <div class="gradient-sphere sphere-2"></div>
    </div>

    <div class="login-wrapper">
        <!-- LEFT PANEL -->
        <div class="left-panel">
            <div class="brand fade-in fade-in-1">
                <div class="logo">KMJ</div>
                <div class="logo-text">#duniakanindomakmurjaya</div>
            </div>

            <div class="intro-text fade-in fade-in-2">
                <h1>PT. Kanindo Makmur Jaya</h1>
                <p>Jl. Raya Jepara - Kudus, Pendosawalan, Kec. Kalinyamatan,<br>Kabupaten Jepara, Jawa Tengah 59462</p>
            </div>

            <div class="features fade-in fade-in-3">
                <div class="feature">
                    <div class="feature-icon">
                        <i class="fa-solid fa-users-gear"></i>
                    </div>
                    <div class="feature-text">Perusahaan Tas Merk Ternama</div>
                </div>
            </div>

            <div class="footer fade-in fade-in-4">
                <span>© <?= date('Y') ?> . All rights reserved.</span>
            </div>
        </div>

        <!-- RIGHT PANEL - FORM -->
        <div class="right-panel">
            <div class="login-container fade-in fade-in-3">
                <div class="login-header">
                    <h2>Selamat Datang!</h2>
                    <p>Silahkan masukkan username dan password anda!</p>
                </div>

                <form action="{{ route('login.store') }}" method="POST">
                    @csrf

                    @if (session('error'))
                        <div class="alert-error">{{ session('error') }}</div>
                    @endif

                    <div class="form-group">
                        <label for="username">Username</label>
                        <div class="input-with-icon">
                            <input type="text" name="username" id="username" class="input-field"
                                value="{{ old('username') ?: Cookie::get('username') ?? '' }}" placeholder="Username"
                                required />
                            <i class="fa-regular fa-user form-icon"></i>
                        </div>
                        @error('username')
                            <small class="text-danger">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="input-with-icon">
                            <input type="password" name="password" id="password" class="input-field"
                                placeholder="Enter your password" required />
                            <i class="fa-solid fa-lock form-icon"></i>
                            <button type="button" class="password-toggle" onclick="togglePassword()">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                        @error('password')
                            <small class="text-danger">{{ $message }}</small>
                        @enderror
                    </div>

                    @php
                        $selectedEsp = $autoSelectedEspId ?? null;

                        // Data awal device untuk dropdown (sama dengan logika lama:
                        // device "in_use" milik orang lain tidak bisa dipilih)
                        $devicesInit = collect($availableDevices)
                            ->map(function ($d) use ($selectedEsp) {
                                return [
                                    'esp_id' => $d->esp_id,
                                    'name' => $d->name ?: $d->esp_id,
                                    'status' => $d->status,
                                    'is_mine' => $d->esp_id === $selectedEsp,
                                ];
                            })
                            ->values();
                    @endphp

                    <div class="form-group">
                        <label>Pilih Timbangan (ESP)</label>
                        <div class="input-with-icon dd" id="espDropdown">
                            <input type="hidden" name="esp_id" id="esp_id"
                                value="{{ old('esp_id', $selectedEsp ?? '') }}">

                            <button type="button" class="input-field dd-trigger" id="ddTrigger"
                                aria-haspopup="listbox" aria-expanded="false">
                                <span class="dd-label placeholder" id="ddLabel">Pilih timbangan...</span>
                            </button>

                            <i class="fa-solid fa-scale-balanced form-icon"></i>
                            <i class="fa-solid fa-chevron-down select-arrow"></i>

                            <div class="dd-panel" id="ddPanel">
                                <div class="dd-search" id="ddSearchWrap">
                                    <input type="text" id="ddSearch" placeholder="Cari timbangan..."
                                        autocomplete="off">
                                </div>
                                <ul class="dd-list" id="ddList" role="listbox"></ul>
                            </div>
                        </div>
                        @error('esp_id')
                            <small class="text-danger">{{ $message }}</small>
                        @enderror
                    </div>
                    <input type="hidden" name="esp_id_final" id="esp_id_final">

                    <div class="form-extras">
                        <div class="remember-me">
                            <input type="checkbox" name="remember" id="remember" checked />
                            <label for="remember">Remember me</label>
                        </div>
                        {{-- <div class="forgot-password">
                            <a href="#">Forgot password?</a>
                        </div> --}}
                    </div>

                    <button type="submit" class="login-button" id="loginBtn"
                        {{ old('esp_id', $selectedEsp ?? '') ? '' : 'disabled' }}>Sign In</button>
                    <div class="login-hint" id="loginHint">Pilih timbangan terlebih dahulu.</div>

                    {{-- <div class="signup-link">
                        Don't have an account? <a href="#">Create account</a>
                    </div> --}}
                </form>
            </div>
        </div>
    </div>

    <script>
        window.addEventListener('pageshow', (e) => {
            const nav = performance.getEntriesByType('navigation')[0];
            if (e.persisted || nav?.type === 'back_forward') {
                location.reload();
            }
        });

        document.addEventListener('DOMContentLoaded', async () => {
            // Pastikan ini dipanggil setelah user login dan halaman dashboard terbuka
            async function initSanctum() {
                await fetch('/sanctum/csrf-cookie', {
                    credentials: 'include'
                });

                function getCookie(name) {
                    let value = "; " + document.cookie;
                    let parts = value.split("; " + name + "=");
                    if (parts.length === 2) return parts.pop().split(";").shift();
                }

                // Override fetch agar selalu sertakan token
                const originalFetch = window.fetch;
                window.fetch = function(url, options = {}) {
                    options.credentials = 'include';
                    options.headers = {
                        ...(options.headers || {}),
                        'X-XSRF-TOKEN': getCookie('XSRF-TOKEN'),
                        'Accept': 'application/json'
                    };
                    return originalFetch(url, options);
                };
            }

            await initSanctum();
        });

        function togglePassword() {
            const input = document.getElementById('password');
            const icon = document.querySelector('.password-toggle i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const root       = document.getElementById('espDropdown');
            const trigger    = document.getElementById('ddTrigger');
            const labelEl    = document.getElementById('ddLabel');
            const panel      = document.getElementById('ddPanel');
            const listEl     = document.getElementById('ddList');
            const searchWrap = document.getElementById('ddSearchWrap');
            const searchEl   = document.getElementById('ddSearch');
            const hiddenEl   = document.getElementById('esp_id');
            const usernameEl = document.getElementById('username');
            const loginBtn   = document.getElementById('loginBtn');
            const loginHint  = document.getElementById('loginHint');
            const formEl     = root.closest('form');
            let requiresDevice = true; // admin tidak wajib pilih timbangan (lihat catatan admin)

            const RESERVE_BOTTOM = 80; // sisakan ruang untuk taskbar / bar mengambang
            const MARGIN = 12;

            // Pindahkan panel ke <body> supaya tidak terpotong container (overflow / backdrop-filter)
            document.body.appendChild(panel);

            // Data awal dari server
            let devices = @json($devicesInit);

            // Hasil fetch yang ditahan selama dropdown sedang terbuka
            let pendingRefresh = null;

            const isOpen = () => root.classList.contains('open');
            const viewH = () => (window.visualViewport ? window.visualViewport.height : window.innerHeight);
            const isDisabled = (d) => d.status === 'in_use' && !d.is_mine;
            const statusText = (d) =>
                d.status === 'in_use' ? (d.is_mine ? 'Dipakai Anda' : 'Sedang dipakai') :
                d.status === 'online' ? 'Online' : 'Offline';
            const badgeClass = (d) =>
                d.status === 'in_use' ? (d.is_mine ? 'mine' : 'in_use') : d.status;

            function updateLabel() {
                const sel = devices.find(d => d.esp_id === hiddenEl.value);
                labelEl.textContent = sel ? sel.name : 'Pilih timbangan...';
                labelEl.classList.toggle('placeholder', !sel);

                const blocked = requiresDevice && !hiddenEl.value;
                loginBtn.disabled = blocked;
                loginHint.classList.toggle('show', blocked && usernameEl.value.trim() !== '');
            }

            function render() {
                const q = searchEl.value.trim().toLowerCase();
                const rows = devices.filter(d =>
                    !q || d.name.toLowerCase().includes(q) || d.esp_id.toLowerCase().includes(q));

                listEl.innerHTML = '';

                if (!rows.length) {
                    const li = document.createElement('li');
                    li.className = 'dd-empty';
                    li.textContent = devices.length ? 'Tidak ditemukan' : 'Belum ada timbangan';
                    listEl.appendChild(li);
                    return;
                }

                rows.forEach(d => {
                    const li = document.createElement('li');
                    li.className = 'dd-item' +
                        (d.esp_id === hiddenEl.value ? ' selected' : '') +
                        (isDisabled(d) ? ' disabled' : '');
                    li.setAttribute('role', 'option');

                    const dot = document.createElement('span');
                    dot.className = 'dd-dot ' + d.status;

                    const name = document.createElement('span');
                    name.className = 'dd-name';
                    name.textContent = d.name;
                    if (d.name !== d.esp_id) {
                        const sm = document.createElement('small');
                        sm.textContent = d.esp_id;
                        name.appendChild(sm);
                    }

                    const badge = document.createElement('span');
                    badge.className = 'dd-badge ' + badgeClass(d);
                    badge.textContent = statusText(d);

                    li.append(dot, name, badge);

                    if (!isDisabled(d)) {
                        li.addEventListener('click', () => {
                            hiddenEl.value = d.esp_id;
                            updateLabel();
                            close();
                        });
                    }
                    listEl.appendChild(li);
                });
            }

            function position() {
                const r = trigger.getBoundingClientRect();
                const H = viewH();
                const spaceBelow = H - r.bottom - RESERVE_BOTTOM;
                const spaceAbove = r.top - MARGIN;
                const searchH = searchWrap.offsetHeight || 52;
                const openUp = spaceBelow < 240 && spaceAbove > spaceBelow;
                const avail = (openUp ? spaceAbove : spaceBelow) - 8;

                panel.style.left = r.left + 'px';
                panel.style.width = r.width + 'px';
                if (openUp) {
                    panel.style.top = 'auto';
                    panel.style.bottom = (window.innerHeight - r.top + 8) + 'px';
                } else {
                    panel.style.bottom = 'auto';
                    panel.style.top = (r.bottom + 8) + 'px';
                }
                listEl.style.maxHeight = Math.max(120, Math.min(avail - searchH, 330)) + 'px';
            }

            function open() {
                root.classList.add('open');
                trigger.setAttribute('aria-expanded', 'true');
                searchEl.value = '';
                render();
                panel.classList.add('show');
                position();

                // Di HP jangan autofokus, supaya keyboard tidak menutupi daftar
                if (!window.matchMedia('(pointer: coarse)').matches) {
                    searchEl.focus({ preventScroll: true });
                }
                const sel = listEl.querySelector('.selected');
                if (sel) sel.scrollIntoView({ block: 'nearest' });
            }

            function close() {
                root.classList.remove('open');
                panel.classList.remove('show');
                trigger.setAttribute('aria-expanded', 'false');
                if (pendingRefresh) {
                    applyDevices(pendingRefresh);
                    pendingRefresh = null;
                }
            }

            trigger.addEventListener('click', () => (isOpen() ? close() : open()));
            searchEl.addEventListener('input', render);
            searchEl.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const first = listEl.querySelector('.dd-item:not(.disabled)');
                    if (first) first.click();
                }
            });
            document.addEventListener('click', (e) => {
                if (!root.contains(e.target) && !panel.contains(e.target)) close();
            });
            window.addEventListener('resize', () => { if (isOpen()) position(); });
            window.addEventListener('scroll', () => { if (isOpen()) position(); }, true);
            if (window.visualViewport) {
                window.visualViewport.addEventListener('resize', () => { if (isOpen()) position(); });
            }
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') close();
            });

            function applyDevices(list) {
                devices = list;

                // Pertahankan pilihan user. Kalau belum ada / sudah tidak valid,
                // pakai device milik user sendiri (sama seperti logika lama)
                const stillValid = devices.some(d => d.esp_id === hiddenEl.value && !isDisabled(d));
                if (!stillValid) {
                    const mine = devices.find(d => d.is_mine);
                    hiddenEl.value = mine ? mine.esp_id : '';
                }

                updateLabel();
                if (isOpen()) render();
            }

            async function fetchDevices() {
                const username = usernameEl.value.trim();
                if (!username) return;

                try {
                    const res = await fetch(`/devices/list?username=${encodeURIComponent(username)}`);
                    if (!res.ok) {
                        console.warn('Gagal fetch devices:', res.status);
                        return;
                    }

                    requiresDevice = res.headers.get('X-Requires-Device') !== '0';
                    updateLabel();

                    const data = await res.json();
                    const list = data.map(d => ({
                        esp_id: d.esp_id,
                        name: d.name || d.esp_id,
                        status: d.status,
                        is_mine: !!d.is_mine,
                    }));

                    // Jangan ganggu user yang sedang memilih → tunda sampai dropdown ditutup
                    if (isOpen()) {
                        pendingRefresh = list;
                    } else {
                        applyDevices(list);
                    }
                } catch (err) {
                    console.error('Error fetch devices:', err);
                }
            }

            // 1. Tampilkan data awal dari server, lalu sinkronkan dengan API
            updateLabel();
            fetchDevices();
            setInterval(fetchDevices, 10000);

            // 2. Jalankan lagi saat username blur (user ganti username)
            usernameEl.addEventListener('blur', fetchDevices);
            usernameEl.addEventListener('change', fetchDevices);

            // Username berubah: anggap wajib pilih timbangan dulu (default aman),
            // lalu cek ke server setelah user berhenti mengetik
            let usernameTimer;
            usernameEl.addEventListener('input', () => {
                requiresDevice = true;
                updateLabel();
                clearTimeout(usernameTimer);
                usernameTimer = setTimeout(fetchDevices, 400);
            });

            formEl.addEventListener('submit', (e) => {
                if (requiresDevice && !hiddenEl.value) {
                    e.preventDefault();
                    updateLabel();
                }
            });
        });
    </script>
    <script src="{{ asset('assets/js/sweetalert2/sweetalert2.all.min.js') }}"></script>
    <script src="{{ asset('auth/js/login-conflict.js') }}"></script>
</body>

</html>
</document_content>