<?php
declare(strict_types=1);

use Gemvc\MessageEngine\Encryption\Aes256Gcm;
use Gemvc\MessageEngine\Encryption\EncryptedMessage;
use PHPUnit\Framework\TestCase;

final class EncryptionTest extends TestCase
{
    private const AAD = 'gemvc-test-response-v1';

    public function testRoundTripAndDetachedHeaders(): void
    {
        $crypto = new Aes256Gcm();
        $key = random_bytes(32);
        $body = '{"data":"سلام"}';
        $message = $crypto->encrypt($body, $key, self::AAD);
        $headers = $message->headers();
        $received = EncryptedMessage::fromHeaders($message->ciphertext, $headers['X-Gemvc-Nonce'], $headers['X-Gemvc-Tag']);
        self::assertSame($body, $crypto->decrypt($received, $key, self::AAD));
        self::assertSame(strlen($body), strlen($received->ciphertext));
        self::assertNotSame($message->nonce, $crypto->encrypt($body, $key, self::AAD)->nonce);
    }

    public function testAuthenticationFailures(): void
    {
        $crypto = new Aes256Gcm();
        $key = random_bytes(32);
        $message = $crypto->encrypt('test', $key, self::AAD);
        foreach ([
            [new EncryptedMessage($message->ciphertext ^ str_repeat("\x01", 4), $message->nonce, $message->tag), $key, self::AAD],
            [new EncryptedMessage($message->ciphertext, $message->nonce ^ str_repeat("\x01", 12), $message->tag), $key, self::AAD],
            [new EncryptedMessage($message->ciphertext, $message->nonce, $message->tag ^ str_repeat("\x01", 16)), $key, self::AAD],
            [$message, $key ^ str_repeat("\x01", 32), self::AAD],
            [$message, $key, self::AAD . '-changed'],
        ] as [$bad, $badKey, $badAad]) {
            try {
                $crypto->decrypt($bad, $badKey, $badAad);
                self::fail('Unauthenticated message accepted.');
            } catch (RuntimeException $exception) {
                self::assertSame('AEAD authentication failed.', $exception->getMessage());
            }
        }
    }

    public function testInvalidKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Aes256Gcm())->encrypt('test', random_bytes(31), self::AAD);
    }

    public function testInvalidMetadata(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EncryptedMessage::fromHeaders('test', str_repeat('!', 16), base64_encode(random_bytes(16)));
    }

    public function testTruncatedTag(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new EncryptedMessage('test', random_bytes(12), random_bytes(15));
    }

    public function testExactLimit(): void
    {
        $crypto = new Aes256Gcm(16);
        $key = random_bytes(32);
        $body = str_repeat('x', 16);
        self::assertSame($body, $crypto->decrypt($crypto->encrypt($body, $key, self::AAD), $key, self::AAD));
        $this->expectException(InvalidArgumentException::class);
        $crypto->encrypt($body . 'x', $key, self::AAD);
    }

    public function testOversizeCiphertext(): void
    {
        $key = random_bytes(32);
        $message = (new Aes256Gcm())->encrypt('12345', $key, self::AAD);
        $this->expectException(InvalidArgumentException::class);
        (new Aes256Gcm(4))->decrypt($message, $key, self::AAD);
    }

    public function testEmptyContextRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Aes256Gcm())->encrypt('test', random_bytes(32), '');
    }
}
