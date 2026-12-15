<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse\Security;

use Gemvc\Response\Contracts\EncryptionInterface;

/**
 * Bounded-message policy gate. Trusted callers select the configured profile
 * and supply scoped keys and canonical AAD. No automatic fallback.
 */
final readonly class MessageProtection
{
    public function __construct(
        private EncryptionPolicy $policy,
        private ?EncryptionInterface $encryptor = null,
    ) {
    }

    public function protect(
        string $bytes,
        bool $encrypted,
        #[\SensitiveParameter] string $key = '',
        string $aad = '',
    ): string|ProtectedPayload {
        $this->policy->assertSelection($encrypted);
        if (!$encrypted) {
            return $bytes;
        }
        if ($this->encryptor === null) {
            throw new \LogicException('Encryption implementation not configured.');
        }
        return ProtectedPayload::seal($bytes, $this->encryptor, $key, $aad);
    }

    public function recover(
        string|ProtectedPayload $payload,
        #[\SensitiveParameter] string $key = '',
        string $aad = '',
    ): string {
        $this->policy->assertSelection($payload instanceof ProtectedPayload);
        if (is_string($payload)) {
            return $payload;
        }
        if ($this->encryptor === null) {
            throw new \LogicException('Encryption implementation not configured.');
        }
        return $payload->open($this->encryptor, $key, $aad);
    }
}
