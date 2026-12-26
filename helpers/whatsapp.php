<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

/**
 * Mengirim notifikasi WhatsApp ke self-hosted WA Gateway (https://wagw.pmi-jateng.or.id)
 * menggunakan cURL PHP. Pada mode dev (WA_GATEWAY_ENABLED=false), pesan dicatat ke log lokal.
 */
function kirim_wa(string $no_wa, string $pesan): array
{
    $target = normalize_wa($no_wa);
    if ($target === '') {
        return ['ok' => false, 'error' => 'Nomor WhatsApp kosong/tidak valid.'];
    }

    $enabled = filter_var(env_val('WA_GATEWAY_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
    if (!$enabled) {
        $logDir = BASE_PATH . '/storage';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $entry = '[' . date('Y-m-d H:i:s') . "] TO={$target} | MSG=" . str_replace("\n", ' ', $pesan) . PHP_EOL;
        @file_put_contents($logDir . '/wa_dev.log', $entry, FILE_APPEND);
        return ['ok' => true, 'simulated' => true, 'target' => $target];
    }

    $endpoint = (string) env_val('WA_GATEWAY_URL', 'https://wagw.pmi-jateng.or.id/api/send-message');
    $token    = (string) env_val('WA_GATEWAY_TOKEN', '');

    $payload = json_encode([
        'phone'   => $target,
        'number'  => $target,
        'message' => $pesan,
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $token,
        ],
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr !== '' || $httpCode < 200 || $httpCode >= 300) {
        $logDir = BASE_PATH . '/storage';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        @file_put_contents(
            $logDir . '/wa_error.log',
            '[' . date('Y-m-d H:i:s') . "] HTTP={$httpCode} ERR={$curlErr} TO={$target} RESP={$response}\n",
            FILE_APPEND
        );
        return ['ok' => false, 'http_code' => $httpCode, 'error' => $curlErr ?: 'HTTP ' . $httpCode];
    }

    return ['ok' => true, 'http_code' => $httpCode, 'response' => $response];
}
