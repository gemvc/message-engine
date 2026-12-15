<?php
declare(strict_types=1);

use Gemvc\GemvcResponse\Transport\Http\BufferedDecoder;
use Gemvc\Response\Contracts\CodecInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class BufferedDecoderTest extends TestCase
{
    public function testRawBinary(): void
    {
        $body = "\x00\xff\x80";
        $payload = (new BufferedDecoder())->raw($body, 200, 'Application/Octet-Stream', 'application/octet-stream');
        self::assertSame($body, $payload->bytes);
    }

    private function fixture(int $status): stdClass
    {
        return (object) ['version'=>1,'status'=>$status,'code'=>'SUCCESS','data'=>'fixture','errors'=>[],'meta'=>new stdClass()];
    }

    public function testExplicitCodec(): void
    {
        $codec = $this->createMock(CodecInterface::class);
        $codec->expects(self::once())->method('decode')->with('wire')->willReturn($this->fixture(200));
        $envelope = (new BufferedDecoder())->semantic('wire', 200, 'application/x-fixture', 'application/x-fixture', $codec);
        self::assertSame(200, $envelope->status());
        self::assertSame('fixture', $envelope->value()->data);
    }

    public static function invalidMetadata(): iterable
    {
        yield 'oversize' => ['12345',200,'application/x-fixture'];
        yield 'wrong-media' => ['wire',200,'application/json'];
        yield 'header-injection' => ['wire',200,"application/x-fixture\r\nX-Test: value"];
        yield 'invalid-status' => ['wire',204,'application/x-fixture'];
        yield 'wildcard' => ['wire',200,'application/*'];
    }

    #[DataProvider('invalidMetadata')]
    public function testInvalidMetadataRejectedBeforeCodec(string $body, int $status, string $type): void
    {
        $codec = $this->createMock(CodecInterface::class);
        $codec->expects(self::never())->method('decode');
        $this->expectException(InvalidArgumentException::class);
        (new BufferedDecoder(4))->semantic($body, $status, $type, 'application/x-fixture', $codec);
    }

    public function testStatusMismatch(): void
    {
        $codec = $this->createMock(CodecInterface::class);
        $codec->expects(self::once())->method('decode')->willReturn($this->fixture(201));
        $this->expectException(InvalidArgumentException::class);
        (new BufferedDecoder())->semantic('wire', 200, 'application/x-fixture', 'application/x-fixture', $codec);
    }

    public function testLegacyPreservesBytes(): void
    {
        $body = '{"version":1, "status":200,"code":"SUCCESS","data":null,"errors":[],"meta":{}}';
        self::assertSame($body, (new BufferedDecoder())->legacyJson($body, 200, 'application/vnd.gemvc+json; charset=utf-8')->json());
    }
}
