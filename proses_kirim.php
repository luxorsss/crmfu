<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

// === 🔧 MODE UJI (HANYA UNTUK DEVELOPMENT) ===
$MODE_UJI = false;               // Ganti jadi false saat produksi
$NOMOR_UJI = '6285780146447';   // Ganti dengan nomor WA-mu (format 628...)
$NAMA_UJI = 'Admin Uji';
// ============================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die('Akses tidak diizinkan.');
}

$tipe_pesan = $_POST['tipe_pesan'] ?? 'text';
$pesan_template = trim($tipe_pesan === 'text' ? ($_POST['pesan'] ?? '') : ($_POST['caption'] ?? ''));
$segments = !empty($_POST['segments']) ? explode(',', $_POST['segments']) : [];
$include_produk = json_decode($_POST['include_produk_json'] ?? '[]', true);
$exclude_produk = json_decode($_POST['exclude_produk_json'] ?? '[]', true);
$wa_account_id = (int)($_POST['wa_account_id'] ?? 0);
$link_gambar = trim($_POST['link_gambar'] ?? '');

$tgl_mulai = !empty($_POST['tanggal_mulai']) ? $_POST['tanggal_mulai'] : null;
$tgl_akhir = !empty($_POST['tanggal_akhir']) ? $_POST['tanggal_akhir'] : null;

if ($tipe_pesan === 'text' && empty($pesan_template)) {
    die('Pesan teks tidak boleh kosong.');
}
if ($tipe_pesan === 'image' && empty($link_gambar)) {
    die('URL gambar wajib diisi.');
}
if (!$wa_account_id) {
    die('Pilih akun WhatsApp terlebih dahulu.');
}

$stmt = $pdo->prepare("SELECT api_key, api_url FROM onesender_config WHERE id = ?");
$stmt->execute([$wa_account_id]);
$wa_config = $stmt->fetch();
if (!$wa_config) {
    die('Akun WhatsApp tidak ditemukan.');
}

// === Query segmentasi (sama dengan preview) ===
$where = "t.status = 'selesai'";
$params = [];

if ($tgl_mulai && $tgl_akhir) {
    $where .= " AND t.tanggal_transaksi BETWEEN ? AND ?";
    $params[] = $tgl_mulai . ' 00:00:00';
    $params[] = $tgl_akhir . ' 23:59:59';
}

$sql = "
SELECT
    p.id, p.nama, p.nomor_wa,
    MAX(t.tanggal_transaksi) AS last_transaction,
    DATEDIFF(CURDATE(), MAX(t.tanggal_transaksi)) AS days_since_last,
    COUNT(t.id) AS total_transaksi,
    COALESCE(SUM(dt.harga), 0) AS total_spending
FROM pelanggan p
JOIN transaksi t ON p.id = t.pelanggan_id
JOIN detail_transaksi dt ON t.id = dt.transaksi_id
WHERE $where
";

if (!empty($include_produk)) {
    $placeholders = str_repeat('?,', count($include_produk) - 1) . '?';
    $sql .= " AND dt.produk_id IN ($placeholders)";
    $params = array_merge($params, $include_produk);
}

$sql .= " GROUP BY p.id, p.nama, p.nomor_wa ";
$sql .= " ORDER BY p.id ASC "; // ← TAMBAHKAN INI

if (!empty($exclude_produk)) {
    $placeholders_ex = str_repeat('?,', count($exclude_produk) - 1) . '?';
    $sql .= " HAVING p.id NOT IN (
        SELECT DISTINCT p2.id
        FROM pelanggan p2
        JOIN transaksi t2 ON p2.id = t2.pelanggan_id AND t2.status = 'selesai'
        JOIN detail_transaksi dt2 ON t2.id = dt2.transaksi_id
        WHERE dt2.produk_id IN ($placeholders_ex)
    )";
    $params = array_merge($params, $exclude_produk);
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$results = $stmt->fetchAll();

$penerima = [];
foreach ($results as $row) {
    $R = (int)$row['days_since_last'];
    $F = (int)$row['total_transaksi'];
    $M = (float)$row['total_spending'];

    $R_skor = $R <= 30 ? 5 : ($R <= 60 ? 4 : ($R <= 120 ? 3 : ($R <= 240 ? 2 : 1)));
    $F_skor = match($F) { 1 => 1, 2 => 2, 3 => 3, 4,5 => 4, default => 5 };
    $M_skor = $M <= 50000 ? 1 : ($M <= 100000 ? 2 : ($M <= 150000 ? 3 : ($M <= 500000 ? 4 : 5)));

    $segment = getRfmSegment($R_skor, $F_skor, $M_skor);
    if (!empty($segments) && !in_array($segment, $segments)) continue;

    $penerima[] = [
        'nama' => htmlspecialchars($row['nama'], ENT_QUOTES, 'UTF-8'),
        'nomor_wa' => normalizeWa($row['nomor_wa'])
    ];
}

// === 🔢 BATASI BERDASARKAN BATCH (No. Urut) ===
$urut_awal = (int)($_POST['urut_awal'] ?? 1);
$urut_akhir = (int)($_POST['urut_akhir'] ?? 100);

