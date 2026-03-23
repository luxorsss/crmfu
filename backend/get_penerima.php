<?php
error_reporting(E_ALL);
header('Content-Type: application/json');

// Koneksi DB — sesuaikan jika pakai config terpusat
$host = 'localhost';
$dbname = 'wegqxcgv_crm';
$username = 'wegqxcgv_crm';
$password = '_N8t8mu07';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Koneksi database gagal']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    echo json_encode(['success' => false, 'error' => 'Invalid input']);
    exit;
}

$segments = $input['segments'] ?? [];
$include_produk = array_filter(array_map('intval', $input['include_produk'] ?? []));
$exclude_produk = array_filter(array_map('intval', $input['exclude_produk'] ?? []));

$tgl_mulai = null;
$tgl_akhir = null;
if (!empty($input['tanggal_mulai']) && !empty($input['tanggal_akhir'])) {
    $tgl_mulai = date('Y-m-d', strtotime($input['tanggal_mulai']));
    $tgl_akhir = date('Y-m-d', strtotime($input['tanggal_akhir']));
    if ($tgl_mulai === '1970-01-01' || $tgl_akhir === '1970-01-01') {
        $tgl_mulai = $tgl_akhir = null;
    }
}

// === LANGKAH 1: Dapatkan ID pelanggan yang memenuhi kriteria produk ===
$eligible_ids = [];

if (!empty($include_produk)) {
    $placeholders = str_repeat('?,', count($include_produk) - 1) . '?';
    $sql_in = "
        SELECT DISTINCT p.id
        FROM pelanggan p
        JOIN transaksi t ON p.id = t.pelanggan_id AND t.status = 'selesai'
        JOIN detail_transaksi dt ON t.id = dt.transaksi_id
        WHERE dt.produk_id IN ($placeholders)
    ";
    $stmt_in = $pdo->prepare($sql_in);
    $stmt_in->execute($include_produk);
    $eligible_ids = array_column($stmt_in->fetchAll(), 'id');
} else {
    $stmt_all = $pdo->query("
        SELECT DISTINCT p.id
        FROM pelanggan p
        JOIN transaksi t ON p.id = t.pelanggan_id AND t.status = 'selesai'
    ");
    $eligible_ids = array_column($stmt_all->fetchAll(), 'id');
}

if (!empty($exclude_produk)) {
    $placeholders_ex = str_repeat('?,', count($exclude_produk) - 1) . '?';
    $sql_ex = "
        SELECT DISTINCT p.id
        FROM pelanggan p
        JOIN transaksi t ON p.id = t.pelanggan_id AND t.status = 'selesai'
        JOIN detail_transaksi dt ON t.id = dt.transaksi_id
        WHERE dt.produk_id IN ($placeholders_ex)
    ";
    $stmt_ex = $pdo->prepare($sql_ex);
    $stmt_ex->execute($exclude_produk);
    $excluded_ids = array_column($stmt_ex->fetchAll(), 'id');
    $eligible_ids = array_values(array_diff($eligible_ids, $excluded_ids));
}

if (empty($eligible_ids)) {
    echo json_encode([
        'success' => true,
        'total' => 0,
        'total_batch' => 0,
        'penerima' => []
    ]);
    exit;
}

// === LANGKAH 2: Query RFM penuh untuk pelanggan yang lolos ===
$placeholders = str_repeat('?,', count($eligible_ids) - 1) . '?';
$where = "p.id IN ($placeholders)";
$params = $eligible_ids;

if ($tgl_mulai && $tgl_akhir) {
    $where .= " AND t.tanggal_transaksi BETWEEN ? AND ?";
    $params[] = $tgl_mulai . ' 00:00:00';
    $params[] = $tgl_akhir . ' 23:59:59';
}

if (!empty($segments)) {
    $seg_placeholders = str_repeat('?,', count($segments) - 1) . '?';
    $where .= " AND p.rfm_segment IN ($seg_placeholders)";
    $params = array_merge($params, $segments);
}

// 🔥 PENTING: ORDER BY agar urutan konsisten untuk batch
$sql = "
SELECT
    p.id,
    p.nama,
    p.nomor_wa,
    p.rfm_recency,
    p.rfm_frequency,
    p.rfm_monetary,
    p.rfm_segment,
    MAX(t.tanggal_transaksi) AS last_transaction,
    DATEDIFF(CURDATE(), MAX(t.tanggal_transaksi)) AS days_since_last,
    COUNT(DISTINCT t.id) AS total_transaksi,
    COALESCE(SUM(dt.harga), 0) AS total_spending
FROM pelanggan p
JOIN transaksi t ON p.id = t.pelanggan_id AND t.status = 'selesai'
JOIN detail_transaksi dt ON t.id = dt.transaksi_id
WHERE $where
GROUP BY p.id, p.nama, p.nomor_wa
ORDER BY p.id ASC  -- ✅ Urutan konsisten!
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$results = $stmt->fetchAll();

// Siapkan daftar penerima lengkap
$filtered = [];
foreach ($results as $row) {
    $R = (int)($row['rfm_recency'] ?? 1);
    $F = (int)($row['rfm_frequency'] ?? 1);
    $M = (int)($row['rfm_monetary'] ?? 1);
    $segment = $row['rfm_segment'] ?? 'Others';

    $filtered[] = [
        'id' => (int)$row['id'],
        'nama' => htmlspecialchars($row['nama'], ENT_QUOTES, 'UTF-8'),
        'nomor_wa' => $row['nomor_wa'],
        'pembelian_terakhir' => $row['last_transaction'] ? date('Y-m-d', strtotime($row['last_transaction'])) : '-',
        'recency_hari' => (int)$row['days_since_last'],
        'frekuensi' => (int)$row['total_transaksi'],
        'monetary' => (float)$row['total_spending'],
        'skor_rfm' => "$R-$F-$M",
        'segment' => $segment
    ];
}

// === LANGKAH 3: Handle Batch (Nomor Urut) ===
$urut_awal = (int)($input['urut_awal'] ?? 1);
$urut_akhir = (int)($input['urut_akhir'] ?? 100);
$urut_awal = max(1, $urut_awal);
$urut_akhir = max($urut_awal, $urut_akhir);

$total_sebelum_batch = count($filtered);
$offset = $urut_awal - 1;
$length = $urut_akhir - $urut_awal + 1;
$filtered_batch = array_slice($filtered, $offset, $length);

// === KIRIM RESPON ===
echo json_encode([
    'success' => true,
    'total' => $total_sebelum_batch,      // total semua yang lolos filter
    'total_batch' => count($filtered_batch),
    'penerima' => $filtered_batch
]);
exit;