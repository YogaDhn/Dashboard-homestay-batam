<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requirePageLogin('login.php');
$authUser = currentUser();
$authNama = htmlspecialchars((string) ($authUser['nama'] ?? 'Pengguna'), ENT_QUOTES, 'UTF-8');
$authRole = htmlspecialchars((string) ($authUser['role'] ?? 'Staf'), ENT_QUOTES, 'UTF-8');
$rawNameParts = preg_split('/\s+/', trim((string) ($authUser['nama'] ?? 'HB'))) ?: ['HB'];
$initials = strtoupper(substr($rawNameParts[0], 0, 1) . (isset($rawNameParts[1]) ? substr($rawNameParts[1], 0, 1) : substr($rawNameParts[0], 1, 1)));
$authInitials = htmlspecialchars($initials !== '' ? $initials : 'HB', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard BI - ERP Homestay Batam</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
                    },
                    colors: {
                        royal: {
                            50: '#EFF6FF',
                            100: '#DBEAFE',
                            500: '#3B82F6',
                            600: '#2563EB',
                            700: '#1D4ED8',
                            800: '#1E40AF',
                            900: '#1E3A8A',
                        }
                    }
                }
            }
        };
    </script>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo (string) filemtime(__DIR__ . '/assets/css/style.css'); ?>">
    <script src="https://unpkg.com/lucide@0.469.0/dist/umd/lucide.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js" defer></script>
    <script src="assets/js/app.js?v=<?php echo (string) filemtime(__DIR__ . '/assets/js/app.js'); ?>" defer></script>
