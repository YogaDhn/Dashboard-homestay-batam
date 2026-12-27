-- ============================================================================
-- Update Database Revisi ERP Homestay Batam
-- Kompatibel untuk import di lokal (erp_homestay_batam_simple) dan cPanel (primaka1_erp_homestay)
-- Aturan keamanan cPanel: TANPA DEFINER, selalu gunakan SQL SECURITY INVOKER.
-- ============================================================================

-- 1. Tabel Pembayaran Invoice (Pencatatan tanggal bayar aktual untuk Laporan Harian)
CREATE TABLE IF NOT EXISTS `invoice_payments` (
  `payment_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` int(10) unsigned NOT NULL,
  `reservation_id` int(10) unsigned NOT NULL,
  `tanggal_bayar` date NOT NULL,
  `jumlah_bayar` decimal(15,2) NOT NULL DEFAULT 0.00,
  `metode_bayar` varchar(50) NOT NULL DEFAULT 'Tunai',
  `keterangan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`payment_id`),
  KEY `idx_inv_pay_tanggal` (`tanggal_bayar`),
  KEY `idx_inv_pay_invoice` (`invoice_id`),
  KEY `idx_inv_pay_reservation` (`reservation_id`),
  CONSTRAINT `fk_inv_pay_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`invoice_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_inv_pay_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Backfill idempoten pembayaran historis dari tabel invoices yang sudah memiliki dibayar > 0
--    namun belum memiliki catatan di invoice_payments agar Laporan Harian tetap akurat.
INSERT INTO `invoice_payments` (`invoice_id`, `reservation_id`, `tanggal_bayar`, `jumlah_bayar`, `metode_bayar`, `keterangan`)
SELECT
  `i`.`invoice_id`,
  `i`.`reservation_id`,
  COALESCE(NULLIF(`r`.`check_out`, '0000-00-00'), `r`.`check_in`) AS `tanggal_bayar`,
  `i`.`dibayar` AS `jumlah_bayar`,
  'Tunai' AS `metode_bayar`,
  'Pembayaran tercatat (sinkronisasi historis)' AS `keterangan`
FROM `invoices` `i`
JOIN `reservations` `r` ON `r`.`reservation_id` = `i`.`reservation_id`
WHERE `i`.`dibayar` > 0
  AND NOT EXISTS (
    SELECT 1 FROM `invoice_payments` `ip` WHERE `ip`.`invoice_id` = `i`.`invoice_id`
  );

-- 3. View Keuangan Harian (menggabungkan tanggal pemasukan invoice_payments & pengeluaran PO aktif)
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_revisi_keuangan_harian` AS
SELECT
  `d`.`tanggal` AS `tanggal`,
  YEAR(`d`.`tanggal`) AS `tahun`,
  MONTH(`d`.`tanggal`) AS `bulan`,
  COALESCE(`pay`.`jumlah_transaksi_masuk`, 0) AS `jumlah_transaksi_masuk`,
  COALESCE(`pay`.`pemasukan_harian`, 0.00) AS `pemasukan_harian`,
  COALESCE(`po_agg`.`jumlah_po_harian`, 0) AS `jumlah_po_harian`,
  COALESCE(`po_agg`.`pengeluaran_po_harian`, 0.00) AS `pengeluaran_po_harian`,
  COALESCE(`pay`.`pemasukan_harian`, 0.00) - COALESCE(`po_agg`.`pengeluaran_po_harian`, 0.00) AS `selisih_kas_harian`
FROM (
  SELECT DISTINCT `tanggal_bayar` AS `tanggal` FROM `invoice_payments`
  UNION
  SELECT DISTINCT `tanggal` AS `tanggal` FROM `purchase_orders` WHERE `status` <> 'Batal'
) `d`
LEFT JOIN (
  SELECT
    `p`.`tanggal_bayar` AS `tanggal`,
    COUNT(DISTINCT `p`.`payment_id`) AS `jumlah_transaksi_masuk`,
    COALESCE(SUM(`p`.`jumlah_bayar`), 0.00) AS `pemasukan_harian`
  FROM `invoice_payments` `p`
  GROUP BY `p`.`tanggal_bayar`
) `pay` ON `pay`.`tanggal` = `d`.`tanggal`
LEFT JOIN (
  SELECT
    `po`.`tanggal` AS `tanggal`,
    COUNT(DISTINCT `po`.`po_id`) AS `jumlah_po_harian`,
    COALESCE(SUM(`poi`.`qty` * `m`.`harga`), 0.00) AS `pengeluaran_po_harian`
  FROM `purchase_orders` `po`
  JOIN `purchase_order_items` `poi` ON `poi`.`po_id` = `po`.`po_id`
  JOIN `materials` `m` ON `m`.`material_id` = `poi`.`material_id`
  WHERE `po`.`status` <> 'Batal'
  GROUP BY `po`.`tanggal`
) `po_agg` ON `po_agg`.`tanggal` = `d`.`tanggal`;

-- 4. View Aktivitas Harian (Check-In, Check-Out + status check-out hari ini, Booking Hari Ini)
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_revisi_aktivitas_harian` AS
SELECT
  `r`.`reservation_id` AS `reservation_id`,
  `g`.`nama` AS `nama_tamu`,
  `g`.`kontak` AS `kontak`,
  `r`.`check_in` AS `check_in`,
  `r`.`check_out` AS `check_out`,
  `r`.`status` AS `status_reservasi`,
  CASE WHEN CAST(`r`.`check_in` AS DATE) = CURDATE() AND `r`.`status` <> 'Batal' THEN 1 ELSE 0 END AS `is_checkin_hari_ini`,
  CASE WHEN CAST(`r`.`check_out` AS DATE) = CURDATE() AND `r`.`status` <> 'Batal' THEN 1 ELSE 0 END AS `is_checkout_hari_ini`,
  CASE WHEN `r`.`status` = 'Booking' AND CAST(`r`.`check_in` AS DATE) = CURDATE() THEN 1 ELSE 0 END AS `is_booking_hari_ini`,
  CASE
    WHEN CAST(`r`.`check_out` AS DATE) = CURDATE() AND `r`.`status` IN ('Check-out', 'Checked-out', 'Selesai') THEN 'Sudah Check-out'
    WHEN CAST(`r`.`check_out` AS DATE) = CURDATE() AND `r`.`status` = 'Batal' THEN 'Dibatalkan'
    WHEN CAST(`r`.`check_out` AS DATE) = CURDATE() THEN 'Menunggu Check-out'
    ELSE 'Bukan Jadwal Check-out Hari Ini'
  END AS `status_checkout_hari_ini`,
  GROUP_CONCAT(DISTINCT `rm`.`room_no` ORDER BY `rm`.`room_no` ASC SEPARATOR ', ') AS `no_kamar`,
  `i`.`invoice_id` AS `invoice_id`,
  `i`.`status` AS `invoice_status`,
  COALESCE(`i`.`status_bayar`, 'Belum Lunas') AS `status_bayar`,
  COALESCE(`i`.`total`, 0.00) AS `total_tagihan`,
  COALESCE(`i`.`dibayar`, 0.00) AS `total_dibayar`,
  GREATEST(COALESCE(`i`.`total`, 0.00) - COALESCE(`i`.`dibayar`, 0.00), 0.00) AS `sisa_piutang`
FROM `reservations` `r`
JOIN `guests` `g` ON `g`.`guest_id` = `r`.`guest_id`
LEFT JOIN `reservation_rooms` `rr` ON `rr`.`reservation_id` = `r`.`reservation_id`
LEFT JOIN `rooms` `rm` ON `rm`.`room_id` = `rr`.`room_id`
LEFT JOIN `invoices` `i` ON `i`.`reservation_id` = `r`.`reservation_id`
GROUP BY
  `r`.`reservation_id`, `g`.`nama`, `g`.`kontak`, `r`.`check_in`, `r`.`check_out`, `r`.`status`,
  `i`.`invoice_id`, `i`.`status`, `i`.`status_bayar`, `i`.`total`, `i`.`dibayar`;

-- 5. View Piutang Check-Out & Lewat Jadwal Check-Out (sisa tagihan > 0)
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_revisi_piutang_checkout` AS
SELECT
  `i`.`invoice_id` AS `invoice_id`,
  `i`.`reservation_id` AS `reservation_id`,
  `r`.`status` AS `status_reservasi`,
  `r`.`check_in` AS `check_in`,
  `r`.`check_out` AS `check_out`,
  `g`.`guest_id` AS `guest_id`,
  `g`.`nama` AS `nama_tamu`,
  `g`.`kontak` AS `kontak`,
  GROUP_CONCAT(DISTINCT `rm`.`room_no` ORDER BY `rm`.`room_no` ASC SEPARATOR ', ') AS `no_kamar`,
  `i`.`status` AS `invoice_status`,
  GREATEST(COALESCE(`i`.`total`, 0.00) - COALESCE(`i`.`dibayar`, 0.00), 0.00) AS `sisa_tagihan`,
  COALESCE(`i`.`total`, 0.00) AS `total_invoice`,
  COALESCE(`i`.`dibayar`, 0.00) AS `total_dibayar`,
  `i`.`status_bayar` AS `status_bayar`,
  CASE
    WHEN `r`.`check_out` < CURDATE() AND `r`.`status` <> 'Batal' THEN 1
    ELSE 0
  END AS `is_lewat_jadwal_checkout`,
  CASE
    WHEN `r`.`status` IN ('Check-out', 'Checked-out', 'Selesai')
      AND GREATEST(COALESCE(`i`.`total`, 0.00) - COALESCE(`i`.`dibayar`, 0.00), 0.00) > 0 THEN 'Piutang Check-out'
    WHEN `r`.`check_out` < CURDATE()
      AND `r`.`status` <> 'Batal'
      AND GREATEST(COALESCE(`i`.`total`, 0.00) - COALESCE(`i`.`dibayar`, 0.00), 0.00) > 0 THEN 'Lewat Jadwal Check-out'
    WHEN GREATEST(COALESCE(`i`.`total`, 0.00) - COALESCE(`i`.`dibayar`, 0.00), 0.00) > 0 THEN 'Belum Lunas'
    ELSE 'Lunas'
  END AS `kategori_piutang`
FROM `invoices` `i`
JOIN `reservations` `r` ON `r`.`reservation_id` = `i`.`reservation_id`
JOIN `guests` `g` ON `g`.`guest_id` = `r`.`guest_id`
LEFT JOIN `reservation_rooms` `rr` ON `rr`.`reservation_id` = `r`.`reservation_id`
LEFT JOIN `rooms` `rm` ON `rm`.`room_id` = `rr`.`room_id`
WHERE `r`.`status` <> 'Batal'
  AND GREATEST(COALESCE(`i`.`total`, 0.00) - COALESCE(`i`.`dibayar`, 0.00), 0.00) > 0
GROUP BY
  `i`.`invoice_id`, `i`.`reservation_id`, `r`.`status`, `r`.`check_in`, `r`.`check_out`,
  `g`.`guest_id`, `g`.`nama`, `g`.`kontak`, `i`.`status`, `i`.`total`, `i`.`dibayar`, `i`.`status_bayar`;

-- 6. View Detail Invoice Lengkap (terhubung dengan Reservasi, Kamar, Folio, Pembayaran)
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_revisi_invoice_detail` AS
SELECT
  `i`.`invoice_id` AS `invoice_id`,
  `i`.`reservation_id` AS `reservation_id`,
  `r`.`status` AS `status_reservasi`,
  `r`.`check_in` AS `check_in`,
  `r`.`check_out` AS `check_out`,
  GREATEST(DATEDIFF(`r`.`check_out`, `r`.`check_in`), 1) AS `lama_menginap`,
  `g`.`guest_id` AS `guest_id`,
  `g`.`nama` AS `nama_tamu`,
  `g`.`kontak` AS `kontak`,
  COALESCE(`rm_agg`.`no_kamar`, '-') AS `no_kamar`,
  COALESCE(`rm_agg`.`tipe_kamar`, '-') AS `tipe_kamar`,
  COALESCE(`rm_agg`.`tarif_per_malam`, 0.00) * GREATEST(DATEDIFF(`r`.`check_out`, `r`.`check_in`), 1) AS `total_kamar`,
  COALESCE(`fc_agg`.`total_folio`, 0.00) AS `total_folio`,
  `i`.`total` AS `total_tagihan`,
  `i`.`dibayar` AS `total_dibayar`,
  GREATEST(`i`.`total` - `i`.`dibayar`, 0.00) AS `sisa_tagihan`,
  `i`.`status` AS `invoice_status`,
  `i`.`status_bayar` AS `status_bayar`
FROM `invoices` `i`
JOIN `reservations` `r` ON `r`.`reservation_id` = `i`.`reservation_id`
JOIN `guests` `g` ON `g`.`guest_id` = `r`.`guest_id`
LEFT JOIN (
  SELECT
    `rr`.`reservation_id`,
    GROUP_CONCAT(DISTINCT `rm`.`room_no` ORDER BY `rm`.`room_no` ASC SEPARATOR ', ') AS `no_kamar`,
    GROUP_CONCAT(DISTINCT `rt`.`nama_tipe` ORDER BY `rt`.`nama_tipe` ASC SEPARATOR ', ') AS `tipe_kamar`,
    COALESCE(SUM(`rr`.`tarif`), 0.00) AS `tarif_per_malam`
  FROM `reservation_rooms` `rr`
  JOIN `rooms` `rm` ON `rm`.`room_id` = `rr`.`room_id`
  JOIN `room_types` `rt` ON `rt`.`room_type_id` = `rm`.`room_type_id`
  GROUP BY `rr`.`reservation_id`
) `rm_agg` ON `rm_agg`.`reservation_id` = `i`.`reservation_id`
LEFT JOIN (
  SELECT
    `fc`.`reservation_id`,
    COALESCE(SUM(`fc`.`qty` * `fc`.`harga`), 0.00) AS `total_folio`
  FROM `folio_charges` `fc`
  GROUP BY `fc`.`reservation_id`
) `fc_agg` ON `fc_agg`.`reservation_id` = `i`.`reservation_id`;

-- 7. View Smart Alert Revisi (gabungan operasional harian, piutang check-out, stok menipis, housekeeping)
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_revisi_smart_alert` AS
SELECT
  (SELECT COUNT(*) FROM `v_revisi_aktivitas_harian` WHERE `is_checkin_hari_ini` = 1) AS `alert_checkin_hari_ini`,
  (SELECT COUNT(*) FROM `v_revisi_aktivitas_harian` WHERE `is_booking_hari_ini` = 1) AS `alert_booking_hari_ini`,
  (SELECT COUNT(*) FROM `v_revisi_aktivitas_harian` WHERE `is_checkout_hari_ini` = 1 AND `status_checkout_hari_ini` = 'Menunggu Check-out') AS `alert_menunggu_checkout_hari_ini`,
  (SELECT COUNT(*) FROM `v_revisi_aktivitas_harian` WHERE `is_checkout_hari_ini` = 1 AND `status_reservasi` <> 'Batal' AND `sisa_piutang` > 0) AS `alert_checkout_belum_lunas_hari_ini`,
  (SELECT COUNT(*) FROM `v_revisi_piutang_checkout` WHERE `kategori_piutang` IN ('Piutang Check-out', 'Lewat Jadwal Check-out')) AS `alert_piutang_checkout`,
  (SELECT COALESCE(SUM(`sisa_tagihan`), 0.00) FROM `v_revisi_piutang_checkout` WHERE `kategori_piutang` IN ('Piutang Check-out', 'Lewat Jadwal Check-out')) AS `total_nominal_piutang_checkout`,
  (SELECT COUNT(*) FROM `v_stok_menipis`) AS `alert_stok_menipis`,
  (SELECT COUNT(*) FROM `rooms` WHERE `status_kamar` IN ('Kotor', 'Maintenance')) AS `alert_kamar_housekeeping`;
