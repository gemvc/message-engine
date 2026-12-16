<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse\Encryption;

use Gemvc\GemvcResponse\Security\HelperAes256GcmAdapter;

/**
 * Compatibility facade for the detached HTTP message API.
 * All cryptographic operations are delegated to gemvc/helper.
 * New integrations should inject EncryptionInterface instead.
 */
final readonly class Aes256Gcm
{
    private HelperAes256GcmAdapter $adapter;

    public function __construct(int $maxBytes = 1048576)
    {
        $this->adapter = new HelperAes256GcmAdapter($maxBytes);
    }

    public function encrypt(string $plaintext, #[\SensitiveParameter] string $key, string $aad): EncryptedMessage
    {
        $parts = $this->adapter->encrypt($plaintext, $key, $aad);
        return new EncryptedMessage($parts['ciphertext'], $parts['nonce'], $parts['tag']);
    }

    public function decrypt(EncryptedMessage $message, #[\SensitiveParameter] string $key, string $aad): string
    {
        return $this->adapter->decrypt($message->ciphertext, $message->nonce, $message->tag, $key, $aad);
    }
}
