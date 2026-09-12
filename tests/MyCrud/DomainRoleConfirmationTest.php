<?php

declare(strict_types=1);
namespace Tests\MyCrud;

use App\Libraries\MyCrud\Analysis\DomainAnalyzer;
use App\Libraries\MyCrud\Config\DomainRoleRepository;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class DomainRoleConfirmationTest extends TestCase
{
    private string $directory;
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/domain-role-test-' . bin2hex(random_bytes(8));
    }
    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->directory);
        }
    }
    private function resource(?string $role = null, bool $view = false): array
    {
        $reflection = new ReflectionClass(DomainAnalyzer::class);
        $analyzer = $reflection->newInstanceWithoutConstructor();
        $fixture = json_decode(file_get_contents(__DIR__ . '/fixtures/sakila_domain.json'), true);
        $row = $fixture['actor'];
        $row['info']['isView'] = $view;
        return $reflection->getMethod('classify')->invoke($analyzer, $row['info'], $row['out'], $row['in'], ['actor'], $role);
    }
    public function testChoicePersistsAcrossInstancesAndIsIsolatedAndReversible(): void
    {
        $repository = new DomainRoleRepository($this->directory);
        $repository->save('database-one', 'actor', 'lookup');
        $repository->save('database-one', 'other', 'dependent');
        $fresh = new DomainRoleRepository($this->directory);
        self::assertSame('lookup', $fresh->load('database-one', 'actor'));
        self::assertNull($fresh->load('database-two', 'actor'));
        self::assertNull($fresh->load('database-one', 'missing'));
        $resource = $this->resource($fresh->load('database-one', 'actor'));
        self::assertSame('lookup', $resource['classification']);
        self::assertSame('confirmed', $resource['classificationSource']);
        self::assertSame('master', $resource['automatic']['classification']);
        self::assertSame(0, $resource['rootScore']);
        self::assertFalse($resource['rootCandidate']);
        self::assertSame($this->resource()['scores'], $resource['scores']);
        self::assertSame($this->resource()['confidence'], $resource['confidence']);
        $fresh->save('database-one', 'actor', null);
        self::assertSame('automatic', $this->resource($fresh->load('database-one', 'actor'))['classificationSource']);
        self::assertSame('dependent', $fresh->load('database-one', 'other'));
    }
    public function testSameRoleCanBeConfirmedAndViewsCannotBeOverridden(): void
    {
        self::assertSame('confirmed', $this->resource('master')['classificationSource']);
        self::assertSame('view', $this->resource('master', true)['classification']);
        self::assertSame('automatic', $this->resource('master', true)['classificationSource']);
        self::assertSame('lookup', $this->resource()['alternatives'][0]['classification']);
    }
    public function testInvalidRoleCannotOverwriteSavedChoice(): void
    {
        $repository = new DomainRoleRepository($this->directory);
        $repository->save('db', 'actor', 'lookup');
        try {
            $repository->save('db', 'actor', 'view');
            self::fail('Invalid role was accepted');
        } catch (\InvalidArgumentException) {
            self::assertSame('lookup', $repository->load('db', 'actor'));
        }
    }
    public function testFormShowsProvenanceAlternativesAndResetWithoutEditableViews(): void
    {
        $html = view('mycrud/domain_role_form', ['resource'=>$this->resource('lookup'), 'scope'=>'test-scope']);
        self::assertStringContainsString('Confirmed by you', $html);
        self::assertStringContainsString('Automatic: Master resource', $html);
        self::assertStringContainsString('Close alternative: Lookup / reference', $html);
        self::assertStringContainsString('value="automatic"', $html);
        self::assertStringContainsString('method="post"', $html);
        self::assertStringContainsString('name="scope" value="test-scope"', $html);
        self::assertStringContainsString(csrf_token(), $html);
        $view = view('mycrud/domain_role_form', ['resource'=>$this->resource(null, true), 'scope'=>'test-scope']);
        self::assertStringNotContainsString('<form', $view);
    }
}
