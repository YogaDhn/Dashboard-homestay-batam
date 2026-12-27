<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requirePageLogin('login.php');
$authUser = currentUser();

$currentPage = 'booking_erp';
$headerContextLabel = 'Operasional ERP - Siklus Booking Kamar';
$pageHeading = 'Operasional Booking Kamar (ERP CRUD)';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Operasional Booking Kamar (ERP) - Homestay Batam</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'system-ui', 'sans-serif'],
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
    <script src="assets/js/booking_erp.js?v=<?php echo (string) filemtime(__DIR__ . '/assets/js/booking_erp.js'); ?>" defer></script>
</head>
<body class="bg-[#F8FAFC] text-[#0F172A] min-h-screen">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:bg-[#2563EB] focus:text-white focus:px-4 focus:py-2 focus:rounded-lg focus:font-semibold">
        Lewati ke konten utama
    </a>

    <div id="app-shell" class="flex min-h-screen">
        <?php require __DIR__ . '/includes/sidebar.php'; ?>

        <div id="main-content-wrapper" class="flex-1 min-w-0 flex flex-col">
            <?php require __DIR__ . '/includes/header.php'; ?>

            <main id="main-content" class="flex-1 px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                <!-- Toast Notifikasi Interaktif setelah Transaksi CRUD -->
                <div id="erp-toast" role="status" aria-live="polite"
                    class="hidden card-highlight-blue p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-start sm:items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center shrink-0" aria-hidden="true">
                            <i data-lucide="check-circle-2" class="w-5 h-5 text-white"></i>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-[#DBEAFE]">Transaksi ERP Tersimpan</p>
                            <p id="erp-toast-message" class="text-sm font-bold text-white"></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="index.php"
                            class="min-h-[40px] px-3.5 py-2 rounded-xl bg-white text-[#1E40AF] text-xs font-bold inline-flex items-center gap-1.5 hover:bg-[#EFF6FF]">
                            <span>Lihat Perubahan di Dashboard</span>
                            <i data-lucide="arrow-right" class="w-4 h-4" aria-hidden="true"></i>
                        </a>
                        <button id="btn-close-toast" type="button" aria-label="Tutup notifikasi"
                            class="min-w-[40px] min-h-[40px] rounded-xl bg-white/15 text-white inline-flex items-center justify-center hover:bg-white/25">
                            <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <!-- Error Banner -->
                <section id="erp-error-panel" class="hidden card-surface border-[#FECACA] bg-[#FEF2F2] p-5" role="alert">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-sm font-bold text-[#991B1B]">Gagal Memproses Permintaan ERP</h2>
                            <p id="erp-error-message" class="text-sm text-[#7F1D1D] mt-0.5"></p>
                        </div>
                        <button id="btn-erp-retry" type="button"
                            class="min-h-[44px] px-4 py-2 rounded-xl bg-[#B91C1C] text-white text-xs font-bold hover:bg-[#991B1B] shrink-0">
                            Muat Ulang Data
                        </button>
                    </div>
                </section>

                <!-- Tab Navigasi Panel Operasional -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="inline-flex flex-wrap items-center gap-1.5 bg-white border border-[#E2E8F0] p-1.5 rounded-xl" role="tablist" aria-label="Pilih panel operasional ERP">
                        <button type="button" role="tab" data-workspace-tab="all" aria-selected="true"
                            class="workspace-tab-btn min-h-[40px] px-3.5 py-2 rounded-lg bg-[#2563EB] text-white text-xs sm:text-sm font-bold transition-colors">
                            Semua Panel
                        </button>
                        <button type="button" role="tab" data-workspace-tab="housekeeping" aria-selected="false"
                            class="workspace-tab-btn min-h-[40px] px-3.5 py-2 rounded-lg text-[#475569] hover:text-[#0F172A] hover:bg-[#F8FAFC] text-xs sm:text-sm font-semibold transition-colors inline-flex items-center gap-1.5">
                            <span>Status Kamar &amp; Housekeeping</span>
                            <span id="tab-hk-attention-badge" class="hidden px-1.5 py-0.5 rounded bg-[#FEF3C7] text-[#92400E] text-[11px] font-bold tabular-nums">0</span>
                        </button>
                        <button type="button" role="tab" data-workspace-tab="bookings" aria-selected="false"
                            class="workspace-tab-btn min-h-[40px] px-3.5 py-2 rounded-lg text-[#475569] hover:text-[#0F172A] hover:bg-[#F8FAFC] text-xs sm:text-sm font-semibold transition-colors">
                            Pipeline &amp; Daftar Booking
                        </button>
                    </div>
                    <p class="text-xs font-medium text-[#475569] hidden sm:block">
                        Sinkron otomatis dengan Check-In, Check-Out, dan Dashboard Analitik
                    </p>
                </div>

                <!-- Panel Status Kamar & Housekeeping -->
                <section id="housekeeping-section" aria-label="Status Kamar dan Housekeeping" class="card-surface p-5 sm:p-6 space-y-5">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-[#E2E8F0]">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-bold text-[#0F172A]">Status Kamar &amp; Housekeeping</h2>
                                <span id="hk-total-summary-badge" class="px-2.5 py-0.5 rounded-md bg-[#EFF6FF] text-[#1E40AF] text-xs font-bold tabular-nums">
                                    0 Kamar
                                </span>
                            </div>
                            <p class="text-xs text-[#475569] mt-0.5">
                                Klik kartu status untuk memfilter kamar, atau perbarui status fisik kamar secara langsung (PDO ACID)
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2.5">
                            <div class="w-full sm:w-44">
                                <label for="hk-filter-roomtype" class="sr-only">Filter tipe kamar housekeeping</label>
                                <select id="hk-filter-roomtype" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A] font-medium">
                                    <option value="">Semua Tipe Kamar</option>
                                </select>
                            </div>

                            <div class="inline-flex items-center gap-1 bg-[#F8FAFC] border border-[#E2E8F0] p-1 rounded-xl" role="group" aria-label="Ubah mode tampilan daftar kamar">
                                <button type="button" data-hk-view="grid" aria-pressed="true"
                                    class="hk-view-btn min-h-[36px] px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold inline-flex items-center gap-1.5">
                                    <i data-lucide="layout-grid" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    <span>Grid</span>
                                </button>
                                <button type="button" data-hk-view="table" aria-pressed="false"
                                    class="hk-view-btn min-h-[36px] px-3 py-1.5 rounded-lg text-[#475569] hover:text-[#0F172A] text-xs font-semibold inline-flex items-center gap-1.5">
                                    <i data-lucide="table-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    <span>Tabel</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- 1. Kartu Ringkasan Status Kamar (KPI Badges / Filter Cepat) -->
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3" role="group" aria-label="Filter status fisik kamar">
                        <button type="button" data-hk-status-filter="all" aria-pressed="true"
                            class="hk-kpi-card text-left min-h-[44px] rounded-xl border-2 border-[#2563EB] bg-[#EFF6FF] p-3.5 transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-[#1E40AF]">Semua Kamar</span>
                                <span id="hk-count-all" class="text-xl font-extrabold text-[#0F172A] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-[11px] font-medium text-[#475569]">Seluruh unit terdaftar</p>
                        </button>

                        <button type="button" data-hk-status-filter="Tersedia" aria-pressed="false"
                            class="hk-kpi-card text-left min-h-[44px] rounded-xl border border-[#BBF7D0] bg-[#DCFCE7]/40 p-3.5 hover:bg-[#DCFCE7]/70 transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#15803D]">
                                    <i data-lucide="check-circle-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    <span>Siap / Bersih</span>
                                </span>
                                <span id="hk-count-Tersedia" class="text-xl font-extrabold text-[#15803D] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-[11px] font-medium text-[#166534]">Siap untuk Check-In</p>
                        </button>

                        <button type="button" data-hk-status-filter="Terisi" aria-pressed="false"
                            class="hk-kpi-card text-left min-h-[44px] rounded-xl border border-[#BFDBFE] bg-[#EFF6FF]/60 p-3.5 hover:bg-[#DBEAFE]/60 transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E40AF]">
                                    <i data-lucide="bed-double" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    <span>Penuh / Terisi</span>
                                </span>
                                <span id="hk-count-Terisi" class="text-xl font-extrabold text-[#1E40AF] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-[11px] font-medium text-[#1E3A8A]">Sedang ditempati tamu</p>
                        </button>

                        <button type="button" data-hk-status-filter="Kotor" aria-pressed="false"
                            class="hk-kpi-card text-left min-h-[44px] rounded-xl border border-[#FDE68A] bg-[#FEF3C7]/50 p-3.5 hover:bg-[#FEF3C7]/85 transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#92400E]">
                                    <i data-lucide="spray-can" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    <span>Kotor</span>
                                </span>
                                <span id="hk-count-Kotor" class="text-xl font-extrabold text-[#92400E] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-[11px] font-medium text-[#92400E]">Antrean housekeeping</p>
                        </button>

                        <button type="button" data-hk-status-filter="Maintenance" aria-pressed="false"
                            class="hk-kpi-card col-span-2 sm:col-span-1 text-left min-h-[44px] rounded-xl border border-[#FECACA] bg-[#FEE2E2]/50 p-3.5 hover:bg-[#FEE2E2]/85 transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#B91C1C]">
                                    <i data-lucide="wrench" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    <span>Perbaikan</span>
                                </span>
                                <span id="hk-count-Maintenance" class="text-xl font-extrabold text-[#B91C1C] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-[11px] font-medium text-[#991B1B]">Dikunci sementara</p>
                        </button>
                    </div>

                    <!-- Loading Skeleton Housekeeping -->
                    <div id="hk-loading-state" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4" aria-label="Memuat status kamar">
                        <div class="skeleton-block h-44 w-full"></div>
                        <div class="skeleton-block h-44 w-full"></div>
                        <div class="skeleton-block h-44 w-full"></div>
                    </div>

                    <!-- 2a. Grid Daftar Seluruh Kamar -->
                    <div id="hk-rooms-grid" class="hidden grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4"></div>

                    <!-- 2b. Tabel Daftar Seluruh Kamar -->
                    <div id="hk-rooms-table-wrap" class="hidden overflow-x-auto rounded-xl border border-[#E2E8F0]">
                        <table class="bi-table w-full text-left border-collapse">
                            <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-bold text-[#475569] uppercase tracking-wide">
                                <tr>
                                    <th scope="col" class="px-4 py-3">Nomor Kamar</th>
                                    <th scope="col" class="px-4 py-3">Tipe &amp; Kapasitas</th>
                                    <th scope="col" class="px-4 py-3">Tarif / Malam</th>
                                    <th scope="col" class="px-4 py-3">Status Fisik</th>
                                    <th scope="col" class="px-4 py-3">Reservasi Aktif / Terjadwal</th>
                                    <th scope="col" class="px-4 py-3 text-right">Kontrol Housekeeping</th>
                                </tr>
                            </thead>
                            <tbody id="hk-rooms-table-body" class="divide-y divide-[#E2E8F0] text-sm bg-white"></tbody>
                        </table>
                    </div>

                    <!-- Empty State Housekeeping -->
                    <div id="hk-empty-state" class="hidden py-8 px-4 text-center rounded-xl bg-[#F8FAFC] border border-[#E2E8F0]">
                        <div class="w-11 h-11 rounded-xl bg-[#EFF6FF] text-[#1E40AF] mx-auto flex items-center justify-center mb-2.5">
                            <i data-lucide="bed-double" class="w-5 h-5" aria-hidden="true"></i>
                        </div>
                        <h3 class="text-sm font-bold text-[#0F172A]">Tidak Ada Kamar pada Filter Status Ini</h3>
                        <p class="mt-1 text-xs text-[#475569]">Ubah filter status atau tipe kamar untuk melihat seluruh kamar homestay.</p>
                        <button type="button" id="btn-hk-reset-filter"
                            class="mt-3 min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] text-white text-xs font-bold hover:bg-[#1D4ED8]">
                            Tampilkan Semua Kamar
                        </button>
                    </div>
                </section>

                <!-- Visual Stepper / Pipeline Alur ERP Booking Kamar -->
                <section id="pipeline-section" aria-label="Pipeline Alur ERP Booking Kamar" class="card-surface p-5 sm:p-6">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-base font-bold text-[#0F172A]">Pipeline Alur ERP Booking Kamar</h2>
                            <p class="text-xs text-[#475569]">Klik salah satu tahap proses untuk memfilter daftar reservasi di bawah</p>
                        </div>
                        <button type="button" data-stage-filter="all" id="btn-stage-all" aria-pressed="true"
                            class="min-h-[40px] px-3.5 py-1.5 rounded-xl bg-[#2563EB] text-white text-xs font-bold inline-flex items-center gap-1.5">
                            <span>Semua Tahap</span>
                            <span id="stage-count-all" class="px-1.5 py-0.5 rounded bg-white/20 tabular-nums">0</span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
                        <button type="button" data-stage-filter="Draft" aria-pressed="false"
                            class="stage-card text-left rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 hover:border-[#3B82F6] hover:bg-[#EFF6FF] transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-[#475569]">1. Draft</span>
                                <span id="stage-count-Draft" class="text-lg font-extrabold text-[#0F172A] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-xs font-semibold text-[#0F172A]">Draft Reservasi</p>
                            <p class="text-[11px] text-[#475569]">Bisa Edit &amp; Confirm</p>
                        </button>

                        <button type="button" data-stage-filter="Confirmed" aria-pressed="false"
                            class="stage-card text-left rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 hover:border-[#3B82F6] hover:bg-[#EFF6FF] transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-[#1E40AF]">2. Confirmed</span>
                                <span id="stage-count-Confirmed" class="text-lg font-extrabold text-[#1E40AF] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-xs font-semibold text-[#0F172A]">Reserved / Siap In</p>
                            <p class="text-[11px] text-[#475569]">Siap Process Check-In</p>
                        </button>

                        <button type="button" data-stage-filter="Checked In" aria-pressed="false"
                            class="stage-card text-left rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 hover:border-[#3B82F6] hover:bg-[#EFF6FF] transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-[#0369A1]">3. Checked In</span>
                                <span id="stage-count-Checked In" class="text-lg font-extrabold text-[#0369A1] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-xs font-semibold text-[#0F172A]">Tamu Menginap</p>
                            <p class="text-[11px] text-[#475569]">Kamar Status Terisi</p>
                        </button>

                        <button type="button" data-stage-filter="Checked Out" aria-pressed="false"
                            class="stage-card text-left rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 hover:border-[#3B82F6] hover:bg-[#EFF6FF] transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-[#92400E]">4. Checked Out</span>
                                <span id="stage-count-Checked Out" class="text-lg font-extrabold text-[#92400E] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-xs font-semibold text-[#0F172A]">Draft Invoice</p>
                            <p class="text-[11px] text-[#475569]">Menunggu Post &amp; Close</p>
                        </button>

                        <button type="button" data-stage-filter="Closed" aria-pressed="false"
                            class="stage-card text-left rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 hover:border-[#3B82F6] hover:bg-[#EFF6FF] transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-[#15803D]">5. Closed</span>
                                <span id="stage-count-Closed" class="text-lg font-extrabold text-[#15803D] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-xs font-semibold text-[#0F172A]">Posted / Invoiced</p>
                            <p class="text-[11px] text-[#475569]">Terkunci (Audit Trail)</p>
                        </button>

                        <button type="button" data-stage-filter="Cancelled" aria-pressed="false"
                            class="stage-card text-left rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 hover:border-[#3B82F6] hover:bg-[#EFF6FF] transition-colors">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-[#B91C1C]">Cancelled</span>
                                <span id="stage-count-Cancelled" class="text-lg font-extrabold text-[#B91C1C] tabular-nums">0</span>
                            </div>
                            <p class="mt-1 text-xs font-semibold text-[#0F172A]">Dibatalkan (Batal)</p>
                            <p class="text-[11px] text-[#475569]">Boleh Dihapus</p>
                        </button>
                    </div>
                </section>

                <!-- Tabel Monitoring & Aksi CRUD Booking Kamar -->
                <section id="bookings-table-section" class="card-surface p-5 sm:p-6">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-[#E2E8F0]">
                        <div>
                            <h2 class="text-lg font-bold text-[#0F172A]">Daftar Reservation Order Kamar</h2>
                            <p class="text-xs text-[#475569]">Jalankan transisi status ERP atau edit/hapus sesuai aturan kontrol dokumen</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <div class="relative w-full sm:w-64">
                                <label for="erp-search-input" class="sr-only">Cari reservasi berdasarkan tamu, nomor kamar, atau ID</label>
                                <i data-lucide="search" class="w-4 h-4 text-[#475569] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true"></i>
                                <input id="erp-search-input" type="search" placeholder="Cari tamu, kamar, ID..."
                                    class="w-full min-h-[44px] pl-9 pr-4 py-2 text-sm bg-[#F8FAFC] border border-[#E2E8F0] rounded-xl text-[#0F172A] placeholder-[#475569] focus:bg-white focus:border-[#2563EB]">
                            </div>

                            <div class="w-full sm:w-44">
                                <label for="erp-filter-roomtype" class="sr-only">Filter berdasarkan tipe kamar</label>
                                <select id="erp-filter-roomtype" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A] font-medium">
                                    <option value="">Semua Tipe Kamar</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Loading Skeleton -->
                    <div id="erp-loading-state" class="py-8 space-y-3">
                        <div class="skeleton-block h-10 w-full"></div>
                        <div class="skeleton-block h-12 w-full"></div>
                        <div class="skeleton-block h-12 w-full"></div>
                    </div>

                    <!-- Tabel -->
                    <div id="erp-table-wrap" class="hidden mt-4 overflow-x-auto rounded-xl border border-[#E2E8F0]">
                        <table class="bi-table w-full text-left border-collapse">
                            <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-bold text-[#475569] uppercase tracking-wide">
                                <tr>
                                    <th scope="col" class="px-4 py-3">
                                        <button type="button" data-erp-sort="reservation_id" class="inline-flex items-center gap-1 font-bold uppercase">
                                            <span>ID</span>
                                            <i data-lucide="chevrons-up-down" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        </button>
                                    </th>
                                    <th scope="col" class="px-4 py-3">
                                        <button type="button" data-erp-sort="nama_tamu" class="inline-flex items-center gap-1 font-bold uppercase">
                                            <span>Tamu</span>
                                            <i data-lucide="chevrons-up-down" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        </button>
                                    </th>
                                    <th scope="col" class="px-4 py-3">Kamar &amp; Tipe</th>
                                    <th scope="col" class="px-4 py-3">
                                        <button type="button" data-erp-sort="check_in" class="inline-flex items-center gap-1 font-bold uppercase">
                                            <span>Periode Menginap</span>
                                            <i data-lucide="chevrons-up-down" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        </button>
                                    </th>
                                    <th scope="col" class="px-4 py-3">Tahap ERP</th>
                                    <th scope="col" class="px-4 py-3">
                                        <button type="button" data-erp-sort="total_tagihan" class="inline-flex items-center gap-1 font-bold uppercase">
                                            <span>Total Tagihan</span>
                                            <i data-lucide="chevrons-up-down" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        </button>
                                    </th>
                                    <th scope="col" class="px-4 py-3 text-right">Aksi Alur ERP</th>
                                </tr>
                            </thead>
                            <tbody id="erp-table-body" class="divide-y divide-[#E2E8F0] text-sm bg-white"></tbody>
                        </table>
                    </div>

                    <!-- Empty State -->
                    <div id="erp-empty-state" class="hidden py-10 text-center">
                        <div class="w-12 h-12 rounded-2xl bg-[#EFF6FF] text-[#1E40AF] mx-auto flex items-center justify-center mb-3">
                            <i data-lucide="calendar-x" class="w-6 h-6" aria-hidden="true"></i>
                        </div>
                        <h3 class="text-base font-bold text-[#0F172A]">Tidak Ada Data Booking pada Filter Ini</h3>
                        <p class="mt-1 text-sm text-[#475569]">Ubah filter tahap ERP atau buat booking kamar baru.</p>
                        <button type="button" id="btn-erp-reset-filter"
                            class="mt-4 min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] text-white text-sm font-semibold hover:bg-[#1D4ED8]">
                            Tampilkan Semua Booking
                        </button>
                    </div>

                    <!-- Pagination -->
                    <div id="erp-pagination-bar" class="hidden mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <p id="erp-pagination-info" class="text-xs font-medium text-[#475569] tabular-nums"></p>
                        <div class="flex items-center gap-2">
                            <button type="button" id="btn-erp-prev"
                                class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#E2E8F0] bg-white text-xs font-semibold text-[#0F172A] hover:bg-slate-50 disabled:opacity-50">
                                Sebelumnya
                            </button>
                            <span id="erp-page-indicator" class="text-xs font-bold text-[#0F172A] px-2 tabular-nums">1 / 1</span>
                            <button type="button" id="btn-erp-next"
                                class="min-h-[44px] px-3.5 py-2 rounded-xl border border-[#E2E8F0] bg-white text-xs font-semibold text-[#0F172A] hover:bg-slate-50 disabled:opacity-50">
                                Berikutnya
                            </button>
                        </div>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <!-- Modal Create / Edit Booking Kamar -->
    <div id="booking-form-modal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="booking-modal-title">
        <div class="min-h-screen px-4 py-8 flex items-center justify-center bg-slate-900/50">
            <div class="w-full max-w-3xl bg-white rounded-2xl border border-[#E2E8F0] shadow-2xl overflow-hidden">
                <div class="px-6 py-4 border-b border-[#E2E8F0] flex items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-[#1E40AF]">Reservation Order ERP</p>
                        <h2 id="booking-modal-title" class="text-lg font-bold text-[#0F172A]">Buat Booking Kamar Baru</h2>
                    </div>
                    <button type="button" id="btn-close-form-modal" aria-label="Tutup form booking"
                        class="min-w-[44px] min-h-[44px] rounded-xl border border-[#E2E8F0] text-[#475569] hover:bg-slate-100 inline-flex items-center justify-center">
                        <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                    </button>
                </div>

                <form id="booking-crud-form" class="p-6 space-y-5 max-h-[80vh] overflow-y-auto">
                    <input type="hidden" id="form-reservation-id" value="">

                    <div id="form-inline-error" class="hidden rounded-xl border border-[#FECACA] bg-[#FEF2F2] p-3 text-xs font-semibold text-[#B91C1C]" role="alert"></div>

                    <!-- Bagian 1: Data Tamu -->
                    <fieldset class="space-y-3 p-4 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0]">
                        <legend class="px-2 text-xs font-bold uppercase tracking-wide text-[#1E40AF]">1. Informasi Tamu</legend>
                        <div class="flex flex-wrap gap-2" id="guest-mode-tabs">
                            <button type="button" data-guest-mode="existing" aria-pressed="true"
                                class="guest-mode-btn min-h-[40px] px-3.5 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold">
                                Pilih Tamu Terdaftar
                            </button>
                            <button type="button" data-guest-mode="new" aria-pressed="false"
                                class="guest-mode-btn min-h-[40px] px-3.5 py-1.5 rounded-lg bg-white border border-[#E2E8F0] text-[#475569] text-xs font-bold">
                                Input Tamu Baru
                            </button>
                        </div>

                        <div id="guest-existing-panel">
                            <label for="form-guest-id" class="block text-xs font-semibold text-[#475569] mb-1">Tamu Terdaftar</label>
                            <select id="form-guest-id" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A]"></select>
                        </div>

                        <div id="guest-new-panel" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="form-guest-nama" class="block text-xs font-semibold text-[#475569] mb-1">Nama Lengkap Tamu *</label>
                                <input id="form-guest-nama" type="text" placeholder="Contoh: Budi Santoso"
                                    class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl">
                            </div>
                            <div>
                                <label for="form-guest-kontak" class="block text-xs font-semibold text-[#475569] mb-1">Nomor Telepon / WhatsApp</label>
                                <input id="form-guest-kontak" type="text" placeholder="Contoh: 08127001xxxx"
                                    class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl">
                            </div>
                            <div>
                                <label for="form-guest-identitas" class="block text-xs font-semibold text-[#475569] mb-1">No KTP / Paspor</label>
                                <input id="form-guest-identitas" type="text" placeholder="Nomor identitas resmi"
                                    class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl">
                            </div>
                            <div>
                                <label for="form-guest-alamat" class="block text-xs font-semibold text-[#475569] mb-1">Alamat</label>
                                <input id="form-guest-alamat" type="text" placeholder="Alamat domisili"
                                    class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl">
                            </div>
                        </div>
                    </fieldset>

                    <!-- Bagian 2: Rentang Tanggal & Cek Ketersediaan Real-Time -->
                    <fieldset class="space-y-3 p-4 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0]">
                        <legend class="px-2 text-xs font-bold uppercase tracking-wide text-[#1E40AF]">2. Tanggal &amp; Ketersediaan Kamar (Anti Double-Booking)</legend>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                            <div>
                                <label for="form-check-in" class="block text-xs font-semibold text-[#475569] mb-1">Tanggal Check-In *</label>
                                <input id="form-check-in" type="date" required
                                    class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl tabular-nums">
                            </div>
                            <div>
                                <label for="form-check-out" class="block text-xs font-semibold text-[#475569] mb-1">Tanggal Check-Out *</label>
                                <input id="form-check-out" type="date" required
                                    class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl tabular-nums">
                            </div>
                            <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] px-3.5 py-2.5">
                                <p class="text-[11px] font-semibold text-[#1E40AF]">Durasi Menginap</p>
                                <p id="form-nights-preview" class="text-sm font-extrabold text-[#0F172A] tabular-nums">0 Malam</p>
                            </div>
                        </div>

                        <div class="space-y-2.5">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div>
                                    <p class="text-xs font-semibold text-[#475569]">Pilih Kamar Tersedia *</p>
                                    <p id="form-room-readiness-summary" class="text-[11px] text-[#475569]">Menampilkan status fisik kamar secara real-time</p>
                                </div>
                                <div class="inline-flex flex-wrap items-center gap-1 bg-white border border-[#E2E8F0] p-1 rounded-lg" role="group" aria-label="Filter kesiapan fisik kamar">
                                    <button type="button" data-form-room-filter="all" aria-pressed="true"
                                        class="form-room-filter-btn min-h-[36px] px-2.5 py-1 rounded-md bg-[#2563EB] text-white text-xs font-bold">
                                        Semua Kamar
                                    </button>
                                    <button type="button" data-form-room-filter="ready" aria-pressed="false"
                                        class="form-room-filter-btn min-h-[36px] px-2.5 py-1 rounded-md text-[#475569] hover:text-[#0F172A] text-xs font-semibold">
                                        Hanya Siap / Bersih
                                    </button>
                                    <button type="button" data-form-room-filter="attention" aria-pressed="false"
                                        class="form-room-filter-btn min-h-[36px] px-2.5 py-1 rounded-md text-[#475569] hover:text-[#0F172A] text-xs font-semibold">
                                        Kotor / Perbaikan
                                    </button>
                                </div>
                            </div>
                            <div id="availability-rooms-grid" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5"></div>
                        </div>
                    </fieldset>

                    <!-- Bagian 3: Real-Time Amenities & Estimasi Biaya -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="rounded-xl border border-[#E2E8F0] p-4 bg-white">
                            <h3 class="text-xs font-bold uppercase tracking-wide text-[#1E40AF]">Standar Kebutuhan Amenities</h3>
                            <p class="text-[11px] text-[#475569] mt-0.5">Otomatis dihitung dari <code class="font-mono">room_type_materials</code></p>
                            <ul id="form-amenities-preview" class="mt-2.5 space-y-1.5 text-xs text-[#475569]">
                                <li>Pilih kamar terlebih dahulu untuk melihat kebutuhan amenities.</li>
                            </ul>
                        </div>

                        <div class="rounded-xl border border-[#DBEAFE] p-4 bg-[#EFF6FF] flex flex-col justify-between">
                            <div>
                                <h3 class="text-xs font-bold uppercase tracking-wide text-[#1E40AF]">Estimasi Nilai Booking</h3>
                                <p id="form-total-preview" class="mt-2 text-2xl font-extrabold text-[#0F172A] tabular-nums">Rp 0</p>
                                <p id="form-total-caption" class="text-xs text-[#475569] mt-0.5 tabular-nums">0 kamar x 0 malam</p>
                            </div>

                            <div id="form-initial-stage-wrap" class="mt-4">
                                <label for="form-initial-stage" class="block text-xs font-semibold text-[#1E40AF] mb-1">Simpan Sebagai Tahap Awal</label>
                                <select id="form-initial-stage" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#DBEAFE] rounded-xl font-semibold text-[#0F172A]">
                                    <option value="Draft">1. Draft Reservasi (Bisa diedit sebelum konfirmasi)</option>
                                    <option value="Confirmed">2. Confirmed (Reserved - Siap Check-In)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-[#E2E8F0] flex flex-wrap items-center justify-end gap-2.5">
                        <button type="button" id="btn-cancel-form-modal"
                            class="min-h-[44px] px-4 py-2 rounded-xl border border-[#E2E8F0] bg-white text-sm font-semibold text-[#0F172A] hover:bg-slate-50">
                            Batal
                        </button>
                        <button type="submit" id="btn-submit-booking"
                            class="min-h-[44px] px-5 py-2 rounded-xl bg-[#2563EB] text-white text-sm font-bold hover:bg-[#1D4ED8] inline-flex items-center gap-2">
                            <i data-lucide="save" class="w-4 h-4" aria-hidden="true"></i>
                            <span id="btn-submit-booking-text">Simpan Booking</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Post & Close Invoice (Checked Out -> Closed) -->
    <div id="close-invoice-modal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="close-inv-title">
        <div class="min-h-screen px-4 py-8 flex items-center justify-center bg-slate-900/50">
            <div class="w-full max-w-md bg-white rounded-2xl border border-[#E2E8F0] shadow-2xl p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-[#1E40AF]">Penyelesaian Tagihan ERP</p>
                        <h2 id="close-inv-title" class="text-lg font-bold text-[#0F172A]">Post &amp; Close Invoice</h2>
                    </div>
                    <button type="button" id="btn-close-inv-x" aria-label="Tutup modal posting invoice"
                        class="min-w-[40px] min-h-[40px] rounded-xl border border-[#E2E8F0] text-[#475569] hover:bg-slate-100 inline-flex items-center justify-center">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                    </button>
                </div>
                <form id="close-invoice-form" class="space-y-4">
                    <input type="hidden" id="close-inv-res-id" value="">
                    <div id="close-inv-error" class="hidden rounded-xl border border-[#FECACA] bg-[#FEF2F2] p-3 text-xs font-semibold text-[#B91C1C]" role="alert"></div>
                    <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] p-3.5">
                        <p class="text-xs font-semibold text-[#1E40AF]">Total Tagihan (Kamar + Folio)</p>
                        <p id="close-inv-total" class="text-xl font-extrabold text-[#0F172A] tabular-nums mt-0.5">Rp 0</p>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="close-inv-dibayar" class="block text-xs font-semibold text-[#475569]">Jumlah Pembayaran Diterima (Rp)</label>
                            <button type="button" id="btn-close-inv-full" class="text-xs font-bold text-[#2563EB] hover:underline">Isi Lunas Penuh</button>
                        </div>
                        <input id="close-inv-dibayar" type="text" inputmode="numeric" autocomplete="off" placeholder="Contoh: 500000" required
                            class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl tabular-nums font-semibold">
                        <p class="mt-1 text-[11px] text-[#475569]">Isi sesuai total tagihan untuk status Lunas, atau sebagian/0 untuk DP/Piutang Check-out.</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="close-inv-tanggal" class="block text-xs font-semibold text-[#475569] mb-1">Tanggal Bayar</label>
                            <input id="close-inv-tanggal" type="date" value="<?php echo date('Y-m-d'); ?>" required
                                class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl tabular-nums">
                        </div>
                        <div>
                            <label for="close-inv-metode" class="block text-xs font-semibold text-[#475569] mb-1">Metode Pembayaran</label>
                            <select id="close-inv-metode" class="w-full min-h-[44px] px-3 py-2 text-sm bg-white border border-[#E2E8F0] rounded-xl font-medium text-[#0F172A]">
                                <option value="Tunai">Tunai</option>
                                <option value="Transfer Bank">Transfer Bank</option>
                                <option value="QRIS">QRIS</option>
                                <option value="Kartu Debit/Kredit">Kartu Debit/Kredit</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" id="btn-close-inv-cancel"
                            class="min-h-[44px] px-4 py-2 rounded-xl border border-[#E2E8F0] text-sm font-semibold text-[#0F172A]">
                            Batal
                        </button>
                        <button type="submit"
                            class="min-h-[44px] px-4 py-2 rounded-xl bg-[#15803D] text-white text-sm font-bold hover:bg-[#166534]">
                            Post Invoice &amp; Tutup
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Konfirmasi Delete -->
    <div id="delete-confirm-modal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title">
        <div class="min-h-screen px-4 py-8 flex items-center justify-center bg-slate-900/50">
            <div class="w-full max-w-md bg-white rounded-2xl border border-[#E2E8F0] shadow-2xl p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl bg-[#FEE2E2] text-[#B91C1C] flex items-center justify-center shrink-0" aria-hidden="true">
                        <i data-lucide="trash-2" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h2 id="delete-modal-title" class="text-base font-bold text-[#0F172A]">Hapus Dokumen Booking?</h2>
                        <p id="delete-modal-desc" class="text-sm text-[#475569] mt-1"></p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" id="btn-delete-cancel"
                        class="min-h-[44px] px-4 py-2 rounded-xl border border-[#E2E8F0] text-sm font-semibold text-[#0F172A]">
                        Batal
                    </button>
                    <button type="button" id="btn-delete-confirm"
                        class="min-h-[44px] px-4 py-2 rounded-xl bg-[#B91C1C] text-white text-sm font-bold hover:bg-[#991B1B]">
                        Ya, Hapus Permanen
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Slide-over Detail Drawer -->
    <div id="erp-detail-drawer" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="erp-drawer-title">
        <div id="erp-drawer-backdrop" class="fixed inset-0 bg-slate-900/50"></div>
        <div id="erp-drawer-panel" class="drawer-panel fixed inset-y-0 right-0 w-full max-w-lg bg-white border-l border-[#E2E8F0] shadow-2xl flex flex-col">
            <div class="px-6 py-4 border-b border-[#E2E8F0] flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p id="erp-drawer-subtitle" class="text-xs font-semibold text-[#1E40AF]">Detail Booking ERP</p>
                    <h2 id="erp-drawer-title" class="text-lg font-bold text-[#0F172A] truncate">Rincian</h2>
                </div>
                <button type="button" id="btn-close-erp-drawer" aria-label="Tutup panel detail"
                    class="min-w-[44px] min-h-[44px] rounded-xl border border-[#E2E8F0] text-[#475569] hover:bg-slate-100 inline-flex items-center justify-center">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>
            <div id="erp-drawer-body" class="flex-1 overflow-y-auto p-6 space-y-5"></div>
            <div class="px-6 py-4 border-t border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-end">
                <button type="button" id="btn-erp-drawer-done"
                    class="min-h-[44px] px-4 py-2 rounded-xl bg-[#2563EB] text-white text-sm font-semibold hover:bg-[#1D4ED8]">
                    Tutup Detail
                </button>
            </div>
        </div>
    </div>
</body>
</html>
