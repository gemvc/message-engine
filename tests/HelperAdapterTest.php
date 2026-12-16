<?php
declare(strict_types=1);

use Gemvc\MessageEngine\Security\HelperAes256GcmAdapter;
use Gemvc\MessageEngine\Security\MessageProtection;
use Gemvc\MessageEngine\Security\EncryptionPolicy;
use Gemvc\MessageEngine\Security\ProtectedPayload;
use PHPUnit\Framework\TestCase;

final class HelperAdapterTest extends TestCase
{
    public function testRealBinaryRoundTrip(): void
    {
        $gate = new MessageProtection(EncryptionPolicy::REQUIRED, new HelperAes256GcmAdapter());
        $key = random_bytes(32);
        $bytes = "\x00\xff\x80" . random_bytes(1024);
        $protected = $gate->protect($bytes, true, $key, 'fixture-context');
        self::assertInstanceOf(ProtectedPayload::class, $protected);
        self::assertSame('aes-256-gcm-v1', $protected->profile);
        self::assertSame(12, strlen($protected->nonce));
        self::assertSame(16, strlen($protected->tag));
        self::assertSame($bytes, $gate->recover($protected, $key, 'fixture-context'));
    }

    public function testTamperingRejectedWithoutFallback(): void
    {
        $gate = new MessageProtection(EncryptionPolicy::OPTIONAL, new HelperAes256GcmAdapter());
        $key = random_bytes(32);
        $protected = $gate->protect('bytes', true, $key, 'fixture-context');
        self::assertInstanceOf(ProtectedPayload::class, $protected);
        $tampered = new ProtectedPayload($protected->profile, $protected->ciphertext ^ "\x01\x00\x00\x00\x00", $protected->nonce, $protected->tag);
        $this->expectException(RuntimeException::class);
        $gate->recover($tampered, $key, 'fixture-context');
    }
}
