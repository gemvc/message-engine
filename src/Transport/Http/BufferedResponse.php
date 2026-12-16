<?php
declare(strict_types=1);

namespace Gemvc\MessageEngine\Transport\Http;

use Gemvc\MessageEngine\Payload\RawPayload;
use Gemvc\MessageEngine\SemanticEnvelope;
use Gemvc\Response\Contracts\CodecInterface;
use Gemvc\Response\Contracts\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;

/** HTTP adapter for already encoded, bounded bytes. No implicit codec or encryption. */
final readonly class BufferedResponse implements ResponseInterface
{
    public function __construct(
        private RawPayload $payload,
        private int $status,
        private string $mediaType,
    ) {
        if ($status < 200 || $status > 599 || in_array($status, [204, 205, 304], true)) {
            throw new InvalidArgumentException('Unsupported HTTP body status.');
        }
        if ($mediaType === '' || strlen($mediaType) > 256 || preg_match('/[\x00-\x1f\x7f]/', $mediaType)) {
            throw new InvalidArgumentException('Invalid HTTP media type.');
        }
    }

    /** The caller explicitly selects a matching codec and HTTP media type. */
    public static function fromSemantic(SemanticEnvelope $envelope, CodecInterface $codec, string $mediaType): self
    {
        $status = $envelope->status();
        return new self(new RawPayload($envelope->encode($codec)), $status, $mediaType);
    }

    public function getStatusCode(): int
    {
        return $this->status;
    }

    public function getContentType(): string
    {
        return $this->mediaType;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return [
            'Content-Type' => $this->mediaType,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    public function show(): void
    {
        http_response_code($this->status);
        foreach ($this->getHeaders() as $name => $value) {
            header($name . ': ' . $value, true);
        }
        echo $this->payload->bytes;
    }

    public function showSwoole(object $response): void
    {
        if (!is_callable([$response, 'status']) || !is_callable([$response, 'header']) || !is_callable([$response, 'end'])) {
            throw new InvalidArgumentException('Invalid native response object.');
        }
        if ($this->status === 209 || $this->status === 210) {
            $accepted = $response->status($this->status, $this->status === 209 ? 'Updated' : 'Deleted');
        } else {
            $accepted = $response->status($this->status);
        }
        if ($accepted === false) {
            throw new RuntimeException('HTTP response status failed.');
        }
        foreach ($this->getHeaders() as $name => $value) {
            if ($response->header($name, $value) === false) {
                throw new RuntimeException('HTTP response header failed.');
            }
        }
        if ($response->end($this->payload->bytes) === false) {
            throw new RuntimeException('HTTP response emission failed.');
        }
    }
}
