<?php

declare(strict_types=1);

namespace Tests\MyCrud;

use App\Libraries\MyCrud\Config\CrudConfigRepository;
use App\Libraries\MyCrud\Core\ConfigBuilder;
use App\Libraries\MyCrud\Core\GlobalGenerationService;
use App\Libraries\MyCrud\Generators\ControllerGenerator;
use App\Libraries\MyCrud\Generators\CrudArchitectureGenerator;
use App\Libraries\MyCrud\Generators\RouteGenerator;
use App\Libraries\MyCrud\Generators\Views\IndexViewGenerator;
use App\Libraries\MyCrud\Template\TemplateEngine;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class OptionalExportsTest extends TestCase
{
    public function testDefaultsAndPostedChoicesSurviveNormalizationAndPersistence(): void
    {
        $builder = (new ReflectionClass(ConfigBuilder::class))->newInstanceWithoutConstructor();
        $defaults = new ReflectionMethod(ConfigBuilder::class, 'featuresFromPost');
        foreach (['basic', 'standard', 'full'] as $architecture) {
            $features = $defaults->invoke($builder, [], $architecture, false);
            self::assertFalse($features['csvExport']);
            self::assertFalse($features['wordExport']);
            foreach ([[false, false], [true, false], [false, true], [true, true]] as [$csv, $word]) {
                $features = $defaults->invoke($builder, ['features' => ['csvExport' => (int) $csv, 'wordExport' => (int) $word]], $architecture, false);
                $config = $this->fixture($features, $architecture);
                $persistent = (new ReflectionMethod(CrudConfigRepository::class, 'toPersistentConfig'))->invoke(new CrudConfigRepository(), $config);
                self::assertSame($csv, $persistent['features']['csvExport']);
                self::assertSame($word, $persistent['features']['wordExport']);
                $quick = (new ReflectionMethod(GlobalGenerationService::class, 'featuresForArchitecture'))->invoke(new GlobalGenerationService(), $architecture, $persistent);
                $normalized = (new ReflectionMethod(CrudArchitectureGenerator::class, 'normalizeConfig'))->invoke(new CrudArchitectureGenerator(), $config);
                foreach ([$quick, $normalized['features']] as $actual) {
                    self::assertSame($csv, $actual['csvExport']);
                    self::assertSame($word, $actual['wordExport']);
                    self::assertSame($csv || $word, $actual['exportButtons']);
                }
            }
        }
    }

    public function testSavedChoicesReloadAndCanBeDisabledAgain(): void
    {
        $directory = sys_get_temp_dir() . '/mycrud-export-config-' . bin2hex(random_bytes(6));
        $repository = new CrudConfigRepository($directory, $directory . '/legacy');
        $builder = (new ReflectionClass(ConfigBuilder::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(ConfigBuilder::class, 'config'))->setValue($builder, config('MyCrud'));
        $base = $this->fixture(['csvExport' => false, 'wordExport' => false], 'basic');
        try {
            foreach ([true, false] as $enabled) {
                $config = $base;
                $config['features']['csvExport'] = $enabled;
                $config['features']['wordExport'] = $enabled;
                $repository->save('actor', $config);
                $saved = $repository->load('actor');
                $merged = $builder->mergeSavedConfiguration($base, $saved);
                self::assertSame($enabled, $merged['features']['csvExport']);
                self::assertSame($enabled, $merged['features']['wordExport']);
                self::assertSame($enabled, $merged['features']['exportButtons']);
            }
        } finally {
            if (is_file($directory . '/actor.php')) unlink($directory . '/actor.php');
            if (is_dir($directory)) rmdir($directory);
        }
    }

    public function testGeneratedButtonsRoutesAndActionsMatchEachIndependentChoice(): void
    {
        $settings = config('MyCrud');
        $previous = $settings->generatedPath;
        $temporary = sys_get_temp_dir() . '/mycrud-exports-' . bin2hex(random_bytes(6));
        $settings->generatedPath = $temporary . '/';
        try {
            foreach (['basic', 'standard', 'full'] as $architecture) {
                foreach ([false, true] as $isView) {
                    foreach ([[false, false], [true, false], [false, true], [true, true]] as [$csv, $word]) {
                        $config = $this->fixture(['csvExport' => $csv, 'wordExport' => $word, 'service' => $architecture !== 'basic', 'recordDetail' => !$isView], $architecture);
                        $config['isView'] = $isView;
                        $index = (new IndexViewGenerator(new TemplateEngine()))->generateAll($config)['index'];
                        $routes = file_get_contents((new RouteGenerator())->generate($config, true)['path']);
                        $controllerPath = (new ControllerGenerator())->generate($config, true)['path'];
                        $controller = file_get_contents($controllerPath);
                        foreach (['Csv' => $csv, 'Word' => $word] as $suffix => $enabled) {
                            self::assertSame($enabled, str_contains($index, 'id="export' . $suffix . 'Button"'));
                            self::assertSame($enabled, str_contains($routes, '::export' . $suffix));
                            self::assertSame($enabled, str_contains($controller, 'public function export' . $suffix . '('));
                        }
                        self::assertStringNotContainsString('!container || !export', $index, 'AJAX must work with either or both export buttons absent.');
                        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($controllerPath), $output, $status);
                        self::assertSame(0, $status, implode("\n", $output));
                    }
                }
            }
        } finally {
            $settings->generatedPath = $previous;
            if (is_dir($temporary)) {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($temporary, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($files as $file) {
                    $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
                }
                rmdir($temporary);
            }
        }
    }

    private function fixture(array $features, string $architecture): array
    {
        return [
            'table' => 'actor', 'primaryKey' => 'actor_id', 'architecture' => $architecture,
            'classes' => ['controller' => 'ActorController', 'model' => 'ActorModel', 'service' => 'ActorService', 'rules' => 'ActorRules', 'api' => 'ActorApiController'],
            'fields' => [], 'features' => $features, 'relations' => [],
        ];
    }
}
