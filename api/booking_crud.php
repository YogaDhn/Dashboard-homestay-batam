<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$authUser = requireApiLogin();

date_default_timezone_set('Asia/Jakarta');

const DRAFT_WORKFLOW_FILE = __DIR__ . '/../config/booking_drafts.json';
const ALLOWED_ROOM_STATUSES = ['Tersedia', 'Terisi', 'Kotor', 'Maintenance'];

/**
 * Mengambil daftar nilai ENUM/status valid dari kolom status_kamar pada tabel rooms.
 *
 * @return array<int, string>
 */
function getValidRoomStatuses(PDO $pdo): array
{
    static $cached = null;
    if (is_array($cached)) {
        return $cached;
    }
    $stmt = $pdo->query("SHOW COLUMNS FROM rooms LIKE 'status_kamar'");
    $col = $stmt->fetch();
    if ($col && isset($col['Type']) && preg_match("/^enum\((.+)\)$/i", (string) $col['Type'], $m)) {
        preg_match_all("/'([^']+)'/", $m[1], $matches);
        if (!empty($matches[1])) {
            $cached = $matches[1];
            return $cached;
        }
    }
    $cached = ALLOWED_ROOM_STATUSES;
    return $cached;
}

/**
 * Mengambil ringkasan status fisik seluruh kamar beserta reservasi Check-in aktif / Booking terdekat.
 *
 * @return array<string, mixed>
 */
function fetchRoomStatusOverview(PDO $pdo): array
{
    $rooms = $pdo->query("
        SELECT
            rm.room_id,
            rm.room_no,
            rm.status_kamar,
            rt.room_type_id,
            rt.nama_tipe,
            rt.kapasitas,
            rt.tarif_dasar
        FROM rooms rm
        JOIN room_types rt ON rt.room_type_id = rm.room_type_id
        ORDER BY rm.room_no ASC
    ")->fetchAll();

    $activeRows = $pdo->query("
        SELECT
            rr.room_id,
            r.reservation_id,
            r.check_in,
            r.check_out,
            r.status AS db_status,
            g.nama AS nama_tamu,
            g.kontak
        FROM reservation_rooms rr
        JOIN reservations r ON r.reservation_id = rr.reservation_id
        JOIN guests g ON g.guest_id = r.guest_id
        WHERE r.status IN ('Check-in', 'Booking')
        ORDER BY FIELD(r.status, 'Check-in', 'Booking'), r.check_in ASC, r.reservation_id DESC
    ")->fetchAll();

    $activeByRoom = [];
    $upcomingByRoom = [];
    foreach ($activeRows as $ar) {
        $rid = (int) $ar['room_id'];
        $entry = [
            'reservation_id' => (int) $ar['reservation_id'],
            'nama_tamu' => $ar['nama_tamu'],
            'kontak' => $ar['kontak'],
            'check_in' => $ar['check_in'],
            'check_out' => $ar['check_out'],
            'db_status' => $ar['db_status'],
        ];
        if ($ar['db_status'] === 'Check-in' && !isset($activeByRoom[$rid])) {
            $activeByRoom[$rid] = $entry;
        } elseif ($ar['db_status'] === 'Booking' && !isset($upcomingByRoom[$rid])) {
            $upcomingByRoom[$rid] = $entry;
        }
    }

    $counts = [
        'all' => 0,
        'Tersedia' => 0,
        'Terisi' => 0,
        'Kotor' => 0,
        'Maintenance' => 0,
    ];

    $enrichedRooms = array_map(static function (array $rm) use (&$counts, $activeByRoom, $upcomingByRoom): array {
        $rid = (int) $rm['room_id'];
        $status = (string) $rm['status_kamar'];
        $counts['all']++;
        if (isset($counts[$status])) {
            $counts[$status]++;
        }
        return [
            'room_id' => $rid,
            'room_no' => $rm['room_no'],
            'status_kamar' => $status,
            'room_type_id' => (int) $rm['room_type_id'],
            'nama_tipe' => $rm['nama_tipe'],
            'kapasitas' => (int) $rm['kapasitas'],
            'tarif_dasar' => (float) $rm['tarif_dasar'],
            'active_reservation' => $activeByRoom[$rid] ?? null,
            'upcoming_reservation' => $upcomingByRoom[$rid] ?? null,
        ];
    }, $rooms);

    return [
        'counts' => $counts,
        'valid_statuses' => getValidRoomStatuses($pdo),
        'rooms' => $enrichedRooms,
    ];
}

/**
 * Membaca daftar reservation_id yang masih berada pada tahap awal Draft.
 *
 * @return array<int, int>
 */
function loadDraftIds(): array
{
    if (!is_file(DRAFT_WORKFLOW_FILE)) {
        return [];
    }
    $raw = file_get_contents(DRAFT_WORKFLOW_FILE);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    return array_values(array_unique(array_map('intval', $decoded)));
}

/**
 * Menyimpan daftar reservation_id yang berstatus Draft.
 *
 * @param array<int, int> $ids
 */
function saveDraftIds(array $ids): void
{
    $clean = array_values(array_unique(array_map('intval', $ids)));
    file_put_contents(DRAFT_WORKFLOW_FILE, json_encode($clean, JSON_PRETTY_PRINT), LOCK_EX);
}

function setReservationDraftFlag(int $reservationId, bool $isDraft): void
{
    $ids = loadDraftIds();
    if ($isDraft) {
        if (!in_array($reservationId, $ids, true)) {
            $ids[] = $reservationId;
        }
    } else {
        $ids = array_values(array_filter($ids, static fn(int $id): bool => $id !== $reservationId));
    }
    saveDraftIds($ids);
}

/**
 * Menentukan tahap alur ERP berdasarkan status reservasi + status invoice + penanda Draft.
 */
function resolveErpStage(string $dbStatus, ?string $invoiceStatus, array $draftIds, int $reservationId): string
{
    if ($dbStatus === 'Batal') {
        return 'Cancelled';
    }
    if ($dbStatus === 'Check-out') {
        return $invoiceStatus === 'Posted' ? 'Closed' : 'Checked Out';
    }
    if ($dbStatus === 'Check-in') {
        return 'Checked In';
    }
    // dbStatus === 'Booking'
    return in_array($reservationId, $draftIds, true) ? 'Draft' : 'Confirmed';
}

/**
 * Mengecek ketersediaan kamar pada rentang tanggal [checkIn, checkOut) untuk mencegah double booking.
 *
 * @param array<int, int> $roomIds
 * @return array<int, array<string, mixed>> Daftar konflik jika ada.
 */
function findRoomConflicts(PDO $pdo, array $roomIds, string $checkIn, string $checkOut, int $excludeReservationId = 0): array
{
    if ($roomIds === []) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($roomIds), '?'));

    // Cek kamar Maintenance
    $sqlMaint = "SELECT room_id, room_no, status_kamar FROM rooms WHERE room_id IN ($placeholders) AND status_kamar = 'Maintenance'";
    $stmtMaint = $pdo->prepare($sqlMaint);
    $stmtMaint->execute($roomIds);
    $conflicts = [];
    foreach ($stmtMaint->fetchAll() as $m) {
        $conflicts[] = [
            'room_id' => (int) $m['room_id'],
            'room_no' => $m['room_no'],
            'reason' => "Kamar {$m['room_no']} sedang dalam status Perbaikan (Maintenance).",
        ];
    }

    // Cek overlap tanggal dengan reservasi aktif (Booking atau Check-in)
    $sqlOverlap = "
        SELECT
            rr.room_id,
            rm.room_no,
            r.reservation_id,
            r.check_in,
            r.check_out,
            r.status,
            g.nama AS nama_tamu
        FROM reservation_rooms rr
        JOIN reservations r ON r.reservation_id = rr.reservation_id
        JOIN rooms rm ON rm.room_id = rr.room_id
        JOIN guests g ON g.guest_id = r.guest_id
        WHERE rr.room_id IN ($placeholders)
          AND r.reservation_id != ?
          AND r.status IN ('Booking', 'Check-in')
          AND r.check_in < ?
          AND r.check_out > ?
    ";
    $params = array_merge($roomIds, [$excludeReservationId, $checkOut, $checkIn]);
    $stmtOv = $pdo->prepare($sqlOverlap);
    $stmtOv->execute($params);

    foreach ($stmtOv->fetchAll() as $ov) {
        $conflicts[] = [
            'room_id' => (int) $ov['room_id'],
            'room_no' => $ov['room_no'],
            'reservation_id' => (int) $ov['reservation_id'],
            'reason' => sprintf(
                'Kamar %s sudah dipesan oleh %s (Reservasi #%d: %s s/d %s, status %s).',
                $ov['room_no'],
                $ov['nama_tamu'],
                (int) $ov['reservation_id'],
                $ov['check_in'],
                $ov['check_out'],
                $ov['status']
            ),
        ];
    }

    return $conflicts;
}

