<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse\Encryption;

use InvalidArgumentException;
use RuntimeException;

/**
 * Low-level AEAD primitive only. The host must provide canonical AAD,
 * scoped keys, nonce budgets, replay protection and transport policy.
 */
final readonly class Aes256Gcm
{
    private const CIPHER = 'aes-256-gcm';

    public function __construct(private int $maxBytes = 1048576)
    {
        if ($maxBytes < 1) {
            throw new InvalidArgumentException('Invalid AEAD body limit.');
        }
        if (!extension_loaded('openssl')
            || !in_array(self::CIPHER, openssl_get_cipher_methods(), true)) {
            throw new RuntimeException('AES-256-GCM is unavailable.');
        }
    }

    public function encrypt(string $plaintext, #[\SensitiveParameter] string $key, string $aad): EncryptedMessage
    {
        $this->validate($plaintext, $key, $aad);
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('AEAD encryption failed.');
        }
        return new EncryptedMessage($ciphertext, $nonce, $tag);
    }

    public function decrypt(EncryptedMessage $message, #[\SensitiveParameter] string $key, string $aad): string
    {
        $this->validate($message->ciphertext, $key, $aad);
        $plaintext = openssl_decrypt($message->ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $message->nonce, $message->tag, $aad);
        if ($plaintext === false) {
            throw new RuntimeException('AEAD authentication failed.');
        }
        return $plaintext;
    }

    private function validate(string $body, #[\SensitiveParameter] string $key, string $aad): void
    {
        if (strlen($key) !== 32) {
            throw new InvalidArgumentException('Invalid AEAD key length.');
        }
        if (strlen($body) > $this->maxBytes) {
            throw new InvalidArgumentException('AEAD body exceeds limit.');
        }
        if ($aad === '' || strlen($aad) > 16384) {
            throw new InvalidArgumentException('Invalid AEAD context.');
        }
    }
}
