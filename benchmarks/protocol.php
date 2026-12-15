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

$decoder = new Decoder();
$encoder = new Encoder();
$results = [];
// Benchmark-only access to the actual numeric validator; no production API change.
$numericValidation = new ReflectionMethod(Envelope::class, 'validateNumbers');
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
    $operations = [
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
    $operations = [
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
