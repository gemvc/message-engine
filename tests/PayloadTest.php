<?php
declare(strict_types=1);

use Gemvc\GemvcResponse\Payload\RawPayload;
use Gemvc\GemvcResponse\Payload\DatagramPayload;
use Gemvc\GemvcResponse\Payload\StreamPayload;
use PHPUnit\Framework\TestCase;

final class PayloadTest extends TestCase
{
    public function testRawBinary(): void
    {
        $raw = new RawPayload("\x00\xff\x80");
        self::assertSame("\x00\xff\x80", $raw->bytes);
        self::assertSame(3, $raw->size());
    }

    public function testDatagramBoundaries(): void
    {
        self::assertSame('', (new DatagramPayload('', 8))->bytes);
        self::assertSame(8, (new DatagramPayload(str_repeat('x', 8), 8))->size());
        $this->expectException(InvalidArgumentException::class);
        new DatagramPayload(str_repeat('x', 9), 8);
    }

    public function testLazyCancellationAndCleanup(): void
    {
        $generated = 0;
        $closed = false;
        $stream = new StreamPayload(static function () use (&$generated, &$closed): Generator {
            try {
                for ($i = 0; $i < 100; ++$i) {
                    ++$generated;
                    yield 'chunk';
                }
            } finally {
                $closed = true;
            }
        });
        self::assertSame(0, $generated);
        self::assertFalse($stream->consume(static fn (string $chunk): bool => false));
        self::assertSame(1, $generated);
        self::assertTrue($closed);
        $this->expectException(LogicException::class);
        $stream->consume(static fn (string $chunk): bool => true);
    }

    public function testOversizeNeverDelivered(): void
    {
        $stream = new StreamPayload(static function (): Generator {
            yield '12345';
        }, 4);
        $this->expectException(UnexpectedValueException::class);
        $stream->consume(static function (string $chunk): bool {
            self::fail('Oversized chunk delivered.');
        });
    }

    public function testFullStreamWithoutAccumulation(): void
    {
        $stream = new StreamPayload(static function (): Generator {
            for ($i = 0; $i < 1600; ++$i) {
                yield str_repeat('x', 65536);
            }
        });
        $bytes = 0;
        $base = memory_get_usage();
        memory_reset_peak_usage();
        self::assertTrue($stream->consume(static function (string $chunk) use (&$bytes): bool {
            $bytes += strlen($chunk);
            return true;
        }));
        self::assertSame(104857600, $bytes);
        self::assertLessThan(4 * 1024 * 1024, memory_get_peak_usage() - $base);
    }
}
