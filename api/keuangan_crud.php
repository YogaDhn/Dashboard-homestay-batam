<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$authUser = requireApiLogin();

date_default_timezone_set('Asia/Jakarta');

const ALLOWED_PAYMENT_METHODS = ['Tunai', 'Transfer Bank', 'QRIS', 'Kartu Debit/Kredit'];

/**
 * Mengambil rincian lengkap satu invoice beserta item kamar, folio tambahan, dan riwayat pembayaran.
 */
function fetchInvoiceFullDetail(PDO $pdo, int $invoiceId): ?array
{
    $stmtInv = $pdo->prepare("SELECT * FROM v_revisi_invoice_detail WHERE invoice_id = ? LIMIT 1");
    $stmtInv->execute([$invoiceId]);
    $invoice = $stmtInv->fetch();
    if (!$invoice) {
        return null;
    }

    $reservationId = (int) $invoice['reservation_id'];

    $stmtRooms = $pdo->prepare("
        SELECT
            rr.room_id,
            rm.room_no,
            rt.nama_tipe AS tipe_kamar,
            rr.tarif
        FROM reservation_rooms rr
        JOIN rooms rm ON rm.room_id = rr.room_id
        JOIN room_types rt ON rt.room_type_id = rm.room_type_id
        WHERE rr.reservation_id = ?
        ORDER BY rm.room_no ASC
    ");
    $stmtRooms->execute([$reservationId]);
    $rooms = $stmtRooms->fetchAll();

    $stmtFolio = $pdo->prepare("
        SELECT charge_id, keterangan, qty, harga, tanggal, (qty * harga) AS subtotal
        FROM folio_charges
        WHERE reservation_id = ?
        ORDER BY tanggal ASC, charge_id ASC
    ");
    $stmtFolio->execute([$reservationId]);
    $folioItems = $stmtFolio->fetchAll();

    $stmtPay = $pdo->prepare("
        SELECT payment_id, invoice_id, reservation_id, tanggal_bayar, jumlah_bayar, metode_bayar, keterangan, created_at
        FROM invoice_payments
        WHERE invoice_id = ?
        ORDER BY tanggal_bayar DESC, payment_id DESC
    ");
    $stmtPay->execute([$invoiceId]);
    $payments = $stmtPay->fetchAll();

    $invoice['invoice_id'] = (int) $invoice['invoice_id'];
    $invoice['reservation_id'] = $reservationId;
    $invoice['lama_menginap'] = (int) $invoice['lama_menginap'];
    $invoice['total_kamar'] = (float) $invoice['total_kamar'];
    $invoice['total_folio'] = (float) $invoice['total_folio'];
    $invoice['total_tagihan'] = (float) $invoice['total_tagihan'];
    $invoice['total_dibayar'] = (float) $invoice['total_dibayar'];
    $invoice['sisa_tagihan'] = (float) $invoice['sisa_tagihan'];

    return [
        'invoice' => $invoice,
        'rooms' => $rooms,
        'folio_items' => $folioItems,
        'payments' => $payments,
    ];
}

try {
    $pdo = getDbConnection();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($method === 'GET') {
        $action = trim((string) ($_GET['action'] ?? 'detail'));

        if ($action === 'detail') {
            $invoiceId = (int) ($_GET['invoice_id'] ?? 0);
            $reservationId = (int) ($_GET['reservation_id'] ?? 0);

            if ($invoiceId <= 0 && $reservationId > 0) {
                $stmtFind = $pdo->prepare('SELECT invoice_id FROM invoices WHERE reservation_id = ? LIMIT 1');
                $stmtFind->execute([$reservationId]);
                $invoiceId = (int) ($stmtFind->fetchColumn() ?: 0);
            }

            if ($invoiceId <= 0) {
                throw new InvalidArgumentException('Invoice tidak ditemukan.');
            }

            $detail = fetchInvoiceFullDetail($pdo, $invoiceId);
            if ($detail === null) {
                throw new InvalidArgumentException('Data detail invoice tidak ditemukan.');
            }

            sendJsonResponse([
                'status' => 'ok',
                'detail' => $detail,
            ]);
        }

        if ($action === 'daily_detail') {
            $tanggal = trim((string) ($_GET['tanggal'] ?? ''));
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $tanggal);
            if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
                throw new InvalidArgumentException('Format tanggal laporan harian tidak valid (gunakan YYYY-MM-DD).');
            }

            $stmtIn = $pdo->prepare("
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
                WHERE p.tanggal_bayar = ?
                ORDER BY p.payment_id DESC
            ");
            $stmtIn->execute([$tanggal]);
            $incoming = $stmtIn->fetchAll();

            $stmtOut = $pdo->prepare("
                SELECT
                    po.po_id,
                    po.tanggal,
                    po.status AS status_po,
                    s.nama AS nama_supplier,
                    COALESCE(SUM(poi.qty * m.harga), 0) AS total_po
                FROM purchase_orders po
                JOIN suppliers s ON s.supplier_id = po.supplier_id
                JOIN purchase_order_items poi ON poi.po_id = po.po_id
                JOIN materials m ON m.material_id = poi.material_id
                WHERE po.tanggal = ? AND po.status <> 'Batal'
                GROUP BY po.po_id, po.tanggal, po.status, s.nama
                ORDER BY po.po_id DESC
            ");
            $stmtOut->execute([$tanggal]);
            $outgoing = $stmtOut->fetchAll();

            sendJsonResponse([
                'status' => 'ok',
                'tanggal' => $tanggal,
                'incoming_payments' => $incoming,
                'outgoing_pos' => $outgoing,
            ]);
        }

        throw new InvalidArgumentException('Aksi GET tidak dikenali.');
    }

    $rawBody = file_get_contents('php://input');
    $input = $rawBody !== false && $rawBody !== '' ? json_decode($rawBody, true) : [];
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = trim((string) ($input['action'] ?? ($_GET['action'] ?? '')));

    if ($action === 'record_payment') {
        $invoiceId = (int) ($input['invoice_id'] ?? 0);
        $reservationId = (int) ($input['reservation_id'] ?? 0);
        $rawJumlah = $input['jumlah_bayar'] ?? '';
        if (is_string($rawJumlah)) {
            $cleanDigits = preg_replace('/\D+/', '', $rawJumlah);
            $jumlahBayar = $cleanDigits !== null && $cleanDigits !== '' ? (float) $cleanDigits : 0.0;
        } else {
            $jumlahBayar = (float) $rawJumlah;
        }
        $tanggalBayar = trim((string) ($input['tanggal_bayar'] ?? date('Y-m-d')));
        $metodeBayar = trim((string) ($input['metode_bayar'] ?? 'Tunai'));
        $keterangan = trim((string) ($input['keterangan'] ?? ''));
        $postInvoice = !empty($input['post_invoice']);

        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $tanggalBayar);
        if (!$dt || $dt->format('Y-m-d') !== $tanggalBayar) {
            throw new InvalidArgumentException('Format tanggal bayar tidak valid (gunakan YYYY-MM-DD).');
        }
        if ($jumlahBayar <= 0) {
            throw new InvalidArgumentException('Nominal pembayaran wajib diisi dan harus lebih besar dari Rp 0.');
        }
        if (!in_array($metodeBayar, ALLOWED_PAYMENT_METHODS, true)) {
            $metodeBayar = 'Tunai';
        }

        $pdo->beginTransaction();

        if ($invoiceId > 0) {
            $stmtInv = $pdo->prepare('SELECT invoice_id, reservation_id, total, dibayar, status, status_bayar FROM invoices WHERE invoice_id = ? FOR UPDATE');
            $stmtInv->execute([$invoiceId]);
        } elseif ($reservationId > 0) {
            $stmtInv = $pdo->prepare('SELECT invoice_id, reservation_id, total, dibayar, status, status_bayar FROM invoices WHERE reservation_id = ? FOR UPDATE');
            $stmtInv->execute([$reservationId]);
        } else {
            throw new InvalidArgumentException('ID Invoice atau ID Reservasi wajib disertakan.');
        }

        $inv = $stmtInv->fetch();
        if (!$inv) {
            throw new InvalidArgumentException('Data invoice tidak ditemukan.');
        }

        $invoiceId = (int) $inv['invoice_id'];
        $reservationId = (int) $inv['reservation_id'];
        $totalTagihan = (float) $inv['total'];
        $dibayarSaatIni = (float) $inv['dibayar'];
        $sisa = max(0.0, $totalTagihan - $dibayarSaatIni);

        if ($sisa <= 0.0) {
            throw new RuntimeException("Invoice #$invoiceId sudah lunas.");
        }
        if ($jumlahBayar > $sisa) {
            throw new InvalidArgumentException(sprintf(
                'Nominal pembayaran (Rp %s) melebihi sisa tagihan (Rp %s).',
                number_format($jumlahBayar, 0, ',', '.'),
                number_format($sisa, 0, ',', '.')
            ));
        }

        $ketFinal = $keterangan !== ''
            ? $keterangan
            : sprintf('Pembayaran Invoice #%d (%s)', $invoiceId, $authUser['nama'] ?? 'Admin');

        $stmtInsPay = $pdo->prepare('
            INSERT INTO invoice_payments (invoice_id, reservation_id, tanggal_bayar, jumlah_bayar, metode_bayar, keterangan)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $stmtInsPay->execute([$invoiceId, $reservationId, $tanggalBayar, $jumlahBayar, $metodeBayar, $ketFinal]);

        $stmtSumPay = $pdo->prepare('SELECT COALESCE(SUM(jumlah_bayar), 0) FROM invoice_payments WHERE invoice_id = ?');
        $stmtSumPay->execute([$invoiceId]);
        $sumPayments = (float) $stmtSumPay->fetchColumn();

        $newDibayar = min($totalTagihan, max($sumPayments, $dibayarSaatIni + $jumlahBayar));
        $newStatusBayar = $newDibayar >= $totalTagihan ? 'Lunas' : ($newDibayar > 0 ? 'Sebagian' : 'Belum Lunas');
        $newDocStatus = ($postInvoice || $newStatusBayar === 'Lunas') ? 'Posted' : (string) $inv['status'];

        $stmtUpdInv = $pdo->prepare('UPDATE invoices SET dibayar = ?, status_bayar = ?, status = ? WHERE invoice_id = ?');
        $stmtUpdInv->execute([$newDibayar, $newStatusBayar, $newDocStatus, $invoiceId]);

        $pdo->commit();

        $detail = fetchInvoiceFullDetail($pdo, $invoiceId);
        sendJsonResponse([
            'status' => 'ok',
            'message' => sprintf(
                'Pembayaran Rp %s untuk Invoice #%d berhasil dicatat (%s).',
                number_format($jumlahBayar, 0, ',', '.'),
                $invoiceId,
                $newStatusBayar
            ),
            'detail' => $detail,
        ]);
    }

    if ($action === 'add_folio') {
        $reservationId = (int) ($input['reservation_id'] ?? 0);
        $keterangan = trim((string) ($input['keterangan'] ?? ''));
        $qty = (float) ($input['qty'] ?? 1);
        $harga = (float) ($input['harga'] ?? 0);
        $tanggal = trim((string) ($input['tanggal'] ?? date('Y-m-d')));

        if ($reservationId <= 0) {
            throw new InvalidArgumentException('ID Reservasi tidak valid.');
        }
        if ($keterangan === '') {
            throw new InvalidArgumentException('Keterangan biaya folio wajib diisi.');
        }
        if ($qty <= 0 || $harga <= 0) {
            throw new InvalidArgumentException('Qty dan harga folio harus lebih besar dari 0.');
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $tanggal);
        if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
            throw new InvalidArgumentException('Format tanggal folio tidak valid.');
        }

        $pdo->beginTransaction();

        $stmtRes = $pdo->prepare("
            SELECT r.reservation_id, r.status, DATEDIFF(r.check_out, r.check_in) AS nights
            FROM reservations r
            WHERE r.reservation_id = ?
            FOR UPDATE
        ");
        $stmtRes->execute([$reservationId]);
        $resRow = $stmtRes->fetch();
        if (!$resRow) {
            throw new InvalidArgumentException('Reservasi tidak ditemukan.');
        }
        if ($resRow['status'] === 'Batal') {
            throw new RuntimeException('Reservasi yang sudah dibatalkan tidak dapat ditambah biaya folio.');
        }

        $stmtInsFolio = $pdo->prepare('
            INSERT INTO folio_charges (reservation_id, keterangan, qty, harga, tanggal)
            VALUES (?, ?, ?, ?, ?)
        ');
        $stmtInsFolio->execute([$reservationId, $keterangan, $qty, $harga, $tanggal]);

        // Sinkronkan total invoice jika invoice untuk reservasi ini sudah ada
        $stmtInvCheck = $pdo->prepare('SELECT invoice_id, dibayar FROM invoices WHERE reservation_id = ? FOR UPDATE');
        $stmtInvCheck->execute([$reservationId]);
        $invRow = $stmtInvCheck->fetch();
        if ($invRow) {
            $nights = max(1, (int) $resRow['nights']);
            $stmtRoomSum = $pdo->prepare('SELECT COALESCE(SUM(tarif), 0) FROM reservation_rooms WHERE reservation_id = ?');
            $stmtRoomSum->execute([$reservationId]);
            $totalKamar = (float) $stmtRoomSum->fetchColumn() * $nights;

            $stmtFolioSum = $pdo->prepare('SELECT COALESCE(SUM(qty * harga), 0) FROM folio_charges WHERE reservation_id = ?');
            $stmtFolioSum->execute([$reservationId]);
            $totalFolio = (float) $stmtFolioSum->fetchColumn();

            $newTotal = $totalKamar + $totalFolio;
            $dibayar = (float) $invRow['dibayar'];
            $statusBayar = $dibayar >= $newTotal ? 'Lunas' : ($dibayar > 0 ? 'Sebagian' : 'Belum Lunas');
            $pdo->prepare('UPDATE invoices SET total = ?, status_bayar = ? WHERE invoice_id = ?')
                ->execute([$newTotal, $statusBayar, (int) $invRow['invoice_id']]);
        }

        $pdo->commit();

        sendJsonResponse([
            'status' => 'ok',
            'message' => sprintf('Biaya folio "%s" (Rp %s) berhasil ditambahkan ke Reservasi #%d.', $keterangan, number_format($qty * $harga, 0, ',', '.'), $reservationId),
        ], 201);
    }

    throw new InvalidArgumentException('Aksi keuangan tidak dikenali.');
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()], 422);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse(['status' => 'error', 'message' => 'Kesalahan database MySQL: ' . $e->getMessage()], 500);
} catch (RuntimeException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()], 409);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse(['status' => 'error', 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()], 500);
}
