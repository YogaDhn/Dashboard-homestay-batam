<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$authUser = requireApiLogin();

date_default_timezone_set('Asia/Jakarta');

const MONTH_NAMES_ID = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];

function formatMonthLabel(int $tahun, int $bulan): string
{
    $monthLabel = MONTH_NAMES_ID[$bulan] ?? (string) $bulan;
    return $monthLabel . ' ' . $tahun;
}

/**
 * Menghitung persentase pertumbuhan MoM antara dua periode berurutan.
 *
 * @param array<int, array<string, mixed>> $series Terurut menaik berdasarkan tahun, bulan.
 * @param string $valueKey Nama kolom numerik yang dibandingkan.
 */
function calculateMomGrowth(array $series, string $valueKey): array
{
    $count = count($series);
    if ($count < 2) {
        $single = $count === 1 ? $series[0] : null;
        return [
            'available' => false,
            'pct' => null,
            'direction' => 'flat',
            'current_val' => $single ? (float) ($single[$valueKey] ?? 0) : 0.0,
            'prev_val' => null,
            'current_label' => $single ? formatMonthLabel((int) $single['tahun'], (int) $single['bulan']) : null,
            'prev_label' => null,
            'note' => $single
                ? 'Hanya 1 periode tersedia (' . formatMonthLabel((int) $single['tahun'], (int) $single['bulan']) . ')'
                : 'Belum ada data periode pembanding',
        ];
    }

    $prev = $series[$count - 2];
    $curr = $series[$count - 1];
    $prevVal = (float) ($prev[$valueKey] ?? 0);
    $currVal = (float) ($curr[$valueKey] ?? 0);

    $pct = $prevVal > 0.0 ? round((($currVal - $prevVal) / $prevVal) * 100, 1) : ($currVal > 0.0 ? 100.0 : 0.0);
    $direction = $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat');

    return [
        'available' => true,
        'pct' => $pct,
        'direction' => $direction,
        'current_val' => $currVal,
        'prev_val' => $prevVal,
        'current_label' => formatMonthLabel((int) $curr['tahun'], (int) $curr['bulan']),
        'prev_label' => formatMonthLabel((int) $prev['tahun'], (int) $prev['bulan']),
        'note' => formatMonthLabel((int) $curr['tahun'], (int) $curr['bulan'])
            . ' vs '
            . formatMonthLabel((int) $prev['tahun'], (int) $prev['bulan']),
    ];
}

