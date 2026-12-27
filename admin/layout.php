<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$stmtAdmin = $pdo->prepare(
    'SELECT id, name, username, role, is_active FROM users WHERE id = :id LIMIT 1'
);
$stmtAdmin->execute([':id' => (int) $_SESSION['user_id']]);
$currentAdmin = $stmtAdmin->fetch();

if (
    !$currentAdmin
    || (int) ($currentAdmin['is_active'] ?? 0) !== 1
    || strtolower((string) ($currentAdmin['role'] ?? '')) !== 'admin'
) {
    header('Location: ../user/dashboard.php');
    exit;
}

$_SESSION['user_name'] = (string) $currentAdmin['name'];
$_SESSION['user_username'] = (string) $currentAdmin['username'];
$_SESSION['user_role'] = (string) $currentAdmin['role'];

function renderAdminSidebar(string $activeMenu): void
{
    $items = [
        'ringkasan' => ['label' => 'Dashboard', 'href' => 'dashboard.php'],
        'model' => ['label' => 'Model & Bobot', 'href' => 'models.php'],
        'riwayat' => ['label' => 'Semua Klasifikasi', 'href' => 'classifications.php'],
        'pengguna' => ['label' => 'Manajemen User', 'href' => 'users.php'],
    ];

    $adminName = htmlspecialchars((string) ($_SESSION['user_name'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
    $adminUsername = htmlspecialchars((string) ($_SESSION['user_username'] ?? 'admin'), ENT_QUOTES, 'UTF-8');
    $adminInitial = htmlspecialchars(
        strtoupper(mb_substr((string) ($_SESSION['user_name'] ?? 'A'), 0, 1)),
        ENT_QUOTES,
        'UTF-8'
    );
    ?>
    <style>
        .admin-mobile-topbar {
            display: none;
        }

        .admin-burger-btn {
            width: 34px;
            height: 34px;
            padding: 0;
            border-radius: 9px;
            border: 1px solid #e2e8f0;
            background-color: #ffffff;
            color: #334155;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.15s ease;
        }

        .admin-burger-btn:hover,
        .admin-burger-btn:focus-visible {
            background-color: #f1f5f9;
            border-color: #cbd5e1;
            color: #0d6efd;
            box-shadow: 0 0 0 0.18rem rgba(13, 110, 253, 0.12);
        }

        .admin-burger-btn:active {
            transform: scale(0.95);
        }

        .admin-mobile-spacer {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
        }

        .admin-offcanvas.offcanvas {
            width: 232px !important;
            max-width: 80vw !important;
            min-width: 0 !important;
            background: linear-gradient(180deg, #ffffff 0%, #f9fbff 100%);
            overflow-x: hidden !important;
        }

        .admin-offcanvas .offcanvas-header {
            padding: 0.8rem 0.9rem !important;
        }

        .admin-offcanvas .offcanvas-body {
            padding: 0.85rem 0.9rem 1.15rem !important;
            overflow-x: hidden !important;
        }

        /* Lebar sidebar desktop diperkecil agar area konten/tabel lebih luas */
        .admin-sidebar-shell {
            width: 204px;
            min-width: 204px;
            max-width: 204px;
            min-height: 100vh;
            flex-shrink: 0;
            padding: 1rem 0.75rem;
            background: linear-gradient(180deg, #ffffff 0%, #f9fbff 100%);
            border-right: 1px solid rgba(15, 23, 42, 0.08);
        }

        .admin-brand-card {
            background: radial-gradient(circle at 50% 0%, rgba(13, 110, 253, 0.12), transparent 70%), #f8faff;
            border: 1px solid rgba(13, 110, 253, 0.15);
            border-radius: 12px;
            padding: 0.75rem 0.6rem;
            margin-bottom: 0.95rem;
        }

        .admin-brand-logo {
            width: 44px;
            height: 44px;
        }

        .admin-sidebar-nav {
            display: flex !important;
            flex-direction: column !important;
            gap: 0.45rem !important;
        }

        .admin-offcanvas .admin-sidebar-nav .sidebar-link {
            display: flex !important;
            align-items: center !important;
            width: 100% !important;
            height: 38px !important;
            min-height: 38px !important;
            max-height: 38px !important;
            padding: 0 0.75rem !important;
            border-radius: 9px !important;
            font-size: 0.8rem !important;
            line-height: 1.2 !important;
            font-weight: 600 !important;
            text-decoration: none !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
        }

        .admin-sidebar-shell .admin-sidebar-nav .sidebar-link {
            display: flex !important;
            align-items: center !important;
            border-radius: 9px !important;
            padding: 0.55rem 0.7rem !important;
            font-size: 0.8125rem !important;
            line-height: 1.2 !important;
            font-weight: 600 !important;
            text-decoration: none !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            transition: transform 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease, color 0.15s ease;
        }

        .admin-sidebar-nav .sidebar-link.active {
            background-color: #0d6efd !important;
            color: #ffffff !important;
            border-color: #0d6efd !important;
            box-shadow: 0 6px 14px -6px rgba(13, 110, 253, 0.55);
        }

        .admin-sidebar-nav .sidebar-link:not(.active) {
            background-color: #f8fafc !important;
            color: #475569 !important;
            border: 1px solid #e2e8f0 !important;
        }

        .admin-sidebar-nav .sidebar-link:not(.active):hover {
            background-color: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
            color: #0f172a !important;
        }

        .admin-offcanvas .admin-profile-card {
            display: flex !important;
            align-items: center !important;
            gap: 8px !important;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.55rem 0.65rem;
            margin-bottom: 0.7rem !important;
        }

        .admin-offcanvas .admin-avatar-badge {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            background: rgba(13, 110, 253, 0.12);
            color: #0d6efd;
            font-weight: 700;
            font-size: 0.78rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .admin-offcanvas .admin-footer-actions .btn {
            padding-top: 0.42rem !important;
            padding-bottom: 0.42rem !important;
            font-size: 0.78rem !important;
        }

        .admin-sidebar-shell .admin-sidebar-footer {
            padding-top: 0.75rem;
            margin-top: 1rem;
        }

        .admin-sidebar-shell .admin-footer-actions {
            gap: 0.45rem;
        }

        .admin-sidebar-shell .admin-footer-actions .btn {
            padding-top: 0.42rem !important;
            padding-bottom: 0.42rem !important;
            font-size: 0.78rem !important;
        }

        .admin-sidebar-footer {
            padding-top: 1rem;
            margin-top: 1.5rem;
        }

        .admin-footer-actions {
            display: flex;
            flex-direction: column;
            gap: 0.55rem;
        }

        @media (max-width: 991.98px) {
            .admin-mobile-topbar {
                display: grid !important;
                grid-template-columns: auto minmax(0, 1fr) auto;
                align-items: center;
                gap: 0.5rem;
                background: rgba(255, 255, 255, 0.96);
                backdrop-filter: blur(10px);
                border-bottom: 1px solid rgba(15, 23, 42, 0.08);
                z-index: 1030;
            }

            .user-shell {
                flex-direction: column !important;
                overflow-x: hidden;
            }

            .user-main {
                width: 100% !important;
                max-width: 100% !important;
                padding: 1rem !important;
            }
        }
    </style>

    <!-- Topbar khusus mobile & tablet -->
    <div class="d-lg-none admin-mobile-topbar bg-white border-bottom px-3 py-2 sticky-top shadow-2xs w-100">
        <button class="admin-burger-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminMobileSidebar"
            aria-controls="adminMobileSidebar" aria-label="Buka menu navigasi">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="3" y1="6.5" x2="21" y2="6.5"></line>
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="17.5" x2="21" y2="17.5"></line>
            </svg>
        </button>

        <div class="d-flex align-items-center justify-content-center min-w-0 overflow-hidden text-center">
            <a href="dashboard.php"
                class="d-flex align-items-center justify-content-center gap-1.5 min-w-0 overflow-hidden text-decoration-none"
                title="Kembali ke Dashboard">
                <img src="../assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier" width="24" height="24"
                    class="flex-shrink-0">
                <span class="fw-bold small text-dark text-truncate">Admin Classifier</span>
            </a>
        </div>

        <span class="admin-mobile-spacer" aria-hidden="true"></span>
    </div>

    <!-- Offcanvas drawer untuk layar kecil -->
    <div class="offcanvas offcanvas-start admin-offcanvas border-0 shadow-lg" tabindex="-1" id="adminMobileSidebar"
        aria-labelledby="adminMobileSidebarLabel">
        <div class="offcanvas-header border-bottom">
            <div class="d-flex align-items-center gap-2 min-w-0" id="adminMobileSidebarLabel">
                <img src="../assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier" width="26" height="26"
                    class="flex-shrink-0">
                <div class="min-w-0">
                    <div class="offcanvas-title fw-bold text-dark lh-sm text-truncate" style="font-size: 0.85rem;">AI vs
                        Human</div>
                    <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-2 py-0.5"
                        style="font-size: 0.62rem;">Admin Panel</span>
                </div>
            </div>
            <button type="button" class="btn-close flex-shrink-0" data-bs-dismiss="offcanvas" aria-label="Tutup"
                style="width: 0.65rem; height: 0.65rem;"></button>
        </div>

        <div class="offcanvas-body d-flex flex-column justify-content-between">
            <nav class="sidebar-nav admin-sidebar-nav" aria-label="Navigasi Admin Mobile">
                <?php foreach ($items as $key => $item): ?>
                    <?php $isActive = ($activeMenu === $key); ?>
                    <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                        class="sidebar-link <?= $isActive ? 'active' : '' ?>">
                        <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="pt-2 mt-3 border-top small">
                <div class="admin-profile-card">
                    <div class="admin-avatar-badge"><?= $adminInitial ?></div>
                    <div class="min-w-0">
                        <div class="fw-semibold text-dark text-truncate" style="font-size: 0.78rem;"><?= $adminName ?></div>
                        <div class="text-secondary text-truncate" style="font-size: 0.7rem;">@<?= $adminUsername ?></div>
                    </div>
                </div>

                <div class="admin-footer-actions">
                    <a href="../user/dashboard.php" class="btn btn-outline-primary btn-sm rounded-3 fw-semibold">
                        Mode User
                    </a>
                    <a href="../logout.php" class="btn btn-outline-danger btn-sm rounded-3 fw-medium">
                        Keluar
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar tetap untuk desktop -->
    <aside class="d-none d-lg-flex flex-column justify-content-between user-sidebar admin-sidebar-shell">
        <div>
            <div
                class="sidebar-brand-box admin-brand-card d-flex flex-column justify-content-center align-items-center text-center">
                <img src="../assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier"
                    class="admin-brand-logo flex-shrink-0 mb-1.5">
                <span class="fw-bold text-dark lh-sm" style="font-size: 0.78rem; letter-spacing: -0.01em;">
                    AI vs Human Classifier
                </span>
                <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary mt-1 px-2 py-0.5"
                    style="font-size: 0.65rem;">
                    Admin Panel
                </span>
            </div>

            <nav class="sidebar-nav admin-sidebar-nav" aria-label="Navigasi Admin">
                <?php foreach ($items as $key => $item): ?>
                    <?php $isActive = ($activeMenu === $key); ?>
                    <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                        class="sidebar-link <?= $isActive ? 'active' : '' ?>">
                        <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>

        <div class="border-top admin-sidebar-footer admin-footer-actions">
            <a href="../user/dashboard.php" class="btn btn-outline-primary btn-sm rounded-3 fw-semibold py-2">
                Mode User
            </a>
            <a href="../logout.php" class="btn btn-outline-danger btn-sm rounded-3 fw-medium py-2">
                Keluar
            </a>
        </div>
    </aside>
    <?php
}