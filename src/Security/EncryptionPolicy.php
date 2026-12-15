<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse\Security;

/** Locally configured message protection, independent of transport security. */
enum EncryptionPolicy
{
    case DISABLED;
    case OPTIONAL;
    case REQUIRED;

    public function assertSelection(bool $encrypted): void
    {
        if (($this === self::REQUIRED && !$encrypted)
            || ($this === self::DISABLED && $encrypted)) {
            throw new \RuntimeException('Message encryption policy violation.');
        }
    }
}
