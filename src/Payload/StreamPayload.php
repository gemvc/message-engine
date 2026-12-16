<?php
declare(strict_types=1);

namespace Gemvc\MessageEngine\Payload;

use Closure;
use Generator;
use InvalidArgumentException;
use LogicException;
use UnexpectedValueException;

/**
 * Single-consumer, pull-driven ordered byte stream.
 * The factory must return a fresh, exclusively owned generator and release
 * resources in its finally block. The consumer must handle transport writes
 * and backpressure before returning true. False cancels further consumption.
 */
final class StreamPayload
{
    /** @var Closure(): Generator<int, string, mixed, void> */
    private Closure $factory;
    private bool $consumed = false;

    /** @param Closure(): Generator<int, string, mixed, void> $factory */
    public function __construct(Closure $factory, private readonly int $maxChunkBytes = 65536)
    {
        if ($maxChunkBytes < 1) {
            throw new InvalidArgumentException('Invalid stream chunk limit.');
        }
        $this->factory = $factory;
    }

    /**
     * @param callable(string): bool $consumer Return false to cancel.
     * @return bool True on normal exhaustion, false on cancellation.
     */
    public function consume(callable $consumer): bool
    {
        if ($this->consumed) {
            throw new LogicException('Stream already consumed.');
        }
        $this->consumed = true;
        $source = ($this->factory)();
        try {
            foreach ($source as $chunk) {
                if (strlen($chunk) > $this->maxChunkBytes) {
                    throw new UnexpectedValueException('Stream chunk exceeds limit.');
                }
                if (!$consumer($chunk)) {
                    return false;
                }
            }
            return true;
        } finally {
            unset($source);
        }
    }
}
