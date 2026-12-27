<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$authUser = requireApiLogin();

date_default_timezone_set('Asia/Jakarta');

$dataset = isset($_GET['dataset']) ? trim((string) $_GET['dataset']) : 'reservasi';
$periodeFilter = isset($_GET['periode']) ? trim((string) $_GET['periode']) : 'all';
$tahunFilter = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int) $_GET['tahun'] : null;
$bulanFilter = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int) $_GET['bulan'] : null;
$tipeKamarFilter = isset($_GET['tipe_kamar']) ? trim((string) $_GET['tipe_kamar']) : '';
$statusFilter = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$searchFilter = isset($_GET['search']) ? trim((string) $_GET['search']) : '';

$todayDate = date('Y-m-d');
$allowedDatasets = ['reservasi', 'pembelian', 'amenities', 'ringkasan', 'keuangan_harian'];
if (!in_array($dataset, $allowedDatasets, true)) {
    $dataset = 'reservasi';
}

try {
    $pdo = getDbConnection();
    $rows = [];
    $headers = [];
    $filenamePrefix = 'erp_homestay_batam_' . $dataset;

    if ($dataset === 'reservasi') {
        $where = [];
        $params = [];
        if ($periodeFilter === 'today') {
            $where[] = 'check_in = :today_res';
            $params[':today_res'] = $todayDate;
        } else {
            if ($tahunFilter !== null) {
                $where[] = 'YEAR(check_in) = :tahun';
                $params[':tahun'] = $tahunFilter;
            }
            if ($bulanFilter !== null) {
                $where[] = 'MONTH(check_in) = :bulan';
                $params[':bulan'] = $bulanFilter;
            }
        }
        if ($tipeKamarFilter !== '') {
            $where[] = 'tipe_kamar = :tipe_kamar';
            $params[':tipe_kamar'] = $tipeKamarFilter;
        }
        if ($statusFilter !== '') {
            $where[] = 'status_reservasi = :status';
            $params[':status'] = $statusFilter;
        }
        if ($searchFilter !== '') {
            $where[] = '(nama_tamu LIKE :q1 OR room_no LIKE :q2 OR tipe_kamar LIKE :q3 OR status_reservasi LIKE :q4)';
            $q = '%' . $searchFilter . '%';
            $params[':q1'] = $q;
            $params[':q2'] = $q;
            $params[':q3'] = $q;
            $params[':q4'] = $q;
        }

        $sql = 'SELECT reservation_id, check_in, check_out, lama_menginap, status_reservasi, nama_tamu, no_identitas, kontak, room_no, status_kamar, tipe_kamar, kapasitas, tarif_per_malam, total_pendapatan_kamar FROM v_bi_reservasi_kamar';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY check_in DESC, reservation_id DESC, room_no ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $headers = [
            'ID Reservasi', 'Check-in', 'Check-out', 'Lama Menginap (Malam)',
            'Status Reservasi', 'Nama Tamu', 'No Identitas', 'Kontak',
            'No Kamar', 'Status Kamar', 'Tipe Kamar', 'Kapasitas',
            'Tarif per Malam (Rp)', 'Total Pendapatan Kamar (Rp)',
        ];
    } elseif ($dataset === 'pembelian') {
        $where = [];
        $params = [];
        if ($tahunFilter !== null) {
            $where[] = 'YEAR(tanggal_po) = :tahun';
            $params[':tahun'] = $tahunFilter;
        }
        if ($bulanFilter !== null) {
            $where[] = 'MONTH(tanggal_po) = :bulan';
            $params[':bulan'] = $bulanFilter;
        }
        if ($searchFilter !== '') {
            $where[] = '(nama_supplier LIKE :q1 OR nama_material LIKE :q2 OR kategori_material LIKE :q3 OR status_po LIKE :q4)';
            $q = '%' . $searchFilter . '%';
            $params[':q1'] = $q;
            $params[':q2'] = $q;
            $params[':q3'] = $q;
            $params[':q4'] = $q;
        }

        $sql = 'SELECT po_id, tanggal_po, estimasi_kirim, lead_time_hari, status_po, nama_supplier, nama_material, kategori_material, satuan, harga_satuan, qty, total_nilai_pembelian FROM v_bi_pembelian';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY tanggal_po DESC, po_id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $headers = [
            'ID PO', 'Tanggal PO', 'Estimasi Kirim', 'Lead Time (Hari)',
            'Status PO', 'Nama Supplier', 'Nama Material', 'Kategori Material',
            'Satuan', 'Harga Satuan (Rp)', 'Qty', 'Total Nilai Pembelian (Rp)',
        ];
    } elseif ($dataset === 'amenities') {
        $where = [];
        $params = [];
        if ($tipeKamarFilter !== '') {
            $where[] = 'nama_tipe = :nama_tipe';
            $params[':nama_tipe'] = $tipeKamarFilter;
        }
        if ($searchFilter !== '') {
            $where[] = '(nama_tipe LIKE :q1 OR material LIKE :q2 OR satuan LIKE :q3)';
            $q = '%' . $searchFilter . '%';
            $params[':q1'] = $q;
            $params[':q2'] = $q;
            $params[':q3'] = $q;
        }

        $sql = 'SELECT room_type_id, nama_tipe, material_id, material, satuan, qty_per_kamar_malam FROM v_amenities_tipe_kamar';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY room_type_id ASC, material_id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $headers = [
            'ID Tipe Kamar', 'Tipe Kamar', 'ID Material', 'Nama Material',
            'Satuan', 'Kebutuhan per Kamar per Malam',
        ];
    } elseif ($dataset === 'keuangan_harian') {
        $where = [];
        $params = [];
        if ($periodeFilter === 'today') {
            $where[] = 'tanggal = :today_kh';
            $params[':today_kh'] = $todayDate;
        } else {
            if ($tahunFilter !== null) {
                $where[] = 'tahun = :tahun';
                $params[':tahun'] = $tahunFilter;
            }
            if ($bulanFilter !== null) {
                $where[] = 'bulan = :bulan';
                $params[':bulan'] = $bulanFilter;
            }
        }
        $sql = 'SELECT tanggal, jumlah_transaksi_masuk, pemasukan_harian, jumlah_po_harian, pengeluaran_po_harian, selisih_kas_harian FROM v_revisi_keuangan_harian';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY tanggal DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $headers = [
            'Tanggal', 'Transaksi Masuk', 'Pemasukan Harian (Rp)',
            'Jumlah PO', 'Pengeluaran PO Harian (Rp)', 'Selisih Kas Harian (Rp)',
        ];
    } else {
        // Ringkasan eksekutif bulanan dari v_bi_pendapatan_per_tahun_bulan
        $where = [];
        $params = [];
        if ($tahunFilter !== null) {
            $where[] = 'tahun = :tahun';
            $params[':tahun'] = $tahunFilter;
        }
        if ($bulanFilter !== null) {
            $where[] = 'bulan = :bulan';
            $params[':bulan'] = $bulanFilter;
        }
        $sql = 'SELECT tahun, bulan, total_reservasi, total_malam, total_pendapatan FROM v_bi_pendapatan_per_tahun_bulan';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY tahun ASC, bulan ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $headers = [
            'Tahun', 'Bulan', 'Total Reservasi Aktif', 'Total Malam Terjual', 'Total Pendapatan (Rp)',
        ];
    }

    $filename = sprintf('%s_%s.csv', $filenamePrefix, date('Ymd_His'));

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'wb');
    if ($output === false) {
        throw new RuntimeException('Gagal membuka stream output CSV.');
    }

    // UTF-8 BOM agar Excel di Windows membaca karakter dengan benar
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, $headers);

    foreach ($rows as $row) {
        fputcsv($output, array_values($row));
    }

    fclose($output);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'error',
        'message' => 'Gagal mengekspor laporan CSV: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