// Pastikan urut_awal ≥ 1
$urut_awal = max(1, $urut_awal);
$urut_akhir = max($urut_awal, $urut_akhir);

// Ambil subset berdasarkan nomor urut (1-based index)
$jumlah_total = count($penerima);
if ($urut_awal > $jumlah_total) {
    die('<h3>❌ Tidak ada penerima di rentang tersebut.</h3><a href="javascript:history.back()">← Kembali</a>');
}

// array_slice pakai 0-based index → kurangi 1 dari urut_awal
$offset = $urut_awal - 1;
$length = $urut_akhir - $urut_awal + 1;
$penerima = array_slice($penerima, $offset, $length);
// ===========================================

if (empty($penerima)) {
    die('<h3>❌ Tidak ada penerima yang sesuai filter.</h3><a href="javascript:history.back()">← Kembali</a>');
}

// === Siapkan pesan ===
$messages = [];
foreach ($penerima as $p) {
    if (strlen($p['nomor_wa']) < 10) continue;

    if ($tipe_pesan === 'text') {
        $pesan_final = str_replace('[nama]', $p['nama'], $pesan_template);
        // 🔸 OneSender butuh STRING langsung, bukan objek
        $messages[] = [
			'recipient_type' => 'individual',
			'to' => $p['nomor_wa'],
			'type' => 'text',
			'text' => [
				'body' => $pesan_final  // ✅ Sesuai dokumentasi: objek dengan key "body"
			]
		];
    } else {
        $caption_final = str_replace('[nama]', $p['nama'], $pesan_template ?: '');
        $messages[] = [
            'recipient_type' => 'individual',
            'to' => $p['nomor_wa'],
            'type' => 'image',
            'image' => [
                'link' => $link_gambar,
                'caption' => $caption_final
            ]
        ];
    }
}

if (empty($messages)) {
    die('<h3>❌ Tidak ada nomor valid untuk dikirim.</h3><a href="javascript:history.back()">← Kembali</a>');
}

// === 🔁 MODE UJI: kirim hanya ke nomor kamu ===
if ($MODE_UJI) {
    $contoh = $messages[0];
    if ($tipe_pesan === 'text') {
        // Ambil isi teks contoh dan ganti nama
        $pesan_asli = $contoh['text'];
        $pesan_uji = str_replace($penerima[0]['nama'], $NAMA_UJI, $pesan_asli);
        $messages = [[
            'recipient_type' => 'individual',
            'to' => normalizeWa($NOMOR_UJI),
            'type' => 'text',
            'text' => [
				'body' => $pesan_uji
			]
        ]];
    } else {
        $caption_asli = $contoh['image']['caption'];
        $pesan_uji = str_replace($penerima[0]['nama'], $NAMA_UJI, $caption_asli);
        $messages = [[
            'recipient_type' => 'individual',
            'to' => normalizeWa($NOMOR_UJI),
            'type' => 'image',
            'image' => [
                'link' => $link_gambar,
                'caption' => $pesan_uji
            ]
        ]];
    }
}
// === 🔚 AKHIR MODE UJI ===

// === Kirim ke OneSender ===
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $wa_config['api_url'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 60,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($messages, JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $wa_config['api_key'],
        'Content-Type: application/json'
    ]
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <title>Hasil Pengiriman</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; padding: 24px; background: #f0f2f5; }
    .card { max-width: 600px; margin: 0 auto; background: white; padding: 28px; border-radius: 14px; box-shadow: 0 6px 16px rgba(0,0,0,0.08); }
    .success { color: #06d6a0; font-weight: 600; }
    .error { color: #ef476f; font-weight: 600; }
    .warning { background: #fff8e1; color: #5d4037; padding: 12px; border-radius: 8px; margin: 14px 0; font-size: 14px; }
    pre { background: #2d2d2d; color: #f8f8f2; padding: 14px; border-radius: 8px; overflow: auto; margin-top: 12px; }
  </style>
</head>
<body>
  <div class="card">
    <h2>📤 Hasil Pengiriman Pesan</h2>
    
    <?php if ($MODE_UJI): ?>
      <div class="warning">
        ⚠️ <strong>MODE UJI AKTIF</strong><br>
        Pesan hanya dikirim ke: <code><?= htmlspecialchars($NOMOR_UJI) ?></code>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <p class="error">❌ Gagal koneksi ke OneSender:<br><?= htmlspecialchars($error) ?></p>
    <?php elseif ($httpCode !== 200): ?>
      <p class="error">❌ OneSender respons: HTTP <?= $httpCode ?></p>
      <pre><?= htmlspecialchars(substr($response, 0, 500)) ?></pre>
    <?php else: ?>
      <p class="success">✅ Pesan berhasil dikirim ke <strong><?= count($messages) ?></strong> penerima.</p>
      <p><small>Respons: <?= htmlspecialchars(substr($response, 0, 100)) ?>...</small></p>
    <?php endif; ?>
    
    <br>
    <a href="kirim_pesan.php" style="display:inline-block; padding:10px 20px; background:#4361ee; color:white; text-decoration:none; border-radius:8px; font-weight:600;">
      ← Kirim Lagi
    </a>
  </div>
</body>
</html>