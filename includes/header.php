<?php
/**
 * Komponen Top Header Bersama untuk index.php dan booking_erp.php.
 * Variabel yang diharapkan:
 * - $currentPage ('dashboard' | 'booking_erp')
 * - $headerContextLabel
 * - $pageHeading
 */
$currentPage = $currentPage ?? 'dashboard';
$isDashboard = $currentPage === 'dashboard';
$isBookingErp = $currentPage === 'booking_erp';
$headerContextLabel = $headerContextLabel ?? ($isBookingErp ? 'Operasional ERP - Siklus Booking Kamar' : 'Business Intelligence');
$pageHeading = $pageHeading ?? ($isBookingErp ? 'Operasional Booking Kamar (ERP CRUD)' : 'Overview Operasional Homestay');
$authUser = $authUser ?? (function_exists('currentUser') ? currentUser() : null);
$authNama = htmlspecialchars((string) ($authUser['nama'] ?? 'Pengguna'), ENT_QUOTES, 'UTF-8');
$authRole = htmlspecialchars((string) ($authUser['role'] ?? 'Staf'), ENT_QUOTES, 'UTF-8');
?>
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
                    <p class="text-xs font-semibold text-[#1E40AF]" id="header-context-label"><?php echo htmlspecialchars($headerContextLabel, ENT_QUOTES, 'UTF-8'); ?></p>
                    <h1 id="page-heading" class="text-xl sm:text-2xl font-extrabold text-[#0F172A] tracking-tight truncate">
                        <?php echo htmlspecialchars($pageHeading, ENT_QUOTES, 'UTF-8'); ?>
                    </h1>
                </div>
            </div>

            <div id="top-header-controls" class="flex flex-wrap items-center gap-2.5">
                <?php if ($isDashboard): ?>
                    <!-- Global Search Bar -->
                    <div class="relative w-full sm:w-60">
                        <label for="global-search-input" class="sr-only">Cari tamu, nomor kamar, supplier, atau material</label>
                        <i data-lucide="search" class="w-4 h-4 text-[#475569] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true"></i>
                        <input id="global-search-input" type="search" placeholder="Cari tamu, kamar, PO, material..."
                            class="w-full min-h-[44px] pl-10 pr-4 py-2 text-sm bg-[#F8FAFC] border border-[#E2E8F0] rounded-full text-[#0F172A] placeholder-[#475569] focus:bg-white focus:border-[#2563EB]">
                    </div>

                    <!-- Live Refresh & Sync Indicator -->
                    <div class="flex items-center gap-2">
                        <button id="btn-refresh-data" type="button"
                            class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#E2E8F0] bg-white text-[#0F172A] text-xs sm:text-sm font-semibold inline-flex items-center gap-2 hover:bg-[#EFF6FF] hover:border-[#3B82F6] hover:text-[#1E40AF] transition-colors">
                            <i id="refresh-icon" data-lucide="refresh-cw" class="w-4 h-4" aria-hidden="true"></i>
                            <span>Refresh</span>
                        </button>
                        <span id="last-updated-badge" class="hidden xl:inline-flex items-center gap-1.5 text-xs font-medium text-[#475569] bg-[#F8FAFC] border border-[#E2E8F0] px-3 py-2 rounded-xl tabular-nums">
                            <span id="sync-status-dot" class="w-2 h-2 rounded-full bg-[#15803D]" aria-hidden="true"></span>
                            <span id="last-updated-text">Memuat...</span>
                        </span>
                    </div>

                    <!-- Smart Alerts Bell -->
                    <div class="relative">
                        <button id="btn-alerts-toggle" type="button" aria-label="Buka panel Smart Alerts"
                            aria-expanded="false" aria-controls="alerts-popover"
                            class="relative min-w-[44px] min-h-[44px] rounded-xl border border-[#E2E8F0] bg-white text-[#0F172A] inline-flex items-center justify-center hover:bg-[#EFF6FF] hover:text-[#1E40AF]">
                            <i data-lucide="bell" class="w-5 h-5" aria-hidden="true"></i>
                            <span id="alerts-count-badge" class="absolute -top-1.5 -right-1.5 min-w-[20px] h-5 px-1 rounded-full bg-[#2563EB] text-white text-[11px] font-bold flex items-center justify-center tabular-nums">
                                0
                            </span>
                        </button>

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

                    <!-- Tombol CTA Navigasi ke Halaman ERP CRUD -->
                    <a href="booking_erp.php"
                        class="min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] text-white text-xs sm:text-sm font-bold inline-flex items-center gap-2 hover:bg-[#1D4ED8] shadow-sm transition-colors">
                        <span>Kelola Booking Kamar (ERP CRUD)</span>
                        <i data-lucide="arrow-right" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    </a>
                <?php else: ?>
                    <!-- Header Controls untuk Halaman booking_erp.php -->
                    <a href="index.php"
                        class="min-h-[44px] px-4 py-2 rounded-xl border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs sm:text-sm font-bold inline-flex items-center gap-2 hover:bg-[#DBEAFE] transition-colors">
                        <i data-lucide="arrow-left" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span>Kembali ke Dashboard Analitik</span>
                    </a>

                    <button id="btn-refresh-erp" type="button"
                        class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#E2E8F0] bg-white text-[#0F172A] text-xs sm:text-sm font-semibold inline-flex items-center gap-2 hover:bg-[#EFF6FF] hover:text-[#1E40AF] transition-colors">
                        <i id="erp-refresh-icon" data-lucide="refresh-cw" class="w-4 h-4" aria-hidden="true"></i>
                        <span>Refresh Data</span>
                    </button>

                    <button id="btn-new-booking" type="button"
                        class="min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] text-white text-xs sm:text-sm font-bold inline-flex items-center gap-2 hover:bg-[#1D4ED8] shadow-sm transition-colors">
                        <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span>Buat Booking Baru</span>
                    </button>
                <?php endif; ?>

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

        <?php if ($isDashboard): ?>
            <!-- Global Filter Bar (khusus halaman Dashboard Analitik) -->
            <div id="global-filter-bar" class="flex flex-wrap items-end gap-3 pt-1">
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

                <div id="active-filter-chips" class="flex flex-wrap items-center gap-2 ml-auto"></div>
            </div>
        <?php endif; ?>
    </div>
</header>
