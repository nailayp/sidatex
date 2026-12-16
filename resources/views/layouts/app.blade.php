<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'SIDATEX | BPS Provinsi Riau')</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
@php
    $user = Auth::user();
    $roleName = $user?->role?->nama_role;
    $isSuperAdmin = $user && ((int) $user->role_id === 1 || $roleName === 'Super Admin');
    $resolvedRoleLabel = $roleName ?? match ((int) ($user?->role_id ?? 2)) {
        1 => 'Super Admin',
        3 => 'Viewer Eksekutif',
        default => 'Pegawai BPS',
    };
    $resolvedPage = match (true) {
        request()->routeIs('dashboard*'), request()->routeIs('distribusi.dashboard'), request()->routeIs('neraca.dashboard') => ['Dashboard Statistik', 'Analisis Utama'],
        request()->routeIs('upload-data') => ['Upload Data', 'Pengelolaan Data'],
        request()->routeIs('neraca.upload') => ['Upload Data Neraca', 'Pengelolaan Data'],
        request()->routeIs('filtering-data') => ['Filtering Data', 'Pengelolaan Data'],
        request()->routeIs('manajemen-data') => ['Manajemen Data', 'Pengelolaan Data'],
        request()->routeIs('trash-data') => ['Trash Dokumen', 'Pengelolaan Data'],
        request()->routeIs('analisis-perdagangan') => ['Analisis Perdagangan', 'Analisis & Pelaporan'],
        request()->routeIs('activity-logs') => ['Log Aktivitas', 'Sistem & Audit'],
        default => ['SIDATEX', 'Portal Data'],
    };
