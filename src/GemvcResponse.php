<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

use Gemvc\Response\Contracts\ResponseInterface;
use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use stdClass;

final readonly class GemvcResponse implements ResponseInterface, DocumentableResponseInterface
{
    public function __construct(public Envelope $envelope) {}

    public static function ok(mixed $data = null, string $code = 'SUCCESS', ?stdClass $meta = null): self
    {
        return new self(new Envelope(200, $code, $data, [], $meta));
    }

    public static function created(mixed $data = null, string $code = 'CREATED'): self
    {
        return new self(new Envelope(201, $code, $data));
    }

    public static function error(int $status, string $code, string $message, ?string $field = null): self
    {
        if ($status < 400 || $status > 599) {
            throw new \InvalidArgumentException('Expected an error status.');
        }
        $error = (object) ['code' => $code, 'message' => $message];
        if ($field !== null) {
            $error->field = $field;
        }
        return new self(new Envelope($status, $code, null, [$error]));
    }

    public static function mediaType(): string
    {
        return 'application/vnd.gemvc+json';
    }

    public function getStatusCode(): int
    {
        return $this->envelope->status;
    }

    public function getContentType(): string
    {
        return self::mediaType();
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return [
            'Content-Type' => self::mediaType(),
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    public function show(): void
    {
        http_response_code($this->getStatusCode());
        foreach ($this->getHeaders() as $name => $value) {
            header($name . ': ' . $value, true);
        }
        echo $this->envelope->json();
    }

    public function showSwoole(object $response): void
    {
        if (!is_callable([$response, 'status']) || !is_callable([$response, 'header']) || !is_callable([$response, 'end'])) {
            throw new \InvalidArgumentException('Invalid native response object.');
        }
        $status = $this->getStatusCode();
        if ($status === 209 || $status === 210) {
            $response->status($status, $status === 209 ? 'Updated' : 'Deleted');
        } else {
            $response->status($status);
        }
        foreach ($this->getHeaders() as $name => $value) {
            $response->header($name, $value);
        }
        $response->end($this->envelope->json());
    }

    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec
    {
        $envelope = $example instanceof Envelope
            ? $example
            : ($statusCode >= 400
                ? self::error($statusCode, 'ERROR', 'Request failed.')->envelope
                : new Envelope($statusCode, 'SUCCESS', $example));
        if ($envelope->status !== $statusCode) {
            throw new \InvalidArgumentException('Example status mismatch.');
        }
        return new ResponseDocSpec(
            mediaType: self::mediaType(),
            syntaxHint: ResponseDocSpec::SYNTAX_JSON,
            exampleBody: $envelope->json(),
            statusCode: $statusCode,
        );
    }
}
