<?php
declare(strict_types=1);

// Isolate OpenSSL from allocation and binary framing costs.
// Benchmark only; not a production protocol.
function median(callable $fn, int $iterations): float
{
    for ($i = 0; $i < 10; ++$i) { $fn(); }
    $samples = [];
    for ($round = 0; $round < 5; ++$round) {
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) { $fn(); }
        $samples[] = (hrtime(true) - $start) / $iterations / 1000;
    }
    sort($samples);
    return round($samples[2], 3);
}
$key = random_bytes(32);
$aad = 'gemvc-aes-profile-v1';
$rows = [];
foreach ([256, 480, 496, 512, 640, 768, 896, 960, 1000, 1020, 1023, 1024, 1025, 1280, 2048] as $kib) {
    $body = str_repeat('x', $kib * 1024);
    $nonce = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($body, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
    if ($cipher === false) { throw new RuntimeException('Encryption failed.'); }
    $packet = $nonce . $tag . $cipher;
    $direct = static fn() => openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
    $framed = static fn() => openssl_decrypt(substr($packet, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($packet, 0, 12), substr($packet, 12, 16), $aad);
    if ($direct() !== $body || $framed() !== $body) { throw new RuntimeException('Round trip failed.'); }
    // Simulate HTTP metadata parsing without copying the ciphertext body.
    $nonceHeader = base64_encode($nonce);
    $tagHeader = base64_encode($tag);
    $detached = static function () use ($cipher, $key, $nonceHeader, $tagHeader, $aad) {
        $iv = base64_decode($nonceHeader, true);
        $authTag = base64_decode($tagHeader, true);
        if ($iv === false || strlen($iv) !== 12 || $authTag === false || strlen($authTag) !== 16) {
            throw new RuntimeException('Invalid fixture metadata.');
        }
        return openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $authTag, $aad);
    };
    if ($detached() !== $body) { throw new RuntimeException('Detached round trip failed.'); }
    $operations = [
        'decrypt_detached_headers' => $detached,
        'encrypt_raw' => static function () use ($body, $key, $aad) {
            $iv = random_bytes(12); $t = '';
            return openssl_encrypt($body, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $t, $aad, 16);
        },
        'decrypt_raw' => $direct,
        'packet_extract' => static fn() => substr($packet, 28),
        'packet_concat' => static fn() => $nonce . $tag . $cipher,
        'decrypt_framed' => $framed,
    ];
    $row = ['kib' => $kib];
    foreach ($operations as $name => $fn) {
        $row[$name] = median($fn, 100);
        memory_reset_peak_usage();
        $baseline = memory_get_usage(false);
        $output = $fn();
        $row[$name . '_peak_delta_bytes'] = memory_get_peak_usage(false) - $baseline;
        unset($output);
    }
    $rows[] = $row;
}
echo json_encode(['php' => PHP_VERSION, 'openssl' => OPENSSL_VERSION_TEXT, 'zend_alloc' => getenv('USE_ZEND_ALLOC'), 'memory_limit' => ini_get('memory_limit'), 'unit' => 'us', 'results' => $rows], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
