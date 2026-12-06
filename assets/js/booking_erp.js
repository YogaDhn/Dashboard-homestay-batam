(() => {
    'use strict';

    const state = {
        bookings: [],
        pipelineCounts: {},
        master: { guests: [], room_types: [], rooms: [], amenities_by_room_type_id: {} },
        stageFilter: 'all',
        roomTypeFilter: '',
        searchQuery: '',
        sort: { key: 'check_in', dir: 'desc' },
        pagination: { page: 1, pageSize: 10 },
        guestMode: 'existing',
        availabilityRooms: [],
        editingId: null,
        deleteTargetId: null,
        lastFocusedEl: null,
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

    async function fetchBookings() {
        const loading = document.getElementById('erp-loading-state');
        const wrap = document.getElementById('erp-table-wrap');
        const icon = document.getElementById('erp-refresh-icon');
        if (icon) icon.classList.add('animate-spin');

        try {
            hideErrorBanner();
            const res = await fetch('api/booking_crud.php?action=list', { cache: 'no-store' });
            const payload = await res.json();
            if (!res.ok || payload.status !== 'ok') {
                throw new Error(payload.message || 'Gagal memuat data booking ERP.');
            }

            state.bookings = payload.bookings || [];
            state.pipelineCounts = payload.pipeline_counts || {};
            state.master = payload.master || state.master;

            populateRoomTypeFilter();
            populateGuestSelect();
            renderPipelineCounts();
            renderTable();
            renderIcons();
        } catch (err) {
            showErrorBanner(err.message);
        } finally {
            if (loading) loading.classList.add('hidden');
            if (wrap) wrap.classList.remove('hidden');
            if (icon) icon.classList.remove('animate-spin');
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
                    ? `<div class="text-[11px] text-[#475569] mt-0.5">Inv: ${escapeHtml(b.invoice_status)} (${escapeHtml(b.invoice_status_bayar)})</div>`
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

    async function checkRoomAvailability(selectedRoomIds = []) {
        const checkIn = document.getElementById('form-check-in').value;
        const checkOut = document.getElementById('form-check-out').value;
        const grid = document.getElementById('availability-rooms-grid');
        const nightsEl = document.getElementById('form-nights-preview');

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
            updateFormSummaryPreview();
            return;
        }

        try {
            const excludeId = state.editingId || 0;
            const url = `api/booking_crud.php?action=availability&check_in=${encodeURIComponent(checkIn)}&check_out=${encodeURIComponent(checkOut)}&exclude_id=${excludeId}`;
            const res = await fetch(url, { cache: 'no-store' });
            const payload = await res.json();
            if (!res.ok || payload.status !== 'ok') {
                throw new Error(payload.message || 'Gagal cek ketersediaan kamar.');
            }

            state.availabilityRooms = payload.rooms || [];
            nightsEl.textContent = `${payload.lama_menginap} Malam`;

            grid.innerHTML = state.availabilityRooms
                .map((rm) => {
                    const checked = selectedRoomIds.includes(rm.room_id) && rm.available;
                    const disabledAttr = rm.available ? '' : 'disabled';
                    return `
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border ${rm.available
                            ? 'border-[#E2E8F0] bg-white hover:border-[#2563EB]'
                            : 'border-[#FECACA] bg-[#FEF2F2]/70 opacity-85'
                        }">
                            <input type="checkbox" name="form_room_ids[]" value="${rm.room_id}" ${checked ? 'checked' : ''} ${disabledAttr}
                                class="mt-1 w-4 h-4 rounded text-[#2563EB]">
                            <div class="min-w-0 flex-1 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-[#0F172A]">Kamar ${escapeHtml(rm.room_no)} (${escapeHtml(rm.nama_tipe)})</span>
                                    <span class="font-bold text-[#1E40AF] tabular-nums">${formatRupiah(rm.tarif_dasar)}/mlm</span>
                                </div>
                                <p class="text-[#475569] mt-0.5">Kapasitas ${rm.kapasitas} org - Status: ${escapeHtml(rm.status_kamar)}</p>
                                ${rm.available
                            ? `<p class="text-[#15803D] font-semibold mt-0.5">Tersedia (${formatRupiah(rm.estimasi_subtotal)} / ${payload.lama_menginap} mlm)</p>`
                            : `<p class="text-[#B91C1C] font-semibold mt-0.5">${escapeHtml(rm.conflict_reason)}</p>`
                        }
                            </div>
                        </label>
                    `;
                })
                .join('');

            grid.querySelectorAll('input[name="form_room_ids[]"]').forEach((cb) => {
                cb.addEventListener('change', updateFormSummaryPreview);
            });
            updateFormSummaryPreview();
        } catch (err) {
            grid.innerHTML = `<p class="text-xs font-semibold text-[#B91C1C] col-span-2">${escapeHtml(err.message)}</p>`;
        }
    }

    function updateFormSummaryPreview() {
        const checkedBoxes = Array.from(document.querySelectorAll('input[name="form_room_ids[]"]:checked'));
        const selectedIds = checkedBoxes.map((cb) => Number(cb.value));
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

        const selectedRoomIds = Array.from(document.querySelectorAll('input[name="form_room_ids[]"]:checked')).map((cb) => Number(cb.value));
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
            const res = await fetch('api/booking_crud.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') {
                throw new Error(data.message || 'Gagal menyimpan booking.');
            }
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
            const res = await fetch('api/booking_crud.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'transition',
                    reservation_id: reservationId,
                    target_stage: targetStage,
                    ...extra,
                }),
            });
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') {
                throw new Error(data.message || 'Transisi status gagal.');
            }
            showToast(data.message);
            await fetchBookings();
        } catch (err) {
            showErrorBanner(err.message);
        }
    }

    function openCloseInvoiceModal(booking, triggerEl) {
        state.lastFocusedEl = triggerEl || document.activeElement;
        document.getElementById('close-inv-res-id').value = String(booking.reservation_id);
        document.getElementById('close-inv-total').textContent = formatRupiah(booking.total_tagihan);
        document.getElementById('close-inv-dibayar').value = String(Math.round(booking.total_tagihan));
        document.getElementById('close-invoice-modal').classList.remove('hidden');
        document.getElementById('close-inv-dibayar').focus();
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
            const res = await fetch('api/booking_crud.php', {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', reservation_id: targetId }),
            });
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') {
                throw new Error(data.message || 'Gagal menghapus booking.');
            }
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
            const selected = Array.from(document.querySelectorAll('input[name="form_room_ids[]"]:checked')).map((cb) => Number(cb.value));
            checkRoomAvailability(selected);
        });
        document.getElementById('form-check-out').addEventListener('change', () => {
            const selected = Array.from(document.querySelectorAll('input[name="form_room_ids[]"]:checked')).map((cb) => Number(cb.value));
            checkRoomAvailability(selected);
        });
        document.getElementById('booking-crud-form').addEventListener('submit', handleBookingFormSubmit);
        document.getElementById('btn-close-form-modal').addEventListener('click', closeBookingFormModal);
        document.getElementById('btn-cancel-form-modal').addEventListener('click', closeBookingFormModal);

        // Close invoice modal listeners
        document.getElementById('close-invoice-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = Number(document.getElementById('close-inv-res-id').value);
            const dibayar = Number(document.getElementById('close-inv-dibayar').value);
            closeCloseInvoiceModal();
            await runTransition(id, 'Closed', { dibayar });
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
