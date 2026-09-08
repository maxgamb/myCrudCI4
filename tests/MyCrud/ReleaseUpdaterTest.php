<?php

declare(strict_types=1);
namespace Tests\MyCrud;

use App\Libraries\MyCrud\Updates\ReleaseUpdater;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class ReleaseUpdaterTest extends TestCase
{
    private string $directory;
    protected function setUp(): void { $this->directory = sys_get_temp_dir() . '/mycrud-update-test-' . bin2hex(random_bytes(6)); mkdir($this->directory); }
    protected function tearDown(): void {
        foreach (array_diff(scandir($this->directory), ['.', '..']) as $file) unlink($this->directory . '/' . $file);
        rmdir($this->directory);
    }
    public function testStableMetadataAndVersionComparison(): void
    {
        $updater = new ReleaseUpdater(static fn () => '{"tag_name":"v2.9.3","draft":false,"prerelease":false}');
        self::assertSame('2.9.3', $updater->latest()['version']);
        self::assertStringContainsString('matches', ReleaseUpdater::comparison('2.9.3', '2.9.3'));
        self::assertStringContainsString('newer', ReleaseUpdater::comparison('2.9.2', '2.9.3'));
        self::assertStringContainsString('ahead', ReleaseUpdater::comparison('2.9.4-dev', '2.9.3'));
        self::assertStringContainsString('newer', ReleaseUpdater::comparison('2.9.3-RC1', '2.9.3'));
    }
    public function testPrereleaseIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new ReleaseUpdater(static fn () => '{"tag_name":"v3.0.0","prerelease":true}'))->latest();
    }
    public function testDownloadPublishesValidatedZipWithoutExtraction(): void
    {
        $updater = new ReleaseUpdater(static function ($url, $path): string {
            self::assertStringEndsWith('/zipball/v2.9.3', $url);
            $zip = new ZipArchive(); $zip->open($path, ZipArchive::OVERWRITE);
            $zip->addFromString('repo/composer.json', '{}');
            $zip->addFromString('repo/app/Libraries/MyCrud/MyCrudVersion.php', '<?php');
            $zip->close(); return '';
        });
        $result = $updater->download(['tag' => 'v2.9.3'], $this->directory);
        self::assertFileExists($result['path']);
        self::assertSame(hash_file('sha256', $result['path']), $result['sha256']);
        self::assertCount(1, array_diff(scandir($this->directory), ['.', '..']));
    }
    public function testInterruptedDownloadRemovesTemporaryFile(): void
    {
        $updater = new ReleaseUpdater(static function ($url, $path): string { file_put_contents($path, 'partial'); throw new RuntimeException('Network interrupted'); });
        try { $updater->download(['tag' => 'v2.9.3'], $this->directory); self::fail('Expected error'); }
        catch (RuntimeException $e) { self::assertSame('Network interrupted', $e->getMessage()); }
        self::assertSame([], array_values(array_diff(scandir($this->directory), ['.', '..'])));
    }
    public function testInvalidArchiveIsNotPublished(): void
    {
        $updater = new ReleaseUpdater(static function ($url, $path): string { file_put_contents($path, 'not zip'); return ''; });
        try { $updater->download(['tag' => 'v2.9.3'], $this->directory); self::fail('Expected error'); }
        catch (RuntimeException $e) { self::assertStringContainsString('valid ZIP', $e->getMessage()); }
        self::assertCount(0, array_diff(scandir($this->directory), ['.', '..']));
    }
    public function testExistingDownloadCannotBeOverwritten(): void
    {
        $path = $this->directory . '/myCrudCI4-v2.9.3-source.zip'; file_put_contents($path, 'existing');
        $updater = new ReleaseUpdater(static function (): string { self::fail('Network must not be called'); });
        try { $updater->download(['tag' => 'v2.9.3'], $this->directory); self::fail('Expected error'); }
        catch (RuntimeException $e) { self::assertStringContainsString('not overwritten', $e->getMessage()); }
        self::assertSame('existing', file_get_contents($path));
    }
}
