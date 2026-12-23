<?php
declare(strict_types=1);
$_mwUser = mw_user();
$activePage = $activePage ?? 'dashboard';
$pageTitle = $pageTitle ?? 'Integration Middleware';
$_mwFlashes = mw_get_flashes();

$_mwMenuItems = [
    ['page' => 'dashboard', 'label' => 'Dashboard Integrasi', 'icon' => 'bi-speedometer2'],
    ['page' => 'transactions', 'label' => 'Monitoring Transaksi', 'icon' => 'bi-arrow-left-right'],
    ['page' => 'mappings', 'label' => 'Mapping Kode Obat', 'icon' => 'bi-shuffle'],
    ['page' => 'queue', 'label' => 'Antrean Integrasi', 'icon' => 'bi-layers'],
    ['page' => 'logs', 'label' => 'Integration Logs', 'icon' => 'bi-journal-code'],
    ['page' => 'api_monitoring', 'label' => 'API Monitoring', 'icon' => 'bi-hdd-network'],
    ['page' => 'webhooks', 'label' => 'Webhook Monitoring', 'icon' => 'bi-broadcast'],
    ['page' => 'settings', 'label' => 'Pengaturan Integrasi', 'icon' => 'bi-sliders'],
];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= mw_e($pageTitle) ?> | MediBridge Middleware</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= mw_e(mw_base_url('ui/middleware.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="app-wrapper">
    <aside class="sidebar" id="mwSidebar">
        <div class="sidebar-brand">
            <span class="brand-icon"><i class="bi bi-diagram-3"></i></span>
            <div>
                <div class="fw-bold lh-sm text-white">MediBridge</div>
                <small class="text-secondary">Integration Middleware</small>
            </div>
        </div>
        <nav class="sidebar-nav">
            <div class="sidebar-section-label">Enterprise Integration</div>
            <?php foreach ($_mwMenuItems as $_mwItem): ?>
                <a class="sidebar-link <?= $activePage === $_mwItem['page'] ? 'active' : '' ?>"
                   href="<?= mw_e(mw_base_url('index.php?page=' . $_mwItem['page'])) ?>">
                    <i class="bi <?= mw_e($_mwItem['icon']) ?>"></i>
                    <span><?= mw_e($_mwItem['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="p-3 border-top border-secondary border-opacity-25 small text-secondary">
            <div class="d-flex justify-content-between align-items-center">
                <span><i class="bi bi-database me-1 text-purple"></i>integration_db</span>
                <span class="badge bg-purple-soft">EAI Hub</span>
            </div>
        </div>
    </aside>

    <div class="main-content">
        <header class="topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-outline-secondary btn-sm" id="mwSidebarToggle" type="button"><i class="bi bi-list fs-5"></i></button>
                <h5 class="mb-0 fw-semibold"><?= mw_e($pageTitle) ?></h5>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="badge bg-purple-soft border d-none d-md-inline-flex align-items-center gap-1">
                    <i class="bi bi-shield-check"></i>
                    <?= mw_e($_mwUser['full_name'] ?? '') ?> (<?= mw_e($_mwUser['role'] ?? '') ?>)
                </span>
                <a href="<?= mw_e(mw_base_url('index.php?page=logout')) ?>" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-box-arrow-right me-1"></i>Keluar
                </a>
            </div>
        </header>
        <main class="page-body">
            <?php foreach ($_mwFlashes as $_mwFlash): ?>
                <div class="alert alert-<?= mw_e($_mwFlash['type']) ?> alert-dismissible fade show" role="alert">
                    <?= mw_e($_mwFlash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endforeach; ?>
