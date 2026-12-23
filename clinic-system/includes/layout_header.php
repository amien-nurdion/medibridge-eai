<?php
declare(strict_types=1);
$_layoutUser = current_user();
$activePage = $activePage ?? ($_GET['page'] ?? 'dashboard');
$pageTitle = $pageTitle ?? 'MediBridge — Sistem Klinik';
$_layoutFlashes = get_flashes();

$_layoutNavGroups = [
    'Utama' => [
        ['page' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'roles' => ['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']],
    ],
    'Master Data' => [
        ['page' => 'patients', 'label' => 'Data Pasien', 'icon' => 'bi-people', 'roles' => ['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']],
        ['page' => 'doctors', 'label' => 'Data Dokter', 'icon' => 'bi-person-badge', 'roles' => ['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']],
        ['page' => 'polyclinics', 'label' => 'Data Poli', 'icon' => 'bi-hospital', 'roles' => ['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN']],
        ['page' => 'schedules', 'label' => 'Jadwal Praktik', 'icon' => 'bi-calendar-week', 'roles' => ['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']],
    ],
    'Pelayanan Klinis' => [
        ['page' => 'registrations', 'label' => 'Pendaftaran', 'icon' => 'bi-clipboard2-plus', 'roles' => ['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']],
        ['page' => 'examinations', 'label' => 'Pemeriksaan', 'icon' => 'bi-heart-pulse', 'roles' => ['ADMIN_KLINIK', 'DOKTER']],
        ['page' => 'prescriptions', 'label' => 'Resep Elektronik', 'icon' => 'bi-file-earmark-medical', 'roles' => ['ADMIN_KLINIK', 'DOKTER', 'PETUGAS_PENDAFTARAN']],
    ],
    'Integrasi & Laporan' => [
        ['page' => 'integration_status', 'label' => 'Status Integrasi', 'icon' => 'bi-diagram-3', 'roles' => ['ADMIN_KLINIK', 'DOKTER', 'PETUGAS_PENDAFTARAN']],
        ['page' => 'prescription_history', 'label' => 'Riwayat Resep', 'icon' => 'bi-clock-history', 'roles' => ['ADMIN_KLINIK', 'DOKTER', 'PETUGAS_PENDAFTARAN']],
        ['page' => 'reports', 'label' => 'Laporan', 'icon' => 'bi-bar-chart-line', 'roles' => ['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']],
    ],
    'Administrasi' => [
        ['page' => 'users', 'label' => 'Manajemen Pengguna', 'icon' => 'bi-shield-lock', 'roles' => ['ADMIN_KLINIK']],
        ['page' => 'settings', 'label' => 'Pengaturan', 'icon' => 'bi-gear', 'roles' => ['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']],
    ],
];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> | MediBridge Klinik</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= e(base_url('assets/css/clinic.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="app-wrapper">
    <aside class="sidebar" id="clinicSidebar">
        <div class="sidebar-brand">
            <span class="brand-icon"><i class="bi bi-hospital"></i></span>
            <div>
                <div class="fw-bold lh-sm text-primary">MediBridge</div>
                <small class="text-muted">Sistem Klinik (Source)</small>
            </div>
        </div>
        <nav class="sidebar-nav">
            <?php foreach ($_layoutNavGroups as $_layoutGroupName => $_layoutNavItems): ?>
                <?php
                $_layoutVisibleItems = array_filter($_layoutNavItems, fn($_n) => has_role($_n['roles']));
                if (empty($_layoutVisibleItems)) continue;
                ?>
                <div class="sidebar-section-label"><?= e($_layoutGroupName) ?></div>
                <?php foreach ($_layoutVisibleItems as $_layoutNavItem): ?>
                    <a class="sidebar-link <?= $activePage === $_layoutNavItem['page'] ? 'active' : '' ?>"
                       href="<?= e(base_url('index.php?page=' . $_layoutNavItem['page'])) ?>">
                        <i class="bi <?= e($_layoutNavItem['icon']) ?>"></i>
                        <span><?= e($_layoutNavItem['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <div class="p-3 border-top small text-muted">
            <div class="d-flex align-items-center justify-content-between">
                <span><i class="bi bi-database me-1 text-primary"></i>clinic_db</span>
                <span class="badge bg-primary-subtle text-primary">PHP 8</span>
            </div>
        </div>
    </aside>

    <div class="main-content">
        <header class="topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-outline-secondary btn-sm" id="sidebarToggle" type="button" aria-label="Toggle Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h5 class="mb-0 fw-semibold"><?= e($pageTitle) ?></h5>
                </div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle d-none d-md-inline-flex align-items-center gap-1">
                    <i class="bi bi-person-circle"></i>
                    <?= e($_layoutUser['full_name'] ?? '') ?> — <?= e(role_label($_layoutUser['role'] ?? '')) ?>
                </span>
                <a href="<?= e(base_url('index.php?page=logout')) ?>" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-box-arrow-right me-1"></i>Keluar
                </a>
            </div>
        </header>

        <main class="page-body">
            <?php foreach ($_layoutFlashes as $_layoutFlash): ?>
                <div class="alert alert-<?= e($_layoutFlash['type']) ?> alert-dismissible fade show" role="alert">
                    <?= e($_layoutFlash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endforeach; ?>
