<?php
declare(strict_types=1);

use Gemvc\GemvcResponse\GemvcResponse;
use Gemvc\GemvcResponse\Payload\RawPayload;
use Gemvc\GemvcResponse\SemanticEnvelope;
use Gemvc\GemvcResponse\Transport\Http\BufferedResponse;
use Gemvc\Response\Contracts\CodecInterface;
use PHPUnit\Framework\TestCase;

final class HttpAdapterTest extends TestCase
{
    private function native(): object
    {
        return new class {
            public int $code = 0;
            public string $reason = '';
            public array $headers = [];
            public string $body = '';
            public function status(int $code, string $reason = ''): void { $this->code = $code; $this->reason = $reason; }
            public function header(string $name, string $value): void { $this->headers[$name] = $value; }
            public function end(string $body): void { $this->body = $body; }
        };
    }

    public function testRawBinaryWithoutCodec(): void
    {
        $bytes = "\x00\xff\x80";
        $response = new BufferedResponse(new RawPayload($bytes), 200, 'application/octet-stream');
        $native = $this->native();
        $response->showSwoole($native);
        self::assertSame($bytes, $native->body);
        self::assertSame(200, $native->code);
        self::assertSame('application/octet-stream', $native->headers['Content-Type']);
        self::assertSame('nosniff', $native->headers['X-Content-Type-Options']);
    }

    public function testExplicitCodecEmission(): void
    {
        $envelope = SemanticEnvelope::create(201, 'CREATED', 'data');
        $codec = $this->createMock(CodecInterface::class);
        $codec->expects(self::once())->method('encode')->with($envelope->value())->willReturn('custom-wire');
        $response = BufferedResponse::fromSemantic($envelope, $codec, 'application/x-fixture');
        $native = $this->native();
        $response->showSwoole($native);
        self::assertSame(201, $native->code);
        self::assertSame('custom-wire', $native->body);
        self::assertSame('application/x-fixture', $native->headers['Content-Type']);
    }

    public function testLegacyWireAndCustomStatus(): void
    {
        $legacy = new GemvcResponse(new \Gemvc\GemvcResponse\Envelope(209, 'UPDATED'));
        $native = $this->native();
        $legacy->showSwoole($native);
        self::assertSame(209, $native->code);
        self::assertSame('Updated', $native->reason);
        self::assertSame($legacy->envelope->json(), $native->body);
        self::assertSame($legacy->getHeaders(), $native->headers);
    }

    public function testHeaderInjectionRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BufferedResponse(new RawPayload('data'), 200, "text/plain\r\nX-Injected: yes");
    }

    public function testNoBodyStatusRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BufferedResponse(new RawPayload('data'), 204, 'text/plain');
    }
}
