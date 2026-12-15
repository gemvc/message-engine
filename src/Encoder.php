<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

final class Encoder
{
    public function encode(Envelope $envelope): string
    {
        return $envelope->json();
    }
}
