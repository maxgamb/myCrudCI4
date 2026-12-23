<?php

declare(strict_types=1);

namespace Tests\MyCrud;

use App\Libraries\MyCrud\Core\DomainMenuSuggester;
use PHPUnit\Framework\TestCase;

final class DomainMenuSuggesterTest extends TestCase
{
    private function resource(string $role, array $parents = [], array $extra = []): array
    {
        return array_replace(['classification' => $role, 'parents' => $parents, 'confidence' => 'high', 'classificationSource' => 'automatic'], $extra);
    }

    private function suggest(array $resources, ?array $tables = null): array
    {
        return (new DomainMenuSuggester())->suggest(['resources' => $resources], array_map(
            static fn (string $table): array => ['table' => $table],
            $tables ?? array_keys($resources)
        ));
    }

    public function testRolesAndUniqueParentProduceAnEditableStructuralDraft(): void
    {
        $result = $this->suggest([
            'customer' => $this->resource('master'),
            'rental' => $this->resource('transactional', [], ['rootCandidate' => true]),
            'rental_line' => $this->resource('dependent', ['rental']),
            'language' => $this->resource('lookup'),
            'report' => $this->resource('view'),
            'film_actor' => $this->resource('pivot', ['film', 'actor']),
        ]);
        $items = array_column($result['assignments'], null, 'table');
        self::assertSame('Master data', $items['customer']['group']);
        self::assertSame('Operations', $items['rental']['group']);
        self::assertSame('Rental', $items['rental']['subgroup']);
        self::assertSame('Rental', $items['rental_line']['subgroup']);
        self::assertSame('rental', $items['rental_line']['parent']);
        self::assertSame('Reference data', $items['language']['group']);
        self::assertSame('Reports and views', $items['report']['group']);
        self::assertSame(['film_actor'], array_column($result['unassigned'], 'table'));
    }

    public function testConfirmedRoleWinsEvenWhenAutomaticConfidenceIsLow(): void
    {
        $result = $this->suggest([
            'confirmed' => $this->resource('master', [], ['confidence' => 'low', 'classificationSource' => 'confirmed', 'automatic' => ['classification' => 'dependent']]),
            'uncertain' => $this->resource('master', [], ['confidence' => 'low']),
        ]);
        self::assertSame('Master data', $result['assignments'][0]['group']);
        self::assertSame('confirmed', $result['assignments'][0]['source']);
        self::assertSame(['uncertain'], array_column($result['unassigned'], 'table'));
    }

    public function testAmbiguousMissingAndCyclicParentsStayUnassigned(): void
    {
        $resources = [
            'parent' => $this->resource('master'),
            'other' => $this->resource('master'),
            'multiple' => $this->resource('dependent', ['parent', 'other']),
            'missing' => $this->resource('dependent', ['absent']),
            'self' => $this->resource('dependent', ['self']),
            'cycle_a' => $this->resource('dependent', ['cycle_b']),
            'cycle_b' => $this->resource('dependent', ['cycle_a']),
            'unknown' => $this->resource('unsupported'),
        ];
        $result = $this->suggest($resources);
        self::assertSame(['other', 'parent'], array_column($result['assignments'], 'table'));
        self::assertCount(6, $result['unassigned']);
    }

    public function testOnlyAvailableResourcesAreSuggestedAndOrderIsDeterministic(): void
    {
        $resources = [
            'a_regular' => $this->resource('master'),
            'z_root' => $this->resource('master', [], ['rootCandidate' => true]),
            'excluded' => $this->resource('master'),
        ];
        $tables = ['a_regular', 'z_root', 'no_analysis'];
        $result = $this->suggest($resources, $tables);
        self::assertSame(['z_root', 'a_regular'], array_column($result['assignments'], 'table'));
        self::assertSame(['no_analysis'], array_column($result['unassigned'], 'table'));
        self::assertSame($result, $this->suggest(array_reverse($resources, true), array_reverse($tables)));
    }

    public function testEmptySchemaProducesAnEmptyDraft(): void
    {
        self::assertSame(['assignments' => [], 'unassigned' => []], $this->suggest([]));
    }
}
