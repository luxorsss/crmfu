<?php
require_once '../includes/config.php';
require_once '../includes/functions.php';

try {
    // 🔥 Hitung semua skor RFM langsung di SQL — konsisten dengan get_penerima.php
    $stmt = $pdo->query("
        SELECT
            p.id,
            DATEDIFF(CURDATE(), MAX(t.tanggal_transaksi)) AS recency_hari,
            COUNT(DISTINCT t.id) AS frequency,
            COALESCE(SUM(dt.harga), 0) AS monetary
        FROM pelanggan p
        INNER JOIN transaksi t 
            ON p.id = t.pelanggan_id 
            AND t.status = 'selesai'
        INNER JOIN detail_transaksi dt 
            ON t.id = dt.transaksi_id
        GROUP BY p.id
    ");

    $updates = [];
    while ($row = $stmt->fetch()) {
        $days = (int)$row['recency_hari'];
        $freq = (int)$row['frequency'];
        $monetary = (float)$row['monetary'];

        // Hitung skor R (1-5)
        $R = $days <= 7 ? 5 : ($days <= 30 ? 4 : ($days <= 90 ? 3 : ($days <= 180 ? 2 : 1)));
        // Hitung skor F (1-5)
        $F = match($freq) { 1 => 1, 2 => 3, 3,4,5 => 4, default => 5 };
        // Hitung skor M (1-5)
        $M = $monetary <= 30000 ? 1 : ($monetary <= 120000 ? 2 : ($monetary <= 300000 ? 3 : ($monetary <= 600000 ? 4 : 5)));

        $segment = getRfmSegment($R, $F, $M);
        $updates[] = [$R, $F, $M, $segment, $row['id']];
    }

    // Lakukan update batch
    if (!empty($updates)) {
        $pdo->beginTransaction();
        $updateStmt = $pdo->prepare("
            UPDATE pelanggan 
            SET 
                rfm_recency = ?, 
                rfm_frequency = ?, 
                rfm_monetary = ?, 
                rfm_segment = ? 
            WHERE id = ?
        ");
        foreach ($updates as $params) {
            $updateStmt->execute($params);
        }
        $pdo->commit();
    }

    // Tetapkan 'Others' hanya untuk yang TIDAK PERNAH punya transaksi selesai
    $pdo->exec("
        UPDATE pelanggan 
        SET rfm_recency = NULL, rfm_frequency = NULL, rfm_monetary = NULL, rfm_segment = 'Others'
        WHERE id NOT IN (
            SELECT DISTINCT pelanggan_id 
            FROM transaksi 
            WHERE status = 'selesai'
        )
    ");

    echo json_encode([
        'success' => true,
        'updated' => count($updates),
        'message' => '✅ Segmentasi berhasil diperbarui. ' . count($updates) . ' pelanggan diproses.'
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollback();
    }
    error_log('Error update_segmentasi: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => '❌ Gagal memperbarui segmentasi: ' . $e->getMessage()
    ]);
}