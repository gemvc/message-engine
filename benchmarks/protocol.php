<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Gemvc\GemvcResponse\Decoder;
use Gemvc\GemvcResponse\Encoder;
use Gemvc\GemvcResponse\Envelope;
use Gemvc\GemvcResponse\JsonMemberGuard;

function measure(callable $operation, int $iterations): array
{
    for ($i = 0; $i < min(20, $iterations); ++$i) {
        $operation();
    }
    $samples = [];
    for ($round = 0; $round < 5; ++$round) {
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            $operation();
        }
        $samples[] = (hrtime(true) - $start) / $iterations / 1000;
    }
    sort($samples);
    $median = $samples[2];
    return ['median_us_per_message' => round($median, 3), 'messages_per_second' => round(1000000 / max($median, 0.001), 1), 'rounds_us' => array_map(static fn(float $v): float => round($v, 3), $samples)];
}

// Experimental benchmark only: NOT an authorization or production decoder.
function verifyFixture(string $body, string $signature, string $secret): void
{
    $expected = hash_hmac('sha256', "POST\n/api/Product/list\n1700000000\n" . hash('sha256', $body), $secret);
    if (!hash_equals($expected, $signature)) {
        throw new RuntimeException('Invalid fixture signature.');
    }
}

function experimentalDecode(string $body, string $signature, string $secret, ReflectionMethod $numeric): mixed
{
    if (strlen($body) > 1048576) {
        throw new RuntimeException('Fixture exceeds size limit.');
    }
    verifyFixture($body, $signature, $secret);
    return validateNativeFixture($body, $numeric);
}

function validateNativeFixture(string $body, ReflectionMethod $numeric): mixed
{
    $wire = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
    if (!$wire instanceof stdClass) {
        throw new RuntimeException('Invalid fixture envelope.');
    }
    $keys = array_keys(get_object_vars($wire));
    sort($keys);
    // Success-only fixture profile; not a general protocol validator.
    if ($keys !== ['code', 'data', 'errors', 'meta', 'status', 'version']
        || $wire->version !== 1 || $wire->status !== 200 || $wire->code !== 'SUCCESS'
        || $wire->errors !== [] || !$wire->meta instanceof stdClass) {
        throw new RuntimeException('Invalid fixture envelope.');
    }
    $numeric->invoke(null, $wire);
    return $wire;
}

// Benchmark-only AEAD framing: 12-byte nonce, 16-byte tag, raw ciphertext.
function encryptFixture(string $body, string $key, string $aad): string
{
    $nonce = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($body, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
    if ($ciphertext === false || strlen($tag) !== 16) {
        throw new RuntimeException('Fixture encryption failed.');
    }
    return $nonce . $tag . $ciphertext;
}

function decryptFixture(string $packet, string $key, string $aad): string
{
    if (strlen($packet) < 28 || strlen($packet) > 1048576 + 28) {
        throw new RuntimeException('Invalid encrypted fixture size.');
    }
    $body = openssl_decrypt(substr($packet, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($packet, 0, 12), substr($packet, 12, 16), $aad);
    if ($body === false) {
        throw new RuntimeException('Invalid encrypted fixture authentication.');
    }
    return $body;
}

// Detached HTTP metadata simulation; ciphertext remains a raw binary body.
function encryptDetached(string $body, string $key, string $aad): array
{
    $nonce = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($body, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException('Detached encryption failed.');
    }
    return [$cipher, base64_encode($nonce), base64_encode($tag)];
}

function decryptDetached(array $message, string $key, string $aad): string
{
    [$cipher, $nonceHeader, $tagHeader] = $message;
    if (strlen($cipher) > 1048576 || strlen($nonceHeader) !== 16 || strlen($tagHeader) !== 24) {
        throw new RuntimeException('Invalid detached fixture size.');
    }
    $nonce = base64_decode($nonceHeader, true);
    $tag = base64_decode($tagHeader, true);
    if ($nonce === false || strlen($nonce) !== 12 || $tag === false || strlen($tag) !== 16
        || base64_encode($nonce) !== $nonceHeader || base64_encode($tag) !== $tagHeader) {
        throw new RuntimeException('Invalid detached fixture metadata.');
    }
    $body = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
    if ($body === false) {
        throw new RuntimeException('Invalid detached fixture authentication.');
    }
    return $body;
}

if (!extension_loaded('openssl') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
    throw new RuntimeException('Benchmark requires OpenSSL AES-256-GCM.');
}
$aesKey = random_bytes(32);
$aad = 'gemvc-benchmark|v1|response|200|application/vnd.gemvc+json';

$decoder = new Decoder();
$encoder = new Encoder();
$results = [];
// Benchmark-only access to the actual numeric validator; no production API change.
$numericValidation = new ReflectionMethod(\Gemvc\GemvcResponse\EnvelopeValidation::class, 'validateNumbers');
$secret = str_repeat('b', 32); // Synthetic benchmark key, never a deployment credential.
$flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;
foreach ([1024, 10240, 102400, 1048576] as $target) {
    $base = new Envelope(200, 'SUCCESS', '');
    $data = str_repeat('x', $target - strlen($base->json()));
    $envelope = new Envelope(200, 'SUCCESS', $data);
    $body = $encoder->encode($envelope);
    if (strlen($body) !== $target) {
        throw new RuntimeException('Unexpected fixture size.');
    }
    $native = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
    $iterations = max(10, min(5000, intdiv(16777216, $target)));
    $signature = hash_hmac('sha256', "POST\n/api/Product/list\n1700000000\n" . hash('sha256', $body), $secret);
    $experimental = experimentalDecode($body, $signature, $secret, $numericValidation);
    if (json_encode($experimental, $flags, 64) !== json_encode($native, $flags, 64)) {
        throw new RuntimeException('Experimental result mismatch.');
    }
    try {
        experimentalDecode(str_replace('"SUCCESS"', '"SUCCESX"', $body), $signature, $secret, $numericValidation);
        throw new LogicException('Tampered fixture was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Invalid fixture signature.') {
            throw $exception;
        }
    }
    $packet = encryptFixture($body, $aesKey, $aad);
    if (decryptFixture($packet, $aesKey, $aad) !== $body || strlen($packet) !== strlen($body) + 28) {
        throw new RuntimeException('AEAD round-trip mismatch.');
    }
    $tampered = $packet;
    $tampered[28] = $tampered[28] ^ "\x01";
    foreach ([[$tampered, $aesKey, $aad], [$packet, $aesKey, $aad . '|changed'], [$packet, $aesKey ^ str_repeat("\x01", 32), $aad]] as [$badPacket, $badKey, $badAad]) {
        try {
            decryptFixture($badPacket, $badKey, $badAad);
            throw new LogicException('Invalid encrypted fixture accepted.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Invalid encrypted fixture authentication.') {
                throw $exception;
            }
        }
    }
    $detached = encryptDetached($body, $aesKey, $aad);
    if (decryptDetached($detached, $aesKey, $aad) !== $body) {
        throw new RuntimeException('Detached round-trip mismatch.');
    }
    $badCipher = $detached[0];
    $badCipher[0] = $badCipher[0] ^ "\x01";
    foreach ([
        [[$badCipher, $detached[1], $detached[2]], $aesKey, $aad],
        [[$detached[0], base64_encode(base64_decode($detached[1], true) ^ str_repeat("\x01", 12)), $detached[2]], $aesKey, $aad],
        [[$detached[0], $detached[1], base64_encode(base64_decode($detached[2], true) ^ str_repeat("\x01", 16))], $aesKey, $aad],
        [$detached, $aesKey, $aad . '|changed'],
        [$detached, $aesKey ^ str_repeat("\x01", 32), $aad],
    ] as [$badMessage, $badKey, $badAad]) {
        try {
            decryptDetached($badMessage, $badKey, $badAad);
            throw new LogicException('Invalid detached fixture accepted.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Invalid detached fixture authentication.') {
                throw $exception;
            }
        }
    }
    unset($badCipher, $badMessage, $badKey, $badAad);
    $operations = [
        'aes_detached_encrypt' => static fn() => encryptDetached($body, $aesKey, $aad),
        'aes_detached_decrypt' => static fn() => decryptDetached($detached, $aesKey, $aad),
        'aes_detached_native_decode' => static fn() => validateNativeFixture(decryptDetached($detached, $aesKey, $aad), $numericValidation),
        'aes_detached_strict_decode' => static fn() => $decoder->decode(decryptDetached($detached, $aesKey, $aad), 200, 'application/vnd.gemvc+json'),
        'aes_detached_strict_decode_and_access' => static fn() => $decoder->decode(decryptDetached($detached, $aesKey, $aad), 200, 'application/vnd.gemvc+json')->data(),
        'aes256gcm_encrypt' => static fn() => encryptFixture($body, $aesKey, $aad),
        'aes256gcm_decrypt' => static fn() => decryptFixture($packet, $aesKey, $aad),
        'aes256gcm_native_decode' => static fn() => validateNativeFixture(decryptFixture($packet, $aesKey, $aad), $numericValidation),
        'aes256gcm_strict_decode' => static fn() => $decoder->decode(decryptFixture($packet, $aesKey, $aad), 200, 'application/vnd.gemvc+json'),
        'signed_strict_decode' => static function () use ($body, $signature, $secret, $decoder) {
            verifyFixture($body, $signature, $secret);
            return $decoder->decode($body, 200, 'application/vnd.gemvc+json');
        },
        'experimental_signed_native' => static fn() => experimentalDecode($body, $signature, $secret, $numericValidation),
        'experimental_signed_native_data' => static fn() => experimentalDecode($body, $signature, $secret, $numericValidation)->data,
        'native_encode' => static fn() => json_encode($native, $flags, 64),
        'native_decode' => static fn() => json_decode($body, false, 64, JSON_THROW_ON_ERROR),
        'duplicate_member_scan' => static fn() => JsonMemberGuard::enforce($body),
        'numeric_validation' => static fn() => $numericValidation->invoke(null, $native),
        'body_sha256' => static fn() => hash('sha256', $body),
        'family_sign_primitives' => static fn() => hash_hmac('sha256', "POST\n/api/Product/list\n1700000000\n" . hash('sha256', $body), $secret),
        'protocol_construct_encode' => static fn() => $encoder->encode(new Envelope(200, 'SUCCESS', $data)),
        'protocol_cached_encode' => static fn() => $encoder->encode($envelope),
        'protocol_decode' => static fn() => $decoder->decode($body, 200, 'application/vnd.gemvc+json'),
    ];
    $row = ['wire_bytes' => $target, 'iterations_per_round' => $iterations];
    foreach ($operations as $name => $operation) {
        $row[$name] = measure($operation, $iterations);
    }
    $results[] = $row;
}

foreach ([10, 100, 1000, 2500] as $count) {
    $data = [];
    for ($i = 0; $i < $count; ++$i) {
        $data[] = [
            'id' => $i,
            'name' => 'محصول — Produkt — 商品',
            'active' => $i % 2 === 0,
            'details' => (object) [
                'price' => 19.95,
                'tags' => ['cloud', 'امنیت', '日本語'],
                'description' => "Escaped \"quotes\" and \\ paths\n",
                'optional' => null,
            ],
        ];
    }
    $envelope = new Envelope(200, 'SUCCESS', $data);
    $body = $encoder->encode($envelope);
    $native = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
    $decoded = $decoder->decode($body, 200, 'application/vnd.gemvc+json');
    $iterations = max(10, min(2000, intdiv(4194304, strlen($body))));
    $signature = hash_hmac('sha256', "POST\n/api/Product/list\n1700000000\n" . hash('sha256', $body), $secret);
    $experimental = experimentalDecode($body, $signature, $secret, $numericValidation);
    if (json_encode($experimental, $flags, 64) !== json_encode($native, $flags, 64)) {
        throw new RuntimeException('Experimental result mismatch.');
    }
    try {
        experimentalDecode(str_replace('"SUCCESS"', '"SUCCESX"', $body), $signature, $secret, $numericValidation);
        throw new LogicException('Tampered fixture was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Invalid fixture signature.') {
            throw $exception;
        }
    }
    $packet = encryptFixture($body, $aesKey, $aad);
    if (decryptFixture($packet, $aesKey, $aad) !== $body || strlen($packet) !== strlen($body) + 28) {
        throw new RuntimeException('AEAD round-trip mismatch.');
    }
    $tampered = $packet;
    $tampered[28] = $tampered[28] ^ "\x01";
    foreach ([[$tampered, $aesKey, $aad], [$packet, $aesKey, $aad . '|changed'], [$packet, $aesKey ^ str_repeat("\x01", 32), $aad]] as [$badPacket, $badKey, $badAad]) {
        try {
            decryptFixture($badPacket, $badKey, $badAad);
            throw new LogicException('Invalid encrypted fixture accepted.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Invalid encrypted fixture authentication.') {
                throw $exception;
            }
        }
    }
    $detached = encryptDetached($body, $aesKey, $aad);
    if (decryptDetached($detached, $aesKey, $aad) !== $body) {
        throw new RuntimeException('Detached round-trip mismatch.');
    }
    $badCipher = $detached[0];
    $badCipher[0] = $badCipher[0] ^ "\x01";
    foreach ([
        [[$badCipher, $detached[1], $detached[2]], $aesKey, $aad],
        [[$detached[0], base64_encode(base64_decode($detached[1], true) ^ str_repeat("\x01", 12)), $detached[2]], $aesKey, $aad],
        [[$detached[0], $detached[1], base64_encode(base64_decode($detached[2], true) ^ str_repeat("\x01", 16))], $aesKey, $aad],
        [$detached, $aesKey, $aad . '|changed'],
        [$detached, $aesKey ^ str_repeat("\x01", 32), $aad],
    ] as [$badMessage, $badKey, $badAad]) {
        try {
            decryptDetached($badMessage, $badKey, $badAad);
            throw new LogicException('Invalid detached fixture accepted.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Invalid detached fixture authentication.') {
                throw $exception;
            }
        }
    }
    unset($badCipher, $badMessage, $badKey, $badAad);
    $operations = [
        'aes_detached_encrypt' => static fn() => encryptDetached($body, $aesKey, $aad),
        'aes_detached_decrypt' => static fn() => decryptDetached($detached, $aesKey, $aad),
        'aes_detached_native_decode' => static fn() => validateNativeFixture(decryptDetached($detached, $aesKey, $aad), $numericValidation),
        'aes_detached_strict_decode' => static fn() => $decoder->decode(decryptDetached($detached, $aesKey, $aad), 200, 'application/vnd.gemvc+json'),
        'aes_detached_strict_decode_and_access' => static fn() => $decoder->decode(decryptDetached($detached, $aesKey, $aad), 200, 'application/vnd.gemvc+json')->data(),
        'aes256gcm_encrypt' => static fn() => encryptFixture($body, $aesKey, $aad),
        'aes256gcm_decrypt' => static fn() => decryptFixture($packet, $aesKey, $aad),
        'aes256gcm_native_decode' => static fn() => validateNativeFixture(decryptFixture($packet, $aesKey, $aad), $numericValidation),
        'aes256gcm_strict_decode' => static fn() => $decoder->decode(decryptFixture($packet, $aesKey, $aad), 200, 'application/vnd.gemvc+json'),
        'signed_strict_decode' => static function () use ($body, $signature, $secret, $decoder) {
            verifyFixture($body, $signature, $secret);
            return $decoder->decode($body, 200, 'application/vnd.gemvc+json');
        },
        'experimental_signed_native' => static fn() => experimentalDecode($body, $signature, $secret, $numericValidation),
        'experimental_signed_native_data' => static fn() => experimentalDecode($body, $signature, $secret, $numericValidation)->data,
        'native_encode' => static fn() => json_encode($native, $flags, 64),
        'native_decode' => static fn() => json_decode($body, false, 64, JSON_THROW_ON_ERROR),
        'duplicate_member_scan' => static fn() => JsonMemberGuard::enforce($body),
        'numeric_validation' => static fn() => $numericValidation->invoke(null, $native),
        'body_sha256' => static fn() => hash('sha256', $body),
        'family_sign_primitives' => static fn() => hash_hmac('sha256', "POST\n/api/Product/list\n1700000000\n" . hash('sha256', $body), $secret),
        'protocol_construct_encode' => static fn() => $encoder->encode(new Envelope(200, 'SUCCESS', $data)),
        'protocol_cached_encode' => static fn() => $encoder->encode($envelope),
        'protocol_decode' => static fn() => $decoder->decode($body, 200, 'application/vnd.gemvc+json'),
        'protocol_data_access' => static fn() => $decoded->data(),
        'protocol_decode_and_access' => static fn() => $decoder->decode($body, 200, 'application/vnd.gemvc+json')->data(),
    ];
    $row = ['fixture' => 'nested multilingual records', 'records' => $count, 'wire_bytes' => strlen($body), 'iterations_per_round' => $iterations];
    foreach ($operations as $name => $operation) {
        $row[$name] = measure($operation, $iterations);
    }
    $results[] = $row;
}
echo json_encode(['php' => PHP_VERSION, 'os' => PHP_OS_FAMILY, 'default_fixture' => 'single ASCII string', 'results' => $results, 'process_peak_bytes' => memory_get_peak_usage(true)], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