try {
    $pdo = getDbConnection();

    // Ambil parameter filter dari query string
    $periodeFilter = isset($_GET['periode']) ? trim((string) $_GET['periode']) : 'all';
    if (!in_array($periodeFilter, ['all', 'today', 'month', 'year'], true)) {
        $periodeFilter = 'all';
    }

    $tahunFilter = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int) $_GET['tahun'] : null;
    $bulanFilter = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int) $_GET['bulan'] : null;
    $tipeKamarFilter = isset($_GET['tipe_kamar']) ? trim((string) $_GET['tipe_kamar']) : '';
    $statusFilter = isset($_GET['status']) ? trim((string) $_GET['status']) : '';

    $todayDate = date('Y-m-d');
    if ($periodeFilter === 'today') {
        $tahunFilter = (int) date('Y');
        $bulanFilter = (int) date('n');
    } elseif ($periodeFilter === 'month') {
        $tahunFilter = $tahunFilter ?? (int) date('Y');
        $bulanFilter = $bulanFilter ?? (int) date('n');
    } elseif ($periodeFilter === 'year') {
        $tahunFilter = $tahunFilter ?? (int) date('Y');
        $bulanFilter = null;
    }

    // 1. Ambil opsi filter yang tersedia dari Views
    $yearsStmt = $pdo->query("
        SELECT DISTINCT tahun FROM (
            SELECT tahun FROM v_bi_pendapatan_per_tahun_bulan
            UNION
            SELECT tahun FROM v_bi_mutasi_per_tahun_bulan
            UNION
            SELECT YEAR(check_in) AS tahun FROM v_bi_reservasi_kamar
            UNION
            SELECT YEAR(tanggal_po) AS tahun FROM v_bi_pembelian
        ) AS y
        WHERE tahun IS NOT NULL
        ORDER BY tahun DESC
    ");
    $availableYears = array_map('intval', $yearsStmt->fetchAll(PDO::FETCH_COLUMN));

    $monthsStmt = $pdo->query("
        SELECT DISTINCT bulan FROM (
            SELECT bulan FROM v_bi_pendapatan_per_tahun_bulan
            UNION
            SELECT bulan FROM v_bi_mutasi_per_tahun_bulan
            UNION
            SELECT MONTH(check_in) AS bulan FROM v_bi_reservasi_kamar
            UNION
            SELECT MONTH(tanggal_po) AS bulan FROM v_bi_pembelian
        ) AS m
        WHERE bulan IS NOT NULL
        ORDER BY bulan ASC
    ");
    $availableMonths = array_map(static function ($m): array {
        $num = (int) $m;
        return ['value' => $num, 'label' => MONTH_NAMES_ID[$num] ?? (string) $num];
    }, $monthsStmt->fetchAll(PDO::FETCH_COLUMN));

    $roomTypesStmt = $pdo->query("
        SELECT DISTINCT nama_tipe FROM v_amenities_tipe_kamar
        UNION
        SELECT DISTINCT tipe_kamar AS nama_tipe FROM v_bi_pendapatan_per_tipe_kamar
        ORDER BY nama_tipe ASC
    ");
    $availableRoomTypes = $roomTypesStmt->fetchAll(PDO::FETCH_COLUMN);

    $statusesStmt = $pdo->query("
        SELECT status_reservasi FROM v_bi_reservasi_per_status
        ORDER BY FIELD(status_reservasi, 'Check-in', 'Check-out', 'Booking', 'Batal')
    ");
    $availableStatuses = $statusesStmt->fetchAll(PDO::FETCH_COLUMN);

    $hasReservasiDimFilter = ($periodeFilter === 'today' || $tahunFilter !== null || $bulanFilter !== null || $tipeKamarFilter !== '' || $statusFilter !== '');
    $hasPeriodFilter = ($periodeFilter === 'today' || $tahunFilter !== null || $bulanFilter !== null);

    // 2. Query Data Detail: v_bi_reservasi_kamar
    $resWhere = [];
    $resParams = [];
    if ($periodeFilter === 'today') {
        $resWhere[] = 'check_in = :today_res';
        $resParams[':today_res'] = $todayDate;
    } else {
        if ($tahunFilter !== null) {
            $resWhere[] = 'YEAR(check_in) = :tahun';
            $resParams[':tahun'] = $tahunFilter;
        }
        if ($bulanFilter !== null) {
            $resWhere[] = 'MONTH(check_in) = :bulan';
            $resParams[':bulan'] = $bulanFilter;
        }
    }
    if ($tipeKamarFilter !== '') {
        $resWhere[] = 'tipe_kamar = :tipe_kamar';
        $resParams[':tipe_kamar'] = $tipeKamarFilter;
    }
    if ($statusFilter !== '') {
        $resWhere[] = 'status_reservasi = :status';
        $resParams[':status'] = $statusFilter;
    }

    $resSql = 'SELECT * FROM v_bi_reservasi_kamar';
    if ($resWhere !== []) {
        $resSql .= ' WHERE ' . implode(' AND ', $resWhere);
    }
    $resSql .= ' ORDER BY check_in DESC, reservation_id DESC, room_no ASC';

    $stmtRes = $pdo->prepare($resSql);
    $stmtRes->execute($resParams);
    $reservasiKamarRows = $stmtRes->fetchAll();

    // 3. Query Tren Pendapatan Bulanan (v_bi_pendapatan_per_tahun_bulan atau agregasi terfilter dari v_bi_reservasi_kamar)
    if ($tipeKamarFilter === '' && $statusFilter === '' && !$hasPeriodFilter) {
        $pendapatanBulananRows = $pdo->query("
            SELECT tahun, bulan, total_reservasi, total_malam, total_pendapatan
            FROM v_bi_pendapatan_per_tahun_bulan
            ORDER BY tahun ASC, bulan ASC
        ")->fetchAll();
    } elseif ($tipeKamarFilter === '' && $statusFilter === '' && $periodeFilter !== 'today') {
        $pWhere = [];
        $pParams = [];
        if ($tahunFilter !== null) {
            $pWhere[] = 'tahun = :tahun';
            $pParams[':tahun'] = $tahunFilter;
        }
        if ($bulanFilter !== null) {
            $pWhere[] = 'bulan = :bulan';
            $pParams[':bulan'] = $bulanFilter;
        }
        $pSql = 'SELECT tahun, bulan, total_reservasi, total_malam, total_pendapatan FROM v_bi_pendapatan_per_tahun_bulan';
        if ($pWhere !== []) {
            $pSql .= ' WHERE ' . implode(' AND ', $pWhere);
        }
        $pSql .= ' ORDER BY tahun ASC, bulan ASC';
        $stmtP = $pdo->prepare($pSql);
        $stmtP->execute($pParams);
        $pendapatanBulananRows = $stmtP->fetchAll();
    } else {
        $aggWhere = $resWhere;
        if ($statusFilter === '') {
            $aggWhere[] = "status_reservasi != 'Batal'";
        }
        $aggSql = '
            SELECT
                YEAR(check_in) AS tahun,
                MONTH(check_in) AS bulan,
                COUNT(DISTINCT reservation_id) AS total_reservasi,
                COALESCE(SUM(lama_menginap), 0) AS total_malam,
                COALESCE(SUM(total_pendapatan_kamar), 0) AS total_pendapatan
            FROM v_bi_reservasi_kamar
        ';
        if ($aggWhere !== []) {
            $aggSql .= ' WHERE ' . implode(' AND ', $aggWhere);
        }
        $aggSql .= ' GROUP BY YEAR(check_in), MONTH(check_in) ORDER BY tahun ASC, bulan ASC';
        $stmtAgg = $pdo->prepare($aggSql);
        $stmtAgg->execute($resParams);
        $pendapatanBulananRows = $stmtAgg->fetchAll();
    }

    // Seri lengkap pendapatan bulanan dari v_bi_pendapatan_per_tahun_bulan untuk perhitungan MoM yang akurat
    $allPendapatanBulanan = $pdo->query("
        SELECT tahun, bulan, total_reservasi, total_malam, total_pendapatan
        FROM v_bi_pendapatan_per_tahun_bulan
        ORDER BY tahun ASC, bulan ASC
    ")->fetchAll();

    // 4. Query Pendapatan per Tipe Kamar (v_bi_pendapatan_per_tipe_kamar atau agregasi terfilter)
    if (!$hasReservasiDimFilter) {
        $pendapatanTipeRows = $pdo->query("
            SELECT tipe_kamar, jumlah_transaksi_kamar, total_malam_terjual, total_pendapatan
            FROM v_bi_pendapatan_per_tipe_kamar
            ORDER BY total_pendapatan DESC
        ")->fetchAll();
    } else {
        $tWhere = $resWhere;
        if ($statusFilter === '') {
            $tWhere[] = "status_reservasi != 'Batal'";
        }
        $tSql = '
            SELECT
                tipe_kamar,
                COUNT(*) AS jumlah_transaksi_kamar,
                COALESCE(SUM(lama_menginap), 0) AS total_malam_terjual,
                COALESCE(SUM(total_pendapatan_kamar), 0) AS total_pendapatan
            FROM v_bi_reservasi_kamar
        ';
        if ($tWhere !== []) {
            $tSql .= ' WHERE ' . implode(' AND ', $tWhere);
        }
        $tSql .= ' GROUP BY tipe_kamar ORDER BY total_pendapatan DESC';
        $stmtT = $pdo->prepare($tSql);
        $stmtT->execute($resParams);
        $pendapatanTipeRows = $stmtT->fetchAll();
    }

    // 5. Query Reservasi per Status (v_bi_reservasi_per_status atau agregasi terfilter)
    if (!$hasReservasiDimFilter) {
        $reservasiStatusRows = $pdo->query("
            SELECT status_reservasi, jumlah_reservasi, total_nilai_kamar
            FROM v_bi_reservasi_per_status
            ORDER BY FIELD(status_reservasi, 'Check-in', 'Check-out', 'Booking', 'Batal')
        ")->fetchAll();
    } else {
        $sSql = '
            SELECT
                status_reservasi,
                COUNT(DISTINCT reservation_id) AS jumlah_reservasi,
                COALESCE(SUM(total_pendapatan_kamar), 0) AS total_nilai_kamar
            FROM v_bi_reservasi_kamar
        ';
        if ($resWhere !== []) {
            $sSql .= ' WHERE ' . implode(' AND ', $resWhere);
        }
        $sSql .= " GROUP BY status_reservasi ORDER BY FIELD(status_reservasi, 'Check-in', 'Check-out', 'Booking', 'Batal')";
        $stmtS = $pdo->prepare($sSql);
        $stmtS->execute($resParams);
        $reservasiStatusRows = $stmtS->fetchAll();
    }

    // 6. Query Pengadaan & Pembelian (v_bi_pembelian, v_bi_pembelian_per_kategori, v_bi_pembelian_per_supplier)
    $poWhere = [];
    $poParams = [];
    if ($periodeFilter === 'today') {
        $poWhere[] = 'tanggal_po = :today_po';
        $poParams[':today_po'] = $todayDate;
    } else {
        if ($tahunFilter !== null) {
            $poWhere[] = 'YEAR(tanggal_po) = :tahun';
            $poParams[':tahun'] = $tahunFilter;
        }
        if ($bulanFilter !== null) {
            $poWhere[] = 'MONTH(tanggal_po) = :bulan';
            $poParams[':bulan'] = $bulanFilter;
        }
    }

    $poSql = 'SELECT * FROM v_bi_pembelian';
    if ($poWhere !== []) {
        $poSql .= ' WHERE ' . implode(' AND ', $poWhere);
    }
    $poSql .= ' ORDER BY tanggal_po DESC, po_id DESC, row_id ASC';
    $stmtPo = $pdo->prepare($poSql);
    $stmtPo->execute($poParams);
    $pembelianRows = $stmtPo->fetchAll();

    if (!$hasPeriodFilter) {
        $pembelianKategoriRows = $pdo->query("
            SELECT kategori_material, total_qty_dipesan, total_biaya
            FROM v_bi_pembelian_per_kategori
            ORDER BY total_biaya DESC
        ")->fetchAll();

        $pembelianSupplierRows = $pdo->query("
            SELECT nama_supplier, jumlah_po, total_belanja
            FROM v_bi_pembelian_per_supplier
            ORDER BY total_belanja DESC
        ")->fetchAll();
    } else {
        $pkSql = '
            SELECT
                kategori_material,
                COALESCE(SUM(qty), 0) AS total_qty_dipesan,
                COALESCE(SUM(total_nilai_pembelian), 0) AS total_biaya
            FROM v_bi_pembelian
        ';
        if ($poWhere !== []) {
            $pkSql .= ' WHERE ' . implode(' AND ', $poWhere);
        }
        $pkSql .= ' GROUP BY kategori_material ORDER BY total_biaya DESC';
        $stmtPk = $pdo->prepare($pkSql);
        $stmtPk->execute($poParams);
        $pembelianKategoriRows = $stmtPk->fetchAll();

        $psSql = '
            SELECT
                nama_supplier,
                COUNT(DISTINCT po_id) AS jumlah_po,
                COALESCE(SUM(total_nilai_pembelian), 0) AS total_belanja
            FROM v_bi_pembelian
        ';
        if ($poWhere !== []) {
            $psSql .= ' WHERE ' . implode(' AND ', $poWhere);
        }
        $psSql .= ' GROUP BY nama_supplier ORDER BY total_belanja DESC';
        $stmtPs = $pdo->prepare($psSql);
        $stmtPs->execute($poParams);
        $pembelianSupplierRows = $stmtPs->fetchAll();
    }

    // 7. Query Mutasi Stok (v_bi_mutasi_per_tahun_bulan)
    $mutWhere = [];
    $mutParams = [];
    if ($tahunFilter !== null) {
        $mutWhere[] = 'tahun = :tahun';
        $mutParams[':tahun'] = $tahunFilter;
    }
    if ($bulanFilter !== null) {
        $mutWhere[] = 'bulan = :bulan';
        $mutParams[':bulan'] = $bulanFilter;
    }
    $mutSql = 'SELECT * FROM v_bi_mutasi_per_tahun_bulan';
    if ($mutWhere !== []) {
        $mutSql .= ' WHERE ' . implode(' AND ', $mutWhere);
    }
    $mutSql .= ' ORDER BY tahun ASC, bulan ASC, kategori_material ASC, tipe_mutasi ASC';
    $stmtMut = $pdo->prepare($mutSql);
    $stmtMut->execute($mutParams);
    $mutasiRows = $stmtMut->fetchAll();

    // Seri bulanan total mutasi IN untuk MoM pembelian/stok masuk
    $allMutasiBulanan = $pdo->query("
        SELECT
            tahun,
            bulan,
            COALESCE(SUM(CASE WHEN tipe_mutasi = 'IN' THEN total_nilai_stok ELSE 0 END), 0) AS nilai_masuk,
            COALESCE(SUM(CASE WHEN tipe_mutasi = 'OUT' THEN total_nilai_stok ELSE 0 END), 0) AS nilai_keluar
        FROM v_bi_mutasi_per_tahun_bulan
        GROUP BY tahun, bulan
        ORDER BY tahun ASC, bulan ASC
    ")->fetchAll();

    // 8. Query Amenities per Tipe Kamar (v_amenities_tipe_kamar)
    $amWhere = [];
    $amParams = [];
    if ($tipeKamarFilter !== '') {
        $amWhere[] = 'nama_tipe = :nama_tipe';
        $amParams[':nama_tipe'] = $tipeKamarFilter;
    }
    $amSql = 'SELECT * FROM v_amenities_tipe_kamar';
    if ($amWhere !== []) {
        $amSql .= ' WHERE ' . implode(' AND ', $amWhere);
    }
    $amSql .= ' ORDER BY room_type_id ASC, material_id ASC';
    $stmtAm = $pdo->prepare($amSql);
    $stmtAm->execute($amParams);
    $amenitiesRows = $stmtAm->fetchAll();

    // Ambil peta lengkap amenities per tipe kamar untuk modal detail reservasi
    $allAmenitiesRows = $pdo->query('SELECT * FROM v_amenities_tipe_kamar ORDER BY room_type_id ASC, material_id ASC')->fetchAll();
    $amenitiesByType = [];
    foreach ($allAmenitiesRows as $aRow) {
        $typeName = (string) $aRow['nama_tipe'];
        if (!isset($amenitiesByType[$typeName])) {
            $amenitiesByType[$typeName] = [];
        }
        $amenitiesByType[$typeName][] = [
            'material_id' => (int) $aRow['material_id'],
            'material' => $aRow['material'],
            'satuan' => $aRow['satuan'],
            'qty_per_kamar_malam' => (float) $aRow['qty_per_kamar_malam'],
        ];
    }

    // 8b. Query Status Kesiapan Fisik Kamar Real-Time dari master rooms
    $roomReadinessRows = $pdo->query("
        SELECT
            rm.room_id,
            rm.room_no,
            rm.status_kamar,
            rt.nama_tipe,
            rt.tarif_dasar
        FROM rooms rm
        JOIN room_types rt ON rt.room_type_id = rm.room_type_id
        ORDER BY rm.room_no ASC
    ")->fetchAll();

    $readinessCounts = [
        'Tersedia' => 0,
        'Terisi' => 0,
        'Kotor' => 0,
        'Maintenance' => 0,
    ];
    $readinessRooms = array_map(static function (array $rm) use (&$readinessCounts): array {
        $status = (string) $rm['status_kamar'];
        if (isset($readinessCounts[$status])) {
            $readinessCounts[$status]++;
        }
        return [
            'room_id' => (int) $rm['room_id'],
            'room_no' => $rm['room_no'],
            'status_kamar' => $status,
            'nama_tipe' => $rm['nama_tipe'],
            'tarif_dasar' => (float) $rm['tarif_dasar'],
        ];
    }, $roomReadinessRows);

    // 8c. Ringkasan Aktivitas & Pemasukan Hari Ini (CURDATE real-time) + Keuangan, Invoice & Piutang
    $todayPayStmt = $pdo->query("
        SELECT
            COALESCE(SUM(jumlah_bayar), 0) AS pemasukan_hari_ini,
            COUNT(*) AS transaksi_masuk_hari_ini
        FROM invoice_payments
        WHERE tanggal_bayar = CURDATE()
    ");
    $todayPayRow = $todayPayStmt->fetch() ?: ['pemasukan_hari_ini' => 0, 'transaksi_masuk_hari_ini' => 0];

    $todayExpenseVal = (float) ($pdo->query("
        SELECT COALESCE(pengeluaran_po_harian, 0)
        FROM v_revisi_keuangan_harian
        WHERE tanggal = CURDATE()
        LIMIT 1
    ")->fetchColumn() ?: 0);

    $aktivitasHariIniRows = $pdo->query("
        SELECT *
        FROM v_revisi_aktivitas_harian
        WHERE is_checkin_hari_ini = 1
           OR is_checkout_hari_ini = 1
           OR is_booking_hari_ini = 1
        ORDER BY reservation_id DESC
    ")->fetchAll();

    $checkinHariIni = [];
    $checkoutHariIni = [];
    $bookingHariIni = [];
    foreach ($aktivitasHariIniRows as $actRow) {
        $item = [
            'reservation_id' => (int) $actRow['reservation_id'],
            'nama_tamu' => $actRow['nama_tamu'],
            'kontak' => $actRow['kontak'],
            'check_in' => $actRow['check_in'],
            'check_out' => $actRow['check_out'],
            'status_reservasi' => $actRow['status_reservasi'],
            'status_checkout_hari_ini' => $actRow['status_checkout_hari_ini'],
            'no_kamar' => $actRow['no_kamar'] ?: '-',
            'invoice_id' => $actRow['invoice_id'] !== null ? (int) $actRow['invoice_id'] : null,
            'status_bayar' => $actRow['status_bayar'],
            'total_tagihan' => (float) $actRow['total_tagihan'],
            'total_dibayar' => (float) $actRow['total_dibayar'],
            'sisa_piutang' => (float) $actRow['sisa_piutang'],
        ];
        if ((int) $actRow['is_checkin_hari_ini'] === 1) {
            $checkinHariIni[] = $item;
        }
        if ((int) $actRow['is_checkout_hari_ini'] === 1) {
            $checkoutHariIni[] = $item;
        }
        if ((int) $actRow['is_booking_hari_ini'] === 1) {
            $bookingHariIni[] = $item;
        }
    }

    // Query Keuangan Harian (terfilter sesuai periode aktif)
    $khWhere = [];
    $khParams = [];
    $payWhere = [];
    $payParams = [];
    $invWhere = [];
    $invParams = [];
    if ($periodeFilter === 'today') {
        $khWhere[] = 'tanggal = :today_kh';
        $khParams[':today_kh'] = $todayDate;
        $payWhere[] = 'p.tanggal_bayar = :today_pay';
        $payParams[':today_pay'] = $todayDate;
        $invWhere[] = 'check_in = :today_inv';
        $invParams[':today_inv'] = $todayDate;
    } else {
        if ($tahunFilter !== null) {
            $khWhere[] = 'tahun = :tahun';
            $khParams[':tahun'] = $tahunFilter;
            $payWhere[] = 'YEAR(p.tanggal_bayar) = :tahun';
            $payParams[':tahun'] = $tahunFilter;
            $invWhere[] = 'YEAR(check_in) = :tahun';
            $invParams[':tahun'] = $tahunFilter;
        }
        if ($bulanFilter !== null) {
            $khWhere[] = 'bulan = :bulan';
            $khParams[':bulan'] = $bulanFilter;
            $payWhere[] = 'MONTH(p.tanggal_bayar) = :bulan';
            $payParams[':bulan'] = $bulanFilter;
            $invWhere[] = 'MONTH(check_in) = :bulan';
            $invParams[':bulan'] = $bulanFilter;
        }
    }

    $khSql = 'SELECT * FROM v_revisi_keuangan_harian';
    if ($khWhere !== []) {
        $khSql .= ' WHERE ' . implode(' AND ', $khWhere);
    }
    $khSql .= ' ORDER BY tanggal DESC';
    $stmtKh = $pdo->prepare($khSql);
    $stmtKh->execute($khParams);
    $keuanganHarianRows = array_map(static fn(array $r): array => [
        'tanggal' => $r['tanggal'],
        'tahun' => (int) $r['tahun'],
        'bulan' => (int) $r['bulan'],
        'jumlah_transaksi_masuk' => (int) $r['jumlah_transaksi_masuk'],
        'pemasukan_harian' => (float) $r['pemasukan_harian'],
        'jumlah_po_harian' => (int) $r['jumlah_po_harian'],
        'pengeluaran_po_harian' => (float) $r['pengeluaran_po_harian'],
        'selisih_kas_harian' => (float) $r['selisih_kas_harian'],
    ], $stmtKh->fetchAll());

    $totalPemasukanKeuangan = 0.0;
    $totalPengeluaranKeuangan = 0.0;
    foreach ($keuanganHarianRows as $khRow) {
        $totalPemasukanKeuangan += $khRow['pemasukan_harian'];
        $totalPengeluaranKeuangan += $khRow['pengeluaran_po_harian'];
    }

    $paySql = "
        SELECT
            p.payment_id,
            p.invoice_id,
            p.reservation_id,
            p.tanggal_bayar,
            p.jumlah_bayar,
            p.metode_bayar,
            p.keterangan,
            g.nama AS nama_tamu,
            i.status_bayar
        FROM invoice_payments p
        JOIN reservations r ON r.reservation_id = p.reservation_id
        JOIN guests g ON g.guest_id = r.guest_id
        JOIN invoices i ON i.invoice_id = p.invoice_id
    ";
    if ($payWhere !== []) {
        $paySql .= ' WHERE ' . implode(' AND ', $payWhere);
    }
    $paySql .= ' ORDER BY p.tanggal_bayar DESC, p.payment_id DESC LIMIT 50';
    $stmtPayList = $pdo->prepare($paySql);
    $stmtPayList->execute($payParams);
    $pembayaranRows = array_map(static fn(array $r): array => [
        'payment_id' => (int) $r['payment_id'],
        'invoice_id' => (int) $r['invoice_id'],
        'reservation_id' => (int) $r['reservation_id'],
        'tanggal_bayar' => $r['tanggal_bayar'],
        'jumlah_bayar' => (float) $r['jumlah_bayar'],
        'metode_bayar' => $r['metode_bayar'],
        'keterangan' => $r['keterangan'],
        'nama_tamu' => $r['nama_tamu'],
        'status_bayar' => $r['status_bayar'],
    ], $stmtPayList->fetchAll());

    $piutangRows = array_map(static fn(array $r): array => [
        'invoice_id' => (int) $r['invoice_id'],
        'reservation_id' => (int) $r['reservation_id'],
        'status_reservasi' => $r['status_reservasi'],
        'check_in' => $r['check_in'],
        'check_out' => $r['check_out'],
        'guest_id' => (int) $r['guest_id'],
        'nama_tamu' => $r['nama_tamu'],
        'kontak' => $r['kontak'],
        'no_kamar' => $r['no_kamar'] ?: '-',
        'invoice_status' => $r['invoice_status'],
        'sisa_tagihan' => (float) $r['sisa_tagihan'],
        'total_invoice' => (float) $r['total_invoice'],
        'total_dibayar' => (float) $r['total_dibayar'],
        'status_bayar' => $r['status_bayar'],
        'is_lewat_jadwal_checkout' => (int) $r['is_lewat_jadwal_checkout'],
        'kategori_piutang' => $r['kategori_piutang'],
    ], $pdo->query('SELECT * FROM v_revisi_piutang_checkout ORDER BY check_out DESC, invoice_id DESC')->fetchAll());

    $totalPiutangCheckout = 0.0;
    $countPiutangCheckout = 0;
    $totalSemuaPiutang = 0.0;
    foreach ($piutangRows as $pRow) {
        $totalSemuaPiutang += $pRow['sisa_tagihan'];
        if (in_array($pRow['kategori_piutang'], ['Piutang Check-out', 'Lewat Jadwal Check-out'], true)) {
            $totalPiutangCheckout += $pRow['sisa_tagihan'];
            $countPiutangCheckout++;
        }
    }

    $invSql = 'SELECT * FROM v_revisi_invoice_detail';
    if ($invWhere !== []) {
        $invSql .= ' WHERE ' . implode(' AND ', $invWhere);
    }
    $invSql .= ' ORDER BY invoice_id DESC';
    $stmtInvList = $pdo->prepare($invSql);
    $stmtInvList->execute($invParams);
    $invoiceRows = array_map(static fn(array $r): array => [
        'invoice_id' => (int) $r['invoice_id'],
        'reservation_id' => (int) $r['reservation_id'],
        'status_reservasi' => $r['status_reservasi'],
        'check_in' => $r['check_in'],
        'check_out' => $r['check_out'],
        'lama_menginap' => (int) $r['lama_menginap'],
        'nama_tamu' => $r['nama_tamu'],
        'kontak' => $r['kontak'],
        'no_kamar' => $r['no_kamar'],
        'tipe_kamar' => $r['tipe_kamar'],
        'total_kamar' => (float) $r['total_kamar'],
        'total_folio' => (float) $r['total_folio'],
        'total_tagihan' => (float) $r['total_tagihan'],
        'total_dibayar' => (float) $r['total_dibayar'],
        'sisa_tagihan' => (float) $r['sisa_tagihan'],
        'invoice_status' => $r['invoice_status'],
        'status_bayar' => $r['status_bayar'],
    ], $stmtInvList->fetchAll());

    $stokMenipisRows = $pdo->query('SELECT * FROM v_stok_menipis ORDER BY kurang DESC, nama ASC')->fetchAll();
    $smartAlertSummary = $pdo->query('SELECT * FROM v_revisi_smart_alert LIMIT 1')->fetch() ?: [];

    // 9. Hitung KPI Utama & Indikator MoM
    $totalPendapatan = 0.0;
    $totalMalam = 0;
    $totalReservasiAktif = 0;
    foreach ($pendapatanBulananRows as $row) {
        $totalPendapatan += (float) $row['total_pendapatan'];
        $totalMalam += (int) $row['total_malam'];
        $totalReservasiAktif += (int) $row['total_reservasi'];
    }

    $statusCounts = [
        'Booking' => 0,
        'Check-in' => 0,
        'Check-out' => 0,
        'Batal' => 0,
    ];
    $totalReservasiSemua = 0;
    foreach ($reservasiStatusRows as $sRow) {
        $st = (string) $sRow['status_reservasi'];
        $cnt = (int) $sRow['jumlah_reservasi'];
        $statusCounts[$st] = ($statusCounts[$st] ?? 0) + $cnt;
        $totalReservasiSemua += $cnt;
    }

    $selesaiCount = ($statusCounts['Check-in'] ?? 0) + ($statusCounts['Check-out'] ?? 0);
    $tingkatPenyelesaian = $totalReservasiSemua > 0
        ? round(($selesaiCount / $totalReservasiSemua) * 100, 1)
        : 0.0;
    $tingkatPembatalan = $totalReservasiSemua > 0
        ? round((($statusCounts['Batal'] ?? 0) / $totalReservasiSemua) * 100, 1)
        : 0.0;

    $avgNilaiReservasi = $totalReservasiAktif > 0
        ? round($totalPendapatan / $totalReservasiAktif, 0)
        : 0.0;

    $totalPembelian = 0.0;
    $distinctPos = [];
    $pendingPos = [];
    foreach ($pembelianRows as $poRow) {
        $totalPembelian += (float) $poRow['total_nilai_pembelian'];
        $poId = (int) $poRow['po_id'];
        $distinctPos[$poId] = true;
        if (in_array($poRow['status_po'], ['Draft', 'Dikirim', 'Diterima Sebagian'], true)) {
            $pendingPos[$poId] = [
                'po_id' => $poId,
                'status_po' => $poRow['status_po'],
                'nama_supplier' => $poRow['nama_supplier'],
                'estimasi_kirim' => $poRow['estimasi_kirim'],
            ];
        }
    }

    $totalMutasiMasukNilai = 0.0;
    $totalMutasiKeluarNilai = 0.0;
    $totalMutasiMasukQty = 0.0;
    $totalMutasiKeluarQty = 0.0;
    $mutasiByKategori = [];
    foreach ($mutasiRows as $mRow) {
        $kat = (string) $mRow['kategori_material'];
        if (!isset($mutasiByKategori[$kat])) {
            $mutasiByKategori[$kat] = [
                'kategori_material' => $kat,
                'in_qty' => 0.0,
                'out_qty' => 0.0,
                'in_nilai' => 0.0,
                'out_nilai' => 0.0,
            ];
        }
        $qty = (float) $mRow['total_qty'];
        $val = (float) $mRow['total_nilai_stok'];
        if ($mRow['tipe_mutasi'] === 'IN') {
            $mutasiByKategori[$kat]['in_qty'] += $qty;
            $mutasiByKategori[$kat]['in_nilai'] += $val;
            $totalMutasiMasukQty += $qty;
            $totalMutasiMasukNilai += $val;
        } else {
            $mutasiByKategori[$kat]['out_qty'] += $qty;
            $mutasiByKategori[$kat]['out_nilai'] += $val;
            $totalMutasiKeluarQty += $qty;
            $totalMutasiKeluarNilai += $val;
        }
    }

    // Hitung pertumbuhan MoM
    // Jika bulan dipilih, bandingkan bulan terpilih dengan bulan sebelumnya di seri lengkap
    $revSeriesForMom = $allPendapatanBulanan;
    if ($bulanFilter !== null) {
        $targetYear = $tahunFilter ?? (!empty($allPendapatanBulanan) ? (int) end($allPendapatanBulanan)['tahun'] : null);
        $filteredUpToTarget = [];
        foreach ($allPendapatanBulanan as $item) {
            if ($targetYear !== null && ((int) $item['tahun'] < $targetYear || ((int) $item['tahun'] === $targetYear && (int) $item['bulan'] <= $bulanFilter))) {
                $filteredUpToTarget[] = $item;
            }
        }
        $revSeriesForMom = $filteredUpToTarget;
    }
    $pendapatanMom = calculateMomGrowth($revSeriesForMom, 'total_pendapatan');
    $pembelianMom = calculateMomGrowth($allMutasiBulanan, 'nilai_masuk');

    // Format grafik pendapatan bulanan
    $chartPendapatanBulanan = array_map(static function (array $r): array {
        $th = (int) $r['tahun'];
        $bl = (int) $r['bulan'];
        return [
            'tahun' => $th,
            'bulan' => $bl,
            'label' => formatMonthLabel($th, $bl),
            'total_reservasi' => (int) $r['total_reservasi'],
            'total_malam' => (int) $r['total_malam'],
            'total_pendapatan' => (float) $r['total_pendapatan'],
        ];
    }, $pendapatanBulananRows);

    // 10. Smart Alerts & Anomaly Insights Otomatis (prioritaskan operasional harian, piutang, stok menipis, housekeeping)
    $alerts = [];

    $checkoutBelumLunasToday = (int) ($smartAlertSummary['alert_checkout_belum_lunas_hari_ini'] ?? 0);
    $menungguCheckoutToday = (int) ($smartAlertSummary['alert_menunggu_checkout_hari_ini'] ?? 0);
    $checkinTodayCount = (int) ($smartAlertSummary['alert_checkin_hari_ini'] ?? 0);
    $piutangCheckoutCount = (int) ($smartAlertSummary['alert_piutang_checkout'] ?? 0);
    $piutangCheckoutTotal = (float) ($smartAlertSummary['total_nominal_piutang_checkout'] ?? 0);
    $stokMenipisCount = (int) ($smartAlertSummary['alert_stok_menipis'] ?? 0);
    $kamarHkCount = (int) ($smartAlertSummary['alert_kamar_housekeeping'] ?? 0);

    if ($checkoutBelumLunasToday > 0) {
        $alerts[] = [
            'id' => 'checkout-unpaid-today',
            'severity' => 'warning',
            'category' => 'Piutang Check-Out Hari Ini',
            'title' => "$checkoutBelumLunasToday Tamu Check-Out Hari Ini Belum Lunas",
            'message' => 'Segera lakukan penagihan atau catat pelunasan invoice sebelum tamu meninggalkan homestay.',
            'action_label' => 'Kelola Piutang',
            'action_type' => 'tab',
            'action_target' => 'keuangan',
        ];
    }

    if ($piutangCheckoutCount > 0) {
        $alerts[] = [
            'id' => 'piutang-checkout',
            'severity' => 'warning',
            'category' => 'Piutang Check-Out',
            'title' => sprintf('%d Invoice Piutang Check-Out (Rp %s)', $piutangCheckoutCount, number_format($piutangCheckoutTotal, 0, ',', '.')),
            'message' => 'Terdapat tamu berstatus Check-out atau lewat jadwal check-out dengan sisa tagihan belum lunas.',
            'action_label' => 'Lunasi di Keuangan',
            'action_type' => 'tab',
            'action_target' => 'keuangan',
        ];
    }

    if ($checkinTodayCount > 0 || $menungguCheckoutToday > 0) {
        $partsToday = [];
        if ($checkinTodayCount > 0) {
            $partsToday[] = "$checkinTodayCount tamu jadwal Check-In hari ini";
        }
        if ($menungguCheckoutToday > 0) {
            $partsToday[] = "$menungguCheckoutToday tamu menunggu Check-Out hari ini";
        }
        $alerts[] = [
            'id' => 'daily-guest-ops',
            'severity' => 'info',
            'category' => 'Operasional Hari Ini',
            'title' => 'Aktivitas Tamu Hari Ini',
            'message' => ucfirst(implode(' dan ', $partsToday)) . '.',
            'action_label' => 'Buka Booking Kamar',
            'action_type' => 'href',
            'action_target' => 'booking_erp.php',
        ];
    }

    if ($stokMenipisCount > 0) {
        $sampleItems = array_map(
            static fn(array $s): string => sprintf('%s (%s %s)', $s['nama'], number_format((float) $s['qty_on_hand'], 0, ',', '.'), $s['satuan']),
            array_slice($stokMenipisRows, 0, 3)
        );
        $alerts[] = [
            'id' => 'low-stock',
            'severity' => 'warning',
            'category' => 'Stok Menipis',
            'title' => "$stokMenipisCount Material di Bawah Safety Stock",
            'message' => 'Segera buat Purchase Order untuk: ' . implode(', ', $sampleItems) . ($stokMenipisCount > 3 ? ', dll.' : '.'),
            'action_label' => 'Lihat Pengadaan & Stok',
            'action_type' => 'tab',
            'action_target' => 'pengadaan',
        ];
    }

    if ($kamarHkCount > 0) {
        $attnRoomsList = [];
        foreach ($readinessRooms as $rm) {
            if (in_array($rm['status_kamar'], ['Kotor', 'Maintenance'], true)) {
                $attnRoomsList[] = $rm['room_no'] . ' (' . $rm['status_kamar'] . ')';
            }
        }
        $alerts[] = [
            'id' => 'housekeeping-attention',
            'severity' => 'info',
            'category' => 'Housekeeping',
            'title' => "$kamarHkCount Kamar Perlu Kesiapan Fisik",
            'message' => 'Kamar berstatus Kotor / Perbaikan: ' . implode(', ', $attnRoomsList) . '.',
            'action_label' => 'Kelola Status Kamar',
            'action_type' => 'href',
            'action_target' => 'booking_erp.php#housekeeping-section',
        ];
    }

    if (!empty($pendapatanTipeRows)) {
        $topType = $pendapatanTipeRows[0];
        $topTypeRev = (float) $topType['total_pendapatan'];
        $sharePct = $totalPendapatan > 0 ? round(($topTypeRev / $totalPendapatan) * 100, 1) : 0.0;
        $alerts[] = [
            'id' => 'top-room-type',
            'severity' => 'success',
            'category' => 'Performa Kamar',
            'title' => 'Top Performer: Tipe ' . $topType['tipe_kamar'],
            'message' => sprintf(
                'Menghasilkan Rp %s (%s%% dari total pendapatan, %d malam terjual).',
                number_format($topTypeRev, 0, ',', '.'),
                number_format($sharePct, 1, ',', '.'),
                (int) $topType['total_malam_terjual']
            ),
            'action_label' => 'Analisis Okupansi',
            'action_type' => 'tab',
            'action_target' => 'pendapatan',
        ];
    }

    sendJsonResponse([
        'status' => 'ok',
        'meta' => [
            'database' => DB_NAME,
            'source_type' => 'SQL Views (BI + Revisi Operasional)',
            'generated_at' => date('c'),
            'last_updated_time' => date('H:i:s'),
            'today_date' => $todayDate,
            'filters_applied' => [
                'periode' => $periodeFilter,
                'tahun' => $tahunFilter,
                'bulan' => $bulanFilter,
                'tipe_kamar' => $tipeKamarFilter !== '' ? $tipeKamarFilter : null,
                'status' => $statusFilter !== '' ? $statusFilter : null,
            ],
            'available_filters' => [
                'tahun' => $availableYears,
                'bulan' => $availableMonths,
                'tipe_kamar' => $availableRoomTypes,
                'status' => $availableStatuses,
            ],
        ],
        'today_summary' => [
            'tanggal' => $todayDate,
            'pemasukan_hari_ini' => (float) $todayPayRow['pemasukan_hari_ini'],
            'transaksi_masuk_hari_ini' => (int) $todayPayRow['transaksi_masuk_hari_ini'],
            'pengeluaran_hari_ini' => $todayExpenseVal,
            'checkin_hari_ini' => $checkinHariIni,
            'checkout_hari_ini' => $checkoutHariIni,
            'booking_hari_ini' => $bookingHariIni,
        ],
        'finance' => [
            'summary' => [
                'total_pemasukan' => $totalPemasukanKeuangan,
                'total_pengeluaran_po' => $totalPengeluaranKeuangan,
                'selisih_kas' => $totalPemasukanKeuangan - $totalPengeluaranKeuangan,
                'total_piutang_checkout' => $totalPiutangCheckout,
                'jumlah_piutang_checkout' => $countPiutangCheckout,
                'total_semua_piutang' => $totalSemuaPiutang,
                'jumlah_semua_piutang' => count($piutangRows),
            ],
            'keuangan_harian' => $keuanganHarianRows,
            'pembayaran_terbaru' => $pembayaranRows,
            'piutang_checkout' => $piutangRows,
            'invoices' => $invoiceRows,
        ],
        'kpi' => [
            'total_pendapatan' => $totalPendapatan,
            'total_malam' => $totalMalam,
            'total_reservasi' => $totalReservasiAktif,
            'total_reservasi_semua' => $totalReservasiSemua,
            'tingkat_penyelesaian' => $tingkatPenyelesaian,
            'selesai_count' => $selesaiCount,
            'tingkat_pembatalan' => $tingkatPembatalan,
            'batal_count' => $statusCounts['Batal'] ?? 0,
            'avg_nilai_reservasi' => $avgNilaiReservasi,
            'total_pembelian' => $totalPembelian,
            'total_po' => count($distinctPos),
            'total_mutasi_masuk_nilai' => $totalMutasiMasukNilai,
            'total_mutasi_keluar_nilai' => $totalMutasiKeluarNilai,
            'total_mutasi_masuk_qty' => $totalMutasiMasukQty,
            'total_mutasi_keluar_qty' => $totalMutasiKeluarQty,
            'growth' => [
                'pendapatan_mom' => $pendapatanMom,
                'pembelian_mom' => $pembelianMom,
            ],
        ],
        'charts' => [
            'pendapatan_bulanan' => $chartPendapatanBulanan,
            'pendapatan_tipe_kamar' => array_map(static fn(array $r): array => [
                'tipe_kamar' => $r['tipe_kamar'],
                'jumlah_transaksi_kamar' => (int) $r['jumlah_transaksi_kamar'],
                'total_malam_terjual' => (int) $r['total_malam_terjual'],
                'total_pendapatan' => (float) $r['total_pendapatan'],
            ], $pendapatanTipeRows),
            'reservasi_per_status' => array_map(static fn(array $r): array => [
                'status_reservasi' => $r['status_reservasi'],
                'jumlah_reservasi' => (int) $r['jumlah_reservasi'],
                'total_nilai_kamar' => (float) $r['total_nilai_kamar'],
            ], $reservasiStatusRows),
            'pembelian_per_kategori' => array_map(static fn(array $r): array => [
                'kategori_material' => $r['kategori_material'],
                'total_qty_dipesan' => (float) $r['total_qty_dipesan'],
                'total_biaya' => (float) $r['total_biaya'],
            ], $pembelianKategoriRows),
            'pembelian_per_supplier' => array_map(static fn(array $r): array => [
                'nama_supplier' => $r['nama_supplier'],
                'jumlah_po' => (int) $r['jumlah_po'],
                'total_belanja' => (float) $r['total_belanja'],
            ], $pembelianSupplierRows),
            'mutasi_stok_kategori' => array_values($mutasiByKategori),
        ],
        'alerts' => $alerts,
        'room_readiness' => [
            'total_rooms' => count($readinessRooms),
            'counts' => $readinessCounts,
            'rooms' => $readinessRooms,
        ],
        'tables' => [
            'reservasi_kamar' => $reservasiKamarRows,
            'pembelian' => $pembelianRows,
            'amenities_tipe_kamar' => $amenitiesRows,
            'amenities_by_type' => $amenitiesByType,
        ],
    ]);
} catch (PDOException $e) {
    sendJsonResponse([
        'status' => 'error',
        'error_type' => 'database_connection',
        'message' => 'Gagal terhubung ke MySQL XAMPP (' . DB_NAME . '). Pastikan layanan MySQL di XAMPP Control Panel sudah berjalan dan 9 SQL Views tersedia.',
        'detail' => $e->getMessage(),
    ], 503);
} catch (Throwable $e) {
    sendJsonResponse([
        'status' => 'error',
        'error_type' => 'server_error',
        'message' => 'Terjadi kesalahan saat memproses data BI.',
        'detail' => $e->getMessage(),
    ], 500);
}