function validateBookingDates(string $checkIn, string $checkOut): int
{
    $dtIn = DateTimeImmutable::createFromFormat('Y-m-d', $checkIn);
    $dtOut = DateTimeImmutable::createFromFormat('Y-m-d', $checkOut);
    if (!$dtIn || $dtIn->format('Y-m-d') !== $checkIn) {
        throw new InvalidArgumentException('Format tanggal Check-In tidak valid (gunakan YYYY-MM-DD).');
    }
    if (!$dtOut || $dtOut->format('Y-m-d') !== $checkOut) {
        throw new InvalidArgumentException('Format tanggal Check-Out tidak valid (gunakan YYYY-MM-DD).');
    }
    if ($dtOut <= $dtIn) {
        throw new InvalidArgumentException('Tanggal Check-Out harus lebih besar daripada tanggal Check-In (minimal 1 malam).');
    }
    return (int) $dtIn->diff($dtOut)->days;
}

/**
 * Mengambil peta standar amenities dari room_type_materials + materials.
 *
 * @return array<int, array<int, array<string, mixed>>>
 */
function fetchAmenitiesByRoomTypeId(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            rtm.room_type_id,
            rt.nama_tipe,
            rtm.material_id,
            m.nama AS material,
            m.satuan,
            rtm.qty_per_kamar_malam
        FROM room_type_materials rtm
        JOIN room_types rt ON rt.room_type_id = rtm.room_type_id
        JOIN materials m ON m.material_id = rtm.material_id
        ORDER BY rtm.room_type_id ASC, rtm.material_id ASC
    ");
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $rtId = (int) $row['room_type_id'];
        if (!isset($map[$rtId])) {
            $map[$rtId] = [];
        }
        $map[$rtId][] = [
            'material_id' => (int) $row['material_id'],
            'material' => $row['material'],
            'satuan' => $row['satuan'],
            'qty_per_kamar_malam' => (float) $row['qty_per_kamar_malam'],
        ];
    }
    return $map;
}

