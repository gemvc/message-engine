<?php
declare(strict_types=1);

namespace Gemvc\MessageEngine\Security;

use Gemvc\Helper\Crypto\Aes256Gcm;
use Gemvc\Helper\Crypto\EncryptedMessage;
use Gemvc\Response\Contracts\EncryptionInterface;

final readonly class HelperAes256GcmAdapter implements EncryptionInterface
{
    private Aes256Gcm $engine;

    public function __construct(int $maxBytes = 1048576)
    {
        if (!class_exists(Aes256Gcm::class)) {
            throw new \LogicException('Install gemvc/helper ^1.2 to enable AES-256-GCM.');
        }
        $this->engine = new Aes256Gcm($maxBytes);
    }

    public function id(): string
    {
        return 'aes-256-gcm-v1';
    }

    /** @return array{ciphertext: string, nonce: string, tag: string} */
    public function encrypt(string $plaintext, #[\SensitiveParameter] string $key, string $aad): array
    {
        $message = $this->engine->encrypt($plaintext, $key, $aad);
        return ['ciphertext' => $message->ciphertext, 'nonce' => $message->nonce, 'tag' => $message->tag];
    }

    public function decrypt(string $ciphertext, string $nonce, string $tag, #[\SensitiveParameter] string $key, string $aad): string
    {
        return $this->engine->decrypt(new EncryptedMessage($ciphertext, $nonce, $tag), $key, $aad);
    }
}