@endphp
<body class="sidatex-body">
    <div class="page-shell" id="pageShell">
        <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Tutup menu"></button>

        <!-- Sidebar Enterprise Light -->
        <aside class="sidebar" id="mainSidebar" aria-label="Navigasi utama">
            <div class="sidebar-header-row">
                <a class="sidebar-brand" href="{{ route('dashboard') }}" aria-label="SIDATEX Dashboard">
                    <span class="sidebar-logo-frame">
                        <img src="{{ asset('images/bps.png') }}" alt="Logo BPS" class="bps-logo">
                    </span>
                    <div class="sidebar-brand-text">
                        <strong class="sidebar-brand-title">SIDATEX</strong>
                        <span class="sidebar-brand-sub">BPS Provinsi Riau</span>
                    </div>
                </a>
                <button type="button" class="sidebar-mobile-close" id="sidebarCloseBtn" aria-label="Tutup navigasi">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>

            <div class="sidebar-menu-wrapper">
                <div class="sidebar-section-label">Dashboard</div>
                <nav class="sidebar-nav">
                    <a href="{{ route('dashboard') }}" class="nav-item {{ request()->routeIs('dashboard*') || request()->routeIs('distribusi.dashboard') || request()->routeIs('neraca.dashboard') ? 'is-active' : '' }}" title="Dashboard Statistik" @if(request()->routeIs('dashboard*') || request()->routeIs('distribusi.dashboard') || request()->routeIs('neraca.dashboard')) aria-current="page" @endif>
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                        </span>
                        <span class="nav-label">Dashboard Statistik</span>
                    </a>

                    <div class="sidebar-section-label sidebar-section-spaced">Pengelolaan Data</div>
                    @if($isSuperAdmin)
                    <a href="{{ route('upload-data') }}" class="nav-item {{ request()->routeIs('upload-data') || request()->routeIs('neraca.upload') ? 'is-active' : '' }}" title="Upload Data" @if(request()->routeIs('upload-data') || request()->routeIs('neraca.upload')) aria-current="page" @endif>
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
                        </span>
                        <span class="nav-label">Upload Data</span>
                    </a>
                    @endif
                    <a href="{{ route('filtering-data') }}" class="nav-item {{ request()->routeIs('filtering-data') ? 'is-active' : '' }}" title="Filtering Data" @if(request()->routeIs('filtering-data')) aria-current="page" @endif>
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                        </span>
                        <span class="nav-label">Filtering Data</span>
                    </a>
                    <a href="{{ route('manajemen-data') }}" class="nav-item {{ request()->routeIs('manajemen-data') ? 'is-active' : '' }}" title="Manajemen Data" @if(request()->routeIs('manajemen-data')) aria-current="page" @endif>
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/><path d="M9 3v18"/><path d="M15 3v18"/></svg>
                        </span>
                        <span class="nav-label">Manajemen Data</span>
                    </a>
                    @if($isSuperAdmin)
                    <a href="{{ route('trash-data') }}" class="nav-item {{ request()->routeIs('trash-data') ? 'is-active' : '' }}" title="Trash Dokumen" @if(request()->routeIs('trash-data')) aria-current="page" @endif>
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                        </span>
                        <span class="nav-label">Trash Dokumen</span>
                        @if(isset($sidebarTotalTrash) && $sidebarTotalTrash > 0)
                            <span class="sidebar-badge-count">{{ $sidebarTotalTrash }}</span>
                        @endif
                    </a>
                    @endif

                    <div class="sidebar-section-label sidebar-section-spaced">Analisis &amp; Pelaporan</div>
                    <a href="{{ route('analisis-perdagangan') }}" class="nav-item {{ request()->routeIs('analisis-perdagangan') ? 'is-active' : '' }}" title="Analisis Perdagangan" @if(request()->routeIs('analisis-perdagangan')) aria-current="page" @endif>
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
                        </span>
                        <span class="nav-label">Analisis Perdagangan</span>
                    </a>

                    @if($isSuperAdmin)
                    <div class="sidebar-section-label sidebar-section-spaced">Sistem &amp; Audit</div>
                    <a href="{{ route('activity-logs') }}" class="nav-item {{ request()->routeIs('activity-logs') ? 'is-active' : '' }}" title="Log Aktivitas" @if(request()->routeIs('activity-logs')) aria-current="page" @endif>
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                        </span>
                        <span class="nav-label">Log Aktivitas</span>
                    </a>
                    @endif
                </nav>
            </div>

            @auth
            <div class="sidebar-logout-container">
                <form action="{{ route('logout') }}" method="POST" class="sidebar-logout-form">
                    @csrf
                    <button type="submit" class="sidebar-logout-btn" title="Keluar dari akun SIDATEX">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                            <polyline points="16 17 21 12 16 7"></polyline>
                            <line x1="21" y1="12" x2="9" y2="12"></line>
                        </svg>
                        <span>Keluar</span>
                    </button>
                </form>
            </div>
            @endauth
        </aside>

        <!-- Area Konten Utama Kanan -->
        <div class="main-wrapper">
            <header class="main-topbar">
                <div class="topbar-left">
                    <button
                        type="button"
                        class="menu-toggle"
                        id="menuToggle"
                        aria-label="Toggle menu navigasi"
                        aria-controls="mainSidebar"
                        aria-expanded="true"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect width="18" height="18" x="3" y="3" rx="2"/>
                            <path d="M9 3v18"/>
                        </svg>
                    </button>

                    <div class="topbar-title-group">
                        <nav class="topbar-breadcrumb" aria-label="Breadcrumb">
                            <ol class="topbar-crumb-list">
                                <li class="topbar-crumb-root"><a href="{{ route('dashboard') }}">SIDATEX</a></li>
                                <li class="topbar-crumb-current">
                                    <span aria-current="page" title="@yield('page_breadcrumb', $resolvedPage[1])">@yield('page_breadcrumb', $resolvedPage[1])</span>
                                </li>
                            </ol>
                        </nav>
                        <div class="topbar-page-name" title="@yield('page_title', $resolvedPage[0])">@yield('page_title', $resolvedPage[0])</div>
                    </div>
                </div>

                <div class="topbar-right">
                    @hasSection('page_context')
                        <div class="topbar-context-slot">
                            @yield('page_context')
                        </div>
                    @endif

                    <div class="location-badge" title="Lingkup Wilayah Kerja BPS Provinsi Riau">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                            <circle cx="12" cy="10" r="3"></circle>
                        </svg>
                        <span>PROVINSI RIAU</span>
                    </div>

                    @auth
                    <div class="user-dropdown-wrapper" id="userDropdownWrapper">
                        <button type="button" class="user-profile-btn" id="userProfileBtn" aria-expanded="false" aria-haspopup="true">
                            <span class="user-avatar-circle" aria-hidden="true">
                                {{ mb_strtoupper(mb_substr($user->nama ?? $user->name ?? 'U', 0, 2)) }}
                            </span>
                            <div class="user-profile-info">
                                <span class="user-profile-name">{{ $user->nama ?? $user->name ?? 'Pengguna SIDATEX' }}</span>
                                <span class="user-profile-role">{{ $resolvedRoleLabel }}</span>
                            </div>
                            <svg class="user-chevron-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>

                        <div class="user-dropdown-menu" id="userDropdownMenu" role="menu">
                            <div class="user-dropdown-header">
                                <div class="dropdown-user-name">{{ $user->nama ?? $user->name ?? 'Pengguna SIDATEX' }}</div>
                                <div class="dropdown-user-email">{{ $user->email ?? $user->nip ?? 'bps1400@bps.go.id' }}</div>
                                <div class="dropdown-role-tag">{{ $resolvedRoleLabel }}</div>
                            </div>
                            <div class="user-dropdown-divider"></div>
                            <form action="{{ route('logout') }}" method="POST" style="margin: 0;" data-sdx-logout-form>
                                @csrf
                                <button type="submit" class="user-dropdown-logout-btn">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                        <polyline points="16 17 21 12 16 7"></polyline>
                                        <line x1="21" y1="12" x2="9" y2="12"></line>
                                    </svg>
                                    <span>Keluar dari Sistem</span>
                                </button>
                            </form>
                        </div>
                    </div>
                    @endauth
                </div>
            </header>

            <main class="main-content">
                <div class="main-content-inner">
                    @yield('content')
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-copy">
                    &copy; 2026 <strong>SIDATEX</strong> &mdash; Badan Pusat Statistik (BPS) Provinsi Riau. Hak Cipta Dilindungi.
                </div>
            </footer>
        </div>
    </div>

    <div class="sdx-toast-region" id="sdxToastRegion" aria-live="polite" aria-atomic="false"></div>

    @if(session('welcome_toast'))
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var welcomeMsg = @json(session('welcome_toast'));
        if (welcomeMsg && window.SidatexUI && typeof window.SidatexUI.toast === 'function') {
            window.SidatexUI.toast(welcomeMsg, 'welcome', 4800, {
                title: 'Selamat Datang',
                waitForLoading: true
            });
        }
    });
    </script>
    @endif

    @if(session('error') && !request()->routeIs('manajemen-data*', 'trash-data*'))
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var errorMsg = @json(session('error'));
        if (errorMsg && window.SidatexUI && typeof window.SidatexUI.toast === 'function') {
            window.SidatexUI.toast(errorMsg, 'error', 6500, {
                title: 'Akses Ditolak',
                waitForLoading: true
            });
        }
    });
    </script>
    @endif

    @stack('scripts')
</body>
</html>
