<?php
declare(strict_types=1);

use Gemvc\MessageEngine\Decoder;
use Gemvc\MessageEngine\GemvcResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsonSecurityTest extends TestCase
{
    public static function duplicateMembers(): iterable
    {
        yield 'top-level' => ['{"version":1,"version":1,"status":200,"code":"SUCCESS","data":null,"errors":[],"meta":{}}'];
        yield 'nested' => [self::body('{"id":1,"id":2}')];
        yield 'escaped equivalent' => [self::body('{"id":1,"\u0069d":2}')];
        yield 'inside array' => [self::body('[{"x":1,"x":2}]')];
        yield 'numeric name' => [self::body('{"1":1,"\u0031":2}')];
        yield 'unicode equivalent' => [self::body('{"ع":1,"\u0639":2}')];
        yield 'surrogate pair equivalent' => [self::body('{"😀":1,"\ud83d\ude00":2}')];
        yield 'metadata' => ['{"version":1,"status":200,"code":"SUCCESS","data":null,"errors":[],"meta":{"trace":"a","trace":"b"}}'];
    }

    #[DataProvider('duplicateMembers')]
    public function testRejectDuplicateMembers(string $body): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate JSON member.');
        (new Decoder())->decode($body, 200, GemvcResponse::mediaType());
    }

    public function testSeparateObjectScopesAndEscapes(): void
    {
        $body = self::body(json_encode([(object) ['x'=>'a"b\c'], (object) ['x'=>'{ } , : [ ]'], (object) ['1'=>1, '01'=>2]], JSON_THROW_ON_ERROR));
        $value = (new Decoder())->decode($body, 200, GemvcResponse::mediaType())->data();
        self::assertSame('a"b\c', $value[0]->x);
        self::assertSame('{ } , : [ ]', $value[1]->x);
        self::assertSame(1, $value[2]->{'1'});
        self::assertSame(2, $value[2]->{'01'});
    }

    public function testDepthLimit(): void
    {
        $this->expectException(JsonException::class);
        (new Decoder())->decode(self::body(str_repeat('[', 70).'null'.str_repeat(']', 70)), 200, GemvcResponse::mediaType());
    }

    public function testInvalidUtf8(): void
    {
        $this->expectException(JsonException::class);
        (new Decoder())->decode(self::body('"'."\xff".'"'), 200, GemvcResponse::mediaType());
    }

    public function testOutgoingSizeLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new \Gemvc\MessageEngine\Envelope(200, 'SUCCESS', str_repeat('x', 128), maxBytes: 64);
    }

    public function testInvalidOutgoingLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new \Gemvc\MessageEngine\Envelope(200, 'SUCCESS', maxBytes: 0);
    }

    private static function body(string $data): string
    {
        return '{"version":1,"status":200,"code":"SUCCESS","data":'.$data.',"errors":[],"meta":{}}';
    }
}
