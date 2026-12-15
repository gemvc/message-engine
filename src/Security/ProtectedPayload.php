<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse\Security;

use Gemvc\Response\Contracts\EncryptionInterface;

/** A single protected message, not an encrypted stream or transport frame. */
final readonly class ProtectedPayload
{
    public function __construct(
        public string $profile,
        public string $ciphertext,
        public string $nonce,
        public string $tag,
    ) {
        if ($profile === '') {
            throw new \InvalidArgumentException('Empty encryption profile.');
        }
    }

    public static function seal(
        string $bytes,
        EncryptionInterface $encryptor,
        #[\SensitiveParameter] string $key,
        string $aad,
    ): self {
        $profile = $encryptor->id();
        if ($profile === '') {
            throw new \InvalidArgumentException('Empty encryption profile.');
        }
        $parts = $encryptor->encrypt($bytes, $key, $aad);
        return new self($profile, $parts['ciphertext'], $parts['nonce'], $parts['tag']);
    }

    public function open(
        EncryptionInterface $encryptor,
        #[\SensitiveParameter] string $key,
        string $aad,
    ): string {
        if ($encryptor->id() !== $this->profile) {
            throw new \RuntimeException('Encryption profile mismatch.');
        }
        return $encryptor->decrypt($this->ciphertext, $this->nonce, $this->tag, $key, $aad);
    }
}
