<?php

declare(strict_types=1);
namespace Tests\MyCrud;

use App\Libraries\MyCrud\Core\BuilderRequestPayload;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BuilderRequestPayloadTest extends TestCase
{
    public function testLargeFormPreservesLastFieldsAndNestedOptions(): void
    {
        $payload = ['builderPayloadVersion' => '1', 'table' => 'wide_table', 'force' => '1'];
        for ($i = 0; $i < 300; $i++) {
            $name = 'column_' . $i;
            $payload['label'][$name] = 'Label ' . $i;
            $payload['inputType'][$name] = 'textarea';
            $payload['width'][$name] = '6';
            $payload['ui'][$name] = ['', 'list', 'form'];
            $payload['attrVal'][$name] = ['placeholder' => 'Last value ' . $i, 'maxlength' => '150'];
        }
        $post = ['builderPayloadVersion' => '1', 'builderConfigJson' => json_encode($payload, JSON_THROW_ON_ERROR)];
        self::assertSame($payload, BuilderRequestPayload::decode($post));
    }

    public function testTruncatedSubmissionCannotFallBackToPartialFields(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BuilderRequestPayload::decode(['builderPayloadVersion' => '1', 'table' => 'wide_table', 'label' => ['first' => 'Partial']]);
    }

    public function testMalformedJsonIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BuilderRequestPayload::decode(['builderPayloadVersion' => '1', 'builderConfigJson' => '{']);
    }

    public function testLegacyCallersAreUnchanged(): void
    {
        $post = ['table' => 'existing', 'label' => ['name' => 'Name']];
        self::assertSame($post, BuilderRequestPayload::decode($post));
    }
}
