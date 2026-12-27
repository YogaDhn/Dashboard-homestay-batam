<?php
declare(strict_types=1);

/**
 * Konfigurasi koneksi PDO ke database MySQL XAMPP (erp_homestay_batam_simple).
 * Seluruh query analitik pada aplikasi ini hanya membaca dari 9 SQL Views resmi.
 */

const DB_HOST = '127.0.0.1';
const DB_PORT = '3306';
const DB_NAME = 'erp_homestay_batam_simple';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';

/**
 * Daftar 9 SQL Views yang diizinkan untuk seluruh query BI.
 */
const ALLOWED_BI_VIEWS = [
    'v_amenities_tipe_kamar',
    'v_bi_mutasi_per_tahun_bulan',
    'v_bi_pembelian',
    'v_bi_pembelian_per_kategori',
    'v_bi_pembelian_per_supplier',
    'v_bi_pendapatan_per_tahun_bulan',
    'v_bi_pendapatan_per_tipe_kamar',
    'v_bi_reservasi_kamar',
    'v_bi_reservasi_per_status',
    'v_revisi_aktivitas_harian',
    'v_revisi_keuangan_harian',
    'v_revisi_piutang_checkout',
    'v_revisi_invoice_detail',
    'v_revisi_smart_alert',
    'v_stok_menipis',
];

/**
 * Membuat instance PDO dengan ERRMODE_EXCEPTION, FETCH_ASSOC, dan emulated prepares nonaktif.
 *
 * @throws PDOException jika layanan MySQL XAMPP belum aktif atau database tidak ditemukan.
 */
function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}

/**
 * Helper aman untuk mengembalikan respons JSON dan menghentikan eksekusi.
 */
function sendJsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
