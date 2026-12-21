<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Masuk | SIDATEX BPS Provinsi Riau</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        /* =========================================
           1. BACKGROUND, OVERLAY & HEADER (DIPERTAHANKAN PERSIS)
           ========================================= */
        body.login-body {
            margin: 0;
            padding: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            font-family: var(--sdx-font-sans, 'Open Sans', sans-serif);
            position: relative;
        }

        .video-background {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            object-fit: cover;
            z-index: -2;
        }

        .video-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background-color: rgba(0, 0, 0, 0.45);
            z-index: -1;
        }

        .login-page {
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            position: relative;
            z-index: 1;
            padding-top: 80px;
            background-color: transparent !important;
            background-image: none !important;
        }

        .login-header {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem 4rem;
            box-sizing: border-box;
            z-index: 10;
            background: linear-gradient(to bottom, rgba(0,0,0,0.8) 0%, rgba(0,0,0,0) 100%);
        }

        .login-brand {
            display: flex;
            align-items: center;
            text-decoration: none;
            transition: transform 0.3s ease;
        }

        .login-brand:hover {
            transform: scale(1.02);
        }

        .login-bps-logo {
            height: 50px;
            width: auto;
            filter: drop-shadow(0 4px 6px rgba(0,0,0,0.5));
        }

        .login-brand-divider {
            width: 1.5px;
            height: 42px;
            background-color: rgba(255, 255, 255, 0.3);
            margin: 0 1.2rem;
        }

        .login-brand-copy {
            display: flex;
            flex-direction: column;
        }

        .login-brand-copy strong {
            font-family: var(--sdx-font-display, 'Roboto', sans-serif);
            color: #ffffff;
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: 0.05em;
            text-shadow: 0 2px 4px rgba(0,0,0,0.6);
            line-height: 1.1;
        }

        .login-brand-copy span {
            color: #e2e8f0;
            font-size: 0.85rem;
            font-weight: 400;
            letter-spacing: 0.02em;
            text-shadow: 0 1px 3px rgba(0,0,0,0.6);
        }

        .login-header-caption {
            color: #ffffff;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 0.5rem 1.2rem;
            border-radius: 2rem;
            background-color: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            white-space: nowrap;
        }

        .login-page-caption {
            color: rgba(255, 255, 255, 0.78);
            text-align: center;
            font-size: 0.8rem;
            margin-top: auto;
            padding-bottom: 1.35rem;
        }

        /* =========================================
           2. REDESAIN CARD / FORM LOGIN SAJA
           ========================================= */
        .login-panel {
            position: relative;
            overflow: hidden;
            background: rgba(255, 255, 255, 0.97);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(255, 255, 255, 0.85);
            border-radius: 1.25rem;
            box-shadow: 0 24px 60px -12px rgba(15, 23, 42, 0.42), 0 4px 16px rgba(15, 23, 42, 0.14);
            padding: 2.35rem 2.25rem 2.1rem;
            width: 100%;
            max-width: 440px;
            box-sizing: border-box;
            margin: 1.5rem 1rem;
        }

        .login-panel::before {
            content: '';
            position: absolute;
            inset: 0 0 auto 0;
            height: 4px;
            background: linear-gradient(90deg, #017a87 0%, #1d4ed8 52%, #f79039 100%);
        }

        .login-panel-heading {
            text-align: center;
            margin-bottom: 1.65rem;
        }

        .login-panel-emblem {
            width: 52px;
            height: 52px;
            margin: 0 auto 0.85rem;
            border-radius: 14px;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 8px;
            box-shadow: 0 4px 12px rgba(29, 78, 216, 0.08);
        }

        .login-panel-emblem img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .login-kicker {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.72rem;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            margin-bottom: 0.6rem;
            text-transform: uppercase;
        }

        .login-panel-heading h1 {
            font-family: var(--sdx-font-display, 'Roboto', sans-serif);
            font-size: 1.5rem;
            font-weight: 800;
            color: #0f1e3d;
            margin: 0 0 0.35rem 0;
            letter-spacing: -0.025em;
            line-height: 1.2;
        }

        .login-panel-heading p {
            color: #64748b;
            font-size: 0.85rem;
            margin: 0;
            line-height: 1.5;
        }

        .login-alert {
            display: flex;
            align-items: flex-start;
            gap: 0.65rem;
            margin-bottom: 1.25rem;
            padding: 0.85rem 0.95rem;
            border-radius: 0.75rem;
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-left: 4px solid #dc2626;
            color: #991b1b;
            font-size: 0.82rem;
            line-height: 1.45;
        }

        .login-alert svg {
            flex-shrink: 0;
            margin-top: 1px;
            color: #dc2626;
        }

        .login-alert strong {
            display: block;
            font-weight: 700;
            margin-bottom: 0.15rem;
        }

        .login-alert ul {
            margin: 0;
            padding-left: 1rem;
        }

        .login-form {
            display: flex;
            flex-direction: column;
            gap: 1.1rem;
        }

        .login-field {
            display: flex;
            flex-direction: column;
            gap: 0.38rem;
        }

        .login-field label {
            font-weight: 700;
            color: #334155;
            font-size: 0.8rem;
            letter-spacing: 0.01em;
        }

        .login-input-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }

        .login-input-icon {
            position: absolute;
            left: 0.9rem;
            color: #64748b;
            pointer-events: none;
            display: inline-flex;
            transition: color 0.15s ease;
        }

        .login-field input {
            width: 100%;
            min-height: 46px;
            padding: 0.7rem 2.75rem 0.7rem 2.65rem;
            border-radius: 0.7rem;
            background-color: #f8fafc;
            border: 1.5px solid #cbd5e1;
            font-size: max(1rem, 0.92rem);
            color: #0f172a;
            box-sizing: border-box;
            transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
        }

        .login-field input::placeholder {
            color: #94a3b8;
            font-size: 0.86rem;
        }

        .login-field input:hover {
            border-color: #94a3b8;
        }

        .login-field input:focus {
            outline: none;
            border-color: #1d4ed8;
            box-shadow: 0 0 0 3.5px rgba(29, 78, 216, 0.15);
            background-color: #ffffff;
        }

        .login-input-wrap:focus-within .login-input-icon {
            color: #1d4ed8;
        }

        :is(.login-field input:user-invalid, .login-field input.sdx-user-invalid, .login-field input[aria-invalid="true"]) {
            border-color: #dc2626;
            background-color: #fef2f2;
        }

        .login-pwd-toggle {
            position: absolute;
            right: 0.5rem;
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 0.5rem;
            background: transparent;
            color: #64748b;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .login-pwd-toggle:hover {
            background: #e2e8f0;
            color: #0f1e3d;
        }

        .login-field-error {
            margin: 0.1rem 0 0;
            color: #dc2626;
            font-size: 0.76rem;
            font-weight: 600;
        }

        .login-submit {
            width: 100%;
            min-height: 48px;
            padding: 0.8rem 1.25rem;
            border-radius: 0.7rem;
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 100%);
            color: #ffffff;
            font-weight: 700;
            font-size: 0.94rem;
            border: none;
            cursor: pointer;
            margin-top: 0.35rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            box-shadow: 0 8px 18px -4px rgba(29, 78, 216, 0.4);
            transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
        }

        .login-submit:hover:not(:disabled) {
            filter: brightness(1.06);
            box-shadow: 0 10px 22px -4px rgba(29, 78, 216, 0.48);
        }

        .login-submit:active:not(:disabled) {
            transform: translateY(1px);
        }

        .login-submit:disabled {
            opacity: 0.78;
            cursor: wait;
        }

        .login-spinner {
            display: none;
            width: 17px;
            height: 17px;
            border: 2.2px solid rgba(255, 255, 255, 0.35);
            border-top-color: #ffffff;
            border-radius: 50%;
            animation: loginSpin 0.75s linear infinite;
        }

        .login-submit.is-loading .login-spinner {
            display: inline-block;
        }

        .login-submit.is-loading .login-submit-icon {
            display: none;
        }

        @keyframes loginSpin {
            to { transform: rotate(360deg); }
        }

        .login-help-box {
            margin-top: 1.35rem;
            padding-top: 1rem;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            color: #64748b;
            font-size: 0.75rem;
            text-align: center;
            line-height: 1.45;
        }

        .login-help-box svg {
            flex-shrink: 0;
            color: #0284c7;
        }

        /* =========================================
           3. MEDIA QUERIES RESPONSIVE MOBILE
           ========================================= */
        @media (max-width: 768px) {
            .login-header {
                padding: 1rem 1.5rem;
                flex-direction: column;
                gap: 0.85rem;
            }

            .login-brand-divider {
                height: 35px;
                margin: 0 0.8rem;
            }

            .login-bps-logo {
                height: 40px;
            }

            .login-brand-copy strong {
                font-size: 1.25rem;
            }

            .login-brand-copy span {
                font-size: 0.75rem;
            }

            .login-header-caption {
                font-size: 0.75rem;
                padding: 0.4rem 1rem;
            }

            .login-page {
                padding-top: 122px;
            }

            .login-panel {
                padding: 1.75rem 1.35rem 1.55rem;
                margin: 0.85rem 1rem 1rem;
                border-radius: 1.1rem;
            }

            .login-panel-emblem {
                width: 44px;
                height: 44px;
                margin-bottom: 0.65rem;
            }

            .login-panel-heading {
                margin-bottom: 1.25rem;
            }

            .login-panel-heading h1 {
                font-size: 1.3rem;
            }
        }
    </style>