function fetchSingleReservationSummary(PDO $pdo, int $reservationId): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            r.reservation_id,
            r.guest_id,
            r.check_in,
            r.check_out,
            DATEDIFF(r.check_out, r.check_in) AS lama_menginap,
            r.status AS db_status,
            g.nama AS nama_tamu,
            g.no_identitas,
            g.kontak,
            g.alamat,
            inv.invoice_id,
            inv.total AS invoice_total,
            inv.dibayar AS invoice_dibayar,
            inv.status AS invoice_status,
            inv.status_bayar AS invoice_status_bayar
        FROM reservations r
        JOIN guests g ON g.guest_id = r.guest_id
        LEFT JOIN invoices inv ON inv.reservation_id = r.reservation_id
        WHERE r.reservation_id = ?
        LIMIT 1
    ");
    $stmt->execute([$reservationId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $stmtRooms = $pdo->prepare("
        SELECT
            rr.id AS row_id,
            rr.room_id,
            rr.tarif,
            rm.room_no,
            rm.status_kamar,
            rt.room_type_id,
            rt.nama_tipe AS tipe_kamar,
            rt.kapasitas
        FROM reservation_rooms rr
        JOIN rooms rm ON rm.room_id = rr.room_id
        JOIN room_types rt ON rt.room_type_id = rm.room_type_id
        WHERE rr.reservation_id = ?
        ORDER BY rm.room_no ASC
    ");
    $stmtRooms->execute([$reservationId]);
    $rooms = $stmtRooms->fetchAll();

    $stmtFolio = $pdo->prepare("
        SELECT COALESCE(SUM(qty * harga), 0) AS total_folio
        FROM folio_charges
        WHERE reservation_id = ?
    ");
    $stmtFolio->execute([$reservationId]);
    $totalFolio = (float) ($stmtFolio->fetchColumn() ?: 0);

    $nights = max(1, (int) $row['lama_menginap']);
    $totalKamar = 0.0;
    foreach ($rooms as &$rm) {
        $rm['room_id'] = (int) $rm['room_id'];
        $rm['room_type_id'] = (int) $rm['room_type_id'];
        $rm['kapasitas'] = (int) $rm['kapasitas'];
        $rm['tarif'] = (float) $rm['tarif'];
        $rm['subtotal_kamar'] = $rm['tarif'] * $nights;
        $totalKamar += $rm['subtotal_kamar'];
    }
    unset($rm);

    $draftIds = loadDraftIds();
    $erpStage = resolveErpStage(
        (string) $row['db_status'],
        $row['invoice_status'] !== null ? (string) $row['invoice_status'] : null,
        $draftIds,
        $reservationId
    );

    $row['reservation_id'] = (int) $row['reservation_id'];
    $row['guest_id'] = (int) $row['guest_id'];
    $row['lama_menginap'] = $nights;
    $row['erp_stage'] = $erpStage;
    $row['rooms'] = $rooms;
    $row['room_ids'] = array_map(static fn(array $rm): int => $rm['room_id'], $rooms);
    $row['room_numbers'] = implode(', ', array_map(static fn(array $rm): string => $rm['room_no'], $rooms));
    $row['room_types_label'] = implode(', ', array_unique(array_map(static fn(array $rm): string => $rm['tipe_kamar'], $rooms)));
    $row['total_kamar'] = $totalKamar;
    $row['total_folio'] = $totalFolio;
    $row['total_tagihan'] = $totalKamar + $totalFolio;
    $row['sisa_tagihan'] = max(0.0, ($row['invoice_total'] !== null ? (float) $row['invoice_total'] : $row['total_tagihan']) - (float) ($row['invoice_dibayar'] ?? 0));
    $row['can_edit'] = in_array($erpStage, ['Draft', 'Confirmed'], true);
    $row['can_delete'] = in_array($erpStage, ['Draft', 'Cancelled'], true);

    return $row;
}

try {
    $pdo = getDbConnection();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($method === 'GET') {
        $action = isset($_GET['action']) ? trim((string) $_GET['action']) : 'list';

        if ($action === 'rooms') {
            sendJsonResponse([
                'status' => 'ok',
                'generated_at' => date('H:i:s'),
                'room_status_overview' => fetchRoomStatusOverview($pdo),
            ]);
        }

        if ($action === 'availability') {
            $checkIn = trim((string) ($_GET['check_in'] ?? ''));
            $checkOut = trim((string) ($_GET['check_out'] ?? ''));
            $excludeId = isset($_GET['exclude_id']) ? (int) $_GET['exclude_id'] : 0;

            $nights = validateBookingDates($checkIn, $checkOut);
            $amenitiesMap = fetchAmenitiesByRoomTypeId($pdo);

            $allRooms = $pdo->query("
                SELECT
                    rm.room_id,
                    rm.room_no,
                    rm.status_kamar,
                    rt.room_type_id,
                    rt.nama_tipe,
                    rt.kapasitas,
                    rt.tarif_dasar
                FROM rooms rm
                JOIN room_types rt ON rt.room_type_id = rm.room_type_id
                ORDER BY rm.room_no ASC
            ")->fetchAll();

            $roomIds = array_map(static fn(array $r): int => (int) $r['room_id'], $allRooms);
            $conflicts = findRoomConflicts($pdo, $roomIds, $checkIn, $checkOut, $excludeId);
            $conflictByRoom = [];
            foreach ($conflicts as $c) {
                if (!isset($conflictByRoom[$c['room_id']])) {
                    $conflictByRoom[$c['room_id']] = $c['reason'];
                }
            }

            $resultRooms = array_map(static function (array $r) use ($conflictByRoom, $amenitiesMap, $nights): array {
                $rid = (int) $r['room_id'];
                $rtId = (int) $r['room_type_id'];
                $reason = $conflictByRoom[$rid] ?? null;
                $statusKamar = (string) $r['status_kamar'];
                $housekeepingWarning = null;
                if ($reason === null && $statusKamar === 'Kotor') {
                    $housekeepingWarning = 'Kamar berstatus Kotor (perlu dibersihkan sebelum Check-In).';
                } elseif ($reason === null && $statusKamar === 'Terisi') {
                    $housekeepingWarning = 'Kamar sedang Terisi tamu saat ini (tersedia untuk jadwal Check-In berikutnya).';
                }
                return [
                    'room_id' => $rid,
                    'room_no' => $r['room_no'],
                    'status_kamar' => $statusKamar,
                    'is_ready' => $statusKamar === 'Tersedia',
                    'needs_cleaning' => $statusKamar === 'Kotor',
                    'is_maintenance' => $statusKamar === 'Maintenance',
                    'housekeeping_warning' => $housekeepingWarning,
                    'room_type_id' => $rtId,
                    'nama_tipe' => $r['nama_tipe'],
                    'kapasitas' => (int) $r['kapasitas'],
                    'tarif_dasar' => (float) $r['tarif_dasar'],
                    'estimasi_subtotal' => (float) $r['tarif_dasar'] * $nights,
                    'available' => $reason === null,
                    'conflict_reason' => $reason,
                    'amenities' => $amenitiesMap[$rtId] ?? [],
                ];
            }, $allRooms);

            sendJsonResponse([
                'status' => 'ok',
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'lama_menginap' => $nights,
                'rooms' => $resultRooms,
            ]);
        }

        // Default GET action: list semua booking & data master untuk UI
        $draftIds = loadDraftIds();
        $amenitiesMap = fetchAmenitiesByRoomTypeId($pdo);

        $resIds = $pdo->query("
            SELECT reservation_id
            FROM reservations
            ORDER BY check_in DESC, reservation_id DESC
        ")->fetchAll(PDO::FETCH_COLUMN);

        $bookings = [];
        $pipelineCounts = [
            'all' => 0,
            'Draft' => 0,
            'Confirmed' => 0,
            'Checked In' => 0,
            'Checked Out' => 0,
            'Closed' => 0,
            'Cancelled' => 0,
        ];

        foreach ($resIds as $id) {
            $item = fetchSingleReservationSummary($pdo, (int) $id);
            if ($item === null) {
                continue;
            }
            $stage = $item['erp_stage'];
            $pipelineCounts['all']++;
            if (isset($pipelineCounts[$stage])) {
                $pipelineCounts[$stage]++;
            }
            $bookings[] = $item;
        }

        $guests = $pdo->query("SELECT guest_id, nama, no_identitas, kontak, alamat FROM guests ORDER BY nama ASC")->fetchAll();
        $roomTypes = $pdo->query("SELECT room_type_id, nama_tipe, kapasitas, tarif_dasar FROM room_types ORDER BY room_type_id ASC")->fetchAll();
        $rooms = $pdo->query("
            SELECT rm.room_id, rm.room_no, rm.status_kamar, rt.room_type_id, rt.nama_tipe, rt.kapasitas, rt.tarif_dasar
            FROM rooms rm
            JOIN room_types rt ON rt.room_type_id = rm.room_type_id
            ORDER BY rm.room_no ASC
        ")->fetchAll();

        $roomStatusOverview = fetchRoomStatusOverview($pdo);

        sendJsonResponse([
            'status' => 'ok',
            'generated_at' => date('H:i:s'),
            'pipeline_counts' => $pipelineCounts,
            'bookings' => $bookings,
            'room_status_overview' => $roomStatusOverview,
            'master' => [
                'guests' => $guests,
                'room_types' => $roomTypes,
                'rooms' => $rooms,
                'amenities_by_room_type_id' => $amenitiesMap,
            ],
        ]);
    }

    // Parse body untuk POST / PUT / DELETE
    $rawBody = file_get_contents('php://input');
    $input = $rawBody !== false && $rawBody !== '' ? json_decode($rawBody, true) : [];
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = trim((string) ($input['action'] ?? ($_GET['action'] ?? '')));
    if ($method === 'DELETE' && $action === '') {
        $action = 'delete';
    }
    if ($method === 'PUT' && $action === '') {
        $action = 'update';
    }

    if ($action === 'update_room_status') {
        $roomId = (int) ($input['room_id'] ?? 0);
        $newStatus = trim((string) ($input['status_kamar'] ?? ''));

        if ($roomId <= 0) {
            throw new InvalidArgumentException('ID kamar tidak valid.');
        }

        $validStatuses = getValidRoomStatuses($pdo);
        if (!in_array($newStatus, $validStatuses, true)) {
            throw new InvalidArgumentException(
                'Status kamar tidak valid. Nilai yang diizinkan: ' . implode(', ', $validStatuses) . '.'
            );
        }

        $pdo->beginTransaction();

        $stmtCheck = $pdo->prepare('SELECT room_id, room_no, status_kamar FROM rooms WHERE room_id = ? FOR UPDATE');
        $stmtCheck->execute([$roomId]);
        $roomRow = $stmtCheck->fetch();
        if (!$roomRow) {
            throw new InvalidArgumentException('Data kamar tidak ditemukan.');
        }

        $oldStatus = (string) $roomRow['status_kamar'];
        if ($oldStatus !== $newStatus) {
            $stmtUpd = $pdo->prepare('UPDATE rooms SET status_kamar = ? WHERE room_id = ?');
            $stmtUpd->execute([$newStatus, $roomId]);
        }

        $pdo->commit();

        $statusLabels = [
            'Tersedia' => 'Siap / Bersih',
            'Terisi' => 'Penuh / Terisi',
            'Kotor' => 'Kotor',
            'Maintenance' => 'Perbaikan',
        ];
        $newLabel = $statusLabels[$newStatus] ?? $newStatus;
        $overview = fetchRoomStatusOverview($pdo);
        $updatedRoom = null;
        foreach ($overview['rooms'] as $item) {
            if ((int) $item['room_id'] === $roomId) {
                $updatedRoom = $item;
                break;
            }
        }

        sendJsonResponse([
            'status' => 'ok',
            'message' => sprintf('Status Kamar %s diperbarui menjadi %s (%s).', $roomRow['room_no'], $newLabel, $newStatus),
            'room' => $updatedRoom,
            'room_status_overview' => $overview,
        ]);
    }

    if ($action === 'create') {
        $guestMode = trim((string) ($input['guest_mode'] ?? 'existing'));
        $checkIn = trim((string) ($input['check_in'] ?? ''));
        $checkOut = trim((string) ($input['check_out'] ?? ''));
        $initialStage = trim((string) ($input['initial_stage'] ?? 'Draft'));
        $roomIds = array_values(array_unique(array_filter(array_map('intval', (array) ($input['room_ids'] ?? [])), static fn(int $id): bool => $id > 0)));

        if (!in_array($initialStage, ['Draft', 'Confirmed'], true)) {
            $initialStage = 'Draft';
        }
        $nights = validateBookingDates($checkIn, $checkOut);
        if ($roomIds === []) {
            throw new InvalidArgumentException('Pilih minimal 1 kamar untuk membuat booking.');
        }

        $pdo->beginTransaction();

        if ($guestMode === 'new') {
            $nama = trim((string) ($input['guest_nama'] ?? ''));
            $noIdentitas = trim((string) ($input['guest_no_identitas'] ?? ''));
            $kontak = trim((string) ($input['guest_kontak'] ?? ''));
            $alamat = trim((string) ($input['guest_alamat'] ?? ''));
            if ($nama === '') {
                throw new InvalidArgumentException('Nama tamu baru wajib diisi.');
            }
            $stmtG = $pdo->prepare('INSERT INTO guests (nama, no_identitas, kontak, alamat) VALUES (?, ?, ?, ?)');
            $stmtG->execute([
                $nama,
                $noIdentitas !== '' ? $noIdentitas : null,
                $kontak !== '' ? $kontak : null,
                $alamat !== '' ? $alamat : null,
            ]);
            $guestId = (int) $pdo->lastInsertId();
        } else {
            $guestId = (int) ($input['guest_id'] ?? 0);
            $stmtCheckG = $pdo->prepare('SELECT guest_id FROM guests WHERE guest_id = ?');
            $stmtCheckG->execute([$guestId]);
            if (!$stmtCheckG->fetchColumn()) {
                throw new InvalidArgumentException('Data tamu yang dipilih tidak ditemukan.');
            }
        }

        $conflicts = findRoomConflicts($pdo, $roomIds, $checkIn, $checkOut, 0);
        if ($conflicts !== []) {
            throw new RuntimeException('Double booking dicegah: ' . $conflicts[0]['reason']);
        }

        $stmtRes = $pdo->prepare("INSERT INTO reservations (guest_id, check_in, check_out, status) VALUES (?, ?, ?, 'Booking')");
        $stmtRes->execute([$guestId, $checkIn, $checkOut]);
        $reservationId = (int) $pdo->lastInsertId();

        $placeholders = implode(',', array_fill(0, count($roomIds), '?'));
        $stmtRates = $pdo->prepare("
            SELECT rm.room_id, rt.tarif_dasar
            FROM rooms rm
            JOIN room_types rt ON rt.room_type_id = rm.room_type_id
            WHERE rm.room_id IN ($placeholders)
        ");
        $stmtRates->execute($roomIds);
        $rateMap = [];
        foreach ($stmtRates->fetchAll() as $rRow) {
            $rateMap[(int) $rRow['room_id']] = (float) $rRow['tarif_dasar'];
        }

        $stmtRr = $pdo->prepare('INSERT INTO reservation_rooms (reservation_id, room_id, tarif) VALUES (?, ?, ?)');
        foreach ($roomIds as $rid) {
            if (!isset($rateMap[$rid])) {
                throw new InvalidArgumentException("Kamar ID $rid tidak valid.");
            }
            $stmtRr->execute([$reservationId, $rid, $rateMap[$rid]]);
        }

        $pdo->commit();
        setReservationDraftFlag($reservationId, $initialStage === 'Draft');

        $created = fetchSingleReservationSummary($pdo, $reservationId);
        sendJsonResponse([
            'status' => 'ok',
            'message' => sprintf('Booking #%d berhasil disimpan sebagai %s (%d malam).', $reservationId, $initialStage, $nights),
            'booking' => $created,
        ], 201);
    }

    if ($action === 'update') {
        $reservationId = (int) ($input['reservation_id'] ?? 0);
        $current = fetchSingleReservationSummary($pdo, $reservationId);
        if ($current === null) {
            throw new InvalidArgumentException('Data reservasi tidak ditemukan.');
        }
        if (!$current['can_edit']) {
            throw new RuntimeException('Dokumen dengan status ' . $current['erp_stage'] . ' tidak dapat diubah sesuai aturan kontrol ERP.');
        }

        $checkIn = trim((string) ($input['check_in'] ?? ''));
        $checkOut = trim((string) ($input['check_out'] ?? ''));
        $guestId = (int) ($input['guest_id'] ?? $current['guest_id']);
        $roomIds = array_values(array_unique(array_filter(array_map('intval', (array) ($input['room_ids'] ?? [])), static fn(int $id): bool => $id > 0)));

        $nights = validateBookingDates($checkIn, $checkOut);
        if ($roomIds === []) {
            throw new InvalidArgumentException('Pilih minimal 1 kamar.');
        }

        $pdo->beginTransaction();

        $stmtCheckG = $pdo->prepare('SELECT guest_id FROM guests WHERE guest_id = ?');
        $stmtCheckG->execute([$guestId]);
        if (!$stmtCheckG->fetchColumn()) {
            throw new InvalidArgumentException('Data tamu tidak ditemukan.');
        }

        $conflicts = findRoomConflicts($pdo, $roomIds, $checkIn, $checkOut, $reservationId);
        if ($conflicts !== []) {
            throw new RuntimeException('Double booking dicegah: ' . $conflicts[0]['reason']);
        }

        $stmtUpd = $pdo->prepare('UPDATE reservations SET guest_id = ?, check_in = ?, check_out = ? WHERE reservation_id = ?');
        $stmtUpd->execute([$guestId, $checkIn, $checkOut, $reservationId]);

        $pdo->prepare('DELETE FROM reservation_rooms WHERE reservation_id = ?')->execute([$reservationId]);

        $placeholders = implode(',', array_fill(0, count($roomIds), '?'));
        $stmtRates = $pdo->prepare("
            SELECT rm.room_id, rt.tarif_dasar
            FROM rooms rm
            JOIN room_types rt ON rt.room_type_id = rm.room_type_id
            WHERE rm.room_id IN ($placeholders)
        ");
        $stmtRates->execute($roomIds);
        $rateMap = [];
        foreach ($stmtRates->fetchAll() as $rRow) {
            $rateMap[(int) $rRow['room_id']] = (float) $rRow['tarif_dasar'];
        }

        $stmtRr = $pdo->prepare('INSERT INTO reservation_rooms (reservation_id, room_id, tarif) VALUES (?, ?, ?)');
        foreach ($roomIds as $rid) {
            if (!isset($rateMap[$rid])) {
                throw new InvalidArgumentException("Kamar ID $rid tidak valid.");
            }
            $stmtRr->execute([$reservationId, $rid, $rateMap[$rid]]);
        }

        $pdo->commit();

        $updated = fetchSingleReservationSummary($pdo, $reservationId);
        sendJsonResponse([
            'status' => 'ok',
            'message' => sprintf('Reservasi #%d berhasil diperbarui (%d malam).', $reservationId, $nights),
            'booking' => $updated,
        ]);
    }

    if ($action === 'transition') {
        $reservationId = (int) ($input['reservation_id'] ?? 0);
        $targetStage = trim((string) ($input['target_stage'] ?? ''));

        $current = fetchSingleReservationSummary($pdo, $reservationId);
        if ($current === null) {
            throw new InvalidArgumentException('Data reservasi tidak ditemukan.');
        }

        $fromStage = $current['erp_stage'];
        $allowedTransitions = [
            'Draft' => ['Confirmed', 'Cancelled'],
            'Confirmed' => ['Checked In', 'Cancelled'],
            'Checked In' => ['Checked Out'],
            'Checked Out' => ['Closed'],
        ];

        if (!isset($allowedTransitions[$fromStage]) || !in_array($targetStage, $allowedTransitions[$fromStage], true)) {
            throw new RuntimeException("Transisi dari tahap '$fromStage' ke '$targetStage' tidak diizinkan oleh alur ERP.");
        }

        $pdo->beginTransaction();

        if ($targetStage === 'Confirmed') {
            $conflicts = findRoomConflicts($pdo, $current['room_ids'], $current['check_in'], $current['check_out'], $reservationId);
            if ($conflicts !== []) {
                throw new RuntimeException('Gagal konfirmasi: ' . $conflicts[0]['reason']);
            }
            $pdo->commit();
            setReservationDraftFlag($reservationId, false);
            $msg = "Reservasi #$reservationId berhasil dikonfirmasi (Confirmed).";
        } elseif ($targetStage === 'Checked In') {
            $conflicts = findRoomConflicts($pdo, $current['room_ids'], $current['check_in'], $current['check_out'], $reservationId);
            if ($conflicts !== []) {
                throw new RuntimeException('Gagal Check-In: ' . $conflicts[0]['reason']);
            }
            $pdo->prepare("UPDATE reservations SET status = 'Check-in' WHERE reservation_id = ?")->execute([$reservationId]);
            if ($current['room_ids'] !== []) {
                $ph = implode(',', array_fill(0, count($current['room_ids']), '?'));
                $pdo->prepare("UPDATE rooms SET status_kamar = 'Terisi' WHERE room_id IN ($ph)")->execute($current['room_ids']);
            }
            $pdo->commit();
            setReservationDraftFlag($reservationId, false);
            $msg = "Check-In Reservasi #$reservationId berhasil diproses. Status kamar diperbarui menjadi Terisi.";
        } elseif ($targetStage === 'Checked Out') {
            $pdo->prepare("UPDATE reservations SET status = 'Check-out' WHERE reservation_id = ?")->execute([$reservationId]);
            if ($current['room_ids'] !== []) {
                $ph = implode(',', array_fill(0, count($current['room_ids']), '?'));
                $pdo->prepare("UPDATE rooms SET status_kamar = 'Kotor' WHERE room_id IN ($ph)")->execute($current['room_ids']);
            }

            // Buat atau perbarui Draft Invoice di tabel invoices
            $totalInvoice = (float) $current['total_tagihan'];
            $stmtInvCheck = $pdo->prepare('SELECT invoice_id, dibayar, status FROM invoices WHERE reservation_id = ? LIMIT 1');
            $stmtInvCheck->execute([$reservationId]);
            $existingInv = $stmtInvCheck->fetch();

            if (!$existingInv) {
                $stmtInsInv = $pdo->prepare("
                    INSERT INTO invoices (reservation_id, total, dibayar, status, status_bayar)
                    VALUES (?, ?, 0.00, 'Draft', 'Belum Lunas')
                ");
                $stmtInsInv->execute([$reservationId, $totalInvoice]);
            } else {
                $dibayar = (float) $existingInv['dibayar'];
                $statusBayar = $dibayar >= $totalInvoice ? 'Lunas' : ($dibayar > 0 ? 'Sebagian' : 'Belum Lunas');
                $stmtUpdInv = $pdo->prepare('UPDATE invoices SET total = ?, status_bayar = ? WHERE invoice_id = ?');
                $stmtUpdInv->execute([$totalInvoice, $statusBayar, (int) $existingInv['invoice_id']]);
            }

            // Catat pemakaian standar amenities ke stock_movements jika belum pernah dicatat untuk reservasi ini
            $stmtSmCheck = $pdo->prepare("SELECT COUNT(*) FROM stock_movements WHERE sumber = 'Pemakaian' AND ref_id = ?");
            $stmtSmCheck->execute([$reservationId]);
            if ((int) $stmtSmCheck->fetchColumn() === 0 && $current['rooms'] !== []) {
                $amenitiesByRt = fetchAmenitiesByRoomTypeId($pdo);
                $nights = (int) $current['lama_menginap'];
                $neededByMaterial = [];
                foreach ($current['rooms'] as $rm) {
                    $rtId = (int) $rm['room_type_id'];
                    foreach ($amenitiesByRt[$rtId] ?? [] as $am) {
                        $mid = (int) $am['material_id'];
                        $neededByMaterial[$mid] = ($neededByMaterial[$mid] ?? 0.0) + ((float) $am['qty_per_kamar_malam'] * $nights);
                    }
                }
                if ($neededByMaterial !== []) {
                    $stmtSmIns = $pdo->prepare("
                        INSERT INTO stock_movements (material_id, tanggal, tipe, qty, sumber, ref_id, keterangan, user_id)
                        VALUES (?, NOW(), 'OUT', ?, 'Pemakaian', ?, ?, ?)
                    ");
                    $ket = "Amenities reservasi #$reservationId";
                    $authUserId = isset($authUser['user_id']) ? (int) $authUser['user_id'] : null;
                    foreach ($neededByMaterial as $mid => $qtyOut) {
                        if ($qtyOut > 0) {
                            $stmtSmIns->execute([$mid, $qtyOut, $reservationId, $ket, $authUserId]);
                        }
                    }
                }
            }

            $pdo->commit();
            $msg = "Check-Out Reservasi #$reservationId selesai. Draft Invoice dibuat dan status kamar menjadi Kotor.";
        } elseif ($targetStage === 'Closed') {
            $totalInvoice = (float) $current['total_tagihan'];
            if (isset($input['dibayar']) && $input['dibayar'] !== '') {
                $rawDibayar = $input['dibayar'];
                if (is_string($rawDibayar)) {
                    $cleanDibayar = preg_replace('/\D+/', '', $rawDibayar);
                    if ($cleanDibayar === null || $cleanDibayar === '') {
                        throw new InvalidArgumentException('Nominal pembayaran tidak valid.');
                    }
                    $paymentAmount = (float) $cleanDibayar;
                } else {
                    $paymentAmount = (float) $rawDibayar;
                }
            } else {
                $paymentAmount = $totalInvoice;
            }
            if ($paymentAmount < 0) {
                throw new InvalidArgumentException('Nominal pembayaran tidak boleh kurang dari Rp 0.');
            }
            if ($paymentAmount > $totalInvoice) {
                throw new InvalidArgumentException(sprintf(
                    'Nominal pembayaran (Rp %s) melebihi total tagihan (Rp %s).',
                    number_format($paymentAmount, 0, ',', '.'),
                    number_format($totalInvoice, 0, ',', '.')
                ));
            }
            $statusBayar = $paymentAmount >= $totalInvoice ? 'Lunas' : ($paymentAmount > 0 ? 'Sebagian' : 'Belum Lunas');

            $tanggalBayar = trim((string) ($input['tanggal_bayar'] ?? date('Y-m-d')));
            $dtPay = DateTimeImmutable::createFromFormat('Y-m-d', $tanggalBayar);
            if (!$dtPay || $dtPay->format('Y-m-d') !== $tanggalBayar) {
                $tanggalBayar = date('Y-m-d');
            }
            $metodeBayar = trim((string) ($input['metode_bayar'] ?? 'Tunai'));
            if (!in_array($metodeBayar, ['Tunai', 'Transfer Bank', 'QRIS', 'Kartu Debit/Kredit'], true)) {
                $metodeBayar = 'Tunai';
            }

            $stmtInvCheck = $pdo->prepare('SELECT invoice_id, dibayar FROM invoices WHERE reservation_id = ? LIMIT 1 FOR UPDATE');
            $stmtInvCheck->execute([$reservationId]);
            $existingInvRow = $stmtInvCheck->fetch();
            $prevDibayar = $existingInvRow ? (float) $existingInvRow['dibayar'] : 0.0;
            $invId = $existingInvRow ? (int) $existingInvRow['invoice_id'] : 0;

            if ($invId > 0) {
                $stmtUpdInv = $pdo->prepare("
                    UPDATE invoices
                    SET total = ?, dibayar = ?, status = 'Posted', status_bayar = ?
                    WHERE invoice_id = ?
                ");
                $stmtUpdInv->execute([$totalInvoice, $paymentAmount, $statusBayar, $invId]);
            } else {
                $stmtInsInv = $pdo->prepare("
                    INSERT INTO invoices (reservation_id, total, dibayar, status, status_bayar)
                    VALUES (?, ?, ?, 'Posted', ?)
                ");
                $stmtInsInv->execute([$reservationId, $totalInvoice, $paymentAmount, $statusBayar]);
                $invId = (int) $pdo->lastInsertId();
            }

            $deltaBayar = $paymentAmount - $prevDibayar;
            if ($deltaBayar > 0.0 && $invId > 0) {
                $stmtPayIns = $pdo->prepare('
                    INSERT INTO invoice_payments (invoice_id, reservation_id, tanggal_bayar, jumlah_bayar, metode_bayar, keterangan)
                    VALUES (?, ?, ?, ?, ?, ?)
                ');
                $stmtPayIns->execute([
                    $invId,
                    $reservationId,
                    $tanggalBayar,
                    $deltaBayar,
                    $metodeBayar,
                    sprintf('Pembayaran Post & Close Invoice #%d', $invId),
                ]);
            }

            $pdo->commit();
            $msg = "Invoice Reservasi #$reservationId berhasil diposting & ditutup (Closed / $statusBayar).";
        } else {
            // Cancelled
            $pdo->prepare("UPDATE reservations SET status = 'Batal' WHERE reservation_id = ?")->execute([$reservationId]);
            $pdo->commit();
            setReservationDraftFlag($reservationId, false);
            $msg = "Reservasi #$reservationId telah dibatalkan (Cancelled).";
        }

        $after = fetchSingleReservationSummary($pdo, $reservationId);
        sendJsonResponse([
            'status' => 'ok',
            'message' => $msg,
            'booking' => $after,
        ]);
    }

    if ($action === 'delete') {
        $reservationId = (int) ($input['reservation_id'] ?? ($_GET['reservation_id'] ?? 0));
        $current = fetchSingleReservationSummary($pdo, $reservationId);
        if ($current === null) {
            throw new InvalidArgumentException('Data reservasi tidak ditemukan.');
        }
        if (!$current['can_delete']) {
            throw new RuntimeException(
                'Reservasi berstatus ' . $current['erp_stage'] . ' tidak dapat dihapus. Hanya status Draft atau Cancelled yang diizinkan dihapus.'
            );
        }

        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM folio_charges WHERE reservation_id = ?')->execute([$reservationId]);
        $pdo->prepare('DELETE FROM invoices WHERE reservation_id = ?')->execute([$reservationId]);
        $pdo->prepare('DELETE FROM reservation_rooms WHERE reservation_id = ?')->execute([$reservationId]);
        $pdo->prepare('DELETE FROM reservations WHERE reservation_id = ?')->execute([$reservationId]);
        $pdo->commit();

        setReservationDraftFlag($reservationId, false);

        sendJsonResponse([
            'status' => 'ok',
            'message' => "Reservasi #$reservationId ({$current['nama_tamu']}) berhasil dihapus permanen.",
        ]);
    }

    throw new InvalidArgumentException('Aksi tidak dikenali.');
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()], 422);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse([
        'status' => 'error',
        'message' => 'Kesalahan database MySQL: ' . $e->getMessage(),
    ], 500);
} catch (RuntimeException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()], 409);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse([
        'status' => 'error',
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage(),
    ], 500);
}
