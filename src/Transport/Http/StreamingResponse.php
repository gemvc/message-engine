<?php
declare(strict_types=1);

namespace Gemvc\MessageEngine\Transport\Http;

use Gemvc\MessageEngine\Payload\StreamPayload;
use Gemvc\Response\Contracts\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Raw ordered streaming, without implicit framing, encoding or encryption.
 * The native runtime owns socket backpressure and its output buffer limits.
 */
final readonly class StreamingResponse implements ResponseInterface
{
    public function __construct(
        private StreamPayload $payload,
        private string $mediaType = 'application/octet-stream',
        private int $status = 200,
    ) {
        if ($status < 200 || $status > 599 || in_array($status, [204, 205, 304], true)) {
            throw new InvalidArgumentException('Unsupported HTTP body status.');
        }
        if ($mediaType === '' || strlen($mediaType) > 256 || preg_match('/[\x00-\x1f\x7f]/', $mediaType) === 1) {
            throw new InvalidArgumentException('Invalid HTTP media type.');
        }
    }

    public function getStatusCode(): int { return $this->status; }
    public function getContentType(): string { return $this->mediaType; }

    /** @return array<string,string> */
    public function getHeaders(): array
    {
        return [
            'Content-Type' => $this->mediaType,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Accel-Buffering' => 'no',
        ];
    }

    /**
     * Classic PHP cannot guarantee transport-level abort after headers commit.
     * Deploy only with SAPI/proxy buffering disabled for bounded streaming.
     */
    public function show(): void
    {
        http_response_code($this->status);
        foreach ($this->getHeaders() as $name => $value) {
            header($name . ': ' . $value, true);
        }
        $previous = ignore_user_abort(true);
        try {
            $completed = $this->payload->consume(static function (string $chunk): bool {
                if (connection_aborted()) {
                    return false;
                }
                echo $chunk;
                flush();
                return !connection_aborted();
            });
            if (!$completed) {
                throw new RuntimeException('HTTP stream interrupted.');
            }
        } finally {
            ignore_user_abort((bool) $previous);
        }
    }

    public function showSwoole(object $response): void
    {
        foreach (['status', 'header', 'write', 'end', 'close'] as $method) {
            if (!is_callable([$response, $method])) {
                throw new InvalidArgumentException('Invalid native streaming response.');
            }
        }
        try {
            if ($response->status($this->status) === false) {
                throw new RuntimeException('HTTP stream status failed.');
            }
            foreach ($this->getHeaders() as $name => $value) {
                if ($response->header($name, $value) === false) {
                    throw new RuntimeException('HTTP stream header failed.');
                }
            }
            $completed = $this->payload->consume(static function (string $chunk) use ($response): bool {
                return $chunk === '' || $response->write($chunk) === true;
            });
            if (!$completed || $response->end() === false) {
                throw new RuntimeException('HTTP stream interrupted.');
            }
        } catch (Throwable $failure) {
            try {
                $response->close();
            } catch (Throwable) {
                // Preserve the original failure.
            }
            throw $failure;
        }
    }
}
