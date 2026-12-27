(() => {
    'use strict';

    const state = {
        activeTab: 'overview',
        activeTableTab: 'reservasi',
        filters: {
            periode: 'all',
            tahun: '',
            bulan: '',
            tipe_kamar: '',
            status: '',
        },
        financeInvoiceStatusFilter: 'all',
        financeInvoiceSearch: '',
        paymentTargetInvoice: null,
        searchQuery: '',
        sort: {
            reservasi: { key: 'check_in', dir: 'desc' },
            pembelian: { key: 'tanggal_po', dir: 'desc' },
            amenities: { key: 'room_type_id', dir: 'asc' },
        },
        pagination: {
            page: 1,
            pageSize: 10,
        },
        chartTypes: {
            trend: 'line',
            roomType: 'bar',
            status: 'doughnut',
            procCategory: 'doughnut',
            mutasiMetric: 'nilai',
        },
        charts: {},
        data: null,
        filtersPopulated: false,
        lastFocusedElement: null,
        isLoading: false,
    };

    const STATUS_COLORS = {
        'Check-in': '#2563EB',
        'Check-out': '#0EA5E9',
        'Booking': '#6366F1',
        'Batal': '#DC2626',
    };

    const CATEGORY_COLORS = ['#2563EB', '#0EA5E9', '#6366F1', '#1E40AF', '#3B82F6'];

    const TAB_META = {
        overview: {
            context: 'Business Intelligence - Semua Modul',
            heading: 'Overview Operasional Homestay',
            defaultTable: null,
        },
        keuangan: {
            context: 'Modul Keuangan, Laporan Harian & Piutang',
            heading: 'Keuangan, Invoice & Piutang',
            defaultTable: null,
        },
        pendapatan: {
            context: 'Modul Okupansi & Finansial',
            heading: 'Pendapatan & Okupansi Kamar',
            defaultTable: 'reservasi',
        },
        pengadaan: {
            context: 'Modul Logistik & Inventory',
            heading: 'Pengadaan & Mutasi Stok',
            defaultTable: 'pembelian',
        },
        katalog: {
            context: 'Master Kamar & Kebutuhan Material',
            heading: 'Katalog Kamar & Amenities',
            defaultTable: 'amenities',
        },
    };

    const MONTH_NAMES = {
        1: 'Jan', 2: 'Feb', 3: 'Mar', 4: 'Apr',
        5: 'Mei', 6: 'Jun', 7: 'Jul', 8: 'Agu',
        9: 'Sep', 10: 'Okt', 11: 'Nov', 12: 'Des',
    };

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatRupiah(amount) {
        const num = Number(amount) || 0;
        return 'Rp ' + Math.round(num).toLocaleString('id-ID');
    }

    function formatNumber(amount, decimals = 0) {
        const num = Number(amount) || 0;
        return num.toLocaleString('id-ID', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        });
    }

    function formatDateId(dateStr) {
        if (!dateStr) return '-';
        const parts = String(dateStr).split('-');
        if (parts.length !== 3) return dateStr;
        const year = parts[0];
        const month = MONTH_NAMES[Number(parts[1])] || parts[1];
        const day = Number(parts[2]);
        return `${day} ${month} ${year}`;
    }

    function prefersReducedMotion() {
        return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function animateCounter(el, targetValue, formatter) {
        if (!el) return;
        const target = Number(targetValue) || 0;
        if (prefersReducedMotion()) {
            el.textContent = formatter(target);
            return;
        }
        const duration = 450;
        const startTime = performance.now();
        const startValue = 0;

        function step(now) {
            const elapsed = now - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            const current = startValue + (target - startValue) * eased;
            el.textContent = formatter(current);
            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                el.textContent = formatter(target);
            }
        }
        requestAnimationFrame(step);
    }

    function renderIcons() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    }

    function buildQueryParams(extra = {}) {
        const params = new URLSearchParams();
        if (state.filters.periode && state.filters.periode !== 'all') params.set('periode', state.filters.periode);
        if (state.filters.tahun) params.set('tahun', state.filters.tahun);
        if (state.filters.bulan) params.set('bulan', state.filters.bulan);
        if (state.filters.tipe_kamar) params.set('tipe_kamar', state.filters.tipe_kamar);
        if (state.filters.status) params.set('status', state.filters.status);
        Object.entries(extra).forEach(([k, v]) => {
            if (v !== '' && v !== null && v !== undefined) {
                params.set(k, String(v));
            }
        });
        return params.toString();
    }

    async function fetchDashboardData() {
        state.isLoading = true;
        setLoadingState(true);

        const refreshIcon = document.getElementById('refresh-icon');
        if (refreshIcon && !prefersReducedMotion()) {
            refreshIcon.classList.add('animate-spin');
        }

        try {
            const qs = buildQueryParams();
            const url = 'api/dashboard_data.php' + (qs ? '?' + qs : '');
            const response = await fetch(url, { cache: 'no-store' });
            if (response.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const payload = await response.json();

            if (!response.ok || payload.status !== 'ok') {
                throw new Error(payload.message || 'Gagal memuat data BI dari server.');
            }

            state.data = payload;
            populateFilterSelects(payload.meta.available_filters);
            setErrorState(false);
            setLoadingState(false);
            renderAll();
        } catch (err) {
            setLoadingState(false);
            setErrorState(true, err.message);
        } finally {
            state.isLoading = false;
            if (refreshIcon) {
                refreshIcon.classList.remove('animate-spin');
            }
        }
    }

    function setLoadingState(loading) {
        const skeleton = document.getElementById('loading-skeleton-panel');
        const content = document.getElementById('dashboard-content');
        const errorPanel = document.getElementById('error-state-panel');
        if (loading && !state.data) {
            skeleton.classList.remove('hidden');
            content.classList.add('hidden');
            errorPanel.classList.add('hidden');
        } else if (!loading) {
            skeleton.classList.add('hidden');
        }
    }

    function setErrorState(hasError, message = '') {
        const errorPanel = document.getElementById('error-state-panel');
        const content = document.getElementById('dashboard-content');
        const msgEl = document.getElementById('error-state-message');
        const dot = document.getElementById('sync-status-dot');
        const updatedText = document.getElementById('last-updated-text');

        if (hasError) {
            errorPanel.classList.remove('hidden');
            content.classList.add('hidden');
            if (msgEl && message) msgEl.textContent = message;
            if (dot) {
                dot.className = 'w-2 h-2 rounded-full bg-[#B91C1C]';
            }
            if (updatedText) {
                updatedText.textContent = 'Koneksi Terputus';
            }
        } else {
            errorPanel.classList.add('hidden');
            content.classList.remove('hidden');
            if (dot) {
                dot.className = 'w-2 h-2 rounded-full bg-[#15803D]';
            }
        }
    }

    function populateFilterSelects(available) {
        if (!available) return;
        const tahunSel = document.getElementById('filter-tahun');
        const bulanSel = document.getElementById('filter-bulan');
        const tipeSel = document.getElementById('filter-tipe-kamar');
        const statusSel = document.getElementById('filter-status');

        if (!state.filtersPopulated) {
            available.tahun.forEach((y) => {
                const opt = document.createElement('option');
                opt.value = String(y);
                opt.textContent = String(y);
                tahunSel.appendChild(opt);
            });
            available.bulan.forEach((m) => {
                const opt = document.createElement('option');
                opt.value = String(m.value);
                opt.textContent = m.label;
                bulanSel.appendChild(opt);
            });
            available.tipe_kamar.forEach((t) => {
                const opt = document.createElement('option');
                opt.value = t;
                opt.textContent = t;
                tipeSel.appendChild(opt);
            });
            available.status.forEach((s) => {
                const opt = document.createElement('option');
                opt.value = s;
                opt.textContent = s;
                statusSel.appendChild(opt);
            });
            state.filtersPopulated = true;
        }

        tahunSel.value = state.filters.tahun;
        bulanSel.value = state.filters.bulan;
        tipeSel.value = state.filters.tipe_kamar;
        statusSel.value = state.filters.status;
    }

    function renderAll() {
        if (!state.data) return;

        renderSyncTimestamp();
        renderPeriodButtons();
        renderActiveFilterChips();
        renderKpis();
        renderTodaySummary();
        renderRoomReadiness();
        renderFinanceSection();
        renderAlerts();
        renderAllCharts();
        renderAmenitiesCards();
        renderTables();
        applyActiveTabVisibility();
        renderIcons();
    }

    function renderPeriodButtons() {
        document.querySelectorAll('[data-periode-filter]').forEach((btn) => {
            const p = btn.getAttribute('data-periode-filter');
            const active = state.filters.periode === p;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.className = active
                ? 'periode-btn min-h-[36px] px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold'
                : 'periode-btn min-h-[36px] px-3 py-1.5 rounded-lg text-[#475569] hover:text-[#0F172A] text-xs font-semibold';
        });
    }

    function renderSyncTimestamp() {
        const timeStr = state.data.meta.last_updated_time || '-';
        const updatedText = document.getElementById('last-updated-text');
        const printTs = document.getElementById('print-timestamp');
        if (updatedText) {
            updatedText.textContent = `Diperbarui: ${timeStr}`;
        }
        if (printTs) {
            printTs.textContent = `Dicetak pada ${new Date().toLocaleDateString('id-ID', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            })} pukul ${timeStr} WIB | Sumber: 9 SQL Views (${state.data.meta.database})`;
        }
    }

    function renderActiveFilterChips() {
        const container = document.getElementById('active-filter-chips');
        const resetBtn = document.getElementById('btn-reset-filters');
        if (!container || !resetBtn) return;

        const chips = [];
        if (state.filters.periode === 'today') {
            chips.push({ key: 'periode', label: 'Periode: Hari Ini' });
        } else if (state.filters.periode === 'month') {
            chips.push({ key: 'periode', label: 'Periode: Bulan Ini' });
        } else if (state.filters.periode === 'year') {
            chips.push({ key: 'periode', label: 'Periode: Tahun Ini' });
        }
        if (state.filters.tahun && state.filters.periode !== 'today') {
            chips.push({ key: 'tahun', label: `Tahun: ${state.filters.tahun}` });
        }
        if (state.filters.bulan && state.filters.periode !== 'today') {
            const label = MONTH_NAMES[Number(state.filters.bulan)] || state.filters.bulan;
            chips.push({ key: 'bulan', label: `Bulan: ${label}` });
        }
        if (state.filters.tipe_kamar) {
            chips.push({ key: 'tipe_kamar', label: `Tipe: ${state.filters.tipe_kamar}` });
        }
        if (state.filters.status) {
            chips.push({ key: 'status', label: `Status: ${state.filters.status}` });
        }

        if (chips.length > 0 || state.searchQuery.trim() !== '') {
            resetBtn.classList.remove('hidden');
        } else {
            resetBtn.classList.add('hidden');
        }

        container.innerHTML = chips
            .map(
                (chip) => `
                <button type="button" data-clear-filter="${escapeHtml(chip.key)}"
                    aria-label="Hapus filter ${escapeHtml(chip.label)}"
                    class="min-h-[36px] inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#EFF6FF] border border-[#DBEAFE] text-[#1E40AF] text-xs font-semibold hover:bg-[#DBEAFE]">
                    <span>${escapeHtml(chip.label)}</span>
                    <i data-lucide="x" class="w-3.5 h-3.5" aria-hidden="true"></i>
                </button>`
            )
            .join('');

        container.querySelectorAll('[data-clear-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-clear-filter');
                if (key === 'periode') {
                    state.filters.periode = 'all';
                    state.filters.tahun = '';
                    state.filters.bulan = '';
                    state.pagination.page = 1;
                    fetchDashboardData();
                } else if (key && Object.prototype.hasOwnProperty.call(state.filters, key)) {
                    state.filters[key] = '';
                    if (key === 'tahun' || key === 'bulan') state.filters.periode = 'all';
                    state.pagination.page = 1;
                    fetchDashboardData();
                }
            });
        });
    }

    function renderGrowthBadge(el, noteEl, growth) {
        if (!el) return;
        if (!growth || !growth.available) {
            el.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold bg-[#EFF6FF] text-[#1E40AF] tabular-nums';
            el.textContent = growth && growth.current_label ? growth.current_label : '1 Periode';
            if (noteEl && growth && growth.note) {
                noteEl.textContent = growth.note;
            }
            return;
        }

        const pct = Number(growth.pct);
        const sign = pct > 0 ? '+' : '';
        const formatted = `${sign}${pct.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}% MoM`;

        if (pct > 0) {
            el.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold bg-[#DCFCE7] text-[#15803D] tabular-nums';
            el.innerHTML = `<i data-lucide="arrow-up-right" class="w-3.5 h-3.5" aria-hidden="true"></i><span>${escapeHtml(formatted)}</span>`;
        } else if (pct < 0) {
            el.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold bg-[#FEE2E2] text-[#B91C1C] tabular-nums';
            el.innerHTML = `<i data-lucide="arrow-down-right" class="w-3.5 h-3.5" aria-hidden="true"></i><span>${escapeHtml(formatted)}</span>`;
        } else {
            el.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold bg-[#EFF6FF] text-[#1E40AF] tabular-nums';
            el.textContent = '0,0% MoM';
        }

        if (noteEl && growth.note) {
            noteEl.textContent = `Perbandingan ${growth.note}`;
        }
    }

    function renderKpis() {
        const kpi = state.data.kpi;
        const alerts = state.data.alerts || [];

        animateCounter(document.getElementById('kpi-total-pendapatan'), kpi.total_pendapatan, formatRupiah);
        animateCounter(document.getElementById('kpi-total-malam'), kpi.total_malam, (v) => `${Math.round(v)} Malam`);
        animateCounter(document.getElementById('kpi-avg-reservasi'), kpi.avg_nilai_reservasi, formatRupiah);
        animateCounter(document.getElementById('kpi-total-pembelian'), kpi.total_pembelian, formatRupiah);

        // Sidebar Quick Summary
        document.getElementById('sidebar-total-pendapatan').textContent = formatRupiah(kpi.total_pendapatan);
        document.getElementById('sidebar-total-malam').textContent = `${kpi.total_malam} mlm`;
        document.getElementById('sidebar-total-po').textContent = `${kpi.total_po} PO`;

        // Progress bar penyelesaian reservasi
        const rate = Number(kpi.tingkat_penyelesaian) || 0;
        document.getElementById('kpi-completion-rate').textContent = `${rate.toLocaleString('id-ID')}%`;
        const bar = document.getElementById('kpi-completion-bar');
        const barWrap = document.getElementById('kpi-completion-bar-wrap');
        if (bar) bar.style.width = `${Math.min(100, Math.max(0, rate))}%`;
        if (barWrap) barWrap.setAttribute('aria-valuenow', String(rate));
        document.getElementById('kpi-completion-caption').textContent =
            `${kpi.selesai_count} Check-in & Check-out dari ${kpi.total_reservasi_semua} total reservasi`;

        document.getElementById('kpi-reservasi-aktif-note').textContent = `${kpi.total_reservasi} reservasi aktif`;
        document.getElementById('kpi-pembelian-mom-note').textContent = `${kpi.total_po} Purchase Order tercatat`;

        renderGrowthBadge(
            document.getElementById('kpi-pendapatan-mom-badge'),
            document.getElementById('kpi-pendapatan-mom-note'),
            kpi.growth.pendapatan_mom
        );

        const pemBadge = document.getElementById('kpi-pembelian-mom-badge');
        const pemMom = kpi.growth.pembelian_mom;
        if (pemMom && pemMom.available) {
            renderGrowthBadge(pemBadge, null, pemMom);
        } else if (pemBadge) {
            pemBadge.className = 'text-[11px] font-semibold px-1.5 py-0.5 rounded bg-[#EFF6FF] text-[#1E40AF] tabular-nums';
            pemBadge.textContent = pemMom && pemMom.current_label ? pemMom.current_label : 'Aktif';
        }

        // Highlight Card Periode Terakhir
        const monthly = state.data.charts.pendapatan_bulanan || [];
        const latestEl = document.getElementById('highlight-latest-period');
        if (latestEl) {
            if (monthly.length > 0) {
                const last = monthly[monthly.length - 1];
                latestEl.textContent = `${last.label}: ${formatRupiah(last.total_pendapatan)}`;
            } else {
                latestEl.textContent = 'Belum ada data pada filter ini';
            }
        }

        // Inset Hero Alert
        const heroAlertEl = document.getElementById('hero-primary-alert');
        if (heroAlertEl) {
            const priority = alerts.find((a) => a.severity === 'warning') || alerts[0];
            if (priority) {
                const badgeColor =
                    priority.severity === 'warning'
                        ? 'text-[#92400E] bg-[#FEF3C7]'
                        : priority.severity === 'success'
                        ? 'text-[#15803D] bg-[#DCFCE7]'
                        : 'text-[#1E40AF] bg-[#EFF6FF]';
                const actionBtn =
                    priority.action_type === 'tab'
                        ? `<button type="button" data-alert-tab="${escapeHtml(priority.action_target)}" class="mt-2 inline-flex items-center text-xs font-bold text-[#2563EB] hover:underline">${escapeHtml(priority.action_label || 'Lihat Detail')} →</button>`
                        : priority.action_type === 'href'
                        ? `<a href="${escapeHtml(priority.action_target)}" class="mt-2 inline-flex items-center text-xs font-bold text-[#2563EB] hover:underline">${escapeHtml(priority.action_label || 'Buka Halaman')} →</a>`
                        : '';
                heroAlertEl.innerHTML = `
                    <span class="inline-block px-2 py-0.5 rounded text-[11px] font-bold ${badgeColor}">${escapeHtml(priority.category)}</span>
                    <p class="text-xs font-bold text-[#0F172A] mt-1">${escapeHtml(priority.title)}</p>
                    <p class="text-xs text-[#475569] leading-relaxed">${escapeHtml(priority.message)}</p>
                    ${actionBtn}
                `;
            }
        }

        // Pemasukan Hari Ini KPI
        const today = state.data.today_summary || {};
        const todayIncomeEl = document.getElementById('kpi-pemasukan-hari-ini');
        if (todayIncomeEl) {
            animateCounter(todayIncomeEl, today.pemasukan_hari_ini || 0, formatRupiah);
        }
        const todayIncomeNoteEl = document.getElementById('kpi-pemasukan-hari-ini-note');
        if (todayIncomeNoteEl) {
            const cnt = Number(today.transaksi_masuk_hari_ini) || 0;
            todayIncomeNoteEl.textContent = `${cnt} transaksi masuk (${formatDateId(today.tanggal || '')})`;
        }

        // Badge Piutang Sidebar
        const finSummary = state.data.finance && state.data.finance.summary ? state.data.finance.summary : {};
        const piutangBadge = document.getElementById('sidebar-piutang-badge');
        if (piutangBadge) {
            const pCount = Number(finSummary.jumlah_piutang_checkout) || 0;
            piutangBadge.textContent = String(pCount);
            piutangBadge.classList.toggle('hidden', pCount <= 0);
        }

        // Mutasi Ringkasan IN vs OUT
        document.getElementById('mutasi-in-summary').textContent =
            `${formatRupiah(kpi.total_mutasi_masuk_nilai)} (${formatNumber(kpi.total_mutasi_masuk_qty)} unit)`;
        document.getElementById('mutasi-out-summary').textContent =
            `${formatRupiah(kpi.total_mutasi_keluar_nilai)} (${formatNumber(kpi.total_mutasi_keluar_qty)} unit)`;
    }

    function renderTodaySummary() {
        const today = state.data && state.data.today_summary ? state.data.today_summary : null;
        if (!today) return;

        const dateBadge = document.getElementById('today-date-badge');
        if (dateBadge) {
            dateBadge.textContent = formatDateId(today.tanggal || '');
        }

        const checkins = today.checkin_hari_ini || [];
        const checkouts = today.checkout_hari_ini || [];
        const bookings = today.booking_hari_ini || [];

        const ciCount = document.getElementById('today-checkin-count');
        const coCount = document.getElementById('today-checkout-count');
        const bkCount = document.getElementById('today-booking-count');
        if (ciCount) ciCount.textContent = String(checkins.length);
        if (coCount) coCount.textContent = String(checkouts.length);
        if (bkCount) bkCount.textContent = String(bookings.length);

        const ciList = document.getElementById('today-checkin-list');
        if (ciList) {
            ciList.innerHTML = checkins.length
                ? checkins
                      .map(
                          (item) => `
                        <div class="rounded-lg bg-white border border-[#E2E8F0] p-3 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-[#0F172A]">#${item.reservation_id} ${escapeHtml(item.nama_tamu)}</span>
                                <span class="px-2 py-0.5 rounded bg-[#EFF6FF] text-[#1E40AF] font-bold">${escapeHtml(item.status_reservasi)}</span>
                            </div>
                            <p class="text-[#475569]">Kamar ${escapeHtml(item.no_kamar)} - s/d ${formatDateId(item.check_out)}</p>
                        </div>`
                      )
                      .join('')
                : `<p class="text-[#475569] bg-white border border-[#E2E8F0] rounded-lg p-3">Tidak ada jadwal check-in tamu untuk hari ini (${formatDateId(today.tanggal)}).</p>`;
        }

        const coList = document.getElementById('today-checkout-list');
        if (coList) {
            coList.innerHTML = checkouts.length
                ? checkouts
                      .map((item) => {
                          const isDone = item.status_checkout_hari_ini === 'Sudah Check-out';
                          const coBadge = isDone
                              ? 'bg-[#DCFCE7] text-[#15803D]'
                              : 'bg-[#FEF3C7] text-[#92400E]';
                          const payNote =
                              item.sisa_piutang > 0
                                  ? `<span class="font-bold text-[#B91C1C]">Belum Lunas: ${formatRupiah(item.sisa_piutang)}</span>`
                                  : `<span class="font-semibold text-[#15803D]">${escapeHtml(item.status_bayar || 'Lunas')}</span>`;
                          return `
                            <div class="rounded-lg bg-white border border-[#E2E8F0] p-3 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-[#0F172A]">#${item.reservation_id} ${escapeHtml(item.nama_tamu)}</span>
                                    <span class="px-2 py-0.5 rounded font-bold ${coBadge}">${escapeHtml(item.status_checkout_hari_ini)}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2 text-[#475569]">
                                    <span>Kamar ${escapeHtml(item.no_kamar)}</span>
                                    ${payNote}
                                </div>
                            </div>`;
                      })
                      .join('')
                : `<p class="text-[#475569] bg-white border border-[#E2E8F0] rounded-lg p-3">Tidak ada jadwal check-out tamu untuk hari ini (${formatDateId(today.tanggal)}).</p>`;
        }

        const bkList = document.getElementById('today-booking-list');
        if (bkList) {
            bkList.innerHTML = bookings.length
                ? bookings
                      .map(
                          (item) => `
                        <div class="rounded-lg bg-white border border-[#E2E8F0] p-3 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-[#0F172A]">#${item.reservation_id} ${escapeHtml(item.nama_tamu)}</span>
                                <span class="px-2 py-0.5 rounded bg-[#DCFCE7] text-[#15803D] font-bold">Booking</span>
                            </div>
                            <p class="text-[#475569]">Kamar ${escapeHtml(item.no_kamar)} - Tagihan ${formatRupiah(item.total_tagihan)}</p>
                        </div>`
                      )
                      .join('')
                : `<p class="text-[#475569] bg-white border border-[#E2E8F0] rounded-lg p-3">Tidak ada booking baru yang dijadwalkan masuk hari ini (${formatDateId(today.tanggal)}).</p>`;
        }
    }

    function showFinanceToast(message) {
        const box = document.getElementById('finance-toast');
        const msg = document.getElementById('finance-toast-message');
        if (!box || !msg) return;
        msg.textContent = message;
        box.classList.remove('hidden');
        renderIcons();
    }

    function renderFinanceSection() {
        const fin = state.data && state.data.finance ? state.data.finance : null;
        if (!fin) return;

        const sum = fin.summary || {};
        const elPem = document.getElementById('fin-kpi-pemasukan');
        const elPeng = document.getElementById('fin-kpi-pengeluaran');
        const elSel = document.getElementById('fin-kpi-selisih');
        const elPiu = document.getElementById('fin-kpi-piutang');
        const elPiuNote = document.getElementById('fin-kpi-piutang-note');
        const elPiuBadge = document.getElementById('fin-piutang-badge');

        if (elPem) elPem.textContent = formatRupiah(sum.total_pemasukan || 0);
        if (elPeng) elPeng.textContent = formatRupiah(sum.total_pengeluaran_po || 0);
        if (elSel) {
            const selVal = Number(sum.selisih_kas) || 0;
            elSel.textContent = formatRupiah(selVal);
            elSel.className = `mt-2 text-2xl font-extrabold tabular-nums ${selVal >= 0 ? 'text-[#15803D]' : 'text-[#B91C1C]'}`;
        }
        if (elPiu) elPiu.textContent = formatRupiah(sum.total_piutang_checkout || 0);
        if (elPiuNote) {
            elPiuNote.textContent = `${sum.jumlah_piutang_checkout || 0} tamu check-out belum lunas`;
        }
        if (elPiuBadge) {
            elPiuBadge.textContent = `${(fin.piutang_checkout || []).length} Tagihan Belum Lunas`;
        }

        // 1. Laporan Harian & Rekap Keuangan per Hari
        const dailyRows = fin.keuangan_harian || [];
        const dailyWrap = document.getElementById('fin-daily-table-wrap');
        const dailyEmpty = document.getElementById('fin-daily-empty');
        const dailyBody = document.getElementById('fin-daily-tbody');
        if (dailyRows.length && dailyBody) {
            dailyWrap.classList.remove('hidden');
            dailyEmpty.classList.add('hidden');
            dailyBody.innerHTML = dailyRows
                .map((r) => {
                    const selisihCls = r.selisih_kas_harian >= 0 ? 'text-[#15803D]' : 'text-[#B91C1C]';
                    return `
                        <tr class="hover:bg-[#F8FAFC]">
                            <td class="px-4 py-3 font-bold text-[#0F172A] tabular-nums">${formatDateId(r.tanggal)}</td>
                            <td class="px-4 py-3 tabular-nums">${r.jumlah_transaksi_masuk} bayar</td>
                            <td class="px-4 py-3 font-bold text-[#15803D] tabular-nums">${formatRupiah(r.pemasukan_harian)}</td>
                            <td class="px-4 py-3 tabular-nums">${r.jumlah_po_harian} PO</td>
                            <td class="px-4 py-3 font-semibold text-[#92400E] tabular-nums">${formatRupiah(r.pengeluaran_po_harian)}</td>
                            <td class="px-4 py-3 font-extrabold ${selisihCls} tabular-nums">${formatRupiah(r.selisih_kas_harian)}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" data-daily-detail="${escapeHtml(r.tanggal)}"
                                    class="min-h-[36px] px-3 py-1.5 rounded-lg border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs font-bold hover:bg-[#DBEAFE]">
                                    Rincian Hari
                                </button>
                            </td>
                        </tr>
                    `;
                })
                .join('');
        } else if (dailyWrap && dailyEmpty) {
            dailyWrap.classList.add('hidden');
            dailyEmpty.classList.remove('hidden');
        }

        // 2. Daftar Piutang Check-Out
        const piutangRows = fin.piutang_checkout || [];
        const piuWrap = document.getElementById('fin-piutang-table-wrap');
        const piuEmpty = document.getElementById('fin-piutang-empty');
        const piuBody = document.getElementById('fin-piutang-tbody');
        if (piutangRows.length && piuBody) {
            piuWrap.classList.remove('hidden');
            piuEmpty.classList.add('hidden');
            piuBody.innerHTML = piutangRows
                .map((p) => {
                    const katCls =
                        p.kategori_piutang === 'Piutang Check-out' || p.kategori_piutang === 'Lewat Jadwal Check-out'
                            ? 'bg-[#FEE2E2] text-[#B91C1C]'
                            : 'bg-[#FEF3C7] text-[#92400E]';
                    return `
                        <tr class="hover:bg-[#F8FAFC]">
                            <td class="px-4 py-3 font-bold tabular-nums">
                                <div class="text-[#0F172A]">Inv #${p.invoice_id}</div>
                                <div class="text-xs text-[#475569]">Res #${p.reservation_id} (${escapeHtml(p.invoice_status)})</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-[#0F172A]">${escapeHtml(p.nama_tamu)}</div>
                                <div class="text-xs text-[#475569] tabular-nums">${escapeHtml(p.kontak || '-')}</div>
                            </td>
                            <td class="px-4 py-3 text-xs tabular-nums">
                                <div class="font-bold text-[#1E40AF]">Kamar ${escapeHtml(p.no_kamar)}</div>
                                <div class="text-[#475569]">Check-out: ${formatDateId(p.check_out)}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-0.5 rounded-md text-xs font-bold ${katCls}">${escapeHtml(p.kategori_piutang)}</span>
                            </td>
                            <td class="px-4 py-3 text-xs tabular-nums">
                                <div class="font-semibold text-[#0F172A]">Total: ${formatRupiah(p.total_invoice)}</div>
                                <div class="text-[#15803D]">Dibayar: ${formatRupiah(p.total_dibayar)}</div>
                            </td>
                            <td class="px-4 py-3 font-extrabold text-[#B91C1C] tabular-nums">${formatRupiah(p.sisa_tagihan)}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                    <button type="button" data-open-invoice-detail="${p.invoice_id}"
                                        class="min-h-[36px] px-2.5 py-1.5 rounded-lg border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs font-semibold hover:bg-[#DBEAFE]">
                                        Detail
                                    </button>
                                    <button type="button" data-open-payment="${p.invoice_id}"
                                        class="min-h-[36px] px-3 py-1.5 rounded-lg bg-[#15803D] text-white text-xs font-bold hover:bg-[#166534]">
                                        Bayar / Lunasi
                                    </button>
                                </div>
                            </td>
                        </tr>
                    `;
                })
                .join('');
        } else if (piuWrap && piuEmpty) {
            piuWrap.classList.add('hidden');
            piuEmpty.classList.remove('hidden');
        }

        // 3. Daftar Seluruh Invoice
        renderFinanceInvoicesTable();

        // 4. Riwayat Pembayaran Masuk
        const payRows = fin.pembayaran_terbaru || [];
        const payWrap = document.getElementById('fin-payments-table-wrap');
        const payEmpty = document.getElementById('fin-payments-empty');
        const payBody = document.getElementById('fin-payments-tbody');
        if (payRows.length && payBody) {
            payWrap.classList.remove('hidden');
            payEmpty.classList.add('hidden');
            payBody.innerHTML = payRows
                .map(
                    (pay) => `
                    <tr class="hover:bg-[#F8FAFC]">
                        <td class="px-4 py-3 font-semibold text-[#0F172A] tabular-nums">${formatDateId(pay.tanggal_bayar)}</td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-[#0F172A]">Inv #${pay.invoice_id} - ${escapeHtml(pay.nama_tamu)}</div>
                            <div class="text-xs text-[#475569]">Res #${pay.reservation_id} (${escapeHtml(pay.status_bayar)})</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-md bg-[#EFF6FF] text-[#1E40AF] text-xs font-bold">${escapeHtml(pay.metode_bayar)}</span>
                        </td>
                        <td class="px-4 py-3 font-bold text-[#15803D] tabular-nums">${formatRupiah(pay.jumlah_bayar)}</td>
                        <td class="px-4 py-3 text-xs text-[#475569]">${escapeHtml(pay.keterangan || '-')}</td>
                    </tr>`
                )
                .join('');
        } else if (payWrap && payEmpty) {
            payWrap.classList.add('hidden');
            payEmpty.classList.remove('hidden');
        }
    }

    function renderFinanceInvoicesTable() {
        const fin = state.data && state.data.finance ? state.data.finance : null;
        if (!fin) return;

        const allInv = fin.invoices || [];
        const q = state.financeInvoiceSearch.trim().toLowerCase();
        const filtered = allInv.filter((inv) => {
            if (state.financeInvoiceStatusFilter === 'unpaid' && inv.status_bayar === 'Lunas') return false;
            if (state.financeInvoiceStatusFilter === 'Lunas' && inv.status_bayar !== 'Lunas') return false;
            if (q) {
                const hay = `${inv.invoice_id} ${inv.reservation_id} ${inv.nama_tamu} ${inv.no_kamar} ${inv.tipe_kamar}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        const wrap = document.getElementById('fin-invoice-table-wrap');
        const empty = document.getElementById('fin-invoice-empty');
        const tbody = document.getElementById('fin-invoice-tbody');
        if (!wrap || !empty || !tbody) return;

        if (!filtered.length) {
            wrap.classList.add('hidden');
            empty.classList.remove('hidden');
            return;
        }

        wrap.classList.remove('hidden');
        empty.classList.add('hidden');

        tbody.innerHTML = filtered
            .map((inv) => {
                const payCls =
                    inv.status_bayar === 'Lunas'
                        ? 'bg-[#DCFCE7] text-[#15803D]'
                        : inv.status_bayar === 'Sebagian'
                        ? 'bg-[#FEF3C7] text-[#92400E]'
                        : 'bg-[#FEE2E2] text-[#B91C1C]';
                const docCls = inv.invoice_status === 'Posted' ? 'bg-[#EFF6FF] text-[#1E40AF]' : 'bg-[#F1F5F9] text-[#334155]';

                return `
                    <tr class="hover:bg-[#F8FAFC]">
                        <td class="px-4 py-3 font-bold tabular-nums">
                            <div class="text-[#0F172A]">Inv #${inv.invoice_id}</div>
                            <div class="text-xs text-[#475569]">Res #${inv.reservation_id} (${escapeHtml(inv.status_reservasi)})</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-[#0F172A]">${escapeHtml(inv.nama_tamu)}</div>
                            <div class="text-xs text-[#1E40AF] font-semibold">Kamar ${escapeHtml(inv.no_kamar)} (${escapeHtml(inv.tipe_kamar)})</div>
                            <div class="text-[11px] text-[#475569] tabular-nums">${formatDateId(inv.check_in)} - ${formatDateId(inv.check_out)} (${inv.lama_menginap} mlm)</div>
                        </td>
                        <td class="px-4 py-3 text-xs tabular-nums">
                            <div>Kamar: <span class="font-semibold text-[#0F172A]">${formatRupiah(inv.total_kamar)}</span></div>
                            <div>Folio: <span class="font-semibold text-[#0F172A]">${formatRupiah(inv.total_folio)}</span></div>
                        </td>
                        <td class="px-4 py-3 text-xs tabular-nums">
                            <div class="font-bold text-[#0F172A]">Total: ${formatRupiah(inv.total_tagihan)}</div>
                            <div class="text-[#15803D]">Dibayar: ${formatRupiah(inv.total_dibayar)}</div>
                            ${inv.sisa_tagihan > 0 ? `<div class="font-bold text-[#B91C1C]">Sisa: ${formatRupiah(inv.sisa_tagihan)}</div>` : ''}
                        </td>
                        <td class="px-4 py-3 space-y-1">
                            <div><span class="px-2 py-0.5 rounded text-[11px] font-bold ${payCls}">${escapeHtml(inv.status_bayar)}</span></div>
                            <div><span class="px-2 py-0.5 rounded text-[11px] font-semibold ${docCls}">Doc: ${escapeHtml(inv.invoice_status)}</span></div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex flex-wrap items-center justify-end gap-1.5">
                                <button type="button" data-open-invoice-detail="${inv.invoice_id}"
                                    class="min-h-[36px] px-2.5 py-1.5 rounded-lg border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs font-semibold hover:bg-[#DBEAFE]">
                                    Detail
                                </button>
                                ${inv.sisa_tagihan > 0
                                    ? `<button type="button" data-open-payment="${inv.invoice_id}"
                                        class="min-h-[36px] px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold hover:bg-[#1D4ED8]">
                                        Bayar
                                    </button>`
                                    : ''
                                }
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join('');
    }

    function sanitizeNominalDigits(rawValue) {
        return String(rawValue ?? '').replace(/\D+/g, '');
    }

    function openFinancePaymentModal(invoiceId, triggerEl) {
        const fin = state.data && state.data.finance ? state.data.finance : null;
        const inv = fin && (fin.invoices || []).find((i) => i.invoice_id === invoiceId);
        const piu = fin && (fin.piutang_checkout || []).find((p) => p.invoice_id === invoiceId);
        const target = inv || piu;
        if (!target) return;

        const sisa = Math.round(Number(target.sisa_tagihan) || 0);
        if (sisa <= 0) return;

        closeDetailDrawer();
        state.lastFocusedElement = triggerEl || document.activeElement;
        state.paymentTargetInvoice = target;

        const amountInput = document.getElementById('fin-pay-amount');
        document.getElementById('fin-pay-invoice-id').value = String(invoiceId);
        document.getElementById('fin-pay-guest-info').textContent =
            `Invoice #${invoiceId} (Res #${target.reservation_id}) - ${target.nama_tamu} (Kamar ${target.no_kamar})`;
        document.getElementById('fin-pay-sisa-label').textContent = formatRupiah(sisa);
        amountInput.value = sanitizeNominalDigits(sisa);
        amountInput.removeAttribute('max');
        document.getElementById('fin-pay-date').value = new Date().toISOString().slice(0, 10);
        document.getElementById('fin-pay-method').value = 'Tunai';
        document.getElementById('fin-pay-note').value = '';
        document.getElementById('fin-pay-post').checked = true;
        document.getElementById('fin-pay-error').classList.add('hidden');

        document.getElementById('finance-payment-modal').classList.remove('hidden');
        amountInput.focus();
    }

    function closeFinancePaymentModal() {
        const modal = document.getElementById('finance-payment-modal');
        if (!modal || modal.classList.contains('hidden')) return;
        modal.classList.add('hidden');
        state.paymentTargetInvoice = null;
        if (state.lastFocusedElement && typeof state.lastFocusedElement.focus === 'function') {
            state.lastFocusedElement.focus();
        }
    }

    async function handleFinancePaymentSubmit(e) {
        e.preventDefault();
        const errBox = document.getElementById('fin-pay-error');
        const submitBtn = document.getElementById('btn-submit-fin-pay');
        const amountInput = document.getElementById('fin-pay-amount');
        errBox.classList.add('hidden');

        const cleanAmountStr = sanitizeNominalDigits(amountInput.value);
        amountInput.value = cleanAmountStr;

        if (cleanAmountStr === '') {
            errBox.textContent = 'Nominal pembayaran wajib diisi (angka bulat tanpa tanda baca).';
            errBox.classList.remove('hidden');
            amountInput.focus();
            return;
        }

        const numericAmount = Number(cleanAmountStr);
        if (!Number.isFinite(numericAmount) || numericAmount <= 0) {
            errBox.textContent = 'Nominal pembayaran harus lebih besar dari Rp 0.';
            errBox.classList.remove('hidden');
            amountInput.focus();
            return;
        }

        const sisaTagihan = Math.round(Number(state.paymentTargetInvoice?.sisa_tagihan || 0));
        if (sisaTagihan > 0 && numericAmount > sisaTagihan) {
            errBox.textContent = `Nominal pembayaran (${formatRupiah(numericAmount)}) melebihi sisa tagihan (${formatRupiah(sisaTagihan)}).`;
            errBox.classList.remove('hidden');
            amountInput.focus();
            return;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'Menyimpan...';

        try {
            const payload = {
                action: 'record_payment',
                invoice_id: Number(document.getElementById('fin-pay-invoice-id').value),
                jumlah_bayar: numericAmount,
                tanggal_bayar: document.getElementById('fin-pay-date').value,
                metode_bayar: document.getElementById('fin-pay-method').value,
                keterangan: document.getElementById('fin-pay-note').value.trim(),
                post_invoice: document.getElementById('fin-pay-post').checked,
            };

            const res = await fetch('api/keuangan_crud.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') {
                throw new Error(data.message || 'Gagal mencatat pembayaran.');
            }

            closeFinancePaymentModal();
            showFinanceToast(data.message);
            await fetchDashboardData();
        } catch (err) {
            errBox.textContent = err.message;
            errBox.classList.remove('hidden');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Simpan Pembayaran';
        }
    }

    async function openInvoiceDetailDrawer(invoiceId, triggerEl) {
        state.lastFocusedElement = triggerEl || document.activeElement;
        const root = document.getElementById('detail-drawer-root');
        const panel = document.getElementById('detail-drawer-panel');
        const subtitle = document.getElementById('drawer-subtitle');
        const title = document.getElementById('drawer-title');
        const body = document.getElementById('drawer-body');

        subtitle.textContent = `Invoice #${invoiceId}`;
        title.textContent = 'Memuat Rincian Invoice...';
        body.innerHTML = '<p class="text-xs text-[#475569]">Mengambil data kamar, folio, dan riwayat pembayaran...</p>';
        root.classList.remove('hidden');
        requestAnimationFrame(() => panel.classList.add('is-open'));

        try {
            const res = await fetch(`api/keuangan_crud.php?action=detail&invoice_id=${invoiceId}`, { cache: 'no-store' });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') {
                throw new Error(data.message || 'Gagal memuat detail invoice.');
            }

            const d = data.detail;
            const inv = d.invoice;
            subtitle.textContent = `Invoice #${inv.invoice_id} - Reservasi #${inv.reservation_id} (${inv.status_reservasi})`;
            title.textContent = inv.nama_tamu;

            const roomsHtml = (d.rooms || [])
                .map(
                    (rm) => `
                    <li class="flex items-center justify-between text-xs px-3 py-2 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0]">
                        <span class="font-semibold text-[#0F172A]">Kamar ${escapeHtml(rm.room_no)} (${escapeHtml(rm.tipe_kamar)})</span>
                        <span class="font-bold text-[#1E40AF] tabular-nums">${formatRupiah(rm.tarif)} x ${inv.lama_menginap} mlm</span>
                    </li>`
                )
                .join('');

            const folioHtml = (d.folio_items || []).length
                ? d.folio_items
                      .map(
                          (f) => `
                        <li class="flex items-center justify-between text-xs px-3 py-2 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0]">
                            <div>
                                <span class="font-semibold text-[#0F172A]">${escapeHtml(f.keterangan)}</span>
                                <span class="text-[#475569] block">${formatDateId(f.tanggal)} (${formatNumber(f.qty)} x ${formatRupiah(f.harga)})</span>
                            </div>
                            <span class="font-bold text-[#0F172A] tabular-nums">${formatRupiah(f.subtotal)}</span>
                        </li>`
                      )
                      .join('')
                : '<li class="text-xs text-[#475569]">Tidak ada biaya folio tambahan.</li>';

            const paymentsHtml = (d.payments || []).length
                ? d.payments
                      .map(
                          (p) => `
                        <li class="flex items-center justify-between text-xs px-3 py-2 rounded-lg bg-[#DCFCE7]/40 border border-[#BBF7D0]">
                            <div>
                                <span class="font-bold text-[#15803D]">${formatDateId(p.tanggal_bayar)} - ${escapeHtml(p.metode_bayar)}</span>
                                <span class="text-[#475569] block">${escapeHtml(p.keterangan || '-')}</span>
                            </div>
                            <span class="font-extrabold text-[#15803D] tabular-nums">${formatRupiah(p.jumlah_bayar)}</span>
                        </li>`
                      )
                      .join('')
                : '<li class="text-xs text-[#92400E]">Belum ada pembayaran tercatat.</li>';

            body.innerHTML = `
                <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] p-4 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#1E40AF]">Total Tagihan Invoice</span>
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-white text-[#1E40AF]">${escapeHtml(inv.status_bayar)} (${escapeHtml(inv.invoice_status)})</span>
                    </div>
                    <p class="text-2xl font-extrabold text-[#0F172A] tabular-nums">${formatRupiah(inv.total_tagihan)}</p>
                    <p class="text-xs text-[#475569] tabular-nums">Sudah Dibayar: ${formatRupiah(inv.total_dibayar)} | Sisa: <strong class="text-[#B91C1C]">${formatRupiah(inv.sisa_tagihan)}</strong></p>
                </div>

                <div class="space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#475569]">Rincian Kamar (${formatDateId(inv.check_in)} - ${formatDateId(inv.check_out)})</h3>
                    <ul class="space-y-1.5">${roomsHtml}</ul>
                </div>

                <div class="space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#475569]">Biaya Tambahan / Folio</h3>
                    <ul class="space-y-1.5">${folioHtml}</ul>
                </div>

                <div class="space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#475569]">Riwayat Pembayaran</h3>
                    <ul class="space-y-1.5">${paymentsHtml}</ul>
                </div>

                ${inv.sisa_tagihan > 0
                    ? `<button type="button" data-open-payment="${inv.invoice_id}"
                        class="w-full min-h-[44px] px-4 py-2 rounded-xl bg-[#15803D] text-white text-sm font-bold hover:bg-[#166534]">
                        Catat Pelunasan (${formatRupiah(inv.sisa_tagihan)})
                    </button>`
                    : ''
                }
            `;
            document.getElementById('btn-close-drawer').focus();
        } catch (err) {
            body.innerHTML = `<p class="text-xs font-semibold text-[#B91C1C]">${escapeHtml(err.message)}</p>`;
        }
    }

    async function openDailyDetailDrawer(tanggal, triggerEl) {
        state.lastFocusedElement = triggerEl || document.activeElement;
        const root = document.getElementById('detail-drawer-root');
        const panel = document.getElementById('detail-drawer-panel');
        const subtitle = document.getElementById('drawer-subtitle');
        const title = document.getElementById('drawer-title');
        const body = document.getElementById('drawer-body');

        subtitle.textContent = 'Rincian Transaksi Keuangan Harian';
        title.textContent = formatDateId(tanggal);
        body.innerHTML = '<p class="text-xs text-[#475569]">Memuat daftar pemasukan dan pengeluaran PO...</p>';
        root.classList.remove('hidden');
        requestAnimationFrame(() => panel.classList.add('is-open'));

        try {
            const res = await fetch(`api/keuangan_crud.php?action=daily_detail&tanggal=${encodeURIComponent(tanggal)}`, { cache: 'no-store' });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') {
                throw new Error(data.message || 'Gagal memuat rincian harian.');
            }

            const inc = data.incoming_payments || [];
            const out = data.outgoing_pos || [];

            const incHtml = inc.length
                ? inc
                      .map(
                          (p) => `
                        <li class="flex items-center justify-between text-xs px-3 py-2 rounded-lg bg-[#DCFCE7]/40 border border-[#BBF7D0]">
                            <div>
                                <span class="font-bold text-[#0F172A]">Inv #${p.invoice_id} - ${escapeHtml(p.nama_tamu)}</span>
                                <span class="text-[#475569] block">${escapeHtml(p.metode_bayar)} - ${escapeHtml(p.keterangan || '-')}</span>
                            </div>
                            <span class="font-extrabold text-[#15803D] tabular-nums">+${formatRupiah(p.jumlah_bayar)}</span>
                        </li>`
                      )
                      .join('')
                : '<li class="text-xs text-[#475569]">Tidak ada pemasukan pembayaran di tanggal ini.</li>';

            const outHtml = out.length
                ? out
                      .map(
                          (po) => `
                        <li class="flex items-center justify-between text-xs px-3 py-2 rounded-lg bg-[#FEF3C7]/50 border border-[#FDE68A]">
                            <div>
                                <span class="font-bold text-[#0F172A]">PO #${po.po_id} - ${escapeHtml(po.nama_supplier)}</span>
                                <span class="text-[#475569] block">Status PO: ${escapeHtml(po.status_po)}</span>
                            </div>
                            <span class="font-extrabold text-[#92400E] tabular-nums">-${formatRupiah(po.total_po)}</span>
                        </li>`
                      )
                      .join('')
                : '<li class="text-xs text-[#475569]">Tidak ada pengeluaran Purchase Order di tanggal ini.</li>';

            body.innerHTML = `
                <div class="space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#15803D]">Pemasukan Pembayaran Tamu</h3>
                    <ul class="space-y-1.5">${incHtml}</ul>
                </div>
                <div class="space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#92400E]">Pengeluaran Pembelian (PO)</h3>
                    <ul class="space-y-1.5">${outHtml}</ul>
                </div>
            `;
            document.getElementById('btn-close-drawer').focus();
        } catch (err) {
            body.innerHTML = `<p class="text-xs font-semibold text-[#B91C1C]">${escapeHtml(err.message)}</p>`;
        }
    }

    function renderRoomReadiness() {
        const rr = state.data && state.data.room_readiness ? state.data.room_readiness : null;
        if (!rr) return;

        const total = Number(rr.total_rooms) || 0;
        const counts = rr.counts || {};
        const rooms = rr.rooms || [];
        const readyCount = Number(counts.Tersedia) || 0;
        const readyPct = total > 0 ? Math.round((readyCount / total) * 100) : 0;

        const badgeEl = document.getElementById('overview-readiness-badge');
        if (badgeEl) {
            badgeEl.textContent = total > 0 ? `${readyPct}% Siap Huni (${readyCount}/${total})` : 'Belum Ada Data Kamar';
        }
        const subEl = document.getElementById('overview-readiness-subtitle');
        if (subEl) {
            subEl.textContent = total > 0
                ? `Monitoring real-time ${total} unit kamar: ${readyCount} Siap, ${counts.Terisi || 0} Penuh, ${counts.Kotor || 0} Kotor, ${counts.Maintenance || 0} Perbaikan`
                : 'Belum ada data master kamar terdaftar di database.';
        }

        const statuses = ['Tersedia', 'Terisi', 'Kotor', 'Maintenance'];
        statuses.forEach((st) => {
            const cnt = Number(counts[st]) || 0;
            const pct = total > 0 ? Math.round((cnt / total) * 100) : 0;
            const seg = document.getElementById(`bar-seg-${st}`);
            if (seg) seg.style.width = `${total > 0 ? (cnt / total) * 100 : 0}%`;

            const pctEl = document.getElementById(`ov-room-pct-${st}`);
            if (pctEl) pctEl.textContent = `${pct}%`;

            const cntEl = document.getElementById(`ov-room-count-${st}`);
            if (cntEl) cntEl.textContent = `${cnt} Kamar`;

            const listEl = document.getElementById(`ov-room-list-${st}`);
            if (listEl) {
                const matching = rooms.filter((r) => r.status_kamar === st).map((r) => r.room_no);
                listEl.textContent = matching.length ? `Kamar: ${matching.join(', ')}` : 'Tidak ada kamar';
                listEl.title = matching.length ? `Kamar: ${matching.join(', ')}` : 'Tidak ada kamar';
            }
        });

        const barWrap = document.getElementById('overview-readiness-bar');
        if (barWrap) {
            barWrap.setAttribute(
                'aria-label',
                `Proporsi kesiapan ${total} kamar: ${counts.Tersedia || 0} Siap, ${counts.Terisi || 0} Penuh, ${counts.Kotor || 0} Kotor, ${counts.Maintenance || 0} Perbaikan`
            );
        }
    }

    function renderAlerts() {
        const alerts = state.data.alerts || [];
        const badge = document.getElementById('alerts-count-badge');
        if (badge) {
            badge.textContent = String(alerts.length);
        }

        const buildAlertHtml = (item) => {
            const styles =
                item.severity === 'warning'
                    ? { bg: 'bg-[#FEF3C7]/60 border-[#FDE68A]', badge: 'bg-[#FEF3C7] text-[#92400E]', icon: 'alert-triangle' }
                    : item.severity === 'success'
                    ? { bg: 'bg-[#DCFCE7]/50 border-[#BBF7D0]', badge: 'bg-[#DCFCE7] text-[#15803D]', icon: 'award' }
                    : { bg: 'bg-[#EFF6FF]/70 border-[#DBEAFE]', badge: 'bg-[#EFF6FF] text-[#1E40AF]', icon: 'info' };

            const actionHtml =
                item.action_type === 'tab'
                    ? `<button type="button" data-alert-tab="${escapeHtml(item.action_target)}" class="mt-2 inline-flex items-center gap-1 text-xs font-bold text-[#2563EB] hover:underline">${escapeHtml(item.action_label || 'Lihat Detail')} →</button>`
                    : item.action_type === 'href'
                    ? `<a href="${escapeHtml(item.action_target)}" class="mt-2 inline-flex items-center gap-1 text-xs font-bold text-[#2563EB] hover:underline">${escapeHtml(item.action_label || 'Buka Halaman')} →</a>`
                    : '';

            return `
                <div class="rounded-xl border p-3.5 ${styles.bg}">
                    <div class="flex items-start gap-2.5">
                        <span class="w-7 h-7 rounded-lg ${styles.badge} flex items-center justify-center shrink-0 mt-0.5" aria-hidden="true">
                            <i data-lucide="${styles.icon}" class="w-4 h-4"></i>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-[11px] font-bold uppercase tracking-wide ${styles.badge} px-1.5 py-0.5 rounded">${escapeHtml(item.category)}</span>
                            <h3 class="text-xs font-bold text-[#0F172A] mt-1">${escapeHtml(item.title)}</h3>
                            <p class="text-xs text-[#475569] mt-0.5 leading-relaxed">${escapeHtml(item.message)}</p>
                            ${actionHtml}
                        </div>
                    </div>
                </div>
            `;
        };

        const html = alerts.length
            ? alerts.map(buildAlertHtml).join('')
            : '<p class="text-xs text-[#475569]">Tidak ada peringatan anomali pada filter saat ini.</p>';

        const mainList = document.getElementById('smart-alerts-list');
        const popoverList = document.getElementById('alerts-popover-list');
        if (mainList) mainList.innerHTML = html;
        if (popoverList) popoverList.innerHTML = html;
    }

    function destroyChart(id) {
        if (state.charts[id]) {
            state.charts[id].destroy();
            delete state.charts[id];
        }
    }

    function renderAllCharts() {
        if (!window.Chart) return;
        Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";

        renderTrendChart();
        renderRoomTypeChart();
        renderStatusChart();
        renderProcCategoryChart();
        renderSupplierChart();
        renderMutasiChart();
    }

    function renderTrendChart() {
        const canvas = document.getElementById('chart-pendapatan-bulanan');
        if (!canvas) return;
        destroyChart('trend');

        const rows = state.data.charts.pendapatan_bulanan || [];
        const labels = rows.map((r) => r.label);
        const values = rows.map((r) => Number(r.total_pendapatan));
        const mode = state.chartTypes.trend;
        const chartType = mode === 'bar' ? 'bar' : 'line';

        state.charts.trend = new Chart(canvas, {
            type: chartType,
            data: {
                labels: labels.length ? labels : ['Tidak ada data'],
                datasets: [
                    {
                        label: 'Pendapatan (Rp)',
                        data: values.length ? values : [0],
                        borderColor: '#FFFFFF',
                        backgroundColor:
                            mode === 'bar'
                                ? 'rgba(255, 255, 255, 0.85)'
                                : mode === 'area'
                                ? 'rgba(255, 255, 255, 0.24)'
                                : 'rgba(255, 255, 255, 0.1)',
                        borderWidth: mode === 'bar' ? 0 : 3,
                        borderRadius: mode === 'bar' ? 8 : 0,
                        fill: mode === 'area',
                        tension: 0.35,
                        pointBackgroundColor: '#FFFFFF',
                        pointBorderColor: '#1D4ED8',
                        pointBorderWidth: 2,
                        pointRadius: 5,
                        pointHoverRadius: 7,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0F172A',
                        titleColor: '#FFFFFF',
                        bodyColor: '#F8FAFC',
                        padding: 10,
                        callbacks: {
                            label: (ctx) => `Pendapatan: ${formatRupiah(ctx.parsed.y)}`,
                            afterLabel: (ctx) => {
                                const row = rows[ctx.dataIndex];
                                return row ? `${row.total_reservasi} reservasi, ${row.total_malam} malam` : '';
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#DBEAFE', font: { size: 12, weight: '600' } },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(255, 255, 255, 0.16)' },
                        ticks: {
                            color: '#DBEAFE',
                            font: { size: 11 },
                            callback: (val) => 'Rp ' + (Number(val) / 1000000).toLocaleString('id-ID') + ' jt',
                        },
                    },
                },
            },
        });
    }

    function renderRoomTypeChart() {
        const canvas = document.getElementById('chart-pendapatan-tipe');
        if (!canvas) return;
        destroyChart('roomType');

        const rows = state.data.charts.pendapatan_tipe_kamar || [];
        const labels = rows.map((r) => r.tipe_kamar);
        const values = rows.map((r) => Number(r.total_pendapatan));
        const isHorizontal = state.chartTypes.roomType === 'horizontalBar';

        const bgColors = labels.map((name) => {
            if (state.filters.tipe_kamar && state.filters.tipe_kamar !== name) {
                return '#CBD5E1';
            }
            if (name === 'Deluxe') return '#2563EB';
            if (name === 'Family') return '#0EA5E9';
            return '#6366F1';
        });

        state.charts.roomType = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels.length ? labels : ['Kosong'],
                datasets: [
                    {
                        label: 'Total Pendapatan',
                        data: values.length ? values : [0],
                        backgroundColor: bgColors,
                        borderRadius: 8,
                        barPercentage: 0.62,
                    },
                ],
            },
            options: {
                indexAxis: isHorizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                onClick: (_event, elements) => {
                    if (!elements.length || !rows.length) return;
                    const clickedLabel = labels[elements[0].index];
                    toggleCrossFilter('tipe_kamar', clickedLabel);
                },
                onHover: (event, elements) => {
                    if (event.native && event.native.target) {
                        event.native.target.style.cursor = elements.length ? 'pointer' : 'default';
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => formatRupiah(isHorizontal ? ctx.parsed.x : ctx.parsed.y),
                            afterLabel: (ctx) => {
                                const r = rows[ctx.dataIndex];
                                return r ? `${r.total_malam_terjual} malam (${r.jumlah_transaksi_kamar} kamar)` : '';
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: { display: isHorizontal, color: '#E2E8F0' },
                        ticks: {
                            color: '#475569',
                            callback: (val) =>
                                isHorizontal
                                    ? 'Rp ' + (Number(val) / 1000000).toLocaleString('id-ID') + 'jt'
                                    : labels[val] || val,
                        },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { display: !isHorizontal, color: '#E2E8F0' },
                        ticks: {
                            color: '#475569',
                            callback: (val) =>
                                isHorizontal
                                    ? labels[val] || val
                                    : 'Rp ' + (Number(val) / 1000000).toLocaleString('id-ID') + 'jt',
                        },
                    },
                },
            },
        });

        // Legend interaktif yang dapat diakses keyboard untuk cross-filtering
        const legendEl = document.getElementById('room-type-legend');
        if (legendEl) {
            legendEl.innerHTML = rows
                .map((r) => {
                    const active = state.filters.tipe_kamar === r.tipe_kamar;
                    return `
                        <button type="button" data-filter-roomtype="${escapeHtml(r.tipe_kamar)}"
                            aria-pressed="${active ? 'true' : 'false'}"
                            class="p-2 rounded-lg border text-left transition-colors ${
                                active
                                    ? 'bg-[#EFF6FF] border-[#2563EB] text-[#1E40AF]'
                                    : 'bg-[#F8FAFC] border-[#E2E8F0] text-[#0F172A] hover:bg-[#EFF6FF]'
                            }">
                            <p class="font-bold truncate">${escapeHtml(r.tipe_kamar)}</p>
                            <p class="text-[11px] text-[#475569] tabular-nums">${formatRupiah(r.total_pendapatan)}</p>
                        </button>
                    `;
                })
                .join('');

            legendEl.querySelectorAll('[data-filter-roomtype]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    toggleCrossFilter('tipe_kamar', btn.getAttribute('data-filter-roomtype'));
                });
            });
        }
    }

    function renderStatusChart() {
        const canvas = document.getElementById('chart-status-reservasi');
        if (!canvas) return;
        destroyChart('status');

        const rows = state.data.charts.reservasi_per_status || [];
        const labels = rows.map((r) => r.status_reservasi);
        const counts = rows.map((r) => Number(r.jumlah_reservasi));
        const total = counts.reduce((acc, n) => acc + n, 0);
        const chartType = state.chartTypes.status === 'bar' ? 'bar' : 'doughnut';

        const colors = labels.map((st) => {
            if (state.filters.status && state.filters.status !== st) return '#CBD5E1';
            return STATUS_COLORS[st] || '#3B82F6';
        });

        state.charts.status = new Chart(canvas, {
            type: chartType,
            data: {
                labels: labels.length ? labels : ['Kosong'],
                datasets: [
                    {
                        label: 'Jumlah Reservasi',
                        data: counts.length ? counts : [0],
                        backgroundColor: colors,
                        borderColor: '#FFFFFF',
                        borderWidth: chartType === 'doughnut' ? 3 : 0,
                        borderRadius: chartType === 'bar' ? 8 : 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: chartType === 'doughnut' ? '64%' : undefined,
                onClick: (_event, elements) => {
                    if (!elements.length || !rows.length) return;
                    const clickedStatus = labels[elements[0].index];
                    toggleCrossFilter('status', clickedStatus);
                },
                onHover: (event, elements) => {
                    if (event.native && event.native.target) {
                        event.native.target.style.cursor = elements.length ? 'pointer' : 'default';
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const r = rows[ctx.dataIndex];
                                const val = chartType === 'bar' ? ctx.parsed.y : ctx.parsed;
                                const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                                return `${ctx.label}: ${val} reservasi (${pct}%)`;
                            },
                            afterLabel: (ctx) => {
                                const r = rows[ctx.dataIndex];
                                return r ? `Nilai kamar: ${formatRupiah(r.total_nilai_kamar)}` : '';
                            },
                        },
                    },
                },
                scales:
                    chartType === 'bar'
                        ? {
                              y: { beginAtZero: true, ticks: { stepSize: 1, color: '#475569' } },
                              x: { grid: { display: false }, ticks: { color: '#475569' } },
                          }
                        : undefined,
            },
        });

        // Legend interaktif untuk klik/keyboard filter status
        const legendList = document.getElementById('status-legend-list');
        if (legendList) {
            legendList.innerHTML = rows
                .map((r) => {
                    const pct = total > 0 ? Math.round((Number(r.jumlah_reservasi) / total) * 100) : 0;
                    const dotColor = STATUS_COLORS[r.status_reservasi] || '#3B82F6';
                    const active = state.filters.status === r.status_reservasi;
                    return `
                        <button type="button" data-filter-status="${escapeHtml(r.status_reservasi)}"
                            aria-pressed="${active ? 'true' : 'false'}"
                            class="w-full min-h-[38px] flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs transition-colors ${
                                active ? 'bg-[#EFF6FF] ring-1 ring-[#2563EB]' : 'hover:bg-[#F8FAFC]'
                            }">
                            <span class="flex items-center gap-2 font-semibold text-[#0F172A]">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: ${dotColor};" aria-hidden="true"></span>
                                <span>${escapeHtml(r.status_reservasi)}</span>
                            </span>
                            <span class="text-[#475569] tabular-nums font-semibold">
                                ${r.jumlah_reservasi} (${pct}%) - ${formatRupiah(r.total_nilai_kamar)}
                            </span>
                        </button>
                    `;
                })
                .join('');

            legendList.querySelectorAll('[data-filter-status]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    toggleCrossFilter('status', btn.getAttribute('data-filter-status'));
                });
            });
        }
    }

    function renderProcCategoryChart() {
        const canvas = document.getElementById('chart-pembelian-kategori');
        if (!canvas) return;
        destroyChart('procCategory');

        const rows = state.data.charts.pembelian_per_kategori || [];
        const labels = rows.map((r) => r.kategori_material);
        const values = rows.map((r) => Number(r.total_biaya));
        const total = values.reduce((acc, n) => acc + n, 0);
        const chartType = state.chartTypes.procCategory === 'bar' ? 'bar' : 'doughnut';

        state.charts.procCategory = new Chart(canvas, {
            type: chartType,
            data: {
                labels: labels.length ? labels : ['Kosong'],
                datasets: [
                    {
                        label: 'Total Biaya (Rp)',
                        data: values.length ? values : [0],
                        backgroundColor: CATEGORY_COLORS,
                        borderColor: '#FFFFFF',
                        borderWidth: chartType === 'doughnut' ? 3 : 0,
                        borderRadius: chartType === 'bar' ? 8 : 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: chartType === 'doughnut' ? '62%' : undefined,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const val = chartType === 'bar' ? ctx.parsed.y : ctx.parsed;
                                return `${ctx.label}: ${formatRupiah(val)}`;
                            },
                        },
                    },
                },
                scales:
                    chartType === 'bar'
                        ? {
                              y: {
                                  beginAtZero: true,
                                  ticks: {
                                      color: '#475569',
                                      callback: (v) => 'Rp ' + (Number(v) / 1000000).toLocaleString('id-ID') + 'jt',
                                  },
                              },
                              x: { grid: { display: false }, ticks: { color: '#475569' } },
                          }
                        : undefined,
            },
        });

        const listEl = document.getElementById('kategori-legend-list');
        if (listEl) {
            listEl.innerHTML = rows
                .map((r, idx) => {
                    const pct = total > 0 ? Math.round((Number(r.total_biaya) / total) * 100) : 0;
                    const color = CATEGORY_COLORS[idx % CATEGORY_COLORS.length];
                    return `
                        <div class="flex items-center justify-between gap-2 text-xs px-1">
                            <span class="flex items-center gap-2 font-semibold text-[#0F172A]">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: ${color};" aria-hidden="true"></span>
                                <span>${escapeHtml(r.kategori_material)}</span>
                            </span>
                            <span class="text-[#475569] tabular-nums font-semibold">
                                ${formatRupiah(r.total_biaya)} (${pct}%)
                            </span>
                        </div>
                    `;
                })
                .join('');
        }
    }

    function renderSupplierChart() {
        const canvas = document.getElementById('chart-pembelian-supplier');
        if (!canvas) return;
        destroyChart('supplier');

        const rows = state.data.charts.pembelian_per_supplier || [];
        const labels = rows.map((r) => r.nama_supplier);
        const values = rows.map((r) => Number(r.total_belanja));

        state.charts.supplier = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels.length ? labels : ['Kosong'],
                datasets: [
                    {
                        label: 'Total Belanja (Rp)',
                        data: values.length ? values : [0],
                        backgroundColor: '#2563EB',
                        borderRadius: 6,
                        barPercentage: 0.6,
                    },
                ],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => formatRupiah(ctx.parsed.x),
                            afterLabel: (ctx) => {
                                const r = rows[ctx.dataIndex];
                                return r ? `${r.jumlah_po} PO` : '';
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: { color: '#E2E8F0' },
                        ticks: {
                            color: '#475569',
                            callback: (v) => 'Rp ' + (Number(v) / 1000000).toLocaleString('id-ID') + 'jt',
                        },
                    },
                    y: {
                        grid: { display: false },
                        ticks: { color: '#0F172A', font: { size: 11, weight: '600' } },
                    },
                },
            },
        });

        const summaryEl = document.getElementById('supplier-summary-list');
        if (summaryEl) {
            summaryEl.innerHTML = rows
                .slice(0, 3)
                .map(
                    (r) => `
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <span class="font-semibold text-[#0F172A] truncate">${escapeHtml(r.nama_supplier)}</span>
                        <span class="text-[#475569] tabular-nums shrink-0">${r.jumlah_po} PO | ${formatRupiah(r.total_belanja)}</span>
                    </div>
                `
                )
                .join('');
        }
    }

    function renderMutasiChart() {
        const canvas = document.getElementById('chart-mutasi-stok');
        if (!canvas) return;
        destroyChart('mutasi');

        const rows = state.data.charts.mutasi_stok_kategori || [];
        const isNilai = state.chartTypes.mutasiMetric === 'nilai';
        const labels = rows.map((r) => r.kategori_material);
        const inData = rows.map((r) => Number(isNilai ? r.in_nilai : r.in_qty));
        const outData = rows.map((r) => Number(isNilai ? r.out_nilai : r.out_qty));

        state.charts.mutasi = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels.length ? labels : ['Kosong'],
                datasets: [
                    {
                        label: 'Stok Masuk (IN)',
                        data: inData.length ? inData : [0],
                        backgroundColor: '#2563EB',
                        borderRadius: 6,
                    },
                    {
                        label: 'Stok Keluar (OUT)',
                        data: outData.length ? outData : [0],
                        backgroundColor: '#0EA5E9',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 12, color: '#0F172A', font: { size: 11, weight: '600' } },
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) =>
                                `${ctx.dataset.label}: ${isNilai ? formatRupiah(ctx.parsed.y) : formatNumber(ctx.parsed.y) + ' unit'}`,
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: '#475569' } },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#E2E8F0' },
                        ticks: {
                            color: '#475569',
                            callback: (v) =>
                                isNilai ? 'Rp ' + (Number(v) / 1000000).toLocaleString('id-ID') + 'jt' : formatNumber(v),
                        },
                    },
                },
            },
        });
    }

    function toggleCrossFilter(key, value) {
        if (!value) return;
        state.filters[key] = state.filters[key] === value ? '' : value;
        state.pagination.page = 1;
        fetchDashboardData();
    }

    function renderAmenitiesCards() {
        const grid = document.getElementById('amenities-cards-grid');
        if (!grid) return;
        const rows = state.data.tables.amenities_tipe_kamar || [];
        const grouped = {};
        rows.forEach((r) => {
            if (!grouped[r.nama_tipe]) grouped[r.nama_tipe] = [];
            grouped[r.nama_tipe].push(r);
        });

        const entries = Object.entries(grouped);
        if (!entries.length) {
            grid.innerHTML = '<div class="col-span-3 card-surface p-6 text-sm text-[#475569]">Tidak ada data amenities untuk tipe kamar yang dipilih.</div>';
            return;
        }

        grid.innerHTML = entries
            .map(([tipe, items]) => {
                const listHtml = items
                    .map(
                        (item) => `
                        <li class="flex items-center justify-between gap-2 py-1.5 border-b border-[#F1F5F9] last:border-b-0 text-xs">
                            <span class="font-medium text-[#0F172A]">${escapeHtml(item.material)}</span>
                            <span class="font-bold text-[#1E40AF] tabular-nums">${formatNumber(item.qty_per_kamar_malam)} ${escapeHtml(item.satuan)}/mlm</span>
                        </li>`
                    )
                    .join('');

                return `
                    <article class="card-surface p-5 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-3">
                                <h3 class="text-base font-bold text-[#0F172A]">Tipe ${escapeHtml(tipe)}</h3>
                                <span class="px-2.5 py-1 rounded-md bg-[#EFF6FF] text-[#1E40AF] text-xs font-semibold tabular-nums">
                                    ${items.length} item
                                </span>
                            </div>
                            <ul class="space-y-0.5">${listHtml}</ul>
                        </div>
                        <button type="button" data-filter-roomtype-card="${escapeHtml(tipe)}"
                            class="mt-4 w-full min-h-[40px] px-3 py-2 rounded-xl border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs font-semibold hover:bg-[#DBEAFE]">
                            Filter Dashboard untuk Tipe ${escapeHtml(tipe)}
                        </button>
                    </article>
                `;
            })
            .join('');

        grid.querySelectorAll('[data-filter-roomtype-card]').forEach((btn) => {
            btn.addEventListener('click', () => {
                toggleCrossFilter('tipe_kamar', btn.getAttribute('data-filter-roomtype-card'));
            });
        });
    }

    function getStatusBadge(status) {
        const map = {
            'Check-in': 'bg-[#EFF6FF] text-[#1E40AF]',
            'Check-out': 'bg-[#DCFCE7] text-[#15803D]',
            'Booking': 'bg-[#E0E7FF] text-[#3730A3]',
            'Batal': 'bg-[#FEE2E2] text-[#B91C1C]',
            'Selesai': 'bg-[#DCFCE7] text-[#15803D]',
            'Diterima Sebagian': 'bg-[#FEF3C7] text-[#92400E]',
            'Dikirim': 'bg-[#EFF6FF] text-[#1E40AF]',
            'Draft': 'bg-[#F1F5F9] text-[#334155]',
            'Tersedia': 'bg-[#DCFCE7] text-[#15803D]',
            'Terisi': 'bg-[#EFF6FF] text-[#1E40AF]',
            'Kotor': 'bg-[#FEF3C7] text-[#92400E]',
            'Maintenance': 'bg-[#FEE2E2] text-[#B91C1C]',
        };
        const cls = map[status] || 'bg-[#F1F5F9] text-[#334155]';
        return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold ${cls}">${escapeHtml(status)}</span>`;
    }

    const TABLE_SCHEMAS = {
        reservasi: {
            dataKey: 'reservasi_kamar',
            columns: [
                { key: 'reservation_id', label: 'ID', numeric: true },
                { key: 'nama_tamu', label: 'Tamu' },
                { key: 'room_no', label: 'Kamar', numeric: true },
                { key: 'tipe_kamar', label: 'Tipe' },
                { key: 'check_in', label: 'Check-in' },
                { key: 'lama_menginap', label: 'Malam', numeric: true },
                { key: 'status_reservasi', label: 'Status' },
                { key: 'total_pendapatan_kamar', label: 'Pendapatan', numeric: true },
            ],
            renderRow: (r) => `
                <td class="px-4 py-3 font-semibold tabular-nums">#${escapeHtml(r.reservation_id)}</td>
                <td class="px-4 py-3">
                    <div class="font-semibold text-[#0F172A]">${escapeHtml(r.nama_tamu)}</div>
                    <div class="text-xs text-[#475569] tabular-nums">${escapeHtml(r.kontak || '-')}</div>
                </td>
                <td class="px-4 py-3">
                    <span class="font-bold text-[#0F172A] tabular-nums">${escapeHtml(r.room_no)}</span>
                    <div class="mt-0.5">${getStatusBadge(r.status_kamar)}</div>
                </td>
                <td class="px-4 py-3 font-medium">${escapeHtml(r.tipe_kamar)}</td>
                <td class="px-4 py-3 text-xs tabular-nums">
                    <div>${formatDateId(r.check_in)}</div>
                    <div class="text-[#475569]">s/d ${formatDateId(r.check_out)}</div>
                </td>
                <td class="px-4 py-3 tabular-nums font-semibold">${escapeHtml(r.lama_menginap)} mlm</td>
                <td class="px-4 py-3">${getStatusBadge(r.status_reservasi)}</td>
                <td class="px-4 py-3 font-bold text-[#0F172A] tabular-nums">${formatRupiah(r.total_pendapatan_kamar)}</td>
            `,
        },
        pembelian: {
            dataKey: 'pembelian',
            columns: [
                { key: 'po_id', label: 'PO ID', numeric: true },
                { key: 'tanggal_po', label: 'Tanggal PO' },
                { key: 'nama_supplier', label: 'Supplier' },
                { key: 'nama_material', label: 'Material' },
                { key: 'kategori_material', label: 'Kategori' },
                { key: 'qty', label: 'Qty', numeric: true },
                { key: 'status_po', label: 'Status PO' },
                { key: 'total_nilai_pembelian', label: 'Total Nilai', numeric: true },
            ],
            renderRow: (r) => `
                <td class="px-4 py-3 font-semibold tabular-nums">PO-${escapeHtml(r.po_id)}</td>
                <td class="px-4 py-3 text-xs tabular-nums">
                    <div>${formatDateId(r.tanggal_po)}</div>
                    <div class="text-[#475569]">Lead: ${escapeHtml(r.lead_time_hari)} hari</div>
                </td>
                <td class="px-4 py-3 font-semibold">${escapeHtml(r.nama_supplier)}</td>
                <td class="px-4 py-3">${escapeHtml(r.nama_material)}</td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded bg-[#EFF6FF] text-[#1E40AF] text-xs font-semibold">${escapeHtml(r.kategori_material)}</span></td>
                <td class="px-4 py-3 tabular-nums font-medium">${formatNumber(r.qty)} ${escapeHtml(r.satuan)}</td>
                <td class="px-4 py-3">${getStatusBadge(r.status_po)}</td>
                <td class="px-4 py-3 font-bold text-[#0F172A] tabular-nums">${formatRupiah(r.total_nilai_pembelian)}</td>
            `,
        },
        amenities: {
            dataKey: 'amenities_tipe_kamar',
            columns: [
                { key: 'room_type_id', label: 'ID Tipe', numeric: true },
                { key: 'nama_tipe', label: 'Tipe Kamar' },
                { key: 'material', label: 'Nama Material' },
                { key: 'satuan', label: 'Satuan' },
                { key: 'qty_per_kamar_malam', label: 'Kebutuhan / Kamar / Malam', numeric: true },
            ],
            renderRow: (r) => `
                <td class="px-4 py-3 font-semibold tabular-nums">#${escapeHtml(r.room_type_id)}</td>
                <td class="px-4 py-3 font-bold text-[#1E40AF]">${escapeHtml(r.nama_tipe)}</td>
                <td class="px-4 py-3 font-semibold">${escapeHtml(r.material)}</td>
                <td class="px-4 py-3 text-[#475569]">${escapeHtml(r.satuan)}</td>
                <td class="px-4 py-3 font-bold tabular-nums">${formatNumber(r.qty_per_kamar_malam)} ${escapeHtml(r.satuan)}</td>
            `,
        },
    };

    function getFilteredAndSortedTableRows(datasetKey) {
        const schema = TABLE_SCHEMAS[datasetKey];
        const rawRows = (state.data && state.data.tables && state.data.tables[schema.dataKey]) || [];
        const query = state.searchQuery.trim().toLowerCase();

        const filtered = query
            ? rawRows.filter((row) =>
                  Object.values(row).some((val) => val !== null && String(val).toLowerCase().includes(query))
              )
            : rawRows.slice();

        const sortCfg = state.sort[datasetKey] || { key: schema.columns[0].key, dir: 'asc' };
        const colDef = schema.columns.find((c) => c.key === sortCfg.key);

        filtered.sort((a, b) => {
            const valA = a[sortCfg.key];
            const valB = b[sortCfg.key];
            let cmp = 0;
            if (colDef && colDef.numeric) {
                cmp = (Number(valA) || 0) - (Number(valB) || 0);
            } else {
                cmp = String(valA ?? '').localeCompare(String(valB ?? ''), 'id', { numeric: true });
            }
            return sortCfg.dir === 'desc' ? -cmp : cmp;
        });

        return filtered;
    }

    function renderTables() {
        if (!state.data) return;

        // Perbarui badge jumlah data pada ketiga tab tabel
        Object.keys(TABLE_SCHEMAS).forEach((key) => {
            const countEl = document.getElementById(`count-tab-${key}`);
            if (countEl) {
                countEl.textContent = String(getFilteredAndSortedTableRows(key).length);
            }
        });

        const activeKey = state.activeTableTab;
        const schema = TABLE_SCHEMAS[activeKey];
        const rows = getFilteredAndSortedTableRows(activeKey);
        const sortCfg = state.sort[activeKey];

        // Update visual active table tab button
        document.querySelectorAll('.table-tab-btn').forEach((btn) => {
            const isSel = btn.getAttribute('data-table-tab') === activeKey;
            btn.setAttribute('aria-selected', isSel ? 'true' : 'false');
            btn.className = isSel
                ? 'table-tab-btn btn-chip bg-[#2563EB] text-white'
                : 'table-tab-btn btn-chip bg-[#F8FAFC] border border-[#E2E8F0] text-[#475569] hover:text-[#0F172A]';
        });

        // Header tabel dengan kontrol sorting yang aksesibel
        const thead = document.getElementById('bi-table-head');
        thead.innerHTML = `
            <tr>
                ${schema.columns
                    .map((col) => {
                        const isSorted = sortCfg.key === col.key;
                        const ariaSort = isSorted ? (sortCfg.dir === 'asc' ? 'ascending' : 'descending') : 'none';
                        const icon = !isSorted ? 'chevrons-up-down' : sortCfg.dir === 'asc' ? 'chevron-up' : 'chevron-down';
                        return `
                            <th scope="col" aria-sort="${ariaSort}" class="px-4 py-3">
                                <button type="button" data-sort-col="${escapeHtml(col.key)}"
                                    class="inline-flex items-center gap-1.5 font-bold text-xs uppercase tracking-wide ${
                                        isSorted ? 'text-[#1E40AF]' : 'text-[#475569] hover:text-[#0F172A]'
                                    }">
                                    <span>${escapeHtml(col.label)}</span>
                                    <i data-lucide="${icon}" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                </button>
                            </th>
                        `;
                    })
                    .join('')}
            </tr>
        `;

        thead.querySelectorAll('[data-sort-col]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const colKey = btn.getAttribute('data-sort-col');
                if (sortCfg.key === colKey) {
                    sortCfg.dir = sortCfg.dir === 'asc' ? 'desc' : 'asc';
                } else {
                    sortCfg.key = colKey;
                    sortCfg.dir = 'asc';
                }
                state.pagination.page = 1;
                renderTables();
                renderIcons();
            });
        });

        const tbody = document.getElementById('bi-table-body');
        const emptyState = document.getElementById('table-empty-state');
        const paginationBar = document.getElementById('table-pagination-bar');

        if (rows.length === 0) {
            tbody.innerHTML = '';
            emptyState.classList.remove('hidden');
            paginationBar.classList.add('hidden');
            return;
        }

        emptyState.classList.add('hidden');
        paginationBar.classList.remove('hidden');

        const pageSize = state.pagination.pageSize;
        const totalPages = Math.max(1, Math.ceil(rows.length / pageSize));
        if (state.pagination.page > totalPages) state.pagination.page = totalPages;

        const startIdx = (state.pagination.page - 1) * pageSize;
        const pageRows = rows.slice(startIdx, startIdx + pageSize);

        tbody.innerHTML = pageRows
            .map(
                (row, idx) => `
                <tr data-clickable="true" tabindex="0" data-row-index="${startIdx + idx}"
                    aria-label="Lihat detail baris ${startIdx + idx + 1}">
                    ${schema.renderRow(row)}
                </tr>
            `
            )
            .join('');

        tbody.querySelectorAll('tr[data-clickable="true"]').forEach((tr) => {
            const openRow = () => {
                const idx = Number(tr.getAttribute('data-row-index'));
                const rowData = rows[idx];
                if (rowData) openDetailDrawer(activeKey, rowData, tr);
            };
            tr.addEventListener('click', openRow);
            tr.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    openRow();
                }
            });
        });

        document.getElementById('table-pagination-info').textContent =
            `Menampilkan ${startIdx + 1}-${startIdx + pageRows.length} dari ${rows.length} data`;
        document.getElementById('table-page-indicator').textContent = `${state.pagination.page} / ${totalPages}`;
        document.getElementById('btn-page-prev').disabled = state.pagination.page <= 1;
        document.getElementById('btn-page-next').disabled = state.pagination.page >= totalPages;
    }

    function openDetailDrawer(datasetKey, row, triggerEl) {
        state.lastFocusedElement = triggerEl || document.activeElement;
        const root = document.getElementById('detail-drawer-root');
        const panel = document.getElementById('detail-drawer-panel');
        const subtitle = document.getElementById('drawer-subtitle');
        const title = document.getElementById('drawer-title');
        const body = document.getElementById('drawer-body');

        if (datasetKey === 'reservasi') {
            subtitle.textContent = `Reservasi #${row.reservation_id} - Kamar ${row.room_no}`;
            title.textContent = row.nama_tamu;
            const amenities = (state.data.tables.amenities_by_type && state.data.tables.amenities_by_type[row.tipe_kamar]) || [];
            const nights = Number(row.lama_menginap) || 1;

            body.innerHTML = `
                <div class="flex flex-wrap items-center gap-2">
                    ${getStatusBadge(row.status_reservasi)}
                    ${getStatusBadge('Kamar: ' + row.status_kamar)}
                </div>

                <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] p-4">
                    <p class="text-xs font-semibold text-[#1E40AF]">Total Pendapatan Kamar</p>
                    <p class="text-2xl font-extrabold text-[#0F172A] tabular-nums mt-0.5">${formatRupiah(row.total_pendapatan_kamar)}</p>
                    <p class="text-xs text-[#475569] mt-1 tabular-nums">${nights} malam x ${formatRupiah(row.tarif_per_malam)}/malam</p>
                </div>

                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Check-in</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">${formatDateId(row.check_in)}</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Check-out</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">${formatDateId(row.check_out)}</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">No Identitas</dt>
                        <dd class="font-semibold text-[#0F172A] mt-0.5 tabular-nums">${escapeHtml(row.no_identitas || '-')}</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Kontak Tamu</dt>
                        <dd class="font-semibold text-[#0F172A] mt-0.5 tabular-nums">${escapeHtml(row.kontak || '-')}</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Tipe Kamar</dt>
                        <dd class="font-bold text-[#1E40AF] mt-0.5">${escapeHtml(row.tipe_kamar)} (Kapasitas ${escapeHtml(row.kapasitas)} org)</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Nomor Kamar</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">Kamar ${escapeHtml(row.room_no)}</dd>
                    </div>
                </dl>

                <div class="pt-2 border-t border-[#E2E8F0]">
                    <h3 class="text-sm font-bold text-[#0F172A]">Daftar Amenities Kamar (${escapeHtml(row.tipe_kamar)})</h3>
                    <p class="text-xs text-[#475569] mt-0.5">Estimasi total kebutuhan untuk ${nights} malam menginap (sumber: v_amenities_tipe_kamar)</p>
                    <ul class="mt-3 space-y-2">
                        ${amenities
                            .map((am) => {
                                const totalNeeded = (Number(am.qty_per_kamar_malam) || 0) * nights;
                                return `
                                    <li class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] text-xs">
                                        <span class="font-semibold text-[#0F172A]">${escapeHtml(am.material)}</span>
                                        <span class="text-[#1E40AF] font-bold tabular-nums">
                                            ${formatNumber(am.qty_per_kamar_malam)}/mlm (Total: ${formatNumber(totalNeeded)} ${escapeHtml(am.satuan)})
                                        </span>
                                    </li>
                                `;
                            })
                            .join('')}
                    </ul>
                </div>
            `;
        } else if (datasetKey === 'pembelian') {
            subtitle.textContent = `Purchase Order #PO-${row.po_id}`;
            title.textContent = row.nama_material;

            body.innerHTML = `
                <div class="flex flex-wrap items-center gap-2">
                    ${getStatusBadge(row.status_po)}
                    <span class="px-2.5 py-0.5 rounded-md bg-[#EFF6FF] text-[#1E40AF] text-xs font-semibold">${escapeHtml(row.kategori_material)}</span>
                </div>

                <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] p-4">
                    <p class="text-xs font-semibold text-[#1E40AF]">Total Nilai Pembelian</p>
                    <p class="text-2xl font-extrabold text-[#0F172A] tabular-nums mt-0.5">${formatRupiah(row.total_nilai_pembelian)}</p>
                    <p class="text-xs text-[#475569] mt-1 tabular-nums">${formatNumber(row.qty)} ${escapeHtml(row.satuan)} x ${formatRupiah(row.harga_satuan)}</p>
                </div>

                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div class="col-span-2 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Nama Supplier</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5">${escapeHtml(row.nama_supplier)}</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Tanggal PO</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">${formatDateId(row.tanggal_po)}</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Estimasi Kirim</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">${formatDateId(row.estimasi_kirim)}</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Lead Time</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">${escapeHtml(row.lead_time_hari)} hari</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Harga Satuan</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">${formatRupiah(row.harga_satuan)}</dd>
                    </div>
                </dl>
            `;
        } else {
            subtitle.textContent = `Master Amenities - Tipe ${row.nama_tipe}`;
            title.textContent = row.material;

            body.innerHTML = `
                <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] p-4">
                    <p class="text-xs font-semibold text-[#1E40AF]">Standar Pemakaian per Kamar per Malam</p>
                    <p class="text-2xl font-extrabold text-[#0F172A] tabular-nums mt-0.5">${formatNumber(row.qty_per_kamar_malam)} ${escapeHtml(row.satuan)}</p>
                </div>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">Tipe Kamar</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5">${escapeHtml(row.nama_tipe)}</dd>
                    </div>
                    <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                        <dt class="text-xs text-[#475569]">ID Material</dt>
                        <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">#${escapeHtml(row.material_id)}</dd>
                    </div>
                </dl>
            `;
        }

        root.classList.remove('hidden');
        requestAnimationFrame(() => {
            panel.classList.add('is-open');
            document.getElementById('btn-close-drawer').focus();
        });
    }

    function closeDetailDrawer() {
        const root = document.getElementById('detail-drawer-root');
        const panel = document.getElementById('detail-drawer-panel');
        if (!root || root.classList.contains('hidden')) return;
        panel.classList.remove('is-open');
        setTimeout(() => {
            root.classList.add('hidden');
            if (state.lastFocusedElement && typeof state.lastFocusedElement.focus === 'function') {
                state.lastFocusedElement.focus();
            }
        }, prefersReducedMotion() ? 0 : 180);
    }

    function switchMainTab(tabName) {
        if (!TAB_META[tabName]) return;
        state.activeTab = tabName;

        document.querySelectorAll('[data-tab]').forEach((btn) => {
            const active = btn.getAttribute('data-tab') === tabName;
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
            btn.className = active ? 'nav-pill nav-pill-active' : 'nav-pill';
        });

        const meta = TAB_META[tabName];
        document.getElementById('header-context-label').textContent = meta.context;
        document.getElementById('page-heading').textContent = meta.heading;

        if (meta.defaultTable && state.activeTableTab !== meta.defaultTable) {
            state.activeTableTab = meta.defaultTable;
            state.pagination.page = 1;
            renderTables();
        }

        applyActiveTabVisibility();
        closeMobileSidebar();
    }

    function applyActiveTabVisibility() {
        document.querySelectorAll('[data-section-tabs]').forEach((sec) => {
            const allowed = sec.getAttribute('data-section-tabs').split(',');
            if (allowed.includes(state.activeTab)) {
                sec.classList.remove('hidden');
            } else {
                sec.classList.add('hidden');
            }
        });
    }

    function openMobileSidebar() {
        const sidebar = document.getElementById('app-sidebar');
        const backdrop = document.getElementById('mobile-sidebar-backdrop');
        const openBtn = document.getElementById('btn-open-sidebar');
        state.lastFocusedElement = openBtn;
        backdrop.classList.remove('hidden');
        sidebar.classList.add('is-open');
        openBtn.setAttribute('aria-expanded', 'true');
        document.getElementById('btn-close-sidebar').focus();
    }

    function closeMobileSidebar() {
        const sidebar = document.getElementById('app-sidebar');
        const backdrop = document.getElementById('mobile-sidebar-backdrop');
        const openBtn = document.getElementById('btn-open-sidebar');
        if (!sidebar.classList.contains('is-open')) return;
        sidebar.classList.remove('is-open');
        backdrop.classList.add('hidden');
        openBtn.setAttribute('aria-expanded', 'false');
        if (window.innerWidth < 1024 && openBtn) {
            openBtn.focus();
        }
    }

    function toggleAlertsPopover(forceState) {
        const popover = document.getElementById('alerts-popover');
        const btn = document.getElementById('btn-alerts-toggle');
        const isHidden = popover.classList.contains('hidden');
        const nextOpen = typeof forceState === 'boolean' ? forceState : isHidden;
        if (nextOpen) {
            popover.classList.remove('hidden');
            btn.setAttribute('aria-expanded', 'true');
        } else {
            popover.classList.add('hidden');
            btn.setAttribute('aria-expanded', 'false');
        }
    }

    async function triggerCsvDownload(dataset) {
        const qs = buildQueryParams({
            dataset: dataset,
            search: state.searchQuery.trim(),
        });
        try {
            const response = await fetch(`api/export_csv.php?${qs}`, { cache: 'no-store' });
            if (response.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            if (!response.ok) {
                throw new Error('Gagal mengunduh file CSV.');
            }
            const blob = await response.blob();
            const disposition = response.headers.get('Content-Disposition') || '';
            const match = disposition.match(/filename="([^"]+)"/);
            const filename = match ? match[1] : `erp_homestay_${dataset}.csv`;
            const blobUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = blobUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(blobUrl);
        } catch (err) {
            setErrorState(true, err.message);
        }
    }

    async function handleLogout(btnEl) {
        if (btnEl) btnEl.disabled = true;
        try {
            const res = await fetch('api/logout.php', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json' },
            });
            if (!res.ok) {
                throw new Error('Logout gagal pada server.');
            }
            window.location.replace('login.php');
        } catch (err) {
            if (btnEl) btnEl.disabled = false;
            setErrorState(true, err.message || 'Gagal melakukan logout.');
        }
    }

    function resetAllFilters() {
        state.filters = { periode: 'all', tahun: '', bulan: '', tipe_kamar: '', status: '' };
        state.searchQuery = '';
        state.pagination.page = 1;
        const globalSearch = document.getElementById('global-search-input');
        const tableSearch = document.getElementById('table-search-input');
        if (globalSearch) globalSearch.value = '';
        if (tableSearch) tableSearch.value = '';
        fetchDashboardData();
    }

    function bindEvents() {
        // Sidebar Multi-tab
        document.querySelectorAll('[data-tab]').forEach((btn) => {
            btn.addEventListener('click', () => switchMainTab(btn.getAttribute('data-tab')));
        });

        // Tombol aksi lintas tab atau scroll ke tabel
        document.querySelectorAll('[data-action="switch-tab"]').forEach((btn) => {
            btn.addEventListener('click', () => switchMainTab(btn.getAttribute('data-target')));
        });

        document.querySelectorAll('[data-action="scroll-to-table"]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const tableKey = btn.getAttribute('data-table');
                if (tableKey && TABLE_SCHEMAS[tableKey]) {
                    state.activeTableTab = tableKey;
                    state.pagination.page = 1;
                    renderTables();
                    renderIcons();
                }
                document.getElementById('interactive-tables-section').scrollIntoView({
                    behavior: prefersReducedMotion() ? 'auto' : 'smooth',
                });
            });
        });

        // Quick Period Switcher (Semua, Hari Ini, Bulan Ini, Tahun Ini)
        document.querySelectorAll('[data-periode-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const p = btn.getAttribute('data-periode-filter') || 'all';
                state.filters.periode = p;
                const now = new Date();
                if (p === 'today') {
                    state.filters.tahun = String(now.getFullYear());
                    state.filters.bulan = String(now.getMonth() + 1);
                } else if (p === 'month') {
                    state.filters.tahun = String(now.getFullYear());
                    state.filters.bulan = String(now.getMonth() + 1);
                } else if (p === 'year') {
                    state.filters.tahun = String(now.getFullYear());
                    state.filters.bulan = '';
                } else {
                    state.filters.tahun = '';
                    state.filters.bulan = '';
                }
                state.pagination.page = 1;
                fetchDashboardData();
            });
        });

        // Filter select changes
        [
            ['filter-tahun', 'tahun'],
            ['filter-bulan', 'bulan'],
            ['filter-tipe-kamar', 'tipe_kamar'],
            ['filter-status', 'status'],
        ].forEach(([elId, key]) => {
            const el = document.getElementById(elId);
            if (el) {
                el.addEventListener('change', (e) => {
                    state.filters[key] = e.target.value;
                    if (key === 'tahun' || key === 'bulan') {
                        state.filters.periode = 'all';
                    }
                    state.pagination.page = 1;
                    fetchDashboardData();
                });
            }
        });

        // Global Search & Table Search disinkronkan
        const globalSearch = document.getElementById('global-search-input');
        const tableSearch = document.getElementById('table-search-input');
        const handleSearchInput = (val, source) => {
            state.searchQuery = val;
            state.pagination.page = 1;
            if (source !== globalSearch && globalSearch) globalSearch.value = val;
            if (source !== tableSearch && tableSearch) tableSearch.value = val;
            renderActiveFilterChips();
            renderTables();
            renderIcons();
        };
        if (globalSearch) {
            globalSearch.addEventListener('input', (e) => handleSearchInput(e.target.value, globalSearch));
        }
        if (tableSearch) {
            tableSearch.addEventListener('input', (e) => handleSearchInput(e.target.value, tableSearch));
        }

        // Reset buttons
        ['btn-reset-filters', 'btn-empty-reset'].forEach((id) => {
            const btn = document.getElementById(id);
            if (btn) btn.addEventListener('click', resetAllFilters);
        });

        // Refresh, Retry & Logout
        document.getElementById('btn-refresh-data').addEventListener('click', fetchDashboardData);
        document.getElementById('btn-retry-connection').addEventListener('click', fetchDashboardData);
        const btnLogout = document.getElementById('btn-logout');
        if (btnLogout) {
            btnLogout.addEventListener('click', (e) => {
                e.preventDefault();
                handleLogout(btnLogout);
            });
        }

        // Chart Type Switchers
        document.querySelectorAll('[data-chart-switch]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const group = btn.getAttribute('data-chart-switch');
                const type = btn.getAttribute('data-chart-type');
                state.chartTypes[group] = type;

                document.querySelectorAll(`[data-chart-switch="${group}"]`).forEach((sibling) => {
                    const active = sibling === btn;
                    sibling.setAttribute('aria-pressed', active ? 'true' : 'false');
                    if (group === 'trend') {
                        sibling.className = active
                            ? 'chart-switch-btn px-2.5 py-1 rounded-md text-xs font-semibold bg-white text-[#1E40AF]'
                            : 'chart-switch-btn px-2.5 py-1 rounded-md text-xs font-semibold text-white hover:bg-white/15';
                    } else {
                        sibling.className = active
                            ? 'chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold bg-[#2563EB] text-white'
                            : 'chart-switch-light px-2.5 py-1 rounded-md text-xs font-semibold text-[#475569] hover:text-[#0F172A]';
                    }
                });

                if (group === 'trend') renderTrendChart();
                if (group === 'roomType') renderRoomTypeChart();
                if (group === 'status') renderStatusChart();
                if (group === 'procCategory') renderProcCategoryChart();
                if (group === 'mutasiMetric') renderMutasiChart();
            });
        });

        // Table Tabs & Pagination
        document.querySelectorAll('.table-tab-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.activeTableTab = btn.getAttribute('data-table-tab');
                state.pagination.page = 1;
                renderTables();
                renderIcons();
            });
        });

        document.getElementById('table-page-size').addEventListener('change', (e) => {
            state.pagination.pageSize = Number(e.target.value) || 10;
            state.pagination.page = 1;
            renderTables();
            renderIcons();
        });

        document.getElementById('btn-page-prev').addEventListener('click', () => {
            if (state.pagination.page > 1) {
                state.pagination.page -= 1;
                renderTables();
                renderIcons();
            }
        });

        document.getElementById('btn-page-next').addEventListener('click', () => {
            state.pagination.page += 1;
            renderTables();
            renderIcons();
        });

        // Export CSV & Print PDF
        document.getElementById('btn-export-active-csv').addEventListener('click', () => {
            triggerCsvDownload(state.activeTableTab);
        });
        document.getElementById('btn-sidebar-export').addEventListener('click', () => {
            triggerCsvDownload('ringkasan');
        });
        document.querySelectorAll('[data-export-dataset]').forEach((btn) => {
            btn.addEventListener('click', () => triggerCsvDownload(btn.getAttribute('data-export-dataset')));
        });
        document.getElementById('btn-print-pdf').addEventListener('click', () => {
            renderSyncTimestamp();
            window.print();
        });

        // Alerts Popover
        document.getElementById('btn-alerts-toggle').addEventListener('click', () => toggleAlertsPopover());
        document.getElementById('btn-close-alerts').addEventListener('click', () => toggleAlertsPopover(false));
        document.getElementById('btn-hero-open-alerts').addEventListener('click', () => {
            toggleAlertsPopover(true);
            document.getElementById('btn-alerts-toggle').focus();
        });

        // Detail Drawer
        document.getElementById('btn-close-drawer').addEventListener('click', closeDetailDrawer);
        document.getElementById('btn-drawer-done').addEventListener('click', closeDetailDrawer);
        document.getElementById('detail-drawer-backdrop').addEventListener('click', closeDetailDrawer);

        // Mobile Sidebar
        document.getElementById('btn-open-sidebar').addEventListener('click', openMobileSidebar);
        document.getElementById('btn-close-sidebar').addEventListener('click', closeMobileSidebar);
        document.getElementById('mobile-sidebar-backdrop').addEventListener('click', closeMobileSidebar);

        // Keuangan filters, export & modals
        const invStatusSel = document.getElementById('fin-invoice-status-filter');
        if (invStatusSel) {
            invStatusSel.addEventListener('change', (e) => {
                state.financeInvoiceStatusFilter = e.target.value;
                renderFinanceInvoicesTable();
            });
        }
        const invSearchInput = document.getElementById('fin-invoice-search');
        if (invSearchInput) {
            invSearchInput.addEventListener('input', (e) => {
                state.financeInvoiceSearch = e.target.value;
                renderFinanceInvoicesTable();
            });
        }
        const btnExportKeu = document.getElementById('btn-export-keuangan-csv');
        if (btnExportKeu) {
            btnExportKeu.addEventListener('click', () => triggerCsvDownload('keuangan_harian'));
        }
        const btnCloseFinToast = document.getElementById('btn-close-finance-toast');
        if (btnCloseFinToast) {
            btnCloseFinToast.addEventListener('click', () => document.getElementById('finance-toast').classList.add('hidden'));
        }

        const finPayForm = document.getElementById('finance-payment-form');
        if (finPayForm) finPayForm.addEventListener('submit', handleFinancePaymentSubmit);
        const finPayAmountInput = document.getElementById('fin-pay-amount');
        if (finPayAmountInput) {
            finPayAmountInput.addEventListener('input', () => {
                const cleaned = sanitizeNominalDigits(finPayAmountInput.value);
                if (finPayAmountInput.value !== cleaned) {
                    finPayAmountInput.value = cleaned;
                }
            });
        }
        const btnFinPayFull = document.getElementById('btn-fin-pay-full');
        if (btnFinPayFull) {
            btnFinPayFull.addEventListener('click', () => {
                if (state.paymentTargetInvoice && finPayAmountInput) {
                    finPayAmountInput.value = sanitizeNominalDigits(Math.round(Number(state.paymentTargetInvoice.sisa_tagihan || 0)));
                    const errBox = document.getElementById('fin-pay-error');
                    if (errBox) errBox.classList.add('hidden');
                    finPayAmountInput.focus();
                }
            });
        }
        ['btn-close-fin-pay', 'btn-cancel-fin-pay'].forEach((id) => {
            const btn = document.getElementById(id);
            if (btn) btn.addEventListener('click', closeFinancePaymentModal);
        });

        // Delegasi tombol Keuangan, Detail Invoice, Detail Harian & Smart Alert tabs
        document.addEventListener('click', (e) => {
            const payBtn = e.target.closest('[data-open-payment]');
            if (payBtn) {
                openFinancePaymentModal(Number(payBtn.getAttribute('data-open-payment')), payBtn);
                return;
            }
            const invBtn = e.target.closest('[data-open-invoice-detail]');
            if (invBtn) {
                openInvoiceDetailDrawer(Number(invBtn.getAttribute('data-open-invoice-detail')), invBtn);
                return;
            }
            const dayBtn = e.target.closest('[data-daily-detail]');
            if (dayBtn) {
                openDailyDetailDrawer(dayBtn.getAttribute('data-daily-detail'), dayBtn);
                return;
            }
            const alertTabBtn = e.target.closest('[data-alert-tab]');
            if (alertTabBtn) {
                const targetTab = alertTabBtn.getAttribute('data-alert-tab');
                toggleAlertsPopover(false);
                if (targetTab) switchMainTab(targetTab);
            }
        });

        // Tutup overlay dengan Escape & klik di luar alerts popover
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeFinancePaymentModal();
                closeDetailDrawer();
                toggleAlertsPopover(false);
                closeMobileSidebar();
            }
        });

        document.addEventListener('click', (e) => {
            const popover = document.getElementById('alerts-popover');
            const toggleBtn = document.getElementById('btn-alerts-toggle');
            const heroBtn = document.getElementById('btn-hero-open-alerts');
            if (
                popover &&
                !popover.classList.contains('hidden') &&
                !popover.contains(e.target) &&
                !toggleBtn.contains(e.target) &&
                !heroBtn.contains(e.target)
            ) {
                toggleAlertsPopover(false);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        const initialTab = urlParams.get('tab');
        if (initialTab && TAB_META[initialTab]) {
            switchMainTab(initialTab);
        }
        renderIcons();
        bindEvents();
        fetchDashboardData();
    });
})();