</head>
<body class="login-body">

    <!-- BACKGROUND VIDEO & OVERLAY DIPERTAHANKAN PERSIS -->
    <video autoplay loop muted playsinline class="video-background">
        <source src="{{ asset('videos/video-kantor.mp4') }}" type="video/mp4">
        Maaf, browser Anda tidak mendukung pemutaran video latar belakang.
    </video>
    <div class="video-overlay"></div>

    <!-- Header -->
    <header class="login-header">
        <a href="{{ route('login') }}" class="login-brand" aria-label="SIDATEX BPS Provinsi Riau">
            <img src="{{ asset('images/bps.png') }}" alt="Logo BPS" class="login-bps-logo">
            <span class="login-brand-divider" aria-hidden="true"></span>
            <span class="login-brand-copy">
                <strong>SIDATEX</strong>
                <span>Sistem Informasi Data Ekspor-Impor</span>
            </span>
        </a>
        <span class="login-header-caption">BPS PROVINSI RIAU</span>
    </header>

    <main class="login-page">
        <section class="login-panel" aria-labelledby="loginHeading">
            <div class="login-panel-heading">
                <div class="login-panel-emblem" aria-hidden="true">
                    <img src="{{ asset('images/bps.png') }}" alt="">
                </div>
                <span class="login-kicker">Portal Internal Statistik</span>
                <h1 id="loginHeading">Selamat Datang di SIDATEX</h1>
                <p>Sistem Informasi Data Ekspor-Impor BPS Provinsi Riau</p>
            </div>

            @if ($errors->any())
                <div class="login-alert" role="alert" aria-live="polite">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <div>
                        <strong>Login belum berhasil</strong>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <form action="{{ route('login.process') }}" method="POST" class="login-form" id="sidatexLoginForm" data-sdx-validate>
                @csrf

                <div class="login-field">
                    <label for="username">Username</label>
                    <div class="login-input-wrap">
                        <span class="login-input-icon" aria-hidden="true">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        </span>
                        <input
                            id="username"
                            name="username"
                            type="text"
                            value="{{ old('username') }}"
                            placeholder="Masukkan username akun Anda"
                            autocomplete="username"
                            autocorrect="off"
                            autocapitalize="none"
                            spellcheck="false"
                            enterkeyhint="next"
                            required
                            autofocus
                            @error('username') aria-invalid="true" aria-describedby="usernameError" @enderror
                        >
                    </div>
                    @error('username')
                        <p class="login-field-error" id="usernameError">{{ $message }}</p>
                    @enderror
                </div>

                <div class="login-field">
                    <label for="password">Password</label>
                    <div class="login-input-wrap">
                        <span class="login-input-icon" aria-hidden="true">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                        </span>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            placeholder="Masukkan kata sandi"
                            autocomplete="current-password"
                            enterkeyhint="done"
                            required
                            @error('password') aria-invalid="true" aria-describedby="passwordError" @enderror
                        >
                        <button
                            type="button"
                            class="login-pwd-toggle"
                            id="togglePasswordBtn"
                            aria-pressed="false"
                            aria-label="Tampilkan kata sandi"
                        >
                            <svg id="eyeIconShow" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg id="eyeIconHide" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;" aria-hidden="true">
                                <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path>
                                <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"></path>
                                <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"></path>
                                <line x1="2" y1="2" x2="22" y2="22"></line>
                            </svg>
                        </button>
                    </div>
                    @error('password')
                        <p class="login-field-error" id="passwordError">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="login-submit" id="loginSubmitBtn">
                    <span class="login-spinner" aria-hidden="true"></span>
                    <svg class="login-submit-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                        <polyline points="10 17 15 12 10 7"></polyline>
                        <line x1="15" y1="12" x2="3" y2="12"></line>
                    </svg>
                    <span id="loginSubmitText">Masuk ke Dashboard</span>
                </button>
            </form>

            <div class="login-help-box">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
                <span>Gunakan akun SIDATEX resmi yang terdaftar di BPS Provinsi Riau.</span>
            </div>
        </section>

        <p class="login-page-caption">Sistem Informasi Data Ekspor-Impor - BPS Provinsi Riau</p>
    </main>

    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            const pwdInput = document.getElementById('password');
            const toggleBtn = document.getElementById('togglePasswordBtn');
            const eyeShow = document.getElementById('eyeIconShow');
            const eyeHide = document.getElementById('eyeIconHide');
            const form = document.getElementById('sidatexLoginForm');
            const submitBtn = document.getElementById('loginSubmitBtn');
            const submitText = document.getElementById('loginSubmitText');

            if (toggleBtn && pwdInput) {
                toggleBtn.addEventListener('click', function () {
                    const reveal = pwdInput.type === 'password';
                    pwdInput.type = reveal ? 'text' : 'password';
                    toggleBtn.setAttribute('aria-pressed', String(reveal));
                    toggleBtn.setAttribute('aria-label', reveal ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
                    if (eyeShow) eyeShow.style.display = reveal ? 'none' : 'inline';
                    if (eyeHide) eyeHide.style.display = reveal ? 'inline' : 'none';
                });
            }

            if (form && submitBtn) {
                form.addEventListener('submit', function () {
                    if (!form.checkValidity()) return;
                    submitBtn.disabled = true;
                    submitBtn.classList.add('is-loading');
                    if (submitText) submitText.textContent = 'Memverifikasi...';
                    window.SidatexUI?.showLoading(
                        'Memverifikasi Akun SIDATEX...',
                        'Sedang memeriksa kredensial dan menyiapkan sesi kerja Anda.'
                    );
                });
            }

            window.addEventListener('pageshow', function () {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('is-loading');
                }
                if (submitText) submitText.textContent = 'Masuk ke Dashboard';
                window.SidatexUI?.hideLoading(true);
            });
        })();
    </script>
</body>
</html>
