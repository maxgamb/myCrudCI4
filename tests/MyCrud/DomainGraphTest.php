<?php

declare(strict_types=1);

namespace Tests\MyCrud;

use PHPUnit\Framework\TestCase;

final class DomainGraphTest extends TestCase
{
    private function render(array $analysis): string
    {
        ob_start();
        include APPPATH . 'Views/mycrud/domain_graph.php';
        return (string) ob_get_clean();
    }

    private function payload(string $html): array
    {
        preg_match('/<script type="application\/json" id="dg-data">(.*?)<\/script>/s', $html, $matches);
        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function testGraphPreservesAnalyzerOutputIncludingRootsBeyondShortlistAndCompositeForeignKeys(): void
    {
        $resources = [];
        foreach (['master', 'transactional', 'dependent', 'lookup', 'pivot', 'view'] as $role) {
            $resources[$role] = ['table' => $role, 'classification' => $role, 'rootCandidate' => $role === 'master', 'rootScore' => 11, 'evidence' => ['Unchanged evidence']];
        }
        $relations = [
            ['childTable' => 'transactional', 'childColumn' => 'tenant_id', 'parentTable' => 'master', 'parentColumn' => 'tenant_id', 'constraintName' => 'composite_fk'],
            ['childTable' => 'transactional', 'childColumn' => 'master_id', 'parentTable' => 'master', 'parentColumn' => 'id', 'constraintName' => 'composite_fk'],
            ['childTable' => 'master', 'childColumn' => 'parent_id', 'parentTable' => 'master', 'parentColumn' => 'id', 'constraintName' => 'self_fk'],
        ];
        $analysis = ['resources' => $resources, 'relations' => $relations, 'rootCandidates' => []];
        $before = $analysis;
        $payload = $this->payload($this->render($analysis));
        self::assertSame(array_values($resources), $payload['resources']);
        self::assertSame($relations, $payload['relations']);
        self::assertTrue($payload['resources'][0]['rootCandidate']);
        self::assertSame($before, $analysis);
    }

    public function testEmptySchemaIsSerializable(): void
    {
        self::assertSame(['resources' => [], 'relations' => [], 'rootCandidates' => []], $this->payload($this->render([])));
    }

    public function testSchemaTextCannotEscapeJsonScriptElement(): void
    {
        $name = '</script><script>alert("schema")</script>&\'';
        $html = $this->render(['resources' => [['table' => $name, 'evidence' => [$name]]]]);
        self::assertStringNotContainsString($name, $html);
        self::assertSame($name, $this->payload($html)['resources'][0]['table']);
        self::assertSame([$name], $this->payload($html)['resources'][0]['evidence']);
    }
}
