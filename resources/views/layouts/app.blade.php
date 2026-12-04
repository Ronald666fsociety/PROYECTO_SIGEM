<!DOCTYPE html>
<html lang="es" data-bs-theme="light" data-lte-color-mode="off">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="only light">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Plataforma Kollasuyo') - Administración de membresías</title>
    <meta name="description" content="Plataforma web de administración de membresías con el modelo estadístico de Holt · Distrito Kollasuyo, IEMB">

    <!-- Identidad de la plataforma -->
    <meta name="theme-color" content="#1a3a5c">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Plataforma Kollasuyo">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/icon-192.png">

    <!-- Typography: Plus Jakarta Sans + Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- AdminLTE 4 + Bootstrap 5 bundle via Vite -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Bootstrap 5.3 CSS & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>

    <style>
        :root {
            color-scheme: only light;
            --sigem-primary: #1a3a5c;
            --sigem-primary-light: #2b5b8e;
            --sigem-primary-dark: #0c1d30;
            --sigem-accent: #c49a2a;
            --sigem-accent-light: #e0b84c;
            --sigem-success: #15803d;
            --sigem-info: #0284c7;
            --sigem-warning: #d97706;
            --sigem-danger: #b91c1c;
            --sigem-surface: #ffffff;
            --sigem-canvas: #f3f6fa;
            --sigem-border: #e2e8f0;
            --sigem-text: #0f172a;
            --sigem-muted: #64748b;
            --sigem-radius: 14px;
            --sigem-shadow: 0 2px 10px rgba(15, 23, 42, 0.04), 0 1px 3px rgba(15, 23, 42, 0.03);
            --sigem-shadow-hover: 0 10px 24px rgba(15, 23, 42, 0.08), 0 4px 10px rgba(15, 23, 42, 0.04);
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background-color: var(--sigem-canvas) !important;
            color: var(--sigem-text);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        h1, h2, h3, h4, h5, h6,
        .brand-text, .card-title, .small-box h3, .info-box-number, .pred-metric-value {
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
            letter-spacing: -0.02em;
        }

        .tabular-nums, .small-box h3, .info-box-number, .pred-metric-value, .table td {
            font-variant-numeric: tabular-nums;
        }

        /* AdminLTE 4 Header */
        .app-header {
            background: rgba(255, 255, 255, 0.96) !important;
            backdrop-filter: blur(8px);
            border-bottom: 1px solid var(--sigem-border) !important;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.03);
            min-height: 60px;
        }

        .app-header .nav-link {
            color: #334155;
            font-weight: 500;
            font-size: 0.88rem;
            border-radius: 8px;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .app-header .nav-link:hover {
            background-color: #f1f5f9;
            color: var(--sigem-primary);
        }

        .status-pill-online {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 600;
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }

        /* AdminLTE 4 Institutional Sidebar */
        .app-sidebar.sigem-lte-sidebar {
            background: linear-gradient(180deg, #0b1a2b 0%, #10253c 65%, #142e4a 100%) !important;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
            --lte-sidebar-hover-bg: rgba(255, 255, 255, 0.08);
            --lte-sidebar-color: #cbd5e1;
            --lte-sidebar-hover-color: #ffffff;
            --lte-sidebar-active-color: #ffffff;
            --lte-sidebar-menu-active-bg: rgba(255, 255, 255, 0.12);
            --lte-sidebar-menu-active-color: #ffffff;
            --lte-sidebar-header-color: #94a3b8;
        }

        .app-sidebar.sigem-lte-sidebar .sidebar-brand {
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            height: 60px;
            justify-content: flex-start;
            padding: 0.75rem 1rem;
        }

        .app-sidebar.sigem-lte-sidebar .brand-link {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            text-decoration: none;
            color: #ffffff;
            width: 100%;
        }

        .app-sidebar.sigem-lte-sidebar .brand-image {
            max-height: 36px;
            width: auto;
            background: #ffffff;
            border-radius: 10px;
            padding: 4px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.25), 0 0 0 1px rgba(224, 184, 76, 0.4);
        }

        .app-sidebar.sigem-lte-sidebar .brand-text {
            font-size: 0.96rem;
            font-weight: 700;
            line-height: 1.15;
            white-space: nowrap;
        }

        .app-sidebar.sigem-lte-sidebar .brand-sub {
            display: block;
            font-size: 0.68rem;
            font-weight: 500;
            color: var(--sigem-accent-light);
            letter-spacing: 0.03em;
        }

        .app-sidebar.sigem-lte-sidebar .nav-header {
            font-size: 0.67rem;
            font-weight: 700;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            padding: 1rem 0.9rem 0.35rem;
            color: #7c93ad;
        }

        .app-sidebar.sigem-lte-sidebar .sidebar-menu .nav-link {
            border-radius: 10px;
            margin: 2px 4px;
            padding: 0.58rem 0.8rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: #cbd5e1;
            position: relative;
            transition: all 0.16s ease;
        }

        .app-sidebar.sigem-lte-sidebar .sidebar-menu .nav-link:hover {
            background-color: rgba(255, 255, 255, 0.08);
            color: #ffffff;
            transform: translateX(2px);
        }

        .app-sidebar.sigem-lte-sidebar .sidebar-menu .nav-link.active {
            background: linear-gradient(135deg, rgba(43, 91, 142, 0.95), rgba(26, 58, 92, 0.95));
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
        }

        .app-sidebar.sigem-lte-sidebar .sidebar-menu .nav-link.active::before {
            content: '';
            position: absolute;
            left: 0;
            top: 20%;
            bottom: 20%;
            width: 3.5px;
            border-radius: 0 4px 4px 0;
            background: var(--sigem-accent-light);
        }

        .app-sidebar.sigem-lte-sidebar .sidebar-menu .nav-link.active .nav-icon {
            color: var(--sigem-accent-light);
        }

        /* Content Header & Breadcrumbs */
        .app-content-header {
            padding: 1.25rem 0.5rem 0.75rem;
        }

        .breadcrumb {
            font-size: 0.8rem;
            font-weight: 500;
        }

        .breadcrumb-item a {
            color: var(--sigem-primary);
            text-decoration: none;
        }

        /* Refined Cards */
        .card {
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: var(--sigem-radius);
            box-shadow: var(--sigem-shadow);
            background: var(--sigem-surface);
            margin-bottom: 1.25rem;
            overflow: hidden;
        }

        .card.card-outline.card-primary { border-top: 3px solid var(--sigem-primary); }
        .card.card-outline.card-info    { border-top: 3px solid var(--sigem-info); }
        .card.card-outline.card-success { border-top: 3px solid var(--sigem-success); }
        .card.card-outline.card-warning { border-top: 3px solid var(--sigem-accent); }
        .card.card-outline.card-secondary { border-top: 3px solid #475569; }

        .card-header {
            background-color: #ffffff;
            border-bottom: 1px solid #eef2f6;
            padding: 0.95rem 1.25rem;
            font-weight: 700;
            font-size: 0.94rem;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .card-header > .card-tools {
            margin-left: auto;
        }

        .card-title {
            font-size: 0.96rem;
            font-weight: 700;
            margin: 0;
        }

        /* AdminLTE Small-Box Widgets (Elevated & Pleasant) */
        .small-box {
            border-radius: 16px;
            border: 0;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .small-box:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 26px rgba(15, 23, 42, 0.14);
        }

        .small-box.text-bg-primary { background: linear-gradient(135deg, #1a3a5c 0%, #2a5a8c 100%) !important; }
        .small-box.text-bg-success { background: linear-gradient(135deg, #146c43 0%, #198754 100%) !important; }
        .small-box.text-bg-warning { background: linear-gradient(135deg, #b4831a 0%, #d4a334 100%) !important; color: #fff !important; }
        .small-box.text-bg-info    { background: linear-gradient(135deg, #0b5380 0%, #0f6faa 100%) !important; color: #fff !important; }

        .small-box.text-bg-warning .small-box-footer,
        .small-box.text-bg-info .small-box-footer {
            color: #ffffff !important;
        }

        .small-box > .inner {
            padding: 1.15rem 1.25rem;
            position: relative;
            z-index: 2;
        }

        .small-box h3 {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 0.35rem;
        }

        .small-box p {
            font-size: 0.84rem;
            font-weight: 500;
            opacity: 0.92;
            margin-bottom: 0;
        }

        .small-box .small-box-icon {
            display: block !important;
            line-height: 1;
            font-size: 3.6rem;
            opacity: 0.2;
            top: 16px;
            right: 16px;
            transition: transform 0.25s ease;
        }

        .small-box:hover .small-box-icon {
            transform: scale(1.08);
        }

        .small-box > .small-box-footer {
            background: rgba(0, 0, 0, 0.14);
            padding: 0.5rem 0.75rem;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.01em;
        }

        /* AdminLTE Info-Box Widgets */
        .info-box {
            border-radius: 14px;
            border: 1px solid rgba(15, 23, 42, 0.06);
            box-shadow: var(--sigem-shadow);
            padding: 0.75rem;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .info-box:hover {
            transform: translateY(-2px);
            box-shadow: var(--sigem-shadow-hover);
        }

        .info-box .info-box-icon {
            border-radius: 12px;
            width: 58px;
            height: 58px;
            font-size: 1.55rem;
            flex-shrink: 0;
        }

        .info-box .info-box-text {
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--sigem-muted);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .info-box .info-box-number {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--sigem-text);
            margin-top: 2px;
        }

        /* Didactic Callout Banner */
        .callout-didactic {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border: 1px solid var(--sigem-border);
            border-left: 4px solid var(--sigem-accent);
            border-radius: 14px;
            padding: 1.1rem 1.25rem;
            box-shadow: var(--sigem-shadow);
            margin-bottom: 1.25rem;
        }

        .step-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 6px 12px;
            font-size: 0.8rem;
            font-weight: 600;
            color: #1e293b;
        }

        .step-pill-num {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: var(--sigem-primary);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            font-weight: 700;
        }

        /* Modern Buttons */
        .btn {
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.875rem;
            padding: 0.5rem 1rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            transition: all 0.16s ease;
        }

        .btn-sm {
            border-radius: 8px;
            font-size: 0.8rem;
            padding: 0.38rem 0.8rem;
        }

        .btn-sigem {
            background: linear-gradient(135deg, var(--sigem-primary), var(--sigem-primary-light));
            color: #fff;
            border: 0;
            box-shadow: 0 3px 10px rgba(26, 58, 92, 0.22);
        }

        .btn-sigem:hover {
            background: linear-gradient(135deg, #132c47, var(--sigem-primary));
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 6px 14px rgba(26, 58, 92, 0.28);
        }

        .btn-sigem-outline {
            background: #fff;
            color: var(--sigem-primary);
            border: 1.5px solid var(--sigem-primary);
        }

        .btn-sigem-outline:hover {
            background: var(--sigem-primary);
            color: #fff;
            transform: translateY(-1px);
        }

        .btn-outline-primary:hover, .btn-outline-success:hover, .btn-outline-secondary:hover {
            transform: translateY(-1px);
        }

        /* Badges */
        .badge {
            font-weight: 600;
            letter-spacing: 0.01em;
            border-radius: 999px;
            padding: 0.35em 0.7em;
        }

        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 600;
        }

        .badge-activo    { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .badge-inactivo  { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .badge-viable    { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .badge-no_viable { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }

        /* Clean Modern Tables */
        .table {
            margin-bottom: 0;
        }

        .table thead th {
            background-color: #f8fafc;
            border-bottom: 1.5px solid #e2e8f0;
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #475569;
            font-weight: 700;
            padding: 0.85rem 1rem;
        }

        .table tbody td {
            padding: 0.85rem 1rem;
            font-size: 0.875rem;
            color: #1e293b;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        .table-hover tbody tr:hover {
            background-color: #f8fafc;
        }

        /* Forms */
        .form-control, .form-select {
            border-radius: 10px;
            border: 1.5px solid #cbd5e1;
            padding: 0.55rem 0.85rem;
            font-size: 0.88rem;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .form-control-sm, .form-select-sm {
            border-radius: 8px;
            padding: 0.4rem 0.7rem;
            font-size: 0.84rem;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--sigem-primary);
            box-shadow: 0 0 0 3px rgba(26, 58, 92, 0.12);
        }

        .pred-metric {
            background: #fff;
            border: 1px solid var(--sigem-border);
            border-radius: 12px;
            padding: 16px 18px;
            text-align: center;
            box-shadow: var(--sigem-shadow);
        }

        .pred-metric-value {
            font-size: 1.55rem;
            font-weight: 800;
            color: var(--sigem-primary);
        }

        .pred-metric-label {
            font-size: 0.72rem;
            color: var(--sigem-muted);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-top: 4px;
            font-weight: 600;
        }

        /* Pagination Styling & Safety SVG size cap */
        .pagination {
            margin-bottom: 0;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .page-link {
            color: var(--sigem-primary);
            border-radius: 8px !important;
            border-color: var(--sigem-border);
            font-size: 0.82rem;
            font-weight: 600;
            padding: 6px 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .page-item.active .page-link {
            background-color: var(--sigem-primary);
            border-color: var(--sigem-primary);
            color: #fff;
        }
        nav svg,
        .pagination svg,
        .page-link svg {
            width: 14px !important;
            height: 14px !important;
            max-width: 14px !important;
            max-height: 14px !important;
            display: inline-block !important;
            vertical-align: middle;
        }

        .app-footer {
            background: #ffffff;
            border-top: 1px solid var(--sigem-border);
            font-size: 0.82rem;
            color: var(--sigem-muted);
        }
    </style>
    @stack('styles')
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    <div class="app-wrapper">
        <!-- AdminLTE Header Navbar -->
        <nav class="app-header navbar navbar-expand bg-body">
            <div class="container-fluid">
                <ul class="navbar-nav align-items-center gap-1">
                    <li class="nav-item">
                        <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button" aria-label="Alternar barra lateral">
                            <i class="bi bi-list fs-5"></i>
                        </a>
                    </li>
                    <li class="nav-item d-none d-md-block">
                        <a href="{{ route('dashboard') }}" class="nav-link">
                            <i class="bi bi-house-door me-1"></i> Inicio
                        </a>
                    </li>
                    <li class="nav-item d-none d-md-block">
                        <a href="/movil/" class="nav-link">
                            <i class="bi bi-phone me-1"></i> Acceso móvil
                        </a>
                    </li>
                </ul>

                <ul class="navbar-nav ms-auto align-items-center gap-2">
                    <li class="nav-item d-none d-md-block">
                        <span class="badge text-bg-light border fw-medium text-secondary py-2 px-3">
                            <i class="bi bi-calendar3 me-1 text-primary"></i> {{ date('d/m/Y') }}
                        </span>
                    </li>
                    <li class="nav-item">
                        <span class="status-pill-online">
                            <span class="status-dot" id="onlineIndicatorDot"></span>
                            <i class="bi bi-wifi d-none" id="onlineIndicatorIcon"></i>
                            <span id="onlineIndicatorText">En línea</span>
                        </span>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" data-lte-toggle="fullscreen" title="Pantalla completa">
                            <i data-lte-icon="maximize" class="bi bi-arrows-fullscreen"></i>
                            <i data-lte-icon="minimize" class="bi bi-fullscreen-exit" style="display: none;"></i>
                        </a>
                    </li>
                    <li class="nav-item dropdown user-menu">
                        <a href="#" class="nav-link dropdown-toggle d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold shadow-sm" style="width:32px;height:32px;background:linear-gradient(135deg, var(--sigem-accent), var(--sigem-accent-light));font-size:0.82rem;">
                                {{ strtoupper(substr(Auth::user()->name ?? 'U', 0, 1)) }}
                            </span>
                            <span class="d-none d-md-inline fw-semibold text-dark">{{ Auth::user()->name ?? 'Usuario' }}</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-end shadow-lg border-0 rounded-3 overflow-hidden">
                            <li class="user-header text-white" style="background: linear-gradient(135deg, #0c1d30, #1a3a5c);">
                                <div class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold mb-2 shadow" style="width:64px;height:64px;background:linear-gradient(135deg, var(--sigem-accent), var(--sigem-accent-light));font-size:1.5rem;">
                                    {{ strtoupper(substr(Auth::user()->name ?? 'U', 0, 1)) }}
                                </div>
                                <p class="fw-semibold">
                                    {{ Auth::user()->name ?? 'Usuario' }}
                                    <small class="opacity-75">{{ Auth::user()->rol_display ?? 'Administrador' }}</small>
                                </p>
                            </li>
                            <li class="user-footer d-flex justify-content-between align-items-center p-2 bg-light">
                                <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-secondary">Panel principal</a>
                                <form method="POST" action="{{ route('logout') }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-box-arrow-right me-1"></i> Cerrar sesión
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </nav>

        <!-- AdminLTE Sidebar -->
        <aside class="app-sidebar sigem-lte-sidebar shadow" data-bs-theme="dark">
            <div class="sidebar-brand">
                <a href="{{ route('dashboard') }}" class="brand-link">
                    <img src="/images/logo_iemb_transparent.png" alt="Logo IEMB" class="brand-image">
                    <div>
                        <span class="brand-text d-block">Plataforma Kollasuyo</span>
                        <span class="brand-sub">IEMB · Distrito Kollasuyo</span>
                    </div>
                </a>
            </div>

            <div class="sidebar-wrapper">
                <nav class="mt-2">
                    <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu" data-accordion="false">
                        <li class="nav-header">PRINCIPAL</li>
                        <li class="nav-item">
                            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-speedometer2"></i>
                                <p>Panel Principal</p>
                            </a>
                        </li>

                        <li class="nav-header">
                            @if(Auth::user()?->isLocal())
                                MI CONGREGACIÓN
                            @elseif(Auth::user()?->isCircuito())
                                GESTIÓN DEL CIRCUITO
                            @else
                                GESTIÓN ECLESIAL
                            @endif
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('membresia.index') }}" class="nav-link {{ request()->routeIs('membresia.*') && !request()->routeIs('conteos.*') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-people-fill"></i>
                                <p>
                                    @if(Auth::user()?->isLocal())
                                        Membresía Local
                                    @elseif(Auth::user()?->isCircuito())
                                        Membresía Circuito
                                    @else
                                        Membresía Distrital
                                    @endif
                                </p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('iglesias.index') }}" class="nav-link {{ request()->routeIs('iglesias.*') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-building"></i>
                                <p>
                                    @if(Auth::user()?->isLocal())
                                        Mi Iglesia
                                    @elseif(Auth::user()?->isCircuito())
                                        Iglesias del Circuito
                                    @else
                                        Iglesias y Circuitos
                                    @endif
                                </p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('conteos.index') }}" class="nav-link {{ request()->routeIs('conteos.*') && !request()->routeIs('conteos.importar') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-clipboard-data-fill"></i>
                                <p>
                                    @if(Auth::user()?->isLocal())
                                        Mis Conteos Mensuales
                                    @elseif(Auth::user()?->isCircuito())
                                        Conteos del Circuito
                                    @else
                                        Conteos y Serie Histórica
                                    @endif
                                </p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('asistencias.index') }}" class="nav-link {{ request()->routeIs('asistencias.*') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-calendar-check"></i>
                                <p>Asistencia mensual</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('comunicaciones.index') }}" class="nav-link {{ request()->routeIs('comunicaciones.*') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-envelope-fill"></i>
                                <p>Circulares internas</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('reportes.index') }}" class="nav-link {{ request()->routeIs('reportes.*') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-bar-chart-fill"></i>
                                <p>Reportes e indicadores</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/movil/" class="nav-link">
                                <i class="nav-icon bi bi-phone"></i>
                                <p>Acceso móvil</p>
                            </a>
                        </li>

                        @if(Auth::user()?->hasAccesoDistrito())
                        <li class="nav-header">ANÁLISIS ESTRATÉGICO</li>
                        <li class="nav-item">
                            <a href="{{ route('prediccion.index') }}" class="nav-link {{ request()->routeIs('prediccion.*') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-graph-up-arrow"></i>
                                <p>Pronóstico Holt</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('conteos.importar') }}" class="nav-link {{ request()->routeIs('conteos.importar') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-cloud-arrow-up"></i>
                                <p>Carga Datos Históricos</p>
                            </a>
                        </li>

                        <li class="nav-header">ADMINISTRACIÓN Y ROLES</li>
                        <li class="nav-item">
                            <a href="{{ route('circuitos.index') }}" class="nav-link {{ request()->routeIs('circuitos.*') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-diagram-3-fill"></i>
                                <p>Circuitos</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('usuarios.index') }}" class="nav-link {{ request()->routeIs('usuarios.*') ? 'active' : '' }}">
                                <i class="nav-icon bi bi-person-gear"></i>
                                <p>Usuarios y Pastores</p>
                            </a>
                        </li>
                        @endif
                    </ul>
                </nav>
            </div>
        </aside>

        <!-- AdminLTE Main Content -->
        <main class="app-main">
            <div class="app-content-header">
                <div class="container-fluid">
                    <div class="row align-items-center">
                        <div class="col-sm-6">
                            <h1 class="mb-0">@yield('page_title', 'Plataforma Kollasuyo')</h1>
                        </div>
                        <div class="col-sm-6">
                            <ol class="breadcrumb float-sm-end mb-0">
                                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
                                <li class="breadcrumb-item active" aria-current="page">@yield('title', 'Panel')</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    @if(config('sigem.demo_mode'))
                        <div class="k-demo-banner" role="note">
                            <i class="bi bi-beaker-fill" aria-hidden="true"></i>
                            <div><strong>Entorno de demostración</strong><span>Los registros y resultados de esta instancia son simulados.</span></div>
                        </div>
                    @endif

                    @if(session('success'))
                    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-3 rounded-3 shadow-sm border-0" role="alert">
                        <i class="bi bi-check-circle-fill fs-5"></i>
                        <div>{{ session('success') }}</div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                    </div>
                    @endif

                    @if(session('error'))
                    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-3 rounded-3 shadow-sm border-0" role="alert">
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                        <div>{{ session('error') }}</div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                    </div>
                    @endif

                    @if($errors->any())
                    <div class="alert alert-danger mb-3 rounded-3 shadow-sm border-0" role="alert">
                        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Revise los datos ingresados</div>
                        <ul class="mb-0 ps-3">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif

                    @yield('content')
                </div>
            </div>
        </main>

        <!-- AdminLTE Footer -->
        <footer class="app-footer">
            <div class="float-end d-none d-sm-inline">IEMB · Distrito Kollasuyo</div>
            <strong>Plataforma Kollasuyo (SIGEM)</strong> — Administración de membresías con modelo Holt.
        </footer>
    </div>

    <!-- Bootstrap 5.3 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        function updateNetworkStatus() {
            const dot = document.getElementById('onlineIndicatorDot');
            const text = document.getElementById('onlineIndicatorText');
            if (navigator.onLine) {
                if (dot) dot.style.background = '#10b981';
                if (text) text.textContent = 'En línea';
            } else {
                if (dot) dot.style.background = '#ef4444';
                if (text) text.textContent = 'Sin conexión';
            }
        }
        window.addEventListener('online', updateNetworkStatus);
        window.addEventListener('offline', updateNetworkStatus);
        updateNetworkStatus();
    </script>
    @stack('scripts')
</body>
</html>