</head>
<body class="bg-[#F8FAFC] text-[#0F172A] min-h-screen">
    <!-- Skip link untuk navigasi keyboard -->
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:bg-[#2563EB] focus:text-white focus:px-4 focus:py-2 focus:rounded-lg focus:font-semibold">
        Lewati ke konten utama
    </a>

    <!-- Backdrop mobile sidebar -->
    <div id="mobile-sidebar-backdrop" class="fixed inset-0 z-40 bg-slate-900/50 hidden lg:hidden" aria-hidden="true"></div>

    <div id="app-shell" class="flex min-h-screen">
        <!-- Left Sidebar -->
        <aside id="app-sidebar" aria-label="Navigasi utama dashboard"
            class="mobile-sidebar fixed inset-y-0 left-0 z-50 w-72 bg-white border-r border-[#E2E8F0] flex flex-col justify-between p-5 lg:static lg:translate-x-0 lg:shrink-0">
            <div>
                <!-- Profil Admin Homestay (Monogram tipografis, tanpa foto stok buatan) -->
                <div class="flex items-center justify-between gap-3 pb-5 border-b border-[#E2E8F0]">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-11 h-11 rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] text-[#1E40AF] font-bold text-sm flex items-center justify-center shrink-0" aria-hidden="true">
                            <?php echo $authInitials; ?>
                        </div>
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-[#475569] truncate">ERP Homestay Batam</p>
                            <p class="text-sm font-bold text-[#0F172A] truncate"><?php echo $authNama; ?></p>
                            <p class="text-[11px] font-semibold text-[#1E40AF] uppercase tracking-wide truncate"><?php echo $authRole; ?></p>
                        </div>
                    </div>
                    <button id="btn-close-sidebar" type="button" aria-label="Tutup menu navigasi"
                        class="lg:hidden min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl text-[#475569] hover:bg-slate-100 hover:text-[#0F172A]">
                        <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                    </button>
                </div>

                <!-- Navigasi Halaman Operasional Booking Kamar -->
                <div class="mt-5">
                    <p class="px-3 mb-2 text-xs font-semibold uppercase tracking-wider text-[#475569]">Operasional ERP</p>
                    <a href="booking_erp.php" id="nav-link-booking-erp"
                        class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-sm font-semibold flex items-center justify-between gap-2 shadow-sm transition-colors">
                        <span class="inline-flex items-center gap-2.5 truncate">
                            <i data-lucide="calendar-check-2" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span class="truncate">Booking Kamar</span>
                        </span>
                        <i data-lucide="arrow-right" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    </a>
                </div>

                <!-- Navigasi Multi-Tab SPA -->
                <div class="mt-6">
                    <p class="px-3 mb-2 text-xs font-semibold uppercase tracking-wider text-[#475569]">Analitik BI</p>
                    <nav aria-label="Menu modul BI" class="space-y-1.5" role="tablist">
                        <button type="button" role="tab" id="nav-tab-overview" data-tab="overview" aria-selected="true"
                            class="nav-pill nav-pill-active">
                            <i data-lucide="layout-dashboard" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span class="truncate">Overview</span>
                        </button>
                        <button type="button" role="tab" id="nav-tab-keuangan" data-tab="keuangan" aria-selected="false"
                            class="nav-pill">
                            <i data-lucide="wallet" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span class="truncate flex-1">Keuangan &amp; Piutang</span>
                            <span id="sidebar-piutang-badge" class="hidden px-1.5 py-0.5 rounded bg-[#FEF3C7] text-[#92400E] text-[11px] font-bold tabular-nums">0</span>
                        </button>
                        <button type="button" role="tab" id="nav-tab-pendapatan" data-tab="pendapatan" aria-selected="false"
                            class="nav-pill">
                            <i data-lucide="trending-up" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span class="truncate">Pendapatan &amp; Okupansi</span>
                        </button>
                        <button type="button" role="tab" id="nav-tab-pengadaan" data-tab="pengadaan" aria-selected="false"
                            class="nav-pill">
                            <i data-lucide="package-check" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span class="truncate">Pengadaan &amp; Stok</span>
                        </button>
                        <button type="button" role="tab" id="nav-tab-katalog" data-tab="katalog" aria-selected="false"
                            class="nav-pill">
                            <i data-lucide="bed-double" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span class="truncate">Katalog Kamar &amp; Amenities</span>
                        </button>
                    </nav>
                </div>

                <!-- Sumber Data Aktif -->
                <div class="mt-6 px-3 py-3 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-[#0F172A]">Sumber Data SQL</span>
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#1E40AF] bg-[#EFF6FF] px-2 py-0.5 rounded-md">
                            9 Views
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-[#475569] leading-relaxed">
                        Kueri PDO langsung ke database <code class="font-mono text-[11px] text-[#1E40AF]">erp_homestay_batam_simple</code>.
                    </p>
                </div>
            </div>

            <!-- Kartu Ringkasan Performa Cepat di Bawah Sidebar -->
            <div class="sidebar-summary-card mt-6">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <span class="text-xs font-semibold text-[#DBEAFE]">Ringkasan Cepat</span>
                    <button type="button" data-action="switch-tab" data-target="pendapatan"
                        class="text-xs font-semibold text-white underline underline-offset-2 hover:text-[#DBEAFE]">
                        Lihat semua
                    </button>
                </div>
                <div class="space-y-2.5">
                    <div>
                        <p class="text-xs text-[#DBEAFE]">Total Pendapatan Aktif</p>
                        <p id="sidebar-total-pendapatan" class="text-lg font-bold tabular-nums text-white">-</p>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-2 border-t border-white/20">
                        <div>
                            <p class="text-[11px] text-[#DBEAFE]">Malam Terjual</p>
                            <p id="sidebar-total-malam" class="text-sm font-bold tabular-nums text-white">-</p>
                        </div>
                        <div>
                            <p class="text-[11px] text-[#DBEAFE]">Total PO</p>
                            <p id="sidebar-total-po" class="text-sm font-bold tabular-nums text-white">-</p>
                        </div>
                    </div>
                </div>
                <a href="booking_erp.php"
                    class="mt-3 w-full min-h-[40px] px-3 py-2 rounded-xl bg-white/15 border border-white/25 text-white font-semibold text-xs inline-flex items-center justify-center gap-1.5 hover:bg-white/25 transition-colors">
                    <i data-lucide="calendar-plus" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Kelola Booking Kamar</span>
                </a>
                <button type="button" id="btn-sidebar-export"
                    class="mt-2 w-full min-h-[44px] px-3 py-2 rounded-xl bg-white text-[#1E40AF] font-bold text-xs inline-flex items-center justify-center gap-2 hover:bg-[#EFF6FF] transition-colors">
                    <i data-lucide="download" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Unduh Laporan CSV</span>
                </button>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div id="main-content-wrapper" class="flex-1 min-w-0 flex flex-col">
            <!-- Header Khusus Cetak (PDF) -->
            <div class="hidden print-header-only">
                <p class="text-xs font-semibold text-[#1E40AF] uppercase">Laporan Business Intelligence</p>
                <h2 class="text-xl font-bold text-[#0F172A]">ERP Homestay Batam - Ringkasan Eksekutif</h2>
                <p id="print-timestamp" class="text-xs text-[#475569] mt-1"></p>
            </div>

            <!-- Top Header -->
            <header class="bg-white border-b border-[#E2E8F0] px-4 sm:px-6 lg:px-8 py-4 relative">
                <div class="flex flex-col gap-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <button id="btn-open-sidebar" type="button" aria-label="Buka menu navigasi"
                                aria-expanded="false" aria-controls="app-sidebar"
                                class="lg:hidden min-h-[44px] px-3 rounded-xl border border-[#E2E8F0] bg-white text-[#0F172A] text-sm font-semibold inline-flex items-center gap-2 hover:bg-slate-50">
                                <i data-lucide="menu" class="w-5 h-5" aria-hidden="true"></i>
                                <span>Menu</span>
                            </button>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-[#1E40AF]" id="header-context-label">Business Intelligence</p>
                                <h1 id="page-heading" class="text-xl sm:text-2xl font-extrabold text-[#0F172A] tracking-tight truncate">
                                    Overview Operasional Homestay
                                </h1>
                            </div>
                        </div>

                        <div id="top-header-controls" class="flex flex-wrap items-center gap-2.5">
                            <!-- Tombol Navigasi Halaman Booking Kamar (CRUD) -->
                            <a href="booking_erp.php" id="btn-header-booking-erp"
                                class="min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs sm:text-sm font-semibold inline-flex items-center gap-2 shadow-sm transition-colors">
                                <i data-lucide="calendar-check-2" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                                <span>Booking Kamar</span>
                                <i data-lucide="arrow-right" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            </a>

                            <!-- Global Search Bar Membulat -->
                            <div class="relative w-full sm:w-64">
                                <label for="global-search-input" class="sr-only">Cari tamu, nomor kamar, supplier, atau material</label>
                                <i data-lucide="search" class="w-4 h-4 text-[#475569] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true"></i>
                                <input id="global-search-input" type="search" placeholder="Cari tamu, kamar, PO, material..."
                                    class="w-full min-h-[44px] pl-10 pr-4 py-2 text-sm bg-[#F8FAFC] border border-[#E2E8F0] rounded-full text-[#0F172A] placeholder-[#475569] focus:bg-white focus:border-[#2563EB]">
                            </div>

                            <!-- Live Refresh & Auto-Sync Indicator -->
                            <div class="flex items-center gap-2">
                                <button id="btn-refresh-data" type="button"
                                    class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#E2E8F0] bg-white text-[#0F172A] text-xs sm:text-sm font-semibold inline-flex items-center gap-2 hover:bg-[#EFF6FF] hover:border-[#3B82F6] hover:text-[#1E40AF] transition-colors">
                                    <i id="refresh-icon" data-lucide="refresh-cw" class="w-4 h-4" aria-hidden="true"></i>
                                    <span>Refresh</span>
                                </button>
                                <span id="last-updated-badge" class="hidden sm:inline-flex items-center gap-1.5 text-xs font-medium text-[#475569] bg-[#F8FAFC] border border-[#E2E8F0] px-3 py-2 rounded-xl tabular-nums">
                                    <span id="sync-status-dot" class="w-2 h-2 rounded-full bg-[#15803D]" aria-hidden="true"></span>
                                    <span id="last-updated-text">Memuat...</span>
                                </span>
                            </div>

                            <!-- Lonceng Smart Alerts -->
                            <div class="relative">
                                <button id="btn-alerts-toggle" type="button" aria-label="Buka panel Smart Alerts"
                                    aria-expanded="false" aria-controls="alerts-popover"
                                    class="relative min-w-[44px] min-h-[44px] rounded-xl border border-[#E2E8F0] bg-white text-[#0F172A] inline-flex items-center justify-center hover:bg-[#EFF6FF] hover:text-[#1E40AF]">
                                    <i data-lucide="bell" class="w-5 h-5" aria-hidden="true"></i>
                                    <span id="alerts-count-badge" class="absolute -top-1.5 -right-1.5 min-w-[20px] h-5 px-1 rounded-full bg-[#2563EB] text-white text-[11px] font-bold flex items-center justify-center tabular-nums">
                                        0
                                    </span>
                                </button>

                                <!-- Popover Smart Alerts -->
                                <div id="alerts-popover" role="region" aria-label="Daftar Smart Alerts"
                                    class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white border border-[#E2E8F0] rounded-2xl shadow-xl z-40 p-4">
                                    <div class="flex items-center justify-between pb-3 border-b border-[#E2E8F0]">
                                        <div>
                                            <h2 class="text-sm font-bold text-[#0F172A]">Smart Alerts &amp; Insight</h2>
                                            <p class="text-xs text-[#475569]">Deteksi otomatis dari 9 SQL Views</p>
                                        </div>
                                        <button id="btn-close-alerts" type="button" aria-label="Tutup panel Smart Alerts"
                                            class="min-w-[36px] min-h-[36px] rounded-lg text-[#475569] hover:bg-slate-100 inline-flex items-center justify-center">
                                            <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <div id="alerts-popover-list" class="mt-3 space-y-2.5 max-h-80 overflow-y-auto"></div>
                                </div>
                            </div>

                            <!-- Info User Login & Tombol Logout -->
                            <div class="flex items-center gap-2 pl-2 sm:border-l sm:border-[#E2E8F0]">
                                <div class="px-3 py-1.5 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] min-h-[44px] flex items-center gap-2">
                                    <span class="text-xs font-bold text-[#0F172A] truncate max-w-[140px]"><?php echo $authNama; ?></span>
                                    <span class="px-2 py-0.5 rounded-md bg-[#EFF6FF] text-[#1E40AF] text-[11px] font-bold uppercase tracking-wide"><?php echo $authRole; ?></span>
                                </div>
                                <button id="btn-logout" type="button" aria-label="Logout dari sistem"
                                    class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C] text-xs sm:text-sm font-bold inline-flex items-center gap-1.5 hover:bg-[#FEE2E2] transition-colors">
                                    <i data-lucide="log-out" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                                    <span>Logout</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Global Filter Bar -->
                    <div id="global-filter-bar" class="flex flex-wrap items-end gap-3 pt-1">
                        <div>
                            <span class="block text-xs font-semibold text-[#475569] mb-1">Periode Cepat</span>
                            <div class="inline-flex flex-wrap items-center gap-1 bg-[#F8FAFC] border border-[#E2E8F0] p-1 rounded-xl" role="group" aria-label="Pilih filter periode cepat">
                                <button type="button" data-periode-filter="all" aria-pressed="true"
                                    class="periode-btn min-h-[36px] px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold">
                                    Semua
                                </button>
                                <button type="button" data-periode-filter="today" aria-pressed="false"
                                    class="periode-btn min-h-[36px] px-3 py-1.5 rounded-lg text-[#475569] hover:text-[#0F172A] text-xs font-semibold">
                                    Hari Ini
                                </button>
                                <button type="button" data-periode-filter="month" aria-pressed="false"
                                    class="periode-btn min-h-[36px] px-3 py-1.5 rounded-lg text-[#475569] hover:text-[#0F172A] text-xs font-semibold">
                                    Bulan Ini
                                </button>
                                <button type="button" data-periode-filter="year" aria-pressed="false"
                                    class="periode-btn min-h-[36px] px-3 py-1.5 rounded-lg text-[#475569] hover:text-[#0F172A] text-xs font-semibold">
                                    Tahun Ini
                                </button>
                            </div>
                        </div>

                        <div class="w-full sm:w-auto sm:min-w-[130px]">
                            <label for="filter-tahun" class="block text-xs font-semibold text-[#475569] mb-1">Tahun</label>
                            <select id="filter-tahun" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A] font-medium">
                                <option value="">Semua Tahun</option>
                            </select>
                        </div>

                        <div class="w-full sm:w-auto sm:min-w-[140px]">
                            <label for="filter-bulan" class="block text-xs font-semibold text-[#475569] mb-1">Bulan</label>
                            <select id="filter-bulan" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A] font-medium">
                                <option value="">Semua Bulan</option>
                            </select>
                        </div>

                        <div class="w-full sm:w-auto sm:min-w-[155px]">
                            <label for="filter-tipe-kamar" class="block text-xs font-semibold text-[#475569] mb-1">Tipe Kamar</label>
                            <select id="filter-tipe-kamar" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A] font-medium">
                                <option value="">Semua Tipe Kamar</option>
                            </select>
                        </div>

                        <div class="w-full sm:w-auto sm:min-w-[165px]">
                            <label for="filter-status" class="block text-xs font-semibold text-[#475569] mb-1">Status Reservasi</label>
                            <select id="filter-status" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A] font-medium">
                                <option value="">Semua Status</option>
                            </select>
                        </div>

                        <div class="flex items-center gap-2">
                            <button id="btn-reset-filters" type="button"
                                class="hidden min-h-[44px] px-3.5 py-2 rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] text-[#1E40AF] text-sm font-semibold inline-flex items-center gap-1.5 hover:bg-[#DBEAFE]">
                                <i data-lucide="rotate-ccw" class="w-4 h-4" aria-hidden="true"></i>
                                <span>Reset Filter</span>
                            </button>
                        </div>

                        <!-- Active Cross-Filter Chips -->
                        <div id="active-filter-chips" class="flex flex-wrap items-center gap-2 ml-auto"></div>
                    </div>
                </div>
            </header>

            <!-- Konten Utama -->
            <main id="main-content" class="flex-1 px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                <!-- Error State: Panduan jika MySQL XAMPP belum menyala -->
                <section id="error-state-panel" class="hidden card-surface border-[#FECACA] bg-[#FEF2F2] p-6" role="alert">
                    <div class="flex flex-col sm:flex-row sm:items-start gap-4">
                        <div class="w-11 h-11 rounded-xl bg-[#FEE2E2] text-[#B91C1C] flex items-center justify-center shrink-0">
                            <i data-lucide="database-zap" class="w-5 h-5" aria-hidden="true"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <h2 class="text-base font-bold text-[#991B1B]">Koneksi ke MySQL XAMPP Belum Terhubung</h2>
                            <p id="error-state-message" class="mt-1 text-sm text-[#7F1D1D]">
                                Tidak dapat mengambil data dari database <code class="font-mono font-semibold">erp_homestay_batam_simple</code>.
                            </p>
                            <ol class="mt-3 list-decimal list-inside text-sm text-[#7F1D1D] space-y-1">
                                <li>Buka <strong>XAMPP Control Panel</strong> dan pastikan modul <strong>Apache</strong> serta <strong>MySQL</strong> berstatus <em>Running</em> (port 3306).</li>
                                <li>Pastikan database <code class="font-mono">erp_homestay_batam_simple</code> dan ke-9 SQL Views BI sudah dibuat di phpMyAdmin.</li>
                                <li>Periksa konfigurasi kredensial di <code class="font-mono">config/database.php</code>.</li>
                            </ol>
                            <div class="mt-4">
                                <button id="btn-retry-connection" type="button"
                                    class="min-h-[44px] px-4 py-2 rounded-xl bg-[#B91C1C] text-white text-sm font-semibold inline-flex items-center gap-2 hover:bg-[#991B1B]">
                                    <i data-lucide="refresh-cw" class="w-4 h-4" aria-hidden="true"></i>
                                    <span>Coba Sambungkan Ulang</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Loading Skeleton State -->
                <section id="loading-skeleton-panel" class="space-y-6" aria-live="polite" aria-label="Memuat data analitik">
                    <div class="flex items-center gap-2 text-sm font-medium text-[#475569]">
                        <i data-lucide="loader-2" class="w-4 h-4 animate-spin text-[#2563EB]" aria-hidden="true"></i>
                        <span>Mengambil data dari 9 SQL Views MySQL XAMPP...</span>
                    </div>
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                        <div class="lg:col-span-7 card-surface p-6 space-y-4">
                            <div class="skeleton-block h-5 w-48"></div>
                            <div class="skeleton-block h-10 w-64"></div>
                            <div class="skeleton-block h-3 w-full"></div>
                            <div class="grid grid-cols-3 gap-3 pt-2">
                                <div class="skeleton-block h-16"></div>
                                <div class="skeleton-block h-16"></div>
                                <div class="skeleton-block h-16"></div>
                            </div>
                        </div>
                        <div class="lg:col-span-5 card-surface p-6 space-y-4">
                            <div class="skeleton-block h-5 w-40"></div>
                            <div class="skeleton-block h-44 w-full"></div>
                        </div>
                    </div>
                </section>

                <!-- Dashboard Content Wrapper -->
                <div id="dashboard-content" class="hidden space-y-6">
                    <!-- SEKSI 1: HERO REVENUE & TREN BULANAN (Tampil di Overview & Pendapatan) -->
                    <section data-section-tabs="overview,pendapatan" class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                        <!-- Top Hero Card: Total Pendapatan, Tingkat Penyelesaian & Inset Alert -->
                        <article class="lg:col-span-7 card-surface p-5 sm:p-6 flex flex-col justify-between gap-5">
                            <div class="flex flex-col xl:flex-row xl:items-start justify-between gap-5">
                                <div class="flex-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold bg-[#EFF6FF] text-[#1E40AF]">
                                            <i data-lucide="wallet" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                            Total Pendapatan Kamar
                                        </span>
                                        <span id="kpi-pendapatan-mom-badge" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold bg-[#DCFCE7] text-[#15803D] tabular-nums">
                                            Memuat...
                                        </span>
                                    </div>

                                    <p id="kpi-total-pendapatan" class="mt-3 text-3xl sm:text-4xl font-extrabold text-[#0F172A] tracking-tight tabular-nums">
                                        Rp 0
                                    </p>
                                    <p id="kpi-pendapatan-mom-note" class="mt-1 text-xs font-medium text-[#475569]">
                                        Perbandingan periode dari v_bi_pendapatan_per_tahun_bulan
                                    </p>

                                    <!-- Progress Bar Tingkat Penyelesaian Reservasi -->
                                    <div class="mt-5">
                                        <div class="flex items-center justify-between text-xs font-semibold mb-1.5">
                                            <span class="text-[#475569]">Tingkat Penyelesaian &amp; Check-in Aktif</span>
                                            <span id="kpi-completion-rate" class="text-[#1E40AF] tabular-nums">0%</span>
                                        </div>
                                        <div class="w-full h-2.5 bg-[#EFF6FF] rounded-full overflow-hidden border border-[#DBEAFE]" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="kpi-completion-bar-wrap" aria-label="Persentase penyelesaian reservasi">
                                            <div id="kpi-completion-bar" class="h-full bg-[#2563EB] rounded-full transition-all duration-300" style="width: 0%"></div>
                                        </div>
                                        <p id="kpi-completion-caption" class="mt-1 text-xs text-[#475569] tabular-nums">
                                            0 dari 0 total reservasi
                                        </p>
                                    </div>
                                </div>

                                <!-- Inset Smart Alert Ringkas -->
                                <div class="xl:w-64 shrink-0 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-4 flex flex-col justify-between gap-3">
                                    <div>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs font-bold text-[#0F172A]">Insight Utama</span>
                                            <button type="button" id="btn-hero-open-alerts" class="text-xs font-semibold text-[#1E40AF] hover:underline">
                                                Semua
                                            </button>
                                        </div>
                                        <div id="hero-primary-alert" class="mt-2.5 space-y-1">
                                            <p class="text-xs font-semibold text-[#1E40AF]">Memeriksa anomali...</p>
                                            <p class="text-xs text-[#475569] leading-relaxed">-</p>
                                        </div>
                                    </div>
                                    <div class="flex flex-col gap-2">
                                        <a href="booking_erp.php"
                                            class="w-full min-h-[38px] px-3 py-1.5 rounded-lg bg-[#EFF6FF] border border-[#DBEAFE] text-[#1E40AF] text-xs font-semibold hover:bg-[#DBEAFE] transition-colors inline-flex items-center justify-center gap-1">
                                            <span>Kelola Booking Kamar</span>
                                            <span aria-hidden="true">→</span>
                                        </a>
                                        <button type="button" data-action="scroll-to-table" data-table="reservasi"
                                            class="w-full min-h-[40px] px-3 py-2 rounded-lg bg-[#2563EB] text-white text-xs font-semibold hover:bg-[#1D4ED8] transition-colors">
                                            Periksa Data Reservasi
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Mini-KPI di Bawah Hero -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 pt-4 border-t border-[#E2E8F0]">
                                <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] px-4 py-3 flex flex-col justify-between">
                                    <div>
                                        <p class="text-xs font-semibold text-[#1E40AF]">Pemasukan Hari Ini</p>
                                        <p id="kpi-pemasukan-hari-ini" class="mt-1 text-lg font-extrabold text-[#0F172A] tabular-nums">Rp 0</p>
                                        <p id="kpi-pemasukan-hari-ini-note" class="text-xs text-[#475569] tabular-nums">0 transaksi bayar</p>
                                    </div>
                                    <button type="button" data-action="switch-tab" data-target="keuangan"
                                        class="mt-1.5 text-left text-[11px] font-bold text-[#1E40AF] hover:underline">
                                        Lihat Keuangan Harian
                                    </button>
                                </div>
                                <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] px-4 py-3">
                                    <p class="text-xs font-medium text-[#475569]">Malam Terjual</p>
                                    <p id="kpi-total-malam" class="mt-1 text-lg font-extrabold text-[#0F172A] tabular-nums">0 Malam</p>
                                    <p id="kpi-reservasi-aktif-note" class="text-xs text-[#475569] tabular-nums">0 reservasi aktif</p>
                                </div>
                                <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] px-4 py-3">
                                    <p class="text-xs font-medium text-[#475569]">Rata-rata / Reservasi</p>
                                    <p id="kpi-avg-reservasi" class="mt-1 text-lg font-extrabold text-[#0F172A] tabular-nums">Rp 0</p>
                                    <p class="text-xs text-[#475569]">Nilai per transaksi aktif</p>
                                </div>
                                <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] px-4 py-3">
                                    <div class="flex items-center justify-between gap-1">
                                        <p class="text-xs font-medium text-[#475569]">Total Pengadaan</p>
                                        <span id="kpi-pembelian-mom-badge" class="text-[11px] font-semibold px-1.5 py-0.5 rounded bg-[#EFF6FF] text-[#1E40AF] tabular-nums">-</span>
                                    </div>
                                    <p id="kpi-total-pembelian" class="mt-1 text-lg font-extrabold text-[#0F172A] tabular-nums">Rp 0</p>
                                    <p id="kpi-pembelian-mom-note" class="text-xs text-[#475569] tabular-nums">0 Purchase Order</p>
                                </div>
                            </div>
                        </article>

                        <!-- Highlight Card Biru Solid: Tren Pendapatan Bulanan -->
                        <article class="lg:col-span-5 card-highlight-blue p-5 sm:p-6 flex flex-col justify-between">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="text-xs font-semibold text-[#DBEAFE]">v_bi_pendapatan_per_tahun_bulan</p>
                                    <h2 class="text-lg font-bold text-white mt-0.5">Tren Pendapatan Bulanan</h2>
                                </div>
                                <!-- Chart Type Switcher -->
                                <div class="inline-flex items-center gap-1 bg-white/15 p-1 rounded-lg" role="group" aria-label="Pilih tipe grafik tren pendapatan">
                                    <button type="button" data-chart-switch="trend" data-chart-type="line" aria-pressed="true"
                                        class="chart-switch-btn px-2.5 py-1 rounded-md text-xs font-semibold bg-white text-[#1E40AF]">
                                        Line
                                    </button>
                                    <button type="button" data-chart-switch="trend" data-chart-type="area" aria-pressed="false"
                                        class="chart-switch-btn px-2.5 py-1 rounded-md text-xs font-semibold text-white hover:bg-white/15">
                                        Area
                                    </button>
                                    <button type="button" data-chart-switch="trend" data-chart-type="bar" aria-pressed="false"
                                        class="chart-switch-btn px-2.5 py-1 rounded-md text-xs font-semibold text-white hover:bg-white/15">
                                        Bar
                                    </button>
                                </div>
                            </div>

                            <div class="relative h-52 my-4">
                                <canvas id="chart-pendapatan-bulanan" aria-label="Grafik tren pendapatan bulanan" role="img"></canvas>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-white/20">
                                <div>
                                    <p class="text-xs text-[#DBEAFE]">Periode Terakhir</p>
                                    <p id="highlight-latest-period" class="text-sm font-bold text-white tabular-nums">-</p>
                                </div>
                                <button type="button" data-action="switch-tab" data-target="pendapatan"
                                    class="min-h-[40px] px-3.5 py-1.5 rounded-lg bg-white text-[#1E40AF] text-xs font-bold hover:bg-[#EFF6FF] transition-colors">
                                    Analisis Okupansi
                                </button>
                            </div>
                        </article>
                    </section>

                    <!-- SEKSI 1B: STATUS KESIAPAN KAMAR REAL-TIME (Tampil di Overview) -->
                    <section data-section-tabs="overview" aria-label="Status Kesiapan Kamar Real-Time" class="card-surface p-5 sm:p-6 space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-base sm:text-lg font-bold text-[#0F172A]">Status Kesiapan Kamar Real-Time</h2>
                                    <span id="overview-readiness-badge" class="px-2.5 py-0.5 rounded-md bg-[#EFF6FF] text-[#1E40AF] text-xs font-bold tabular-nums">
                                        0% Siap Huni
                                    </span>
                                </div>
                                <p id="overview-readiness-subtitle" class="text-xs text-[#475569] mt-0.5">
                                    Proporsi kondisi fisik kamar homestay saat ini (Siap, Penuh, Kotor, Perbaikan)
                                </p>
                            </div>
                            <a href="booking_erp.php#housekeeping-section"
                                class="min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs sm:text-sm font-bold inline-flex items-center justify-center gap-1.5 shadow-sm transition-colors shrink-0">
                                <span>Kelola Status Kamar →</span>
                            </a>
                        </div>

                        <!-- Stacked Proportion Bar -->
                        <div id="overview-readiness-bar" role="img" aria-label="Proporsi kesiapan kamar"
                            class="w-full h-3.5 rounded-full bg-[#F1F5F9] border border-[#E2E8F0] overflow-hidden flex">
                            <div id="bar-seg-Tersedia" class="h-full bg-[#16A34A] transition-all duration-300" style="width: 0%"></div>
                            <div id="bar-seg-Terisi" class="h-full bg-[#2563EB] transition-all duration-300" style="width: 0%"></div>
                            <div id="bar-seg-Kotor" class="h-full bg-[#D97706] transition-all duration-300" style="width: 0%"></div>
                            <div id="bar-seg-Maintenance" class="h-full bg-[#DC2626] transition-all duration-300" style="width: 0%"></div>
                        </div>

                        <!-- 4 Status Proportion Tiles -->
                        <div id="overview-readiness-grid" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                            <div class="rounded-xl border border-[#BBF7D0] bg-[#DCFCE7]/40 p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#15803D]">
                                        <span class="w-2.5 h-2.5 rounded-full bg-[#15803D]" aria-hidden="true"></span>
                                        <span>Siap / Bersih</span>
                                    </span>
                                    <span id="ov-room-pct-Tersedia" class="text-xs font-bold text-[#15803D] tabular-nums">0%</span>
                                </div>
                                <p id="ov-room-count-Tersedia" class="mt-1.5 text-2xl font-extrabold text-[#0F172A] tabular-nums">0 Kamar</p>
                                <p id="ov-room-list-Tersedia" class="mt-1 text-xs text-[#166534] font-medium truncate">Memuat...</p>
                            </div>

                            <div class="rounded-xl border border-[#BFDBFE] bg-[#EFF6FF]/60 p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E40AF]">
                                        <span class="w-2.5 h-2.5 rounded-full bg-[#2563EB]" aria-hidden="true"></span>
                                        <span>Penuh / Terisi</span>
                                    </span>
                                    <span id="ov-room-pct-Terisi" class="text-xs font-bold text-[#1E40AF] tabular-nums">0%</span>
                                </div>
                                <p id="ov-room-count-Terisi" class="mt-1.5 text-2xl font-extrabold text-[#0F172A] tabular-nums">0 Kamar</p>
                                <p id="ov-room-list-Terisi" class="mt-1 text-xs text-[#1E3A8A] font-medium truncate">Memuat...</p>
                            </div>

                            <div class="rounded-xl border border-[#FDE68A] bg-[#FEF3C7]/50 p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#92400E]">
                                        <span class="w-2.5 h-2.5 rounded-full bg-[#D97706]" aria-hidden="true"></span>
                                        <span>Kotor</span>
                                    </span>
                                    <span id="ov-room-pct-Kotor" class="text-xs font-bold text-[#92400E] tabular-nums">0%</span>
                                </div>
                                <p id="ov-room-count-Kotor" class="mt-1.5 text-2xl font-extrabold text-[#0F172A] tabular-nums">0 Kamar</p>
                                <p id="ov-room-list-Kotor" class="mt-1 text-xs text-[#92400E] font-medium truncate">Memuat...</p>
                            </div>

                            <div class="rounded-xl border border-[#FECACA] bg-[#FEE2E2]/50 p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#B91C1C]">
                                        <span class="w-2.5 h-2.5 rounded-full bg-[#DC2626]" aria-hidden="true"></span>
                                        <span>Perbaikan</span>
                                    </span>
                                    <span id="ov-room-pct-Maintenance" class="text-xs font-bold text-[#B91C1C] tabular-nums">0%</span>
                                </div>
                                <p id="ov-room-count-Maintenance" class="mt-1.5 text-2xl font-extrabold text-[#0F172A] tabular-nums">0 Kamar</p>
                                <p id="ov-room-list-Maintenance" class="mt-1 text-xs text-[#991B1B] font-medium truncate">Memuat...</p>
                            </div>
                        </div>
                    </section>

                    <!-- SEKSI 1C: RINGKASAN AKTIVITAS TAMU HARI INI (Check-In, Check-Out, Booking Hari Ini) -->
                    <section data-section-tabs="overview" aria-label="Ringkasan Tamu Hari Ini" class="card-surface p-5 sm:p-6 space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-base sm:text-lg font-bold text-[#0F172A]">Aktivitas Tamu Hari Ini</h2>
                                    <span id="today-date-badge" class="px-2.5 py-0.5 rounded-md bg-[#EFF6FF] text-[#1E40AF] text-xs font-bold tabular-nums">
                                        Hari Ini
                                    </span>
                                </div>
                                <p class="text-xs text-[#475569] mt-0.5">
                                    Monitoring jadwal Tamu Check-In, status Check-Out hari ini, dan Booking dengan jadwal kedatangan hari ini
                                </p>
                            </div>
                            <a href="booking_erp.php"
                                class="min-h-[44px] px-4 py-2 rounded-xl border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs sm:text-sm font-bold inline-flex items-center justify-center gap-1.5 hover:bg-[#DBEAFE] transition-colors shrink-0">
                                <span>Proses Check-In / Out</span>
                            </a>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                            <!-- Check-In Hari Ini -->
                            <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 flex flex-col gap-3">
                                <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-[#E2E8F0]">
                                    <h3 class="text-sm font-bold text-[#0F172A]">Tamu Check-In Hari Ini</h3>
                                    <span id="today-checkin-count" class="px-2.5 py-0.5 rounded-md bg-[#EFF6FF] text-[#1E40AF] text-xs font-extrabold tabular-nums">0</span>
                                </div>
                                <div id="today-checkin-list" class="space-y-2.5 text-xs"></div>
                            </div>

                            <!-- Check-Out Hari Ini -->
                            <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 flex flex-col gap-3">
                                <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-[#E2E8F0]">
                                    <h3 class="text-sm font-bold text-[#0F172A]">Tamu Check-Out Hari Ini</h3>
                                    <span id="today-checkout-count" class="px-2.5 py-0.5 rounded-md bg-[#FEF3C7] text-[#92400E] text-xs font-extrabold tabular-nums">0</span>
                                </div>
                                <div id="today-checkout-list" class="space-y-2.5 text-xs"></div>
                            </div>

                            <!-- Booking Hari Ini -->
                            <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 flex flex-col gap-3">
                                <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-[#E2E8F0]">
                                    <h3 class="text-sm font-bold text-[#0F172A]">Tamu Booking Hari Ini</h3>
                                    <span id="today-booking-count" class="px-2.5 py-0.5 rounded-md bg-[#DCFCE7] text-[#15803D] text-xs font-extrabold tabular-nums">0</span>
                                </div>
                                <div id="today-booking-list" class="space-y-2.5 text-xs"></div>
                            </div>
                        </div>
                    </section>

                    <!-- SEKSI 2: PENDAPATAN PER TIPE KAMAR, DONUT STATUS RESERVASI & SMART ALERTS -->
                    <section data-section-tabs="overview,pendapatan" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-12 gap-5">
                        <!-- Bar Chart Pendapatan per Tipe Kamar (Click-to-Filter) -->
                        <article class="xl:col-span-5 card-surface p-5 sm:p-6 flex flex-col justify-between">
                            <div class="flex items-start justify-between gap-2 mb-4">
                                <div>
                                    <h2 class="text-base font-bold text-[#0F172A]">Pendapatan per Tipe Kamar</h2>
                                    <p class="text-xs text-[#475569]">Klik batang grafik untuk memfilter detail di bawah</p>
                                </div>
                                <div class="inline-flex items-center gap-1 bg-[#F8FAFC] border border-[#E2E8F0] p-1 rounded-lg" role="group" aria-label="Ubah tipe grafik pendapatan tipe kamar">
                                    <button type="button" data-chart-switch="roomType" data-chart-type="bar" aria-pressed="true"
                                        class="chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold bg-[#2563EB] text-white">
                                        Vertikal
                                    </button>
                                    <button type="button" data-chart-switch="roomType" data-chart-type="horizontalBar" aria-pressed="false"
                                        class="chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold text-[#475569] hover:text-[#0F172A]">
                                        Horizontal
                                    </button>
                                </div>
                            </div>
                            <div class="relative h-60">
                                <canvas id="chart-pendapatan-tipe" aria-label="Grafik pendapatan per tipe kamar" role="img"></canvas>
                            </div>
                            <div id="room-type-legend" class="mt-4 grid grid-cols-3 gap-2 pt-3 border-t border-[#E2E8F0] text-xs"></div>
                        </article>

                        <!-- Donut Chart Status Reservasi (Click-to-Filter) -->
                        <article class="xl:col-span-4 card-surface p-5 sm:p-6 flex flex-col justify-between">
                            <div class="flex items-start justify-between gap-2 mb-4">
                                <div>
                                    <h2 class="text-base font-bold text-[#0F172A]">Distribusi Status Reservasi</h2>
                                    <p class="text-xs text-[#475569]">Klik segmen untuk filter tabel reservasi</p>
                                </div>
                                <div class="inline-flex items-center gap-1 bg-[#F8FAFC] border border-[#E2E8F0] p-1 rounded-lg" role="group" aria-label="Ubah tipe grafik status reservasi">
                                    <button type="button" data-chart-switch="status" data-chart-type="doughnut" aria-pressed="true"
                                        class="chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold bg-[#2563EB] text-white">
                                        Donut
                                    </button>
                                    <button type="button" data-chart-switch="status" data-chart-type="bar" aria-pressed="false"
                                        class="chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold text-[#475569] hover:text-[#0F172A]">
                                        Bar
                                    </button>
                                </div>
                            </div>
                            <div class="relative h-52 flex items-center justify-center">
                                <canvas id="chart-status-reservasi" aria-label="Grafik status reservasi" role="img"></canvas>
                            </div>
                            <div id="status-legend-list" class="mt-4 space-y-2 pt-3 border-t border-[#E2E8F0]"></div>
                        </article>

                        <!-- Smart Alerts & Anomaly Insights Card -->
                        <article class="md:col-span-2 xl:col-span-3 card-surface p-5 sm:p-6 flex flex-col">
                            <div class="flex items-center justify-between gap-2 mb-4">
                                <div>
                                    <h2 class="text-base font-bold text-[#0F172A]">Smart Alerts</h2>
                                    <p class="text-xs text-[#475569]">Anomali &amp; temuan kunci otomatis</p>
                                </div>
                                <span class="w-8 h-8 rounded-lg bg-[#EFF6FF] text-[#1E40AF] flex items-center justify-center" aria-hidden="true">
                                    <i data-lucide="activity" class="w-4 h-4"></i>
                                </span>
                            </div>
                            <div id="smart-alerts-list" class="space-y-3 flex-1"></div>
                        </article>
                    </section>

                    <!-- SEKSI 3: PENGADAAN, SUPPLIER & MUTASI STOK (Tampil di Overview & Pengadaan) -->
                    <section data-section-tabs="overview,pengadaan" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-12 gap-5">
                        <!-- Pembelian per Kategori -->
                        <article class="xl:col-span-4 card-surface p-5 sm:p-6 flex flex-col justify-between">
                            <div class="flex items-start justify-between gap-2 mb-4">
                                <div>
                                    <h2 class="text-base font-bold text-[#0F172A]">Belanja per Kategori Material</h2>
                                    <p class="text-xs text-[#475569]">Sumber: v_bi_pembelian_per_kategori</p>
                                </div>
                                <div class="inline-flex items-center gap-1 bg-[#F8FAFC] border border-[#E2E8F0] p-1 rounded-lg" role="group" aria-label="Ubah tipe grafik kategori pembelian">
                                    <button type="button" data-chart-switch="procCategory" data-chart-type="doughnut" aria-pressed="true"
                                        class="chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold bg-[#2563EB] text-white">
                                        Donut
                                    </button>
                                    <button type="button" data-chart-switch="procCategory" data-chart-type="bar" aria-pressed="false"
                                        class="chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold text-[#475569] hover:text-[#0F172A]">
                                        Bar
                                    </button>
                                </div>
                            </div>
                            <div class="relative h-52">
                                <canvas id="chart-pembelian-kategori" aria-label="Grafik pembelian per kategori material" role="img"></canvas>
                            </div>
                            <div id="kategori-legend-list" class="mt-4 space-y-2 pt-3 border-t border-[#E2E8F0]"></div>
                        </article>

                        <!-- Performa Supplier -->
                        <article class="xl:col-span-4 card-surface p-5 sm:p-6 flex flex-col justify-between">
                            <div class="mb-4">
                                <h2 class="text-base font-bold text-[#0F172A]">Performa &amp; Belanja Supplier</h2>
                                <p class="text-xs text-[#475569]">Sumber: v_bi_pembelian_per_supplier</p>
                            </div>
                            <div class="relative h-56">
                                <canvas id="chart-pembelian-supplier" aria-label="Grafik belanja per supplier" role="img"></canvas>
                            </div>
                            <div id="supplier-summary-list" class="mt-4 space-y-2 pt-3 border-t border-[#E2E8F0]"></div>
                        </article>

                        <!-- Mutasi Stok Bulanan (IN vs OUT) -->
                        <article class="md:col-span-2 xl:col-span-4 card-surface p-5 sm:p-6 flex flex-col justify-between">
                            <div class="flex items-start justify-between gap-2 mb-4">
                                <div>
                                    <h2 class="text-base font-bold text-[#0F172A]">Mutasi Stok Masuk vs Keluar</h2>
                                    <p class="text-xs text-[#475569]">Sumber: v_bi_mutasi_per_tahun_bulan</p>
                                </div>
                                <div class="inline-flex items-center gap-1 bg-[#F8FAFC] border border-[#E2E8F0] p-1 rounded-lg" role="group" aria-label="Pilih metrik mutasi stok">
                                    <button type="button" data-chart-switch="mutasiMetric" data-chart-type="nilai" aria-pressed="true"
                                        class="chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold bg-[#2563EB] text-white">
                                        Nilai (Rp)
                                    </button>
                                    <button type="button" data-chart-switch="mutasiMetric" data-chart-type="qty" aria-pressed="false"
                                        class="chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold text-[#475569] hover:text-[#0F172A]">
                                        Qty
                                    </button>
                                </div>
                            </div>
                            <div class="relative h-56">
                                <canvas id="chart-mutasi-stok" aria-label="Grafik mutasi stok masuk dan keluar" role="img"></canvas>
                            </div>
                            <div class="mt-4 grid grid-cols-2 gap-3 pt-3 border-t border-[#E2E8F0]">
                                <div class="rounded-lg bg-[#EFF6FF] px-3 py-2">
                                    <p class="text-[11px] font-semibold text-[#1E40AF]">Total Masuk (IN)</p>
                                    <p id="mutasi-in-summary" class="text-sm font-bold text-[#0F172A] tabular-nums">-</p>
                                </div>
                                <div class="rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] px-3 py-2">
                                    <p class="text-[11px] font-semibold text-[#475569]">Total Keluar (OUT)</p>
                                    <p id="mutasi-out-summary" class="text-sm font-bold text-[#0F172A] tabular-nums">-</p>
                                </div>
                            </div>
                        </article>
                    </section>

                    <!-- SEKSI 4: KATALOG AMENITIES PER TIPE KAMAR (Ringkasan Kartu di Tab Katalog) -->
                    <section data-section-tabs="katalog" class="hidden space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-[#0F172A]">Standar Amenities per Tipe Kamar</h2>
                                <p class="text-xs text-[#475569]">Kebutuhan material per kamar per malam dari <code class="font-mono">v_amenities_tipe_kamar</code></p>
                            </div>
                        </div>
                        <div id="amenities-cards-grid" class="grid grid-cols-1 md:grid-cols-3 gap-5"></div>
                    </section>

                    <!-- SEKSI 4B: MODUL KEUANGAN, LAPORAN HARIAN, INVOICE & PIUTANG CHECK-OUT -->
                    <section data-section-tabs="keuangan" class="hidden space-y-6" aria-label="Keuangan, Laporan Harian, Invoice dan Piutang">
                        <!-- Toast Notifikasi Keuangan -->
                        <div id="finance-toast" role="status" aria-live="polite"
                            class="hidden card-highlight-blue p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-start sm:items-center gap-3">
                                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center shrink-0" aria-hidden="true">
                                    <i data-lucide="check-circle-2" class="w-5 h-5 text-white"></i>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold text-[#DBEAFE]">Transaksi Keuangan Tersimpan</p>
                                    <p id="finance-toast-message" class="text-sm font-bold text-white"></p>
                                </div>
                            </div>
                            <button id="btn-close-finance-toast" type="button" aria-label="Tutup notifikasi keuangan"
                                class="min-w-[40px] min-h-[40px] rounded-xl bg-white/15 text-white inline-flex items-center justify-center hover:bg-white/25 shrink-0">
                                <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                            </button>
                        </div>

                        <!-- 4 KPI Keuangan Periode Aktif -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                            <article class="card-surface p-5">
                                <p class="text-xs font-semibold text-[#1E40AF]">Total Pemasukan Pembayaran</p>
                                <p id="fin-kpi-pemasukan" class="mt-2 text-2xl font-extrabold text-[#0F172A] tabular-nums">Rp 0</p>
                                <p id="fin-kpi-pemasukan-note" class="mt-1 text-xs text-[#475569]">Berdasarkan tanggal bayar aktual</p>
                            </article>
                            <article class="card-surface p-5">
                                <p class="text-xs font-semibold text-[#475569]">Pengeluaran Pembelian (PO)</p>
                                <p id="fin-kpi-pengeluaran" class="mt-2 text-2xl font-extrabold text-[#0F172A] tabular-nums">Rp 0</p>
                                <p class="mt-1 text-xs text-[#475569]">Purchase Order aktif non-Batal</p>
                            </article>
                            <article class="card-surface p-5">
                                <p class="text-xs font-semibold text-[#475569]">Selisih Kas Bersih</p>
                                <p id="fin-kpi-selisih" class="mt-2 text-2xl font-extrabold text-[#15803D] tabular-nums">Rp 0</p>
                                <p class="mt-1 text-xs text-[#475569]">Pemasukan dikurangi pengeluaran PO</p>
                            </article>
                            <article class="card-surface border-[#FDE68A] bg-[#FFFBEB]/60 p-5">
                                <p class="text-xs font-bold text-[#92400E]">Piutang Check-Out Belum Lunas</p>
                                <p id="fin-kpi-piutang" class="mt-2 text-2xl font-extrabold text-[#B91C1C] tabular-nums">Rp 0</p>
                                <p id="fin-kpi-piutang-note" class="mt-1 text-xs font-medium text-[#92400E]">0 tamu check-out belum lunas</p>
                            </article>
                        </div>

                        <!-- Laporan Harian & Rekap Keuangan per Hari -->
                        <article class="card-surface p-5 sm:p-6 space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[#E2E8F0]">
                                <div>
                                    <h2 class="text-base sm:text-lg font-bold text-[#0F172A]">Laporan Harian &amp; Rekap Keuangan per Hari</h2>
                                    <p class="text-xs text-[#475569]">Sumber: <code class="font-mono">v_revisi_keuangan_harian</code> (pemasukan per tanggal bayar, pengeluaran PO, dan selisih kas harian)</p>
                                </div>
                                <button type="button" id="btn-export-keuangan-csv"
                                    class="min-h-[44px] px-4 py-2 rounded-xl border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs font-bold inline-flex items-center gap-2 hover:bg-[#DBEAFE] shrink-0">
                                    <i data-lucide="file-spreadsheet" class="w-4 h-4" aria-hidden="true"></i>
                                    <span>Export CSV Laporan Harian</span>
                                </button>
                            </div>

                            <div id="fin-daily-table-wrap" class="overflow-x-auto rounded-xl border border-[#E2E8F0]">
                                <table class="bi-table w-full text-left border-collapse">
                                    <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-bold text-[#475569] uppercase tracking-wide">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">Tanggal</th>
                                            <th scope="col" class="px-4 py-3">Transaksi Masuk</th>
                                            <th scope="col" class="px-4 py-3">Pemasukan Harian</th>
                                            <th scope="col" class="px-4 py-3">PO Aktif</th>
                                            <th scope="col" class="px-4 py-3">Pengeluaran PO</th>
                                            <th scope="col" class="px-4 py-3">Selisih Kas Harian</th>
                                            <th scope="col" class="px-4 py-3 text-right">Rincian</th>
                                        </tr>
                                    </thead>
                                    <tbody id="fin-daily-tbody" class="divide-y divide-[#E2E8F0] text-sm bg-white"></tbody>
                                </table>
                            </div>
                            <div id="fin-daily-empty" class="hidden py-8 text-center text-xs text-[#475569] bg-[#F8FAFC] rounded-xl border border-[#E2E8F0]">
                                Belum ada catatan pemasukan atau pengeluaran PO pada filter periode ini.
                            </div>
                        </article>

                        <!-- Piutang Check-Out (Sisa Tagihan > 0 saat/lewat Check-Out) -->
                        <article class="card-surface p-5 sm:p-6 space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[#E2E8F0]">
                                <div>
                                    <h2 class="text-base sm:text-lg font-bold text-[#0F172A]">Daftar Piutang Check-Out</h2>
                                    <p class="text-xs text-[#475569]">
                                        Definisi: tamu yang sudah check-out (atau melewati jadwal check-out) dengan sisa tagihan &gt; Rp 0 / belum lunas.
                                    </p>
                                </div>
                                <span id="fin-piutang-badge" class="px-3 py-1 rounded-lg bg-[#FEE2E2] text-[#B91C1C] text-xs font-bold tabular-nums self-start sm:self-center">
                                    0 Tagihan Belum Lunas
                                </span>
                            </div>

                            <div id="fin-piutang-table-wrap" class="overflow-x-auto rounded-xl border border-[#E2E8F0]">
                                <table class="bi-table w-full text-left border-collapse">
                                    <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-bold text-[#475569] uppercase tracking-wide">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">Invoice / Res</th>
                                            <th scope="col" class="px-4 py-3">Tamu &amp; Kontak</th>
                                            <th scope="col" class="px-4 py-3">Kamar &amp; Check-Out</th>
                                            <th scope="col" class="px-4 py-3">Kategori</th>
                                            <th scope="col" class="px-4 py-3">Total / Dibayar</th>
                                            <th scope="col" class="px-4 py-3">Sisa Tagihan</th>
                                            <th scope="col" class="px-4 py-3 text-right">Aksi Pelunasan</th>
                                        </tr>
                                    </thead>
                                    <tbody id="fin-piutang-tbody" class="divide-y divide-[#E2E8F0] text-sm bg-white"></tbody>
                                </table>
                            </div>
                            <div id="fin-piutang-empty" class="hidden py-8 text-center text-xs text-[#15803D] font-semibold bg-[#DCFCE7]/40 rounded-xl border border-[#BBF7D0]">
                                Seluruh tagihan check-out sudah lunas (Rp 0 piutang).
                            </div>
                        </article>

                        <!-- Daftar Seluruh Invoice Reservasi -->
                        <article class="card-surface p-5 sm:p-6 space-y-4">
                            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 pb-4 border-b border-[#E2E8F0]">
                                <div>
                                    <h2 class="text-base sm:text-lg font-bold text-[#0F172A]">Daftar Invoice &amp; Tagihan Tamu</h2>
                                    <p class="text-xs text-[#475569]">Terhubung dengan reservasi, kamar, biaya folio tambahan, dan riwayat pembayaran</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <label for="fin-invoice-status-filter" class="sr-only">Filter status bayar invoice</label>
                                    <select id="fin-invoice-status-filter" class="min-h-[44px] px-3 py-2 text-xs font-semibold bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A]">
                                        <option value="all">Semua Status Bayar</option>
                                        <option value="unpaid">Belum Lunas &amp; Sebagian</option>
                                        <option value="Lunas">Lunas Saja</option>
                                    </select>
                                    <label for="fin-invoice-search" class="sr-only">Cari invoice atau tamu</label>
                                    <input id="fin-invoice-search" type="search" placeholder="Cari tamu, kamar, #Inv..."
                                        class="min-h-[44px] px-3.5 py-2 text-xs bg-[#F8FAFC] border border-[#E2E8F0] rounded-xl text-[#0F172A] placeholder-[#475569]">
                                </div>
                            </div>

                            <div id="fin-invoice-table-wrap" class="overflow-x-auto rounded-xl border border-[#E2E8F0]">
                                <table class="bi-table w-full text-left border-collapse">
                                    <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-bold text-[#475569] uppercase tracking-wide">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">Invoice</th>
                                            <th scope="col" class="px-4 py-3">Tamu &amp; Kamar</th>
                                            <th scope="col" class="px-4 py-3">Rincian (Kamar + Folio)</th>
                                            <th scope="col" class="px-4 py-3">Total / Dibayar / Sisa</th>
                                            <th scope="col" class="px-4 py-3">Status</th>
                                            <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="fin-invoice-tbody" class="divide-y divide-[#E2E8F0] text-sm bg-white"></tbody>
                                </table>
                            </div>
                            <div id="fin-invoice-empty" class="hidden py-8 text-center text-xs text-[#475569] bg-[#F8FAFC] rounded-xl border border-[#E2E8F0]">
                                Tidak ada data invoice yang cocok dengan filter ini.
                            </div>
                        </article>

                        <!-- Riwayat Pembayaran Masuk (invoice_payments) -->
                        <article class="card-surface p-5 sm:p-6 space-y-4">
                            <div class="pb-3 border-b border-[#E2E8F0]">
                                <h2 class="text-base font-bold text-[#0F172A]">Riwayat Pembayaran Masuk</h2>
                                <p class="text-xs text-[#475569]">Catatan transaksi dari tabel <code class="font-mono">invoice_payments</code> yang membentuk Pemasukan Harian</p>
                            </div>
                            <div id="fin-payments-table-wrap" class="overflow-x-auto rounded-xl border border-[#E2E8F0]">
                                <table class="bi-table w-full text-left border-collapse">
                                    <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-bold text-[#475569] uppercase tracking-wide">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">Tanggal Bayar</th>
                                            <th scope="col" class="px-4 py-3">Invoice / Tamu</th>
                                            <th scope="col" class="px-4 py-3">Metode</th>
                                            <th scope="col" class="px-4 py-3">Nominal</th>
                                            <th scope="col" class="px-4 py-3">Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody id="fin-payments-tbody" class="divide-y divide-[#E2E8F0] text-sm bg-white"></tbody>
                                </table>
                            </div>
                            <div id="fin-payments-empty" class="hidden py-8 text-center text-xs text-[#475569] bg-[#F8FAFC] rounded-xl border border-[#E2E8F0]">
                                Belum ada catatan pembayaran masuk pada periode yang dipilih.
                            </div>
                        </article>
                    </section>

                    <!-- SEKSI 5: TABEL INTERAKTIF DETAIL (Live Search, Sort, Pagination, Modal Drawer) -->
                    <section id="interactive-tables-section" data-section-tabs="overview,pendapatan,pengadaan,katalog" class="card-surface p-5 sm:p-6">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-[#E2E8F0]">
                            <div>
                                <h2 class="text-lg font-bold text-[#0F172A]">Eksplorasi Data Transaksi &amp; Master</h2>
                                <p class="text-xs text-[#475569]">Klik baris tabel untuk melihat detail lengkap di panel samping</p>
                            </div>

                            <!-- Switcher Dataset Tabel -->
                            <div class="flex flex-wrap items-center gap-2" role="tablist" aria-label="Pilih tabel data">
                                <button type="button" role="tab" data-table-tab="reservasi" aria-selected="true"
                                    class="table-tab-btn btn-chip bg-[#2563EB] text-white">
                                    Reservasi Kamar (<span id="count-tab-reservasi" class="tabular-nums">0</span>)
                                </button>
                                <button type="button" role="tab" data-table-tab="pembelian" aria-selected="false"
                                    class="table-tab-btn btn-chip bg-[#F8FAFC] border border-[#E2E8F0] text-[#475569] hover:text-[#0F172A]">
                                    Pembelian / PO (<span id="count-tab-pembelian" class="tabular-nums">0</span>)
                                </button>
                                <button type="button" role="tab" data-table-tab="amenities" aria-selected="false"
                                    class="table-tab-btn btn-chip bg-[#F8FAFC] border border-[#E2E8F0] text-[#475569] hover:text-[#0F172A]">
                                    Amenities Kamar (<span id="count-tab-amenities" class="tabular-nums">0</span>)
                                </button>
                            </div>
                        </div>

                        <!-- Bar Kontrol Tabel: Live Search, Page Size, Export -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 py-4">
                            <div class="relative w-full sm:w-80">
                                <label for="table-search-input" class="sr-only">Cari di dalam tabel aktif</label>
                                <i data-lucide="search" class="w-4 h-4 text-[#475569] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true"></i>
                                <input id="table-search-input" type="search" placeholder="Filter cepat baris tabel..."
                                    class="w-full min-h-[44px] pl-9 pr-4 py-2 text-sm bg-[#F8FAFC] border border-[#E2E8F0] rounded-xl text-[#0F172A] placeholder-[#475569] focus:bg-white focus:border-[#2563EB]">
                            </div>

                            <div class="flex flex-wrap items-center gap-2.5">
                                <div class="flex items-center gap-2">
                                    <label for="table-page-size" class="text-xs font-semibold text-[#475569]">Baris:</label>
                                    <select id="table-page-size" class="min-h-[44px] px-2.5 py-1.5 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A] font-medium">
                                        <option value="5">5</option>
                                        <option value="10" selected>10</option>
                                        <option value="25">25</option>
                                    </select>
                                </div>

                                <button type="button" id="btn-export-active-csv"
                                    class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs sm:text-sm font-semibold inline-flex items-center gap-2 hover:bg-[#DBEAFE] transition-colors">
                                    <i data-lucide="file-spreadsheet" class="w-4 h-4" aria-hidden="true"></i>
                                    <span>Export CSV Tabel Ini</span>
                                </button>
                            </div>
                        </div>

                        <!-- Container Tabel Responsif -->
                        <div class="overflow-x-auto rounded-xl border border-[#E2E8F0]">
                            <table class="bi-table w-full text-left border-collapse">
                                <thead id="bi-table-head" class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-bold text-[#475569] uppercase tracking-wide"></thead>
                                <tbody id="bi-table-body" class="divide-y divide-[#E2E8F0] text-sm text-[#0F172A] bg-white"></tbody>
                            </table>
                        </div>

                        <!-- Empty State Tabel -->
                        <div id="table-empty-state" class="hidden py-10 px-4 text-center">
                            <div class="w-12 h-12 rounded-2xl bg-[#EFF6FF] text-[#1E40AF] mx-auto flex items-center justify-center mb-3">
                                <i data-lucide="search-x" class="w-6 h-6" aria-hidden="true"></i>
                            </div>
                            <h3 class="text-base font-bold text-[#0F172A]">Tidak Ada Data yang Cocok dengan Filter</h3>
                            <p class="mt-1 text-sm text-[#475569] max-w-md mx-auto">
                                Ubah kata kunci pencarian atau reset filter periode, tipe kamar, maupun status reservasi untuk melihat seluruh data.
                            </p>
                            <button type="button" id="btn-empty-reset"
                                class="mt-4 min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] text-white text-sm font-semibold hover:bg-[#1D4ED8]">
                                Reset Semua Filter
                            </button>
                        </div>

                        <!-- Pagination -->
                        <div id="table-pagination-bar" class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <p id="table-pagination-info" class="text-xs font-medium text-[#475569] tabular-nums">Menampilkan 0 data</p>
                            <div class="flex items-center gap-2">
                                <button type="button" id="btn-page-prev"
                                    class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#E2E8F0] bg-white text-xs font-semibold text-[#0F172A] hover:bg-slate-50 disabled:opacity-50">
                                    Sebelumnya
                                </button>
                                <span id="table-page-indicator" class="text-xs font-bold text-[#0F172A] px-2 tabular-nums">1 / 1</span>
                                <button type="button" id="btn-page-next"
                                    class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#E2E8F0] bg-white text-xs font-semibold text-[#0F172A] hover:bg-slate-50 disabled:opacity-50">
                                    Berikutnya
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- SEKSI 6: BOTTOM ROYAL BLUE EXPORT BANNER -->
                    <section id="bottom-export-banner" class="banner-export-blue p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div class="flex items-start sm:items-center gap-4">
                            <div class="w-12 h-12 rounded-xl bg-white/15 flex items-center justify-center shrink-0" aria-hidden="true">
                                <i data-lucide="file-down" class="w-6 h-6 text-white"></i>
                            </div>
                            <div>
                                <h2 class="text-base sm:text-lg font-bold text-white">Ekspor Laporan Manajemen Homestay Batam</h2>
                                <p class="text-xs sm:text-sm text-[#DBEAFE] mt-0.5">
                                    Unduh data terfilter dalam format CSV atau cetak ringkasan BI langsung sebagai dokumen PDF.
                                </p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2.5">
                            <a href="booking_erp.php"
                                class="min-h-[44px] px-4 py-2 rounded-xl bg-white/15 border border-white/25 text-white text-xs sm:text-sm font-semibold hover:bg-white/25 transition-colors inline-flex items-center gap-1.5">
                                <span>Kelola Booking Kamar</span>
                                <span aria-hidden="true">→</span>
                            </a>
                            <button type="button" data-export-dataset="ringkasan"
                                class="min-h-[44px] px-4 py-2 rounded-xl bg-white/15 border border-white/25 text-white text-xs sm:text-sm font-semibold hover:bg-white/25 transition-colors">
                                CSV Ringkasan Bulanan
                            </button>
                            <button type="button" data-export-dataset="reservasi"
                                class="min-h-[44px] px-4 py-2 rounded-xl bg-white/15 border border-white/25 text-white text-xs sm:text-sm font-semibold hover:bg-white/25 transition-colors">
                                CSV Reservasi
                            </button>
                            <button type="button" data-export-dataset="pembelian"
                                class="min-h-[44px] px-4 py-2 rounded-xl bg-white/15 border border-white/25 text-white text-xs sm:text-sm font-semibold hover:bg-white/25 transition-colors">
                                CSV Pembelian
                            </button>
                            <button type="button" id="btn-print-pdf"
                                class="min-h-[44px] px-4 py-2 rounded-xl bg-white text-[#1E40AF] text-xs sm:text-sm font-bold inline-flex items-center gap-2 hover:bg-[#EFF6FF] transition-colors">
                                <i data-lucide="printer" class="w-4 h-4" aria-hidden="true"></i>
                                <span>Print / Save as PDF</span>
                            </button>
                        </div>
                    </section>
                </div>
            </main>
        </div>
    </div>

    <!-- Modal Catat Pembayaran / Pelunasan Invoice & Piutang -->
    <div id="finance-payment-modal" class="fixed inset-0 z-[60] hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="fin-pay-modal-title">
        <div class="min-h-screen px-4 py-8 flex items-center justify-center bg-slate-900/50">
            <div class="w-full max-w-md bg-white rounded-2xl border border-[#E2E8F0] shadow-2xl p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-[#1E40AF]">Pelunasan &amp; Pembayaran Invoice</p>
                        <h2 id="fin-pay-modal-title" class="text-lg font-bold text-[#0F172A]">Catat Pembayaran</h2>
                    </div>
                    <button type="button" id="btn-close-fin-pay" aria-label="Tutup modal pembayaran"
                        class="min-w-[44px] min-h-[44px] rounded-xl border border-[#E2E8F0] text-[#475569] hover:bg-slate-100 inline-flex items-center justify-center">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                    </button>
                </div>

                <form id="finance-payment-form" class="space-y-4">
                    <input type="hidden" id="fin-pay-invoice-id" value="">
                    <div id="fin-pay-error" class="hidden rounded-xl border border-[#FECACA] bg-[#FEF2F2] p-3 text-xs font-semibold text-[#B91C1C]" role="alert"></div>

                    <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] p-3.5 space-y-1">
                        <p id="fin-pay-guest-info" class="text-xs font-bold text-[#1E40AF]">-</p>
                        <div class="flex items-center justify-between text-xs text-[#475569]">
                            <span>Sisa Tagihan Saat Ini</span>
                            <span id="fin-pay-sisa-label" class="text-base font-extrabold text-[#B91C1C] tabular-nums">Rp 0</span>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="fin-pay-amount" class="block text-xs font-semibold text-[#475569]">Nominal Pembayaran (Rp) *</label>
                            <button type="button" id="btn-fin-pay-full" class="text-xs font-bold text-[#2563EB] hover:underline">Isi Lunas Penuh</button>
                        </div>
                        <input id="fin-pay-amount" type="text" inputmode="numeric" autocomplete="off" placeholder="Contoh: 500000" required
                            class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl tabular-nums font-bold text-[#0F172A]">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="fin-pay-date" class="block text-xs font-semibold text-[#475569] mb-1">Tanggal Bayar *</label>
                            <input id="fin-pay-date" type="date" required
                                class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl tabular-nums">
                        </div>
                        <div>
                            <label for="fin-pay-method" class="block text-xs font-semibold text-[#475569] mb-1">Metode Bayar *</label>
                            <select id="fin-pay-method" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl font-medium text-[#0F172A]">
                                <option value="Tunai">Tunai</option>
                                <option value="Transfer Bank">Transfer Bank</option>
                                <option value="QRIS">QRIS</option>
                                <option value="Kartu Debit/Kredit">Kartu Debit/Kredit</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="fin-pay-note" class="block text-xs font-semibold text-[#475569] mb-1">Keterangan</label>
                        <input id="fin-pay-note" type="text" placeholder="Contoh: Pelunasan check-out via transfer"
                            class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A]">
                    </div>

                    <label class="flex items-center gap-2 text-xs font-semibold text-[#0F172A]">
                        <input id="fin-pay-post" type="checkbox" checked class="w-4 h-4 rounded text-[#2563EB]">
                        <span>Posting status dokumen menjadi Posted</span>
                    </label>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" id="btn-cancel-fin-pay"
                            class="min-h-[44px] px-4 py-2 rounded-xl border border-[#E2E8F0] text-sm font-semibold text-[#0F172A]">
                            Batal
                        </button>
                        <button type="submit" id="btn-submit-fin-pay"
                            class="min-h-[44px] px-4 py-2 rounded-xl bg-[#15803D] text-white text-sm font-bold hover:bg-[#166534]">
                            Simpan Pembayaran
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Slide-Over Detail Drawer (Modal Detail Baris Tabel + Daftar Amenities Kamar) -->
    <div id="detail-drawer-root" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="drawer-title">
        <div id="detail-drawer-backdrop" class="fixed inset-0 bg-slate-900/50"></div>
        <div id="detail-drawer-panel" class="drawer-panel fixed inset-y-0 right-0 w-full max-w-lg bg-white border-l border-[#E2E8F0] shadow-2xl flex flex-col">
            <div class="flex items-center justify-between gap-3 px-6 py-4 border-b border-[#E2E8F0]">
                <div class="min-w-0">
                    <p id="drawer-subtitle" class="text-xs font-semibold text-[#1E40AF]">Detail Data</p>
                    <h2 id="drawer-title" class="text-lg font-bold text-[#0F172A] truncate">Rincian Informasi</h2>
                </div>
                <button id="btn-close-drawer" type="button" aria-label="Tutup panel detail"
                    class="min-w-[44px] min-h-[44px] rounded-xl border border-[#E2E8F0] text-[#475569] hover:bg-slate-100 hover:text-[#0F172A] inline-flex items-center justify-center">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>
            <div id="drawer-body" class="flex-1 overflow-y-auto p-6 space-y-5"></div>
            <div class="px-6 py-4 border-t border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-end gap-2">
                <a href="booking_erp.php"
                    class="min-h-[44px] px-4 py-2 rounded-xl border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-sm font-semibold hover:bg-[#DBEAFE] inline-flex items-center">
                    Buka Halaman Booking
                </a>
                <button id="btn-drawer-done" type="button"
                    class="min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] text-white text-sm font-semibold hover:bg-[#1D4ED8]">
                    Tutup Detail
                </button>
            </div>
        </div>
    </div>
</body>
</html>