<?php
// includes/functions.php

function normalizeWa($wa) {
    $wa = preg_replace('/[^0-9]/', '', $wa);
    if (empty($wa)) return '';
    if (substr($wa, 0, 1) === '0') {
        $wa = '62' . substr($wa, 1);
    } elseif (substr($wa, 0, 2) !== '62') {
        if (strlen($wa) <= 11) {
            $wa = '62' . $wa;
        }
    }
    return $wa;
}

function getRfmSegment($R, $F, $M) {
    $R = (int)$R;
    $F = (int)$F;
    $M = (int)$M;

    // ❄️ COLD — sekali beli, lama, value kecil
    if ($R == 1 && $F == 1 && $M == 1) {
        return 'Cold';
    }

    // ⚠️ RISK — pernah repeat, sekarang udah dingin
    if ($R <= 2 && $F >= 2 && $M >= 2) {
        return 'Risk';
    }

    // 🐋 WHALE — spend sangat besar, freq bebas
    if ($M >= 4 && $F >= 1) {
        return 'Whale';
    }

    // 🏆 CHAMP — sering beli, masih panas, value oke
    if ($R >= 4 && $F >= 3 && $M >= 3) {
        return 'Champ';
    }

    // 🔁 LOYAL — repeat 2x, masih lumayan baru
    if ($R >= 3 && $F == 2 && $M >= 2) {
        return 'Loyal';
    }

    // 💎 PRIME — baru beli & langsung spend lumayan
    if ($R == 5 && $F == 1 && $M >= 2) {
        return 'Prime';
    }

    // 🆕 NEW — baru beli & spend kecil
    if ($R == 5 && $F == 1 && $M == 1) {
        return 'New';
    }

    // 🔘 FALLBACK — gak masuk semua rule di atas
    return 'Others';
}
/**
 * Kirim pesan bulk ke OneSender
 * @param array $recipients Format: [['nomor' => '628...', 'pesan' => '...'], ...]
 * @param string $api_key
 * @param string $api_url
 * @return array Hasil kirim (sukses/gagal + respons)
 */
function sendBulkOneSender($recipients, $api_key, $api_url) {
    if (empty($recipients)) {
        return ['success' => false, 'error' => 'Tidak ada penerima'];
    }

    $messages = [];
    foreach ($recipients as $r) {
        $nomor = normalizeWa($r['nomor']);
        if (strlen($nomor) < 10) continue; // skip nomor tidak valid

        $messages[] = [
            'recipient_type' => 'individual',
            'to' => $nomor,
            'type' => 'text',
            'text' => ['body' => $r['pesan']]
        ];
    }

    if (empty($messages)) {
        return ['success' => false, 'error' => 'Tidak ada nomor valid untuk dikirim'];
    }

    $jsonPayload = json_encode($messages, JSON_UNESCAPED_UNICODE);
    if (!$jsonPayload) {
        return ['success' => false, 'error' => 'Gagal encode JSON: ' . json_last_error_msg()];
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $api_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $jsonPayload,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $api_key,
            'Content-Type: application/json'
        ]
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error) {
        return ['success' => false, 'error' => 'cURL error: ' . $error];
    }

    $decoded = json_decode($response, true);
    return [
        'success' => true,
        'http_code' => $httpCode,
        'response' => $decoded,
        'raw_response' => $response
    ];
}