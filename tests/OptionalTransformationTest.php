<?php
declare(strict_types=1);

use Gemvc\GemvcResponse\Payload\StructuredPayload;
use Gemvc\GemvcResponse\Security\EncryptionPolicy;
use Gemvc\GemvcResponse\Security\MessageProtection;
use Gemvc\GemvcResponse\Security\ProtectedPayload;
use Gemvc\Response\Contracts\CodecInterface;
use Gemvc\Response\Contracts\EncryptionInterface;
use PHPUnit\Framework\TestCase;

final class OptionalTransformationTest extends TestCase
{
    public function testExplicitCodec(): void
    {
        $codec = $this->createMock(CodecInterface::class);
        $codec->method('id')->willReturn('fixture-v1');
        $codec->expects(self::once())->method('encode')->with('example')->willReturn("\x00\xff");
        $codec->expects(self::once())->method('decode')->with("\x00\xff")->willReturn('example');
        $payload = StructuredPayload::encode('example', $codec);
        self::assertSame("\x00\xff", $payload->bytes);
        self::assertSame('example', $payload->decode($codec));
    }

    public function testCodecMismatchRejected(): void
    {
        $codec = $this->createMock(CodecInterface::class);
        $codec->method('id')->willReturn('a');
        $codec->expects(self::once())->method('encode')->willReturn('bytes');
        $other = $this->createMock(CodecInterface::class);
        $other->method('id')->willReturn('b');
        $other->expects(self::never())->method('decode');
        $this->expectException(InvalidArgumentException::class);
        StructuredPayload::encode(null, $codec)->decode($other);
    }

    public function testNoEncryptionDependencyForRawBytes(): void
    {
        foreach ([EncryptionPolicy::DISABLED, EncryptionPolicy::OPTIONAL] as $policy) {
            $gate = new MessageProtection($policy);
            self::assertSame("\x00\xff", $gate->recover($gate->protect("\x00\xff", false)));
        }
    }

    public function testRequiredRejectsPlaintext(): void
    {
        $gate = new MessageProtection(EncryptionPolicy::REQUIRED);
        $this->expectException(RuntimeException::class);
        $gate->recover('plaintext');
    }

    public function testRequiredRejectsOutgoingPlaintext(): void
    {
        $this->expectException(RuntimeException::class);
        (new MessageProtection(EncryptionPolicy::REQUIRED))->protect('plaintext', false);
    }

    public function testDisabledRejectsEncryptedInput(): void
    {
        $this->expectException(RuntimeException::class);
        (new MessageProtection(EncryptionPolicy::DISABLED))->recover(new ProtectedPayload('fixture', 'c', 'n', 't'));
    }

    public function testOptionalDoesNotFallBackAfterFailure(): void
    {
        $engine = $this->createMock(EncryptionInterface::class);
        $engine->method('id')->willReturn('fixture');
        $engine->expects(self::once())->method('decrypt')->willThrowException(new RuntimeException('authentication failed'));
        $gate = new MessageProtection(EncryptionPolicy::OPTIONAL, $engine);
        $this->expectExceptionMessage('authentication failed');
        $gate->recover(new ProtectedPayload('fixture', 'c', 'n', 't'), 'key', 'context');
    }

    public function testInjectedEncryptionRoundTrip(): void
    {
        $engine = $this->createMock(EncryptionInterface::class);
        $engine->method('id')->willReturn('fixture');
        $engine->expects(self::once())->method('encrypt')->with('bytes', 'key', 'context')->willReturn(['ciphertext'=>'c','nonce'=>'n','tag'=>'t']);
        $engine->expects(self::once())->method('decrypt')->with('c','n','t','key','context')->willReturn('bytes');
        $gate = new MessageProtection(EncryptionPolicy::REQUIRED, $engine);
        $protected = $gate->protect('bytes', true, 'key', 'context');
        self::assertInstanceOf(ProtectedPayload::class, $protected);
        self::assertSame('bytes', $gate->recover($protected, 'key', 'context'));
    }

    public function testMissingEncryptorFailsClosed(): void
    {
        $this->expectException(LogicException::class);
        (new MessageProtection(EncryptionPolicy::OPTIONAL))->protect('bytes', true);
    }
}
