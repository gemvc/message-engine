<?php
declare(strict_types=1);

use Gemvc\MessageEngine\Payload\StreamPayload;
use Gemvc\MessageEngine\Transport\Http\StreamingResponse;
use PHPUnit\Framework\TestCase;

final class StreamingResponseTest extends TestCase
{
    private function native(int $failAt = 0): object
    {
        return new class($failAt) {
            public int $writes = 0;
            public bool $ended = false;
            public bool $closed = false;
            public string $body = '';
            public function __construct(private int $failAt) {}
            public function status(int $status): bool { return true; }
            public function header(string $name, string $value): bool { return true; }
            public function write(string $chunk): bool {
                ++$this->writes;
                if ($this->writes === $this->failAt) { return false; }
                $this->body .= $chunk;
                return true;
            }
            public function end(): bool { $this->ended = true; return true; }
            public function close(): bool { $this->closed = true; return true; }
        };
    }

    public function testOrderedBinaryStream(): void
    {
        $source = new StreamPayload(static function (): Generator {
            yield "\x00\xff";
            yield '';
            yield 'last';
        });
        $native = $this->native();
        (new StreamingResponse($source))->showSwoole($native);
        self::assertSame("\x00\xfflast", $native->body);
        self::assertSame(2, $native->writes);
        self::assertTrue($native->ended);
        self::assertFalse($native->closed);
    }

    public function testWriteFailureCancelsAndCleansUp(): void
    {
        $produced = 0;
        $cleaned = false;
        $source = new StreamPayload(static function () use (&$produced, &$cleaned): Generator {
            try {
                for ($i = 0; $i < 10; ++$i) {
                    ++$produced;
                    yield 'chunk';
                }
            } finally { $cleaned = true; }
        });
        $native = $this->native(2);
        try {
            (new StreamingResponse($source))->showSwoole($native);
            self::fail('Write failure ignored.');
        } catch (RuntimeException $exception) {
            self::assertSame('HTTP stream interrupted.', $exception->getMessage());
        }
        self::assertSame(2, $produced);
        self::assertTrue($cleaned);
        self::assertTrue($native->closed);
        self::assertFalse($native->ended);
    }

    public function testProducerFailureAbortsInsteadOfEnding(): void
    {
        $source = new StreamPayload(static function (): Generator {
            yield 'first';
            throw new RuntimeException('Producer failed.');
        });
        $native = $this->native();
        try {
            (new StreamingResponse($source))->showSwoole($native);
            self::fail('Producer failure ignored.');
        } catch (RuntimeException $exception) {
            self::assertSame('Producer failed.', $exception->getMessage());
        }
        self::assertTrue($native->closed);
        self::assertFalse($native->ended);
    }
}
