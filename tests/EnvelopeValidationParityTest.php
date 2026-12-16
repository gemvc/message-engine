<?php
declare(strict_types=1);

use Gemvc\MessageEngine\Envelope;
use Gemvc\MessageEngine\SemanticEnvelope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnvelopeValidationParityTest extends TestCase
{
    /** @return iterable<string, array{stdClass}> */
    public static function invalidValues(): iterable
    {
        $base = ['version'=>1,'status'=>200,'code'=>'SUCCESS','data'=>null,'errors'=>[],'meta'=>new stdClass()];
        foreach ([
            'version'=>['version'=>2],
            'status'=>['status'=>204],
            'code'=>['code'=>'bad'],
            'error'=>['status'=>422],
            'error-data'=>['status'=>422,'data'=>'unexpected','errors'=>[(object)['code'=>'BAD','message'=>'bad']]],
            'number'=>['data'=>9007199254740992],
            'extra'=>['extra'=>true],
        ] as $name => $changes) {
            yield $name => [(object) array_replace($base, $changes)];
        }
    }

    #[DataProvider('invalidValues')]
    public function testBothProfilesRejectInvalidSemantics(stdClass $value): void
    {
        $rejections = 0;
        try {
            SemanticEnvelope::fromValue($value);
        } catch (InvalidArgumentException) {
            ++$rejections;
        }
        try {
            Envelope::fromJson(json_encode($value, JSON_THROW_ON_ERROR), $value->status);
        } catch (InvalidArgumentException) {
            ++$rejections;
        }
        self::assertSame(2, $rejections);
    }

    public function testLegacyWireRemainsUnchanged(): void
    {
        $json = '{"version":1, "status":200,"code":"SUCCESS","data":{"id":42},"errors":[],"meta":{}}';
        $legacy = Envelope::fromJson($json, 200);
        $neutral = SemanticEnvelope::fromValue(json_decode($json, false, 64, JSON_THROW_ON_ERROR));
        self::assertSame($json, $legacy->json());
        self::assertEquals($neutral->value()->data, $legacy->data());
    }
}
