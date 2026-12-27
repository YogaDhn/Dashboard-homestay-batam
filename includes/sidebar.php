<?php
/**
 * Komponen Sidebar Navigasi Bersama untuk Dashboard BI (index.php) dan Operasional ERP (booking_erp.php).
 * Variabel yang diharapkan:
 * - $currentPage ('dashboard' | 'booking_erp')
 */
$currentPage = $currentPage ?? 'dashboard';
$isDashboard = $currentPage === 'dashboard';
$isBookingErp = $currentPage === 'booking_erp';
$authUser = $authUser ?? (function_exists('currentUser') ? currentUser() : null);
$authNama = htmlspecialchars((string) ($authUser['nama'] ?? 'Admin Operasional'), ENT_QUOTES, 'UTF-8');
$authRole = htmlspecialchars((string) ($authUser['role'] ?? 'admin'), ENT_QUOTES, 'UTF-8');
$rawParts = preg_split('/\s+/', trim((string) ($authUser['nama'] ?? 'HB'))) ?: ['HB'];
$initials = strtoupper(substr($rawParts[0], 0, 1) . (isset($rawParts[1]) ? substr($rawParts[1], 0, 1) : substr($rawParts[0], 1, 1)));
$authInitials = htmlspecialchars($initials !== '' ? $initials : 'HB', ENT_QUOTES, 'UTF-8');
?>
<!-- Backdrop mobile sidebar -->
<div id="mobile-sidebar-backdrop" class="fixed inset-0 z-40 bg-slate-900/50 hidden lg:hidden" aria-hidden="true"></div>

<!-- Left Sidebar -->
<aside id="app-sidebar" aria-label="Navigasi utama aplikasi"
    class="mobile-sidebar fixed inset-y-0 left-0 z-50 w-72 bg-white border-r border-[#E2E8F0] flex flex-col justify-between p-5 lg:static lg:translate-x-0 lg:shrink-0">
    <div>
        <!-- Profil Admin Homestay (Monogram tipografis) -->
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

        <!-- Grup 1: Operasional ERP Booking Kamar -->
        <div class="mt-5">
            <p class="px-3 mb-2 text-xs font-semibold uppercase tracking-wider text-[#475569]">Operasional ERP</p>
            <nav aria-label="Menu operasional ERP" class="space-y-1.5">
                <a href="booking_erp.php"
                    <?php echo $isBookingErp ? 'aria-current="page"' : ''; ?>
                    class="nav-pill <?php echo $isBookingErp ? 'nav-pill-active' : ''; ?>">
                    <i data-lucide="calendar-plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    <span class="truncate">Booking Kamar</span>
                </a>
            </nav>
        </div>

        <!-- Grup 2: Analitik BI (SQL Views) -->
        <div class="mt-5">
            <p class="px-3 mb-2 text-xs font-semibold uppercase tracking-wider text-[#475569]">Dashboard Analitik BI</p>
            <?php if ($isDashboard): ?>
                <nav aria-label="Menu modul BI" class="space-y-1.5" role="tablist">
                    <button type="button" role="tab" id="nav-tab-overview" data-tab="overview" aria-selected="true"
                        class="nav-pill nav-pill-active">
                        <i data-lucide="layout-dashboard" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span class="truncate">Overview</span>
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
            <?php else: ?>
                <nav aria-label="Menu modul BI" class="space-y-1.5">
                    <a href="index.php?tab=overview" class="nav-pill">
                        <i data-lucide="layout-dashboard" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span class="truncate">Overview</span>
                    </a>
                    <a href="index.php?tab=keuangan" class="nav-pill">
                        <i data-lucide="wallet" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span class="truncate">Keuangan, Invoice &amp; Piutang</span>
                    </a>
                    <a href="index.php?tab=pendapatan" class="nav-pill">
                        <i data-lucide="trending-up" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span class="truncate">Pendapatan &amp; Okupansi</span>
                    </a>
                    <a href="index.php?tab=pengadaan" class="nav-pill">
                        <i data-lucide="package-check" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span class="truncate">Pengadaan &amp; Stok</span>
                    </a>
                    <a href="index.php?tab=katalog" class="nav-pill">
                        <i data-lucide="bed-double" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span class="truncate">Katalog Kamar &amp; Amenities</span>
                    </a>
                </nav>
            <?php endif; ?>
        </div>

        <!-- Informasi Sumber Data Halaman Aktif -->
        <div class="mt-6 px-3 py-3 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0]">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-[#0F172A]">
                    <?php echo $isBookingErp ? 'Mode Transaksi ERP' : 'Sumber Data SQL'; ?>
                </span>
                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#1E40AF] bg-[#EFF6FF] px-2 py-0.5 rounded-md">
                    <?php echo $isBookingErp ? 'PDO ACID' : '9 Views'; ?>
                </span>
            </div>
            <p class="mt-1 text-xs text-[#475569] leading-relaxed">
                <?php if ($isBookingErp): ?>
                    Transaksi langsung ke tabel booking kamar di <code class="font-mono text-[11px] text-[#1E40AF]">erp_homestay_batam_simple</code>.
                <?php else: ?>
                    Kueri PDO eksklusif dari 9 SQL Views pada <code class="font-mono text-[11px] text-[#1E40AF]">erp_homestay_batam_simple</code>.
                <?php endif; ?>
            </p>
        </div>
    </div>

    <!-- Kartu Ringkasan Performa Cepat di Bawah Sidebar -->
    <?php if ($isDashboard): ?>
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
            <button type="button" id="btn-sidebar-export"
                class="mt-4 w-full min-h-[44px] px-3 py-2 rounded-xl bg-white text-[#1E40AF] font-bold text-xs inline-flex items-center justify-center gap-2 hover:bg-[#EFF6FF] transition-colors">
                <i data-lucide="download" class="w-4 h-4" aria-hidden="true"></i>
                <span>Unduh Laporan CSV</span>
            </button>
        </div>
    <?php else: ?>
        <div class="sidebar-summary-card mt-6">
            <div class="flex items-center justify-between gap-2 mb-2">
                <span class="text-xs font-semibold text-[#DBEAFE]">Sinkronisasi BI</span>
                <span class="text-[11px] font-bold bg-white/15 px-2 py-0.5 rounded">Real-Time</span>
            </div>
            <p class="text-xs text-[#DBEAFE] leading-relaxed">
                Setiap perubahan status booking langsung memperbarui 9 SQL Views di halaman Dashboard Analitik.
            </p>
            <a href="index.php"
                class="mt-4 w-full min-h-[44px] px-3 py-2 rounded-xl bg-white text-[#1E40AF] font-bold text-xs inline-flex items-center justify-center gap-2 hover:bg-[#EFF6FF] transition-colors">
                <i data-lucide="bar-chart-3" class="w-4 h-4" aria-hidden="true"></i>
                <span>Buka Dashboard Analitik</span>
            </a>
        </div>
    <?php endif; ?>
</aside>
