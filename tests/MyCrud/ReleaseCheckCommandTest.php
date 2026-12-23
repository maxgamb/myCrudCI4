<?php

declare(strict_types=1);

namespace Tests\MyCrud;

use PHPUnit\Framework\TestCase;

final class ReleaseCheckCommandTest extends TestCase
{
    public function testReleaseCheckCommandComposesExistingGates(): void
    {
        $code = (string) file_get_contents(APPPATH . 'Commands/MyCrudReleaseCheck.php');

        self::assertStringContainsString("protected \$name = 'mycrud:release-check';", $code);
        self::assertStringContainsString("mycrud:test-all", $code);
        self::assertStringContainsString("mycrud:test-generated", $code);
        self::assertStringContainsString("mycrud:check-api", $code);
        self::assertStringContainsString("mycrud:check-query-layer", $code);
        self::assertStringContainsString("mycrud:test-dashboard", $code);
        self::assertStringContainsString('ShieldCrudApiSeparationTest.php', $code);
        self::assertStringContainsString('CliDocumentationCoverageTest.php', $code);
        self::assertStringContainsString('READY FOR RC1', $code);
    }
    public function testDashboardSkipIsNotReportedAsPass(): void
    {
        $command = (new \ReflectionClass(\App\Commands\MyCrudReleaseCheck::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod($command, 'runGate');
        foreach ([
            ["echo 'SKIP Dashboard: no persistent Dashboard configuration.';", 'SKIP'],
            ["echo 'PASS 8 | WARN 0 | FAIL 0 | SKIP 0';", 'PASS'],
            ["echo 'SKIP Dashboard: no persistent Dashboard configuration.'; exit(1);", 'FAIL'],
        ] as [$script, $expected]) {
            $results = [];
            ob_start();
            try {
                $method->invokeArgs($command, [&$results, 'project', 'Dashboard', [PHP_BINARY, '-r', $script]]);
            } finally {
                ob_end_clean();
            }
            self::assertSame($expected, $results[0]['status']);
        }
    }
}
