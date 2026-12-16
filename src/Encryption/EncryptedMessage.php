<?php
declare(strict_types=1);

namespace Gemvc\MessageEngine\Encryption;

use InvalidArgumentException;

/** Detached AEAD message. Transport policy and key selection belong to the host. */
final readonly class EncryptedMessage
{
    public function __construct(
        public string $ciphertext,
        public string $nonce,
        public string $tag,
    ) {
        if (strlen($nonce) !== 12 || strlen($tag) !== 16) {
            throw new InvalidArgumentException('Invalid AEAD metadata.');
        }
    }

    public static function fromHeaders(string $ciphertext, string $nonceHeader, string $tagHeader): self
    {
        if (strlen($nonceHeader) !== 16 || strlen($tagHeader) !== 24) {
            throw new InvalidArgumentException('Invalid AEAD metadata.');
        }
        $nonce = base64_decode($nonceHeader, true);
        $tag = base64_decode($tagHeader, true);
        if ($nonce === false || $tag === false
            || base64_encode($nonce) !== $nonceHeader || base64_encode($tag) !== $tagHeader) {
            throw new InvalidArgumentException('Invalid AEAD metadata.');
        }
        return new self($ciphertext, $nonce, $tag);
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return [
            'X-Gemvc-Nonce' => base64_encode($this->nonce),
            'X-Gemvc-Tag' => base64_encode($this->tag),
        ];
    }
}
