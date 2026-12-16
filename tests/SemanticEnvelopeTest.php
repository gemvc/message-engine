<?php
declare(strict_types=1);

use Gemvc\GemvcResponse\SemanticEnvelope;
use Gemvc\Response\Contracts\CodecInterface;
use PHPUnit\Framework\TestCase;

final class SemanticEnvelopeTest extends TestCase
{
    public function testSnapshotAndNoSerialization(): void
    {
        $data = (object) ['nested' => [(object) ['id' => 42]], 'emptyMap' => new stdClass(), 'emptyList' => []];
        $envelope = SemanticEnvelope::create(200, 'SUCCESS', $data);
        $data->nested[0]->id = 99;
        $copy = $envelope->value();
        $copy->data->nested[0]->id = 100;
        self::assertSame(42, $envelope->value()->data->nested[0]->id);
        self::assertInstanceOf(stdClass::class, $envelope->value()->data->emptyMap);
        self::assertSame([], $envelope->value()->data->emptyList);
    }

    public function testExplicitCodecRoundTrip(): void
    {
        $envelope = SemanticEnvelope::create(200, 'SUCCESS', 'سلام');
        $codec = $this->createMock(CodecInterface::class);
        $codec->expects(self::once())->method('encode')->with($envelope->value())->willReturn("\x00\xff");
        $codec->expects(self::once())->method('decode')->with("\x00\xff")->willReturn($envelope->value());
        self::assertEquals($envelope->value(), SemanticEnvelope::decode($envelope->encode($codec), $codec)->value());
    }

    public function testUnsafeNumberRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SemanticEnvelope::create(200, 'SUCCESS', 9007199254740992);
    }

    public function testRecursiveObjectRejected(): void
    {
        $data = new stdClass();
        $data->self = $data;
        $this->expectException(InvalidArgumentException::class);
        SemanticEnvelope::create(200, 'SUCCESS', $data);
    }

    public function testInvalidUtf8Rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SemanticEnvelope::create(200, 'SUCCESS', "\xff");
    }

    public function testAssociativeArrayRejectedInsteadOfCoercion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SemanticEnvelope::create(200, 'SUCCESS', ['id' => 42]);
    }

    public function testErrorSemantics(): void
    {
        $value = SemanticEnvelope::create(422, 'INVALID', null, [(object) ['code' => 'INVALID', 'message' => 'Invalid input.']])->value();
        self::assertSame(422, $value->status);
        self::assertNull($value->data);
        $this->expectException(InvalidArgumentException::class);
        SemanticEnvelope::create(422, 'INVALID');
    }
}
