<?php
declare(strict_types=1);

use Gemvc\MessageEngine\Decoder;
use Gemvc\MessageEngine\Encoder;
use Gemvc\MessageEngine\Envelope;
use Gemvc\MessageEngine\GemvcResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProtocolTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $response = GemvcResponse::ok(['id' => 42, 'name' => 'علی']);
        $body = (new Encoder())->encode($response->envelope);
        $decoded = (new Decoder())->decode($body, 200, $response->getContentType());
        self::assertTrue($decoded->isSuccessful());
        self::assertSame(42, $decoded->data()->id);
        self::assertSame('علی', $decoded->data()->name);
        self::assertSame($body, $decoded->json());
    }

    public function testSnapshotIsolation(): void
    {
        $source = (object) ['id' => 42];
        $envelope = new Envelope(200, 'SUCCESS', $source);
        $source->id = 99;
        $copy = $envelope->data();
        $copy->id = 100;
        self::assertSame(42, $envelope->data()->id);
    }

    public function testDecodedSnapshotIsolationAndWirePreservation(): void
    {
        $body = '{"version":1, "status":200,"code":"SUCCESS","data":{"nested":[{"id":42}]},"errors":[],"meta":{"context":{"id":7}}}';
        $envelope = (new Decoder())->decode($body, 200, GemvcResponse::mediaType());
        $data = $envelope->data();
        $data->nested[0]->id = 99;
        $meta = $envelope->meta();
        $meta->context->id = 99;
        self::assertSame(42, $envelope->data()->nested[0]->id);
        self::assertSame(7, $envelope->meta()->context->id);
        self::assertSame($body, $envelope->json());
    }

    public function testValidationError(): void
    {
        $response = GemvcResponse::error(422, 'INVALID_EMAIL', 'Invalid email.', 'email');
        $decoded = (new Decoder())->decode($response->envelope->json(), 422, GemvcResponse::mediaType());
        self::assertFalse($decoded->isSuccessful());
        self::assertNull($decoded->data());
        self::assertSame('email', $decoded->errors()[0]->field);
    }

    public static function invalidBodies(): iterable
    {
        $valid = ['version'=>1,'status'=>200,'code'=>'SUCCESS','data'=>null,'errors'=>[],'meta'=>(object) []];
        foreach ([
            ['version'=>2], ['status'=>201], ['code'=>'bad'], ['meta'=>[]],
            ['errors'=>[(object) ['code'=>'BAD','message'=>'bad']]],
            ['extra'=>true], ['data'=>9007199254740992], ['status'=>204],
        ] as $changes) {
            yield [json_encode(array_replace($valid, $changes), JSON_THROW_ON_ERROR)];
        }
        yield ['[]'];
        yield ['{}'];
    }

    #[DataProvider('invalidBodies')]
    public function testRejectInvalidEnvelope(string $body): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Decoder())->decode($body, 200, GemvcResponse::mediaType());
    }

    public function testMalformedJson(): void
    {
        $this->expectException(JsonException::class);
        (new Decoder())->decode('{', 200, GemvcResponse::mediaType());
    }

    public function testBodyLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Decoder(8))->decode(str_repeat('x', 9), 200, GemvcResponse::mediaType());
    }

    public function testWrongMediaType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Decoder())->decode(GemvcResponse::ok()->envelope->json(), 200, 'application/json');
    }

    public function testNativeEmission(): void
    {
        $native = new class {
            public int $code = 0;
            public array $headers = [];
            public string $body = '';
            public function status(int $code, string $reason = ''): void { $this->code = $code; }
            public function header(string $name, string $value): void { $this->headers[$name] = $value; }
            public function end(string $body): void { $this->body = $body; }
        };
        $response = GemvcResponse::created(['id'=>42]);
        $response->showSwoole($native);
        self::assertSame(201, $native->code);
        self::assertSame(GemvcResponse::mediaType(), $native->headers['Content-Type']);
        self::assertSame($response->envelope->json(), $native->body);
    }
}
