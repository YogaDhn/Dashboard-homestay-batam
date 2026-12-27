(() => {
    'use strict';

    const state = {
        bookings: [],
        pipelineCounts: {},
        roomOverview: { counts: { all: 0, Tersedia: 0, Terisi: 0, Kotor: 0, Maintenance: 0 }, rooms: [] },
        master: { guests: [], room_types: [], rooms: [], amenities_by_room_type_id: {} },
        workspaceTab: 'all',
        hkStatusFilter: 'all',
        hkRoomTypeFilter: '',
        hkViewMode: 'grid',
        updatingRoomIds: new Set(),
        stageFilter: 'all',
        roomTypeFilter: '',
        searchQuery: '',
        sort: { key: 'check_in', dir: 'desc' },
        pagination: { page: 1, pageSize: 10 },
        guestMode: 'existing',
        availabilityRooms: [],
        availabilityNights: 0,
        formRoomFilter: 'all',
        selectedFormRoomIds: [],
        editingId: null,
        deleteTargetId: null,
        closeInvoiceTotal: 0,
        lastFocusedEl: null,
    };

    const ROOM_STATUS_META = {
        Tersedia: {
            label: 'Siap / Bersih',
            badgeCls: 'bg-[#DCFCE7] text-[#15803D] border border-[#BBF7D0]',
            cardBorderCls: 'border-[#E2E8F0]',
            icon: 'check-circle-2',
            hint: 'Kamar bersih dan siap menerima tamu.',
            hintCls: 'bg-[#DCFCE7]/50 border-[#BBF7D0] text-[#166534]',
        },
        Terisi: {
            label: 'Penuh / Terisi',
            badgeCls: 'bg-[#EFF6FF] text-[#1E40AF] border border-[#BFDBFE]',
            cardBorderCls: 'border-[#BFDBFE]',
            icon: 'bed-double',
            hint: 'Status fisik terisi tamu.',
            hintCls: 'bg-[#EFF6FF] border-[#DBEAFE] text-[#1E40AF]',
        },
        Kotor: {
            label: 'Kotor',
            badgeCls: 'bg-[#FEF3C7] text-[#92400E] border border-[#FDE68A]',
            cardBorderCls: 'border-[#FDE68A]',
            icon: 'spray-can',
            hint: 'Menunggu pembersihan housekeeping sebelum tamu berikutnya check-in.',
            hintCls: 'bg-[#FEF3C7]/60 border-[#FDE68A] text-[#92400E]',
        },
        Maintenance: {
            label: 'Perbaikan',
            badgeCls: 'bg-[#FEE2E2] text-[#B91C1C] border border-[#FECACA]',
            cardBorderCls: 'border-[#FECACA]',
            icon: 'wrench',
            hint: 'Kamar dikunci sementara dari booking baru selama perbaikan.',
            hintCls: 'bg-[#FEE2E2]/60 border-[#FECACA] text-[#991B1B]',
        },
    };

    const STAGE_BADGES = {
        Draft: 'bg-[#F1F5F9] text-[#334155]',
        Confirmed: 'bg-[#EFF6FF] text-[#1E40AF]',
        'Checked In': 'bg-[#E0F2FE] text-[#0369A1]',
        'Checked Out': 'bg-[#FEF3C7] text-[#92400E]',
        Closed: 'bg-[#DCFCE7] text-[#15803D]',
        Cancelled: 'bg-[#FEE2E2] text-[#B91C1C]',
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
        return 'Rp ' + Math.round(Number(amount) || 0).toLocaleString('id-ID');
    }

    function formatDateId(dateStr) {
        if (!dateStr) return '-';
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const parts = String(dateStr).split('-');
        if (parts.length !== 3) return dateStr;
        return `${Number(parts[2])} ${months[Number(parts[1]) - 1] || parts[1]} ${parts[0]}`;
    }

    function renderIcons() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    }

    function showToast(message) {
        const toast = document.getElementById('erp-toast');
        const msgEl = document.getElementById('erp-toast-message');
        if (!toast || !msgEl) return;
        msgEl.textContent = message;
        toast.classList.remove('hidden');
        renderIcons();
    }

    function showErrorBanner(message) {
        const panel = document.getElementById('erp-error-panel');
        const msgEl = document.getElementById('erp-error-message');
        if (panel && msgEl) {
            msgEl.textContent = message;
            panel.classList.remove('hidden');
        }
    }

    function hideErrorBanner() {
        const panel = document.getElementById('erp-error-panel');
        if (panel) panel.classList.add('hidden');
    }

    async function apiFetchJson(url, options = {}, defaultErrMsg = 'Gagal memproses permintaan ERP.') {
        const res = await fetch(url, options);
        if (res.status === 401) {
            window.location.href = 'login.php';
            throw new Error('Sesi Anda telah berakhir. Mengalihkan ke halaman login...');
        }
        const data = await res.json();
        if (!res.ok || data.status !== 'ok') {
            throw new Error(data.message || defaultErrMsg);
        }
        return data;
    }

    async function fetchBookings() {
        const loading = document.getElementById('erp-loading-state');
        const hkLoading = document.getElementById('hk-loading-state');
        const wrap = document.getElementById('erp-table-wrap');
        const icon = document.getElementById('erp-refresh-icon');
        if (icon) icon.classList.add('animate-spin');

        try {
            hideErrorBanner();
            const payload = await apiFetchJson(
                'api/booking_crud.php?action=list',
                { cache: 'no-store' },
                'Gagal memuat data booking ERP.'
            );

            state.bookings = payload.bookings || [];
            state.pipelineCounts = payload.pipeline_counts || {};
            state.roomOverview = payload.room_status_overview || state.roomOverview;
            state.master = payload.master || state.master;

            populateRoomTypeFilter();
            populateHkRoomTypeFilter();
            populateGuestSelect();
            renderHousekeepingSection();
            renderPipelineCounts();
            renderTable();
            renderIcons();
        } catch (err) {
            showErrorBanner(err.message);
        } finally {
            if (loading) loading.classList.add('hidden');
            if (hkLoading) hkLoading.classList.add('hidden');
            if (wrap) wrap.classList.remove('hidden');
            if (icon) icon.classList.remove('animate-spin');
        }
    }

    function populateHkRoomTypeFilter() {
        const sel = document.getElementById('hk-filter-roomtype');
        if (!sel) return;
        const current = sel.value;
        sel.innerHTML = '<option value="">Semua Tipe Kamar</option>';
        (state.master.room_types || []).forEach((rt) => {
            const opt = document.createElement('option');
            opt.value = rt.nama_tipe;
            opt.textContent = rt.nama_tipe;
            sel.appendChild(opt);
        });
        sel.value = current;
    }

    function applyWorkspaceTabVisibility() {
        const hkSec = document.getElementById('housekeeping-section');
        const pipeSec = document.getElementById('pipeline-section');
        const bookSec = document.getElementById('bookings-table-section');
        const tab = state.workspaceTab;

        if (hkSec) hkSec.classList.toggle('hidden', tab === 'bookings');
        if (pipeSec) pipeSec.classList.toggle('hidden', tab === 'housekeeping');
        if (bookSec) bookSec.classList.toggle('hidden', tab === 'housekeeping');

        document.querySelectorAll('[data-workspace-tab]').forEach((btn) => {
            const active = btn.getAttribute('data-workspace-tab') === tab;
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
            btn.className = active
                ? 'workspace-tab-btn min-h-[40px] px-3.5 py-2 rounded-lg bg-[#2563EB] text-white text-xs sm:text-sm font-bold transition-colors inline-flex items-center gap-1.5'
                : 'workspace-tab-btn min-h-[40px] px-3.5 py-2 rounded-lg text-[#475569] hover:text-[#0F172A] hover:bg-[#F8FAFC] text-xs sm:text-sm font-semibold transition-colors inline-flex items-center gap-1.5';
        });
    }

    function getFilteredHousekeepingRooms() {
        const rooms = state.roomOverview.rooms || [];
        return rooms.filter((rm) => {
            if (state.hkStatusFilter !== 'all' && rm.status_kamar !== state.hkStatusFilter) return false;
            if (state.hkRoomTypeFilter && rm.nama_tipe !== state.hkRoomTypeFilter) return false;
            return true;
        });
    }

    function renderHousekeepingKpiCards() {
        const counts = state.roomOverview.counts || {};
        ['all', 'Tersedia', 'Terisi', 'Kotor', 'Maintenance'].forEach((key) => {
            const el = document.getElementById(`hk-count-${key}`);
            if (el) el.textContent = String(counts[key] || 0);
        });

        const totalBadge = document.getElementById('hk-total-summary-badge');
        if (totalBadge) {
            const ready = Number(counts.Tersedia || 0);
            const total = Number(counts.all || 0);
            totalBadge.textContent = `${ready} Siap dari ${total} Kamar`;
        }

        const attentionBadge = document.getElementById('tab-hk-attention-badge');
        if (attentionBadge) {
            const attn = Number(counts.Kotor || 0) + Number(counts.Maintenance || 0);
            attentionBadge.textContent = String(attn);
            attentionBadge.classList.toggle('hidden', attn <= 0);
        }

        const activeStyles = {
            all: 'hk-kpi-card text-left min-h-[44px] rounded-xl border-2 border-[#2563EB] bg-[#EFF6FF] p-3.5 transition-colors',
            Tersedia: 'hk-kpi-card text-left min-h-[44px] rounded-xl border-2 border-[#15803D] bg-[#DCFCE7]/80 p-3.5 transition-colors',
            Terisi: 'hk-kpi-card text-left min-h-[44px] rounded-xl border-2 border-[#2563EB] bg-[#DBEAFE]/80 p-3.5 transition-colors',
            Kotor: 'hk-kpi-card text-left min-h-[44px] rounded-xl border-2 border-[#D97706] bg-[#FEF3C7] p-3.5 transition-colors',
            Maintenance: 'hk-kpi-card col-span-2 sm:col-span-1 text-left min-h-[44px] rounded-xl border-2 border-[#B91C1C] bg-[#FEE2E2] p-3.5 transition-colors',
        };
        const idleStyles = {
            all: 'hk-kpi-card text-left min-h-[44px] rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 hover:border-[#3B82F6] hover:bg-[#EFF6FF] transition-colors',
            Tersedia: 'hk-kpi-card text-left min-h-[44px] rounded-xl border border-[#BBF7D0] bg-[#DCFCE7]/40 p-3.5 hover:bg-[#DCFCE7]/70 transition-colors',
            Terisi: 'hk-kpi-card text-left min-h-[44px] rounded-xl border border-[#BFDBFE] bg-[#EFF6FF]/60 p-3.5 hover:bg-[#DBEAFE]/60 transition-colors',
            Kotor: 'hk-kpi-card text-left min-h-[44px] rounded-xl border border-[#FDE68A] bg-[#FEF3C7]/50 p-3.5 hover:bg-[#FEF3C7]/85 transition-colors',
            Maintenance: 'hk-kpi-card col-span-2 sm:col-span-1 text-left min-h-[44px] rounded-xl border border-[#FECACA] bg-[#FEE2E2]/50 p-3.5 hover:bg-[#FEE2E2]/85 transition-colors',
        };

        document.querySelectorAll('[data-hk-status-filter]').forEach((btn) => {
            const st = btn.getAttribute('data-hk-status-filter');
            const active = state.hkStatusFilter === st;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.className = active ? activeStyles[st] : idleStyles[st];
        });

        document.querySelectorAll('[data-hk-view]').forEach((btn) => {
            const active = btn.getAttribute('data-hk-view') === state.hkViewMode;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.className = active
                ? 'hk-view-btn min-h-[36px] px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold inline-flex items-center gap-1.5'
                : 'hk-view-btn min-h-[36px] px-3 py-1.5 rounded-lg text-[#475569] hover:text-[#0F172A] text-xs font-semibold inline-flex items-center gap-1.5';
        });
    }

    function buildReservationContextHtml(rm) {
        const meta = ROOM_STATUS_META[rm.status_kamar] || ROOM_STATUS_META.Tersedia;
        const activeRes = rm.active_reservation;
        const upcomingRes = rm.upcoming_reservation;

        if (activeRes) {
            return `
                <div class="rounded-xl border border-[#BFDBFE] bg-[#EFF6FF] p-3 text-xs space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-[#1E40AF]">Tamu Menginap (#${activeRes.reservation_id})</span>
                        <button type="button" data-hk-open-booking="${activeRes.reservation_id}"
                            class="font-bold text-[#2563EB] hover:underline">
                            Detail
                        </button>
                    </div>
                    <p class="font-bold text-[#0F172A]">${escapeHtml(activeRes.nama_tamu)}</p>
                    <p class="text-[#475569] tabular-nums">${formatDateId(activeRes.check_in)} s/d ${formatDateId(activeRes.check_out)}</p>
                </div>
            `;
        }

        if (upcomingRes) {
            return `
                <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-xs space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-[#0F172A]">Booking Terjadwal (#${upcomingRes.reservation_id})</span>
                        <button type="button" data-hk-open-booking="${upcomingRes.reservation_id}"
                            class="font-bold text-[#1E40AF] hover:underline">
                            Detail
                        </button>
                    </div>
                    <p class="font-semibold text-[#0F172A]">${escapeHtml(upcomingRes.nama_tamu)}</p>
                    <p class="text-[#475569] tabular-nums">${formatDateId(upcomingRes.check_in)} s/d ${formatDateId(upcomingRes.check_out)}</p>
                </div>
            `;
        }

        return `
            <div class="rounded-xl border p-3 text-xs ${meta.hintCls}">
                <p class="font-medium leading-relaxed">${escapeHtml(meta.hint)}</p>
            </div>
        `;
    }

    function buildRoomStatusSelectHtml(rm, isUpdating) {
        const selectId = `hk-status-select-${rm.room_id}`;
        const options = [
            { value: 'Tersedia', label: 'Siap / Bersih' },
            { value: 'Terisi', label: 'Penuh / Terisi' },
            { value: 'Kotor', label: 'Kotor' },
            { value: 'Maintenance', label: 'Perbaikan' },
        ];
        return `
            <div class="flex-1 min-w-[140px]">
                <label for="${selectId}" class="sr-only">Ubah status Kamar ${escapeHtml(rm.room_no)}</label>
                <select id="${selectId}" data-hk-status-select data-room-id="${rm.room_id}" ${isUpdating ? 'disabled' : ''}
                    class="w-full min-h-[44px] px-3 py-2 text-xs font-semibold bg-white border border-[#E2E8F0] rounded-xl text-[#0F172A] focus:border-[#2563EB]">
                    ${options
                        .map(
                            (opt) =>
                                `<option value="${opt.value}" ${rm.status_kamar === opt.value ? 'selected' : ''}>${opt.label}</option>`
                        )
                        .join('')}
                </select>
            </div>
        `;
    }

    function renderHousekeepingSection() {
        renderHousekeepingKpiCards();

        const rooms = getFilteredHousekeepingRooms();
        const gridEl = document.getElementById('hk-rooms-grid');
        const tableWrapEl = document.getElementById('hk-rooms-table-wrap');
        const tableBodyEl = document.getElementById('hk-rooms-table-body');
        const emptyEl = document.getElementById('hk-empty-state');

        if (!rooms.length) {
            if (gridEl) gridEl.classList.add('hidden');
            if (tableWrapEl) tableWrapEl.classList.add('hidden');
            if (emptyEl) emptyEl.classList.remove('hidden');
            return;
        }

        if (emptyEl) emptyEl.classList.add('hidden');

        if (state.hkViewMode === 'grid') {
            if (tableWrapEl) tableWrapEl.classList.add('hidden');
            if (gridEl) {
                gridEl.classList.remove('hidden');
                gridEl.innerHTML = rooms
                    .map((rm) => {
                        const meta = ROOM_STATUS_META[rm.status_kamar] || ROOM_STATUS_META.Tersedia;
                        const isUpdating = state.updatingRoomIds.has(rm.room_id);
                        const needsCleanBtn = rm.status_kamar === 'Kotor' || rm.status_kamar === 'Maintenance';

                        return `
                            <article class="rounded-xl border ${meta.cardBorderCls} bg-white p-4 flex flex-col justify-between gap-3.5">
                                <div class="space-y-3">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <h3 class="text-base font-extrabold text-[#0F172A] tabular-nums">Kamar ${escapeHtml(rm.room_no)}</h3>
                                            <p class="text-xs font-medium text-[#475569]">${escapeHtml(rm.nama_tipe)} - Kapasitas ${rm.kapasitas} org</p>
                                        </div>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold shrink-0 ${meta.badgeCls}">
                                            <i data-lucide="${meta.icon}" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                            <span>${escapeHtml(meta.label)}</span>
                                        </span>
                                    </div>

                                    <div class="flex items-center justify-between text-xs py-2 px-3 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0]">
                                        <span class="font-medium text-[#475569]">Tarif Dasar / Malam</span>
                                        <span class="font-extrabold text-[#1E40AF] tabular-nums">${formatRupiah(rm.tarif_dasar)}</span>
                                    </div>

                                    ${buildReservationContextHtml(rm)}
                                </div>

                                <div class="pt-3 border-t border-[#E2E8F0] space-y-2">
                                    ${needsCleanBtn
                                        ? `<button type="button" data-hk-mark-ready data-room-id="${rm.room_id}" ${isUpdating ? 'disabled' : ''}
                                            class="w-full min-h-[44px] px-3.5 py-2 rounded-xl bg-[#15803D] text-white text-xs font-bold hover:bg-[#166534] inline-flex items-center justify-center gap-1.5 transition-colors disabled:opacity-60">
                                            <i data-lucide="check-circle-2" class="w-4 h-4" aria-hidden="true"></i>
                                            <span>${isUpdating ? 'Menyimpan...' : 'Tandai Bersih / Siap'}</span>
                                        </button>`
                                        : ''
                                    }
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-semibold text-[#475569] shrink-0">Ubah Status:</span>
                                        ${buildRoomStatusSelectHtml(rm, isUpdating)}
                                    </div>
                                </div>
                            </article>
                        `;
                    })
                    .join('');
            }
        } else {
            if (gridEl) gridEl.classList.add('hidden');
            if (tableWrapEl) tableWrapEl.classList.remove('hidden');
            if (tableBodyEl) {
                tableBodyEl.innerHTML = rooms
                    .map((rm) => {
                        const meta = ROOM_STATUS_META[rm.status_kamar] || ROOM_STATUS_META.Tersedia;
                        const isUpdating = state.updatingRoomIds.has(rm.room_id);
                        const needsCleanBtn = rm.status_kamar === 'Kotor' || rm.status_kamar === 'Maintenance';
                        const resInfo = rm.active_reservation
                            ? `<div class="text-xs">
                                    <span class="font-bold text-[#1E40AF]">Menginap: ${escapeHtml(rm.active_reservation.nama_tamu)}</span>
                                    <div class="text-[#475569] tabular-nums">#${rm.active_reservation.reservation_id} (${formatDateId(rm.active_reservation.check_in)} - ${formatDateId(rm.active_reservation.check_out)})</div>
                               </div>`
                            : rm.upcoming_reservation
                            ? `<div class="text-xs">
                                    <span class="font-semibold text-[#0F172A]">Terjadwal: ${escapeHtml(rm.upcoming_reservation.nama_tamu)}</span>
                                    <div class="text-[#475569] tabular-nums">#${rm.upcoming_reservation.reservation_id} (${formatDateId(rm.upcoming_reservation.check_in)})</div>
                               </div>`
                            : `<span class="text-xs text-[#475569]">Tidak ada tamu aktif</span>`;

                        return `
                            <tr class="hover:bg-[#F8FAFC]">
                                <td class="px-4 py-3 font-extrabold text-[#0F172A] tabular-nums">Kamar ${escapeHtml(rm.room_no)}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[#0F172A]">${escapeHtml(rm.nama_tipe)}</div>
                                    <div class="text-xs text-[#475569]">Kapasitas ${rm.kapasitas} org</div>
                                </td>
                                <td class="px-4 py-3 font-bold text-[#1E40AF] tabular-nums">${formatRupiah(rm.tarif_dasar)}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold ${meta.badgeCls}">
                                        <i data-lucide="${meta.icon}" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        <span>${escapeHtml(meta.label)}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-3">${resInfo}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        ${needsCleanBtn
                                            ? `<button type="button" data-hk-mark-ready data-room-id="${rm.room_id}" ${isUpdating ? 'disabled' : ''}
                                                class="min-h-[44px] px-3 py-2 rounded-xl bg-[#15803D] text-white text-xs font-bold hover:bg-[#166534] inline-flex items-center gap-1.5 disabled:opacity-60">
                                                <i data-lucide="check-circle-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                                <span>Tandai Bersih / Siap</span>
                                            </button>`
                                            : ''
                                        }
                                        <div class="w-40">
                                            ${buildRoomStatusSelectHtml(rm, isUpdating)}
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        `;
                    })
                    .join('');
            }
        }
    }

    async function updateRoomPhysicalStatus(roomId, newStatus) {
        if (!roomId || !newStatus || state.updatingRoomIds.has(roomId)) return;
        state.updatingRoomIds.add(roomId);
        renderHousekeepingSection();
        renderIcons();

        try {
            hideErrorBanner();
            const data = await apiFetchJson(
                'api/booking_crud.php',
                {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'update_room_status',
                        room_id: roomId,
                        status_kamar: newStatus,
                    }),
                },
                'Gagal memperbarui status fisik kamar.'
            );

            if (data.room_status_overview) {
                state.roomOverview = data.room_status_overview;
                state.master.rooms = data.room_status_overview.rooms || state.master.rooms;
            }
            showToast(data.message);
        } catch (err) {
            showErrorBanner(err.message);
        } finally {
            state.updatingRoomIds.delete(roomId);
            renderHousekeepingSection();
            renderIcons();
        }
    }

    function populateRoomTypeFilter() {
        const sel = document.getElementById('erp-filter-roomtype');
        if (!sel) return;
        const current = sel.value;
        sel.innerHTML = '<option value="">Semua Tipe Kamar</option>';
        (state.master.room_types || []).forEach((rt) => {
            const opt = document.createElement('option');
            opt.value = rt.nama_tipe;
            opt.textContent = `${rt.nama_tipe} (${formatRupiah(rt.tarif_dasar)})`;
            sel.appendChild(opt);
        });
        sel.value = current;
    }

    function populateGuestSelect() {
        const sel = document.getElementById('form-guest-id');
        if (!sel) return;
        sel.innerHTML = '';
        (state.master.guests || []).forEach((g) => {
            const opt = document.createElement('option');
            opt.value = String(g.guest_id);
            opt.textContent = `${g.nama}${g.kontak ? ' (' + g.kontak + ')' : ''}`;
            sel.appendChild(opt);
        });
    }

    function renderPipelineCounts() {
        const stages = ['all', 'Draft', 'Confirmed', 'Checked In', 'Checked Out', 'Closed', 'Cancelled'];
        stages.forEach((st) => {
            const el = document.getElementById(`stage-count-${st}`);
            if (el) el.textContent = String(state.pipelineCounts[st] || 0);
        });

        document.querySelectorAll('[data-stage-filter]').forEach((btn) => {
            const st = btn.getAttribute('data-stage-filter');
            const active = state.stageFilter === st;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            if (st === 'all') {
                btn.className = active
                    ? 'min-h-[40px] px-3.5 py-1.5 rounded-xl bg-[#2563EB] text-white text-xs font-bold inline-flex items-center gap-1.5'
                    : 'min-h-[40px] px-3.5 py-1.5 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] text-xs font-bold inline-flex items-center gap-1.5 hover:bg-[#EFF6FF]';
            } else {
                btn.className = active
                    ? 'stage-card text-left rounded-xl border-2 border-[#2563EB] bg-[#EFF6FF] p-3.5 transition-colors'
                    : 'stage-card text-left rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 hover:border-[#3B82F6] hover:bg-[#EFF6FF] transition-colors';
            }
        });
    }

    function getFilteredBookings() {
        const q = state.searchQuery.trim().toLowerCase();
        const filtered = state.bookings.filter((b) => {
            if (state.stageFilter !== 'all' && b.erp_stage !== state.stageFilter) return false;
            if (state.roomTypeFilter && !b.room_types_label.includes(state.roomTypeFilter)) return false;
            if (q) {
                const hay = [
                    b.reservation_id,
                    b.nama_tamu,
                    b.kontak,
                    b.room_numbers,
                    b.room_types_label,
                    b.erp_stage,
                ]
                    .join(' ')
                    .toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        const { key, dir } = state.sort;
        filtered.sort((a, b) => {
            let cmp = 0;
            if (key === 'reservation_id' || key === 'total_tagihan') {
                cmp = (Number(a[key]) || 0) - (Number(b[key]) || 0);
            } else {
                cmp = String(a[key] || '').localeCompare(String(b[key] || ''), 'id');
            }
            return dir === 'desc' ? -cmp : cmp;
        });
        return filtered;
    }

    function buildActionButtons(b) {
        const id = b.reservation_id;
        const buttons = [];

        if (b.erp_stage === 'Draft') {
            buttons.push(`<button type="button" data-erp-action="transition" data-id="${id}" data-target="Confirmed" class="px-2.5 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold hover:bg-[#1D4ED8]">Confirm Booking</button>`);
        } else if (b.erp_stage === 'Confirmed') {
            buttons.push(`<button type="button" data-erp-action="transition" data-id="${id}" data-target="Checked In" class="px-2.5 py-1.5 rounded-lg bg-[#0284C7] text-white text-xs font-bold hover:bg-[#0369A1]">Process Check-In</button>`);
        } else if (b.erp_stage === 'Checked In') {
            buttons.push(`<button type="button" data-erp-action="transition" data-id="${id}" data-target="Checked Out" class="px-2.5 py-1.5 rounded-lg bg-[#D97706] text-white text-xs font-bold hover:bg-[#B45309]">Process Check-Out</button>`);
        } else if (b.erp_stage === 'Checked Out') {
            buttons.push(`<button type="button" data-erp-action="open-close-invoice" data-id="${id}" class="px-2.5 py-1.5 rounded-lg bg-[#15803D] text-white text-xs font-bold hover:bg-[#166534]">Post &amp; Close</button>`);
        }

        if (b.can_edit) {
            buttons.push(`<button type="button" data-erp-action="edit" data-id="${id}" class="px-2.5 py-1.5 rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] text-xs font-semibold hover:bg-slate-50">Edit</button>`);
            buttons.push(`<button type="button" data-erp-action="transition" data-id="${id}" data-target="Cancelled" class="px-2.5 py-1.5 rounded-lg border border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C] text-xs font-semibold hover:bg-[#FEE2E2]">Cancel</button>`);
        }

        if (b.can_delete) {
            buttons.push(`<button type="button" data-erp-action="delete" data-id="${id}" class="px-2.5 py-1.5 rounded-lg border border-[#FECACA] bg-white text-[#B91C1C] text-xs font-semibold hover:bg-[#FEF2F2]">Hapus</button>`);
        }

        buttons.push(`<button type="button" data-erp-action="detail" data-id="${id}" class="px-2.5 py-1.5 rounded-lg border border-[#DBEAFE] bg-[#EFF6FF] text-[#1E40AF] text-xs font-semibold hover:bg-[#DBEAFE]">Detail</button>`);

        return `<div class="flex flex-wrap items-center justify-end gap-1.5">${buttons.join('')}</div>`;
    }

    function renderTable() {
        const rows = getFilteredBookings();
        const wrap = document.getElementById('erp-table-wrap');
        const tbody = document.getElementById('erp-table-body');
        const empty = document.getElementById('erp-empty-state');
        const pagBar = document.getElementById('erp-pagination-bar');

        if (!rows.length) {
            wrap.classList.add('hidden');
            empty.classList.remove('hidden');
            pagBar.classList.add('hidden');
            return;
        }

        wrap.classList.remove('hidden');
        empty.classList.add('hidden');
        pagBar.classList.remove('hidden');

        const pageSize = state.pagination.pageSize;
        const totalPages = Math.max(1, Math.ceil(rows.length / pageSize));
        if (state.pagination.page > totalPages) state.pagination.page = totalPages;
        const startIdx = (state.pagination.page - 1) * pageSize;
        const pageRows = rows.slice(startIdx, startIdx + pageSize);

        tbody.innerHTML = pageRows
            .map((b) => {
                const badgeCls = STAGE_BADGES[b.erp_stage] || 'bg-[#F1F5F9] text-[#334155]';
                const invNote = b.invoice_status
                    ? `<div class="text-[11px] text-[#475569] mt-0.5">Inv: ${escapeHtml(b.invoice_status)} (${escapeHtml(b.invoice_status_bayar)})${Number(b.sisa_tagihan) > 0 ? ` - Sisa ${formatRupiah(b.sisa_tagihan)}` : ''}</div>`
                    : '';
                return `
                    <tr class="hover:bg-[#F8FAFC]">
                        <td class="px-4 py-3 font-bold tabular-nums">#${b.reservation_id}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-[#0F172A]">${escapeHtml(b.nama_tamu)}</div>
                            <div class="text-xs text-[#475569] tabular-nums">${escapeHtml(b.kontak || '-')}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-[#0F172A] tabular-nums">Kamar ${escapeHtml(b.room_numbers || '-')}</div>
                            <div class="text-xs text-[#1E40AF] font-medium">${escapeHtml(b.room_types_label || '-')}</div>
                        </td>
                        <td class="px-4 py-3 text-xs tabular-nums">
                            <div class="font-semibold text-[#0F172A]">${formatDateId(b.check_in)} s/d ${formatDateId(b.check_out)}</div>
                            <div class="text-[#475569]">${b.lama_menginap} malam</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-bold ${badgeCls}">${escapeHtml(b.erp_stage)}</span>
                            ${invNote}
                        </td>
                        <td class="px-4 py-3 font-bold text-[#0F172A] tabular-nums">
                            <div>${formatRupiah(b.total_tagihan)}</div>
                            ${b.total_folio > 0 ? `<div class="text-[11px] font-medium text-[#475569]">Termasuk folio ${formatRupiah(b.total_folio)}</div>` : ''}
                        </td>
                        <td class="px-4 py-3 text-right">${buildActionButtons(b)}</td>
                    </tr>
                `;
            })
            .join('');

        document.getElementById('erp-pagination-info').textContent =
            `Menampilkan ${startIdx + 1}-${startIdx + pageRows.length} dari ${rows.length} reservasi`;
        document.getElementById('erp-page-indicator').textContent = `${state.pagination.page} / ${totalPages}`;
        document.getElementById('btn-erp-prev').disabled = state.pagination.page <= 1;
        document.getElementById('btn-erp-next').disabled = state.pagination.page >= totalPages;
    }

    function renderAvailabilityRoomsGrid() {
        const grid = document.getElementById('availability-rooms-grid');
        const summaryEl = document.getElementById('form-room-readiness-summary');
        const rooms = state.availabilityRooms || [];

        document.querySelectorAll('[data-form-room-filter]').forEach((btn) => {
            const active = btn.getAttribute('data-form-room-filter') === state.formRoomFilter;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.className = active
                ? 'form-room-filter-btn min-h-[36px] px-2.5 py-1 rounded-md bg-[#2563EB] text-white text-xs font-bold'
                : 'form-room-filter-btn min-h-[36px] px-2.5 py-1 rounded-md text-[#475569] hover:text-[#0F172A] text-xs font-semibold';
        });

        if (summaryEl) {
            const readyCnt = rooms.filter((r) => r.status_kamar === 'Tersedia').length;
            const dirtyCnt = rooms.filter((r) => r.status_kamar === 'Kotor').length;
            const maintCnt = rooms.filter((r) => r.status_kamar === 'Maintenance').length;
            const occCnt = rooms.filter((r) => r.status_kamar === 'Terisi').length;
            summaryEl.textContent = `${readyCnt} Siap/Bersih, ${occCnt} Terisi, ${dirtyCnt} Kotor, ${maintCnt} Perbaikan`;
        }

        const filteredRooms = rooms.filter((rm) => {
            if (state.formRoomFilter === 'ready') return rm.status_kamar === 'Tersedia';
            if (state.formRoomFilter === 'attention') return rm.status_kamar === 'Kotor' || rm.status_kamar === 'Maintenance';
            return true;
        });

        if (!filteredRooms.length) {
            grid.innerHTML = '<p class="text-xs text-[#475569] col-span-2 py-3 px-3 rounded-xl bg-white border border-[#E2E8F0]">Tidak ada kamar yang cocok dengan filter status kesiapan ini.</p>';
            return;
        }

        grid.innerHTML = filteredRooms
            .map((rm) => {
                const checked = state.selectedFormRoomIds.includes(rm.room_id) && rm.available;
                const disabledAttr = rm.available ? '' : 'disabled';
                const meta = ROOM_STATUS_META[rm.status_kamar] || ROOM_STATUS_META.Tersedia;

                let cardStyle = 'border-[#E2E8F0] bg-white hover:border-[#2563EB]';
                if (!rm.available) {
                    cardStyle = 'border-[#FECACA] bg-[#FEF2F2]/70 opacity-85';
                } else if (rm.status_kamar === 'Kotor') {
                    cardStyle = 'border-[#FDE68A] bg-[#FFFBEB]/80 hover:border-[#D97706]';
                }

                let statusNoteHtml = '';
                if (!rm.available) {
                    statusNoteHtml = `<p class="text-[#B91C1C] font-semibold mt-1">${escapeHtml(rm.conflict_reason)}</p>`;
                } else if (rm.status_kamar === 'Kotor') {
                    statusNoteHtml = `<p class="text-[#92400E] font-semibold mt-1">Belum siap ditempati: Kotor (perlu dibersihkan sebelum Check-In)</p>`;
                } else if (rm.status_kamar === 'Terisi') {
                    statusNoteHtml = `<p class="text-[#1E40AF] font-semibold mt-1">Sedang Terisi saat ini - Tersedia untuk tanggal dipilih (${formatRupiah(rm.estimasi_subtotal)})</p>`;
                } else {
                    statusNoteHtml = `<p class="text-[#15803D] font-semibold mt-1">Siap / Bersih (${formatRupiah(rm.estimasi_subtotal)} / ${state.availabilityNights} mlm)</p>`;
                }

                return `
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border ${cardStyle}">
                        <input type="checkbox" name="form_room_ids[]" value="${rm.room_id}" ${checked ? 'checked' : ''} ${disabledAttr}
                            class="mt-1 w-4 h-4 rounded text-[#2563EB]">
                        <div class="min-w-0 flex-1 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-1.5">
                                <span class="font-bold text-[#0F172A]">Kamar ${escapeHtml(rm.room_no)} (${escapeHtml(rm.nama_tipe)})</span>
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold ${meta.badgeCls}">${escapeHtml(meta.label)}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-[#475569] mt-0.5">
                                <span>Kapasitas ${rm.kapasitas} org</span>
                                <span class="font-bold text-[#1E40AF] tabular-nums">${formatRupiah(rm.tarif_dasar)}/mlm</span>
                            </div>
                            ${statusNoteHtml}
                        </div>
                    </label>
                `;
            })
            .join('');

        grid.querySelectorAll('input[name="form_room_ids[]"]').forEach((cb) => {
            cb.addEventListener('change', () => {
                const rid = Number(cb.value);
                if (cb.checked) {
                    if (!state.selectedFormRoomIds.includes(rid)) state.selectedFormRoomIds.push(rid);
                } else {
                    state.selectedFormRoomIds = state.selectedFormRoomIds.filter((id) => id !== rid);
                }
                updateFormSummaryPreview();
            });
        });
    }

    async function checkRoomAvailability(selectedRoomIds = []) {
        const checkIn = document.getElementById('form-check-in').value;
        const checkOut = document.getElementById('form-check-out').value;
        const grid = document.getElementById('availability-rooms-grid');
        const nightsEl = document.getElementById('form-nights-preview');
        state.selectedFormRoomIds = [...selectedRoomIds];

        if (!checkIn || !checkOut) {
            nightsEl.textContent = '0 Malam';
            grid.innerHTML = '<p class="text-xs text-[#475569] col-span-2">Pilih tanggal Check-In dan Check-Out untuk memeriksa ketersediaan kamar.</p>';
            return;
        }

        const dtIn = new Date(checkIn);
        const dtOut = new Date(checkOut);
        if (dtOut <= dtIn) {
            nightsEl.textContent = 'Tanggal tidak valid';
            grid.innerHTML = '<p class="text-xs font-semibold text-[#B91C1C] col-span-2">Tanggal Check-Out harus lebih besar daripada tanggal Check-In.</p>';
            state.availabilityRooms = [];
            state.availabilityNights = 0;
            updateFormSummaryPreview();
            return;
        }

        try {
            const excludeId = state.editingId || 0;
            const url = `api/booking_crud.php?action=availability&check_in=${encodeURIComponent(checkIn)}&check_out=${encodeURIComponent(checkOut)}&exclude_id=${excludeId}`;
            const payload = await apiFetchJson(url, { cache: 'no-store' }, 'Gagal cek ketersediaan kamar.');

            state.availabilityRooms = payload.rooms || [];
            state.availabilityNights = Number(payload.lama_menginap) || 0;
            nightsEl.textContent = `${state.availabilityNights} Malam`;
            state.selectedFormRoomIds = state.selectedFormRoomIds.filter((rid) =>
                state.availabilityRooms.some((rm) => rm.room_id === rid && rm.available)
            );

            renderAvailabilityRoomsGrid();
            updateFormSummaryPreview();
        } catch (err) {
            grid.innerHTML = `<p class="text-xs font-semibold text-[#B91C1C] col-span-2">${escapeHtml(err.message)}</p>`;
        }
    }

    function updateFormSummaryPreview() {
        const selectedIds = state.selectedFormRoomIds;
        const selectedRooms = state.availabilityRooms.filter((r) => selectedIds.includes(r.room_id));

        const checkIn = document.getElementById('form-check-in').value;
        const checkOut = document.getElementById('form-check-out').value;
        const nights =
            checkIn && checkOut && new Date(checkOut) > new Date(checkIn)
                ? Math.round((new Date(checkOut) - new Date(checkIn)) / 86400000)
                : 0;

        const total = selectedRooms.reduce((acc, r) => acc + r.tarif_dasar * nights, 0);
        document.getElementById('form-total-preview').textContent = formatRupiah(total);
        document.getElementById('form-total-caption').textContent = `${selectedRooms.length} kamar x ${nights} malam`;

        const amList = document.getElementById('form-amenities-preview');
        if (!selectedRooms.length || nights <= 0) {
            amList.innerHTML = '<li>Pilih kamar dan tanggal valid untuk menghitung kebutuhan amenities.</li>';
            return;
        }

        const merged = {};
        selectedRooms.forEach((rm) => {
            (rm.amenities || []).forEach((am) => {
                if (!merged[am.material_id]) {
                    merged[am.material_id] = {
                        material: am.material,
                        satuan: am.satuan,
                        totalQty: 0,
                    };
                }
                merged[am.material_id].totalQty += (Number(am.qty_per_kamar_malam) || 0) * nights;
            });
        });

        const items = Object.values(merged);
        amList.innerHTML = items.length
            ? items
                .map(
                    (i) =>
                        `<li class="flex items-center justify-between gap-2"><span>${escapeHtml(i.material)}</span><span class="font-bold text-[#0F172A] tabular-nums">${i.totalQty.toLocaleString('id-ID')} ${escapeHtml(i.satuan)}</span></li>`
                )
                .join('')
            : '<li>Tidak ada amenities terdaftar untuk tipe kamar ini.</li>';
    }

    function setGuestMode(mode) {
        state.guestMode = mode;
        const existingPanel = document.getElementById('guest-existing-panel');
        const newPanel = document.getElementById('guest-new-panel');
        if (mode === 'new') {
            existingPanel.classList.add('hidden');
            newPanel.classList.remove('hidden');
        } else {
            existingPanel.classList.remove('hidden');
            newPanel.classList.add('hidden');
        }
        document.querySelectorAll('.guest-mode-btn').forEach((btn) => {
            const active = btn.getAttribute('data-guest-mode') === mode;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.className = active
                ? 'guest-mode-btn min-h-[40px] px-3.5 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold'
                : 'guest-mode-btn min-h-[40px] px-3.5 py-1.5 rounded-lg bg-white border border-[#E2E8F0] text-[#475569] text-xs font-bold';
        });
    }

    function openBookingFormModal(booking = null, triggerEl = null) {
        state.lastFocusedEl = triggerEl || document.activeElement;
        state.editingId = booking ? booking.reservation_id : null;
        state.formRoomFilter = 'all';

        const modal = document.getElementById('booking-form-modal');
        const title = document.getElementById('booking-modal-title');
        const submitText = document.getElementById('btn-submit-booking-text');
        const stageWrap = document.getElementById('form-initial-stage-wrap');
        const modeTabs = document.getElementById('guest-mode-tabs');
        const errBox = document.getElementById('form-inline-error');
        errBox.classList.add('hidden');

        if (booking) {
            title.textContent = `Edit Booking #${booking.reservation_id} (${booking.erp_stage})`;
            submitText.textContent = 'Simpan Perubahan';
            stageWrap.classList.add('hidden');
            modeTabs.classList.add('hidden');
            setGuestMode('existing');
            document.getElementById('form-reservation-id').value = String(booking.reservation_id);
            document.getElementById('form-guest-id').value = String(booking.guest_id);
            document.getElementById('form-check-in').value = booking.check_in;
            document.getElementById('form-check-out').value = booking.check_out;
            checkRoomAvailability(booking.room_ids || []);
        } else {
            title.textContent = 'Buat Booking Kamar Baru';
            submitText.textContent = 'Simpan Booking';
            stageWrap.classList.remove('hidden');
            modeTabs.classList.remove('hidden');
            setGuestMode('existing');
            document.getElementById('form-reservation-id').value = '';
            document.getElementById('form-guest-nama').value = '';
            document.getElementById('form-guest-kontak').value = '';
            document.getElementById('form-guest-identitas').value = '';
            document.getElementById('form-guest-alamat').value = '';

            const today = new Date();
            const tomorrow = new Date(today.getTime() + 86400000);
            const fmt = (d) => d.toISOString().slice(0, 10);
            document.getElementById('form-check-in').value = fmt(today);
            document.getElementById('form-check-out').value = fmt(tomorrow);
            checkRoomAvailability([]);
        }

        modal.classList.remove('hidden');
        document.getElementById('btn-close-form-modal').focus();
    }

    function closeBookingFormModal() {
        const modal = document.getElementById('booking-form-modal');
        if (!modal || modal.classList.contains('hidden')) return;
        modal.classList.add('hidden');
        if (state.lastFocusedEl && typeof state.lastFocusedEl.focus === 'function') {
            state.lastFocusedEl.focus();
        }
    }

    async function handleBookingFormSubmit(e) {
        e.preventDefault();
        const errBox = document.getElementById('form-inline-error');
        errBox.classList.add('hidden');

        const selectedRoomIds = state.selectedFormRoomIds;
        const payload = {
            action: state.editingId ? 'update' : 'create',
            reservation_id: state.editingId || undefined,
            guest_mode: state.guestMode,
            guest_id: Number(document.getElementById('form-guest-id').value),
            guest_nama: document.getElementById('form-guest-nama').value.trim(),
            guest_kontak: document.getElementById('form-guest-kontak').value.trim(),
            guest_no_identitas: document.getElementById('form-guest-identitas').value.trim(),
            guest_alamat: document.getElementById('form-guest-alamat').value.trim(),
            check_in: document.getElementById('form-check-in').value,
            check_out: document.getElementById('form-check-out').value,
            room_ids: selectedRoomIds,
            initial_stage: document.getElementById('form-initial-stage').value,
        };

        try {
            const data = await apiFetchJson(
                'api/booking_crud.php',
                {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                },
                'Gagal menyimpan booking.'
            );
            closeBookingFormModal();
            showToast(data.message);
            await fetchBookings();
        } catch (err) {
            errBox.textContent = err.message;
            errBox.classList.remove('hidden');
        }
    }

    async function runTransition(reservationId, targetStage, extra = {}) {
        try {
            hideErrorBanner();
            const data = await apiFetchJson(
                'api/booking_crud.php',
                {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'transition',
                        reservation_id: reservationId,
                        target_stage: targetStage,
                        ...extra,
                    }),
                },
                'Transisi status gagal.'
            );
            showToast(data.message);
            await fetchBookings();
        } catch (err) {
            showErrorBanner(err.message);
        }
    }

    function sanitizeNominalDigits(rawValue) {
        return String(rawValue ?? '').replace(/\D+/g, '');
    }

    function openCloseInvoiceModal(booking, triggerEl) {
        state.lastFocusedEl = triggerEl || document.activeElement;
        state.closeInvoiceTotal = Math.round(Number(booking.total_tagihan) || 0);
        const dibayarInput = document.getElementById('close-inv-dibayar');
        const errBox = document.getElementById('close-inv-error');
        if (errBox) errBox.classList.add('hidden');
        document.getElementById('close-inv-res-id').value = String(booking.reservation_id);
        document.getElementById('close-inv-total').textContent = formatRupiah(state.closeInvoiceTotal);
        dibayarInput.value = sanitizeNominalDigits(state.closeInvoiceTotal);
        const tglEl = document.getElementById('close-inv-tanggal');
        if (tglEl) tglEl.value = new Date().toISOString().slice(0, 10);
        const metEl = document.getElementById('close-inv-metode');
        if (metEl) metEl.value = 'Tunai';
        document.getElementById('close-invoice-modal').classList.remove('hidden');
        dibayarInput.focus();
    }

    function closeCloseInvoiceModal() {
        const m = document.getElementById('close-invoice-modal');
        if (!m || m.classList.contains('hidden')) return;
        m.classList.add('hidden');
        if (state.lastFocusedEl && typeof state.lastFocusedEl.focus === 'function') {
            state.lastFocusedEl.focus();
        }
    }

    function openDeleteModal(booking, triggerEl) {
        state.lastFocusedEl = triggerEl || document.activeElement;
        state.deleteTargetId = booking.reservation_id;
        document.getElementById('delete-modal-desc').textContent =
            `Reservasi #${booking.reservation_id} atas nama ${booking.nama_tamu} (${booking.erp_stage}) akan dihapus permanen.`;
        document.getElementById('delete-confirm-modal').classList.remove('hidden');
        document.getElementById('btn-delete-cancel').focus();
    }

    function closeDeleteModal() {
        const m = document.getElementById('delete-confirm-modal');
        if (!m || m.classList.contains('hidden')) return;
        m.classList.add('hidden');
        state.deleteTargetId = null;
        if (state.lastFocusedEl && typeof state.lastFocusedEl.focus === 'function') {
            state.lastFocusedEl.focus();
        }
    }

    async function confirmDeleteBooking() {
        if (!state.deleteTargetId) return;
        const targetId = state.deleteTargetId;
        try {
            const data = await apiFetchJson(
                'api/booking_crud.php',
                {
                    method: 'DELETE',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete', reservation_id: targetId }),
                },
                'Gagal menghapus booking.'
            );
            closeDeleteModal();
            showToast(data.message);
            await fetchBookings();
        } catch (err) {
            closeDeleteModal();
            showErrorBanner(err.message);
        }
    }

    function openDetailDrawer(b, triggerEl) {
        state.lastFocusedEl = triggerEl || document.activeElement;
        const root = document.getElementById('erp-detail-drawer');
        const panel = document.getElementById('erp-drawer-panel');
        document.getElementById('erp-drawer-subtitle').textContent = `Reservasi #${b.reservation_id} - ${b.erp_stage}`;
        document.getElementById('erp-drawer-title').textContent = b.nama_tamu;

        const amenitiesMap = state.master.amenities_by_room_type_id || {};
        const roomsHtml = (b.rooms || [])
            .map((rm) => {
                const ams = amenitiesMap[rm.room_type_id] || [];
                return `
                    <div class="rounded-xl border border-[#E2E8F0] p-3.5 bg-[#F8FAFC]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-sm text-[#0F172A]">Kamar ${escapeHtml(rm.room_no)} (${escapeHtml(rm.tipe_kamar)})</span>
                            <span class="font-bold text-xs text-[#1E40AF] tabular-nums">${formatRupiah(rm.subtotal_kamar)}</span>
                        </div>
                        <p class="text-xs text-[#475569] mt-0.5 tabular-nums">${b.lama_menginap} malam x ${formatRupiah(rm.tarif)} | Status Kamar: ${escapeHtml(rm.status_kamar)}</p>
                        <p class="text-[11px] font-bold text-[#0F172A] mt-2.5">Standar Amenities (${b.lama_menginap} malam):</p>
                        <ul class="mt-1 space-y-1">
                            ${ams
                        .map(
                            (am) =>
                                `<li class="flex justify-between text-xs text-[#475569]"><span>${escapeHtml(am.material)}</span><span class="font-semibold text-[#0F172A] tabular-nums">${(am.qty_per_kamar_malam * b.lama_menginap).toLocaleString('id-ID')} ${escapeHtml(am.satuan)}</span></li>`
                        )
                        .join('')}
                        </ul>
                    </div>
                `;
            })
            .join('');

        document.getElementById('erp-drawer-body').innerHTML = `
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-1 rounded-md text-xs font-bold ${STAGE_BADGES[b.erp_stage] || ''}">${escapeHtml(b.erp_stage)}</span>
                <span class="px-2.5 py-1 rounded-md text-xs font-semibold bg-[#F1F5F9] text-[#334155]">DB Status: ${escapeHtml(b.db_status)}</span>
            </div>

            <div class="rounded-xl bg-[#EFF6FF] border border-[#DBEAFE] p-4">
                <p class="text-xs font-semibold text-[#1E40AF]">Total Tagihan Reservasi</p>
                <p class="text-2xl font-extrabold text-[#0F172A] tabular-nums mt-0.5">${formatRupiah(b.total_tagihan)}</p>
                <p class="text-xs text-[#475569] mt-1 tabular-nums">Kamar: ${formatRupiah(b.total_kamar)} | Folio Tambahan: ${formatRupiah(b.total_folio)}</p>
            </div>

            <dl class="grid grid-cols-2 gap-3 text-xs">
                <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                    <dt class="text-[#475569]">Check-In</dt>
                    <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">${formatDateId(b.check_in)}</dd>
                </div>
                <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                    <dt class="text-[#475569]">Check-Out</dt>
                    <dd class="font-bold text-[#0F172A] mt-0.5 tabular-nums">${formatDateId(b.check_out)}</dd>
                </div>
                <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                    <dt class="text-[#475569]">Kontak</dt>
                    <dd class="font-semibold text-[#0F172A] mt-0.5">${escapeHtml(b.kontak || '-')}</dd>
                </div>
                <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                    <dt class="text-[#475569]">No Identitas</dt>
                    <dd class="font-semibold text-[#0F172A] mt-0.5 tabular-nums">${escapeHtml(b.no_identitas || '-')}</dd>
                </div>
            </dl>

            <div class="space-y-3">
                <h3 class="text-sm font-bold text-[#0F172A]">Rincian Kamar &amp; Kebutuhan Amenities</h3>
                ${roomsHtml}
            </div>
        `;

        root.classList.remove('hidden');
        requestAnimationFrame(() => {
            panel.classList.add('is-open');
            document.getElementById('btn-close-erp-drawer').focus();
        });
    }

    function closeDetailDrawer() {
        const root = document.getElementById('erp-detail-drawer');
        const panel = document.getElementById('erp-drawer-panel');
        if (!root || root.classList.contains('hidden')) return;
        panel.classList.remove('is-open');
        setTimeout(() => {
            root.classList.add('hidden');
            if (state.lastFocusedEl && typeof state.lastFocusedEl.focus === 'function') {
                state.lastFocusedEl.focus();
            }
        }, 180);
    }

    function openMobileSidebar() {
        const sidebar = document.getElementById('app-sidebar');
        const backdrop = document.getElementById('mobile-sidebar-backdrop');
        const openBtn = document.getElementById('btn-open-sidebar');
        state.lastFocusedEl = openBtn;
        backdrop.classList.remove('hidden');
        sidebar.classList.add('is-open');
        openBtn.setAttribute('aria-expanded', 'true');
        document.getElementById('btn-close-sidebar').focus();
    }

    function closeMobileSidebar() {
        const sidebar = document.getElementById('app-sidebar');
        const backdrop = document.getElementById('mobile-sidebar-backdrop');
        const openBtn = document.getElementById('btn-open-sidebar');
        if (!sidebar || !sidebar.classList.contains('is-open')) return;
        sidebar.classList.remove('is-open');
        backdrop.classList.add('hidden');
        openBtn.setAttribute('aria-expanded', 'false');
        if (window.innerWidth < 1024 && openBtn) openBtn.focus();
    }

    function bindEvents() {
        document.getElementById('btn-new-booking').addEventListener('click', (e) => openBookingFormModal(null, e.currentTarget));
        document.getElementById('btn-refresh-erp').addEventListener('click', fetchBookings);
        document.getElementById('btn-erp-retry').addEventListener('click', fetchBookings);
        document.getElementById('btn-close-toast').addEventListener('click', () => document.getElementById('erp-toast').classList.add('hidden'));

        const btnLogout = document.getElementById('btn-logout');
        if (btnLogout) {
            btnLogout.addEventListener('click', async (e) => {
                e.preventDefault();
                btnLogout.disabled = true;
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
                    btnLogout.disabled = false;
                    showErrorBanner(err.message || 'Gagal melakukan logout.');
                }
            });
        }

        // Workspace Tab Switcher & Housekeeping Controls
        document.querySelectorAll('[data-workspace-tab]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.workspaceTab = btn.getAttribute('data-workspace-tab') || 'all';
                applyWorkspaceTabVisibility();
            });
        });

        document.querySelectorAll('[data-hk-status-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.hkStatusFilter = btn.getAttribute('data-hk-status-filter') || 'all';
                renderHousekeepingSection();
                renderIcons();
            });
        });

        const hkRoomTypeSel = document.getElementById('hk-filter-roomtype');
        if (hkRoomTypeSel) {
            hkRoomTypeSel.addEventListener('change', (e) => {
                state.hkRoomTypeFilter = e.target.value;
                renderHousekeepingSection();
                renderIcons();
            });
        }

        document.querySelectorAll('[data-hk-view]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.hkViewMode = btn.getAttribute('data-hk-view') || 'grid';
                renderHousekeepingSection();
                renderIcons();
            });
        });

        const btnHkReset = document.getElementById('btn-hk-reset-filter');
        if (btnHkReset) {
            btnHkReset.addEventListener('click', () => {
                state.hkStatusFilter = 'all';
                state.hkRoomTypeFilter = '';
                if (hkRoomTypeSel) hkRoomTypeSel.value = '';
                renderHousekeepingSection();
                renderIcons();
            });
        }

        const hkSection = document.getElementById('housekeeping-section');
        if (hkSection) {
            hkSection.addEventListener('click', (e) => {
                const readyBtn = e.target.closest('[data-hk-mark-ready]');
                if (readyBtn) {
                    const roomId = Number(readyBtn.getAttribute('data-room-id'));
                    updateRoomPhysicalStatus(roomId, 'Tersedia');
                    return;
                }
                const detailBtn = e.target.closest('[data-hk-open-booking]');
                if (detailBtn) {
                    const resId = Number(detailBtn.getAttribute('data-hk-open-booking'));
                    const booking = state.bookings.find((item) => item.reservation_id === resId);
                    if (booking) openDetailDrawer(booking, detailBtn);
                }
            });

            hkSection.addEventListener('change', (e) => {
                const sel = e.target.closest('[data-hk-status-select]');
                if (!sel) return;
                const roomId = Number(sel.getAttribute('data-room-id'));
                const newStatus = sel.value;
                updateRoomPhysicalStatus(roomId, newStatus);
            });
        }

        document.querySelectorAll('[data-form-room-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.formRoomFilter = btn.getAttribute('data-form-room-filter') || 'all';
                renderAvailabilityRoomsGrid();
                updateFormSummaryPreview();
            });
        });

        document.querySelectorAll('[data-stage-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.stageFilter = btn.getAttribute('data-stage-filter') || 'all';
                state.pagination.page = 1;
                renderPipelineCounts();
                renderTable();
                renderIcons();
            });
        });

        document.getElementById('erp-search-input').addEventListener('input', (e) => {
            state.searchQuery = e.target.value;
            state.pagination.page = 1;
            renderTable();
        });

        document.getElementById('erp-filter-roomtype').addEventListener('change', (e) => {
            state.roomTypeFilter = e.target.value;
            state.pagination.page = 1;
            renderTable();
        });

        document.getElementById('btn-erp-reset-filter').addEventListener('click', () => {
            state.stageFilter = 'all';
            state.roomTypeFilter = '';
            state.searchQuery = '';
            state.pagination.page = 1;
            document.getElementById('erp-search-input').value = '';
            document.getElementById('erp-filter-roomtype').value = '';
            renderPipelineCounts();
            renderTable();
        });

        document.querySelectorAll('[data-erp-sort]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-erp-sort');
                if (state.sort.key === key) {
                    state.sort.dir = state.sort.dir === 'asc' ? 'desc' : 'asc';
                } else {
                    state.sort.key = key;
                    state.sort.dir = 'asc';
                }
                renderTable();
            });
        });

        document.getElementById('btn-erp-prev').addEventListener('click', () => {
            if (state.pagination.page > 1) {
                state.pagination.page -= 1;
                renderTable();
            }
        });
        document.getElementById('btn-erp-next').addEventListener('click', () => {
            state.pagination.page += 1;
            renderTable();
        });

        // Delegasi tombol aksi baris tabel
        document.getElementById('erp-table-body').addEventListener('click', (e) => {
            const btn = e.target.closest('[data-erp-action]');
            if (!btn) return;
            const action = btn.getAttribute('data-erp-action');
            const id = Number(btn.getAttribute('data-id'));
            const booking = state.bookings.find((item) => item.reservation_id === id);
            if (!booking) return;

            if (action === 'transition') {
                runTransition(id, btn.getAttribute('data-target'));
            } else if (action === 'edit') {
                openBookingFormModal(booking, btn);
            } else if (action === 'delete') {
                openDeleteModal(booking, btn);
            } else if (action === 'detail') {
                openDetailDrawer(booking, btn);
            } else if (action === 'open-close-invoice') {
                openCloseInvoiceModal(booking, btn);
            }
        });

        // Form modal listeners
        document.querySelectorAll('.guest-mode-btn').forEach((btn) => {
            btn.addEventListener('click', () => setGuestMode(btn.getAttribute('data-guest-mode')));
        });
        document.getElementById('form-check-in').addEventListener('change', () => {
            checkRoomAvailability(state.selectedFormRoomIds);
        });
        document.getElementById('form-check-out').addEventListener('change', () => {
            checkRoomAvailability(state.selectedFormRoomIds);
        });
        document.getElementById('booking-crud-form').addEventListener('submit', handleBookingFormSubmit);
        document.getElementById('btn-close-form-modal').addEventListener('click', closeBookingFormModal);
        document.getElementById('btn-cancel-form-modal').addEventListener('click', closeBookingFormModal);

        // Close invoice modal listeners
        const closeInvDibayarInput = document.getElementById('close-inv-dibayar');
        if (closeInvDibayarInput) {
            closeInvDibayarInput.addEventListener('input', () => {
                const cleaned = sanitizeNominalDigits(closeInvDibayarInput.value);
                if (closeInvDibayarInput.value !== cleaned) {
                    closeInvDibayarInput.value = cleaned;
                }
            });
        }
        const btnCloseInvFull = document.getElementById('btn-close-inv-full');
        if (btnCloseInvFull) {
            btnCloseInvFull.addEventListener('click', () => {
                if (closeInvDibayarInput) {
                    closeInvDibayarInput.value = sanitizeNominalDigits(state.closeInvoiceTotal);
                    const errBox = document.getElementById('close-inv-error');
                    if (errBox) errBox.classList.add('hidden');
                    closeInvDibayarInput.focus();
                }
            });
        }
        document.getElementById('close-invoice-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const errBox = document.getElementById('close-inv-error');
            if (errBox) errBox.classList.add('hidden');

            const cleanStr = sanitizeNominalDigits(closeInvDibayarInput ? closeInvDibayarInput.value : '');
            if (closeInvDibayarInput) closeInvDibayarInput.value = cleanStr;

            if (cleanStr === '') {
                if (errBox) {
                    errBox.textContent = 'Nominal pembayaran wajib diisi (isi 0 jika belum dibayar).';
                    errBox.classList.remove('hidden');
                }
                if (closeInvDibayarInput) closeInvDibayarInput.focus();
                return;
            }

            const dibayar = Number(cleanStr);
            if (!Number.isFinite(dibayar) || dibayar < 0) {
                if (errBox) {
                    errBox.textContent = 'Nominal pembayaran tidak valid.';
                    errBox.classList.remove('hidden');
                }
                if (closeInvDibayarInput) closeInvDibayarInput.focus();
                return;
            }

            if (state.closeInvoiceTotal > 0 && dibayar > state.closeInvoiceTotal) {
                if (errBox) {
                    errBox.textContent = `Nominal pembayaran (${formatRupiah(dibayar)}) melebihi total tagihan (${formatRupiah(state.closeInvoiceTotal)}).`;
                    errBox.classList.remove('hidden');
                }
                if (closeInvDibayarInput) closeInvDibayarInput.focus();
                return;
            }

            const id = Number(document.getElementById('close-inv-res-id').value);
            const tanggal_bayar = document.getElementById('close-inv-tanggal')?.value || '';
            const metode_bayar = document.getElementById('close-inv-metode')?.value || 'Tunai';
            closeCloseInvoiceModal();
            await runTransition(id, 'Closed', { dibayar, tanggal_bayar, metode_bayar });
        });
        document.getElementById('btn-close-inv-x').addEventListener('click', closeCloseInvoiceModal);
        document.getElementById('btn-close-inv-cancel').addEventListener('click', closeCloseInvoiceModal);

        // Delete confirm modal listeners
        document.getElementById('btn-delete-cancel').addEventListener('click', closeDeleteModal);
        document.getElementById('btn-delete-confirm').addEventListener('click', confirmDeleteBooking);

        // Drawer & mobile sidebar
        document.getElementById('btn-close-erp-drawer').addEventListener('click', closeDetailDrawer);
        document.getElementById('btn-erp-drawer-done').addEventListener('click', closeDetailDrawer);
        document.getElementById('erp-drawer-backdrop').addEventListener('click', closeDetailDrawer);
        document.getElementById('btn-open-sidebar').addEventListener('click', openMobileSidebar);
        document.getElementById('btn-close-sidebar').addEventListener('click', closeMobileSidebar);
        document.getElementById('mobile-sidebar-backdrop').addEventListener('click', closeMobileSidebar);

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeBookingFormModal();
                closeCloseInvoiceModal();
                closeDeleteModal();
                closeDetailDrawer();
                closeMobileSidebar();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        renderIcons();
        bindEvents();
        fetchBookings();
    });
})();
