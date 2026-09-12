<?php

declare(strict_types=1);

namespace Tests\MyCrud;

use App\Libraries\MyCrud\Analysis\DomainAnalyzer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class DomainAnalyzerTest extends TestCase
{
    private function table(string $name, array $payload = [], bool $generated = true): array
    {
        return ['name' => $name, 'primaryKeys' => ['id'], 'hasPrimaryKey' => true,
            'compositePrimaryKey' => false, 'columns' => array_merge(
                [['name' => 'id', 'extra' => $generated ? 'auto_increment' : '']],
                array_map(static fn ($name) => ['name' => $name], $payload)
            )];
    }

    private function relation(string $child, string $parent, string $column, string $rule = 'RESTRICT'): array
    {
        return ['childTable' => $child, 'parentTable' => $parent, 'childColumn' => $column,
            'constraintName' => $child . '_' . $column, 'deleteRule' => $rule];
    }

    private function analyze(array $tables, array $relations): array
    {
        $reflection = new ReflectionClass(DomainAnalyzer::class);
        $analyzer = $reflection->newInstanceWithoutConstructor();
        $components = $reflection->getMethod('components')->invoke($analyzer, array_keys($tables), $relations);
        $results = [];
        foreach ($tables as $name => $table) {
            $results[$name] = $reflection->getMethod('classify')->invoke($analyzer, $table,
                array_values(array_filter($relations, static fn ($r) => $r['childTable'] === $name)),
                array_values(array_filter($relations, static fn ($r) => $r['parentTable'] === $name)),
                $components[$name]);
        }
        return $results;
    }

    private function fixture(): array
    {
        $tables = [
            'store' => $this->table('store', ['manager_staff_id', 'address_id', 'last_update']),
            'staff' => $this->table('staff', ['store_id', 'address_id', 'first_name', 'last_name', 'picture', 'email', 'active', 'username', 'password', 'last_update']),
            'customer' => $this->table('customer', ['store_id', 'address_id', 'first_name', 'last_name', 'email', 'active', 'create_date', 'last_update']),
            'inventory' => $this->table('inventory', ['store_id', 'film_id', 'last_update']),
            'address' => $this->table('address'), 'film' => $this->table('film'),
            'rental' => $this->table('rental', ['inventory_id', 'staff_id', 'customer_id', 'rental_date']),
            'payment' => $this->table('payment', ['staff_id', 'customer_id', 'payment_date']),
        ];
        $relations = [];
        foreach ([['store','staff','manager_staff_id'], ['store','address','address_id'],
            ['staff','store','store_id'], ['staff','address','address_id'],
            ['customer','store','store_id'], ['customer','address','address_id'],
            ['inventory','store','store_id'], ['inventory','film','film_id'],
            ['rental','inventory','inventory_id'], ['rental','staff','staff_id'], ['rental','customer','customer_id'],
            ['payment','staff','staff_id'], ['payment','customer','customer_id']] as $args) {
            $relations[] = $this->relation(...$args);
        }
        return [$tables, $relations];
    }

    public function testSparseResourceWithExternalReferencesIsMasterWithoutPromotingInventory(): void
    {
        $result = $this->analyze(...$this->fixture());
        foreach (['store', 'staff', 'customer'] as $table) {
            self::assertSame('master', $result[$table]['classification']);
            self::assertTrue($result[$table]['rootCandidate']);
        }
        self::assertSame(8, $result['store']['scores']['master']);
        self::assertSame(5, $result['store']['scores']['dependent']);
        self::assertSame('medium', $result['store']['confidence']);
        self::assertSame(8, $result['store']['rootScore']);
        self::assertSame('dependent', $result['inventory']['classification']);
        foreach (['rental', 'payment'] as $table) {
            self::assertSame('transactional', $result[$table]['classification']);
        }
    }

    public function testRenamingAndOrderingDoNotChangeScores(): void
    {
        [$tables, $relations] = $this->fixture();
        $original = $this->analyze($tables, $relations);
        $names = array_combine(array_keys($tables), array_map(static fn ($i) => 'resource_' . $i, range(1, count($tables))));
        $renamed = [];
        foreach ($tables as $name => $table) {
            $table['name'] = $names[$name];
            $renamed[$names[$name]] = $table;
        }
        foreach ($relations as &$relation) {
            $relation['childTable'] = $names[$relation['childTable']];
            $relation['parentTable'] = $names[$relation['parentTable']];
        }
        unset($relation);
        $result = $this->analyze(array_reverse($renamed, true), array_reverse($relations));
        foreach ($original as $name => $resource) {
            self::assertSame($resource['scores'], $result[$names[$name]]['scores']);
            self::assertSame($resource['rootScore'], $result[$names[$name]]['rootScore']);
        }
    }

    public function testCycleAloneAndStrongDependencyDoNotReceiveSparsePayloadExemption(): void
    {
        [$tables, $relations] = $this->fixture();
        $cycleOnly = array_values(array_filter($relations, static fn ($r) => $r['parentTable'] !== 'store' || $r['childTable'] === 'staff'));
        self::assertSame('dependent', $this->analyze($tables, $cycleOnly)['store']['classification']);
        $relations[0]['deleteRule'] = 'CASCADE';
        self::assertSame('dependent', $this->analyze($tables, $relations)['store']['classification']);
        [$tables, $relations] = $this->fixture();
        $tables['store']['primaryKeys'] = ['manager_staff_id'];
        $tables['store']['columns'][0]['extra'] = '';
        self::assertSame('pivot', $this->analyze($tables, $relations)['store']['classification']);
        self::assertFalse($this->analyze($tables, $relations)['store']['rootCandidate']);
    }

    public function testLongCycleExcludesAllInternalReferences(): void
    {
        $tables = [];
        foreach (['a', 'b', 'c'] as $name) {
            $tables[$name] = $this->table($name, ['b_id', 'c_id', 'a_id']);
        }
        $relations = [$this->relation('a','b','b_id'), $this->relation('a','c','c_id'),
            $this->relation('b','c','c_id'), $this->relation('c','a','a_id'), $this->relation('b','a','a_id')];
        self::assertSame('dependent', $this->analyze($tables, $relations)['a']['classification']);
    }

    public function testCompositeConstraintCountsOnceAndPreservesBothForeignKeyColumns(): void
    {
        $tables = ['child' => $this->table('child', ['parent_id', 'tenant_id']), 'parent' => $this->table('parent')];
        $one = $this->relation('child', 'parent', 'parent_id');
        $two = $one;
        $two['childColumn'] = 'tenant_id';
        $result = $this->analyze($tables, [$one, $two]);
        self::assertSame(1, $result['child']['outgoingCount']);
        self::assertSame(1, $result['parent']['incomingCount']);
        self::assertSame([], $result['child']['meaningfulColumns']);
        self::assertSame(0, $result['child']['scores']['transactional']);
    }

    public function testPivotRequiresForeignKeyDominatedKeyAndLookupAndViewsRemainSeparate(): void
    {
        $tables = ['link' => $this->table('link', ['a_id','b_id'], false),
            'a' => $this->table('a', ['name']), 'b' => $this->table('b', ['name'])];
        $tables['link']['primaryKeys'] = ['a_id', 'b_id'];
        $tables['link']['compositePrimaryKey'] = true;
        $tables['link']['columns'] = [['name'=>'a_id'], ['name'=>'b_id']];
        $relations = [$this->relation('link','a','a_id'), $this->relation('link','b','b_id')];
        $result = $this->analyze($tables, $relations);
        self::assertSame('pivot', $result['link']['classification']);
        self::assertSame('lookup', $result['a']['classification']);
        $tables['link']['primaryKeys'] = ['id', 'version'];
        $tables['link']['columns'][] = ['name'=>'id'];
        $tables['link']['columns'][] = ['name'=>'version'];
        self::assertSame(0, $this->analyze($tables, $relations)['link']['scores']['pivot']);
        $tables['link']['isView'] = true;
        self::assertSame('view', $this->analyze($tables, $relations)['link']['classification']);
    }

    /** Metadata-only snapshots: no application rows or database connection required. */
    public function testClassicModelsAndSakilaSnapshots(): void
    {
        foreach (['classicmodels', 'sakila'] as $schema) {
            $snapshot = json_decode(file_get_contents(__DIR__ . '/fixtures/' . $schema . '_domain.json'), true, 512, JSON_THROW_ON_ERROR);
            $tables = array_map(static fn ($row) => $row['info'], $snapshot);
            $relations = array_merge(...array_column(array_values($snapshot), 'out'));
            $result = $this->analyze($tables, $relations);
            $expected = $schema === 'classicmodels'
                ? ['customers'=>'master', 'employees'=>'master', 'offices'=>'master', 'orders'=>'transactional',
                    'payments'=>'transactional', 'orderdetails'=>'dependent', 'products'=>'master', 'productlines'=>'master']
                : ['actor'=>'master','address'=>'master','customer'=>'master','film'=>'master','staff'=>'master','store'=>'master',
                    'payment'=>'transactional','rental'=>'transactional','inventory'=>'dependent','film_text'=>'dependent',
                    'category'=>'lookup','city'=>'lookup','country'=>'lookup','language'=>'lookup',
                    'film_actor'=>'pivot','film_category'=>'pivot'];
            foreach ($result as $name => $resource) {
                self::assertSame($expected[$name] ?? 'view', $resource['classification'], $schema . '.' . $name);
            }
            if ($schema === 'classicmodels') {
                self::assertSame(['orderDate','requiredDate','shippedDate','status'], $result['orders']['lifecycleFields']);
                self::assertSame(['paymentDate'], $result['payments']['lifecycleFields']);
                foreach (['customers', 'offices'] as $name) {
                    self::assertSame([], $result[$name]['lifecycleFields']);
                    self::assertSame([], $result[$name]['stateFields']);
                }
            }
            // Rename tables and convert every field (including PK/FK) to snake_case.
            $rename = array_combine(array_keys($tables), array_map(static fn ($n) => 'entity_' . $n, range(1, count($tables))));
            $snake = static fn ($name) => strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name));
            $variants = [];
            foreach ($tables as $name => $info) {
                $info['name'] = $rename[$name];
                $info['primaryKeys'] = array_map($snake, $info['primaryKeys']);
                foreach ($info['columns'] as &$column) {
                    $column['name'] = $snake($column['name']);
                }
                unset($column);
                $variants[$info['name']] = $info;
            }
            foreach ($relations as &$relation) {
                $relation['childTable'] = $rename[$relation['childTable']];
                $relation['parentTable'] = $rename[$relation['parentTable']];
                $relation['childColumn'] = $snake($relation['childColumn']);
            }
            unset($relation);
            $variantResult = $this->analyze($variants, $relations);
            foreach ($result as $name => $resource) {
                self::assertSame($resource['scores'], $variantResult[$rename[$name]]['scores']);
            }
        }
    }

    public function testAuditDatesAndBareStateDoNotSupplyTemporalEventEvidence(): void
    {
        $tables = ['entry'=>$this->table('entry', ['ownerId','createdAt','updatedAt','createDate','status','label'], false),
            'owner'=>$this->table('owner')];
        $result = $this->analyze($tables, [$this->relation('entry','owner','ownerId')])['entry'];
        self::assertSame(['status'], $result['lifecycleFields']);
        self::assertSame(5, $result['scores']['transactional']);
        self::assertSame(['status','label'], $result['meaningfulColumns']);
    }

    public function testGeographicContextDoesNotSuppressExplicitWorkflowState(): void
    {
        $table = $this->table('entry', ['state','city','country','workflowState','closedAt']);
        $result = $this->analyze(['entry'=>$table], [])['entry'];
        self::assertSame(['workflowState'], $result['stateFields']);
        self::assertSame(['workflowState','closedAt'], $result['lifecycleFields']);
    }

    public function testAttributedRelationCanBeTransactionalWithTemporalEvidence(): void
    {
        $tables = ['entry'=>$this->table('entry', ['a_id','b_id','startedAt','endedAt','amount'], false),
            'a'=>$this->table('a'), 'b'=>$this->table('b')];
        $tables['entry']['primaryKeys'] = ['a_id','b_id'];
        $tables['entry']['compositePrimaryKey'] = true;
        array_shift($tables['entry']['columns']);
        $result = $this->analyze($tables, [$this->relation('entry','a','a_id'),$this->relation('entry','b','b_id')])['entry'];
        self::assertSame('transactional', $result['classification']);
    }

    public function testValidityPairsPreserveSpellingAndDoNotBecomeStateFields(): void
    {
        foreach ([['valid_from','valid_to'], ['validFrom','validTo'], ['ValidFrom','ValidTo'],
            ['effective_from','effective_to'], ['effectiveFrom','effectiveTo']] as $pair) {
            $tables = ['record'=>$this->table('record', array_merge(['owner_id','amount'], $pair)),
                'owner'=>$this->table('owner')];
            $resource = $this->analyze($tables, [$this->relation('record','owner','owner_id')])['record'];
            self::assertSame($pair, $resource['lifecycleFields']);
            self::assertSame([], $resource['stateFields']);
            self::assertSame('transactional', $resource['classification']);
        }
        foreach ([['valid_from'], ['effective_to'], ['from','to'], ['distance_from','distance_to'],
            ['valid_from','effective_to'], ['createdAt','updatedAt']] as $columns) {
            $resource = $this->analyze(['record'=>$this->table('record', $columns)], [])['record'];
            self::assertSame([], $resource['lifecycleFields']);
        }
    }

    public function testSyntheticSchemaValidityWithoutRetuningCatalogs(): void
    {
        $snapshot = json_decode(file_get_contents(__DIR__ . '/fixtures/dbdeployer_domain.json'), true, 512, JSON_THROW_ON_ERROR);
        $result = $this->analyze(array_map(static fn ($row) => $row['info'], $snapshot),
            array_merge(...array_column(array_values($snapshot), 'out')));
        $expected = ['contracts'=>'transactional', 'departments'=>'master', 'employee_job_history'=>'transactional',
            'employee_leaves'=>'transactional', 'employee_locations'=>'transactional', 'employee_managers'=>'transactional',
            'employee_skills'=>'dependent', 'employees'=>'master', 'job_titles'=>'master', 'leave_types'=>'master',
            'locations'=>'master', 'project_assignments'=>'transactional', 'projects'=>'transactional',
            'salaries'=>'transactional', 'skills'=>'master'];
        foreach ($expected as $name=>$role) {
            self::assertSame($role, $result[$name]['classification']);
        }
        self::assertSame(['valid_from','valid_to'], $result['salaries']['lifecycleFields']);
        self::assertSame(12, $result['salaries']['scores']['transactional']);
        self::assertSame(8, $result['salaries']['scores']['dependent']);
        self::assertContains('1 outgoing FK(s) use ON DELETE CASCADE.', $result['salaries']['evidence']);
        foreach (['skills','job_titles'] as $name) {
            self::assertSame(7, $result[$name]['scores']['master']);
            self::assertSame(6, $result[$name]['scores']['lookup']);
        }
        self::assertSame(12, $result['leave_types']['scores']['master']);
        self::assertSame(2, $result['leave_types']['scores']['lookup']);
    }

    /** Characterization of an independent DDL, not a claim of semantic correctness. */
    public function testNorthwindKnownAmbiguitiesRemainVisible(): void
    {
        $fixture = json_decode(file_get_contents(__DIR__ . '/fixtures/northwind_domain.json'), true, 512, JSON_THROW_ON_ERROR);
        $result = $this->analyze($fixture['tables'], $fixture['relations']);
        self::assertCount(20, $result);
        self::assertSame('pivot', $result['employee_privileges']['classification']);
        self::assertSame('lookup', $result['privileges']['classification']);
        self::assertSame('transactional', $result['invoices']['classification']);
        // Open issues: do not conceal them by tuning to one more sample schema.
        self::assertSame('low', $result['orders']['confidence']);
        self::assertSame('master', $result['orders']['classification']);
        foreach (['customers', 'employees', 'shippers', 'suppliers'] as $name) {
            self::assertSame([], $result[$name]['lifecycleFields']);
            self::assertSame([], $result[$name]['stateFields']);
        }
        self::assertNotContains('ship_state_province', $result['orders']['lifecycleFields']);
        self::assertNotContains('ship_state_province', $result['orders']['stateFields']);
        self::assertContains('order_date', $result['orders']['lifecycleFields']);
    }

    public function testGeographicCompoundsAcrossNamingConventionsPreserveOperationalStates(): void
    {
        foreach (['state_province', 'ship_state_province', 'billing_state_province',
            'stateProvince', 'shipStateProvince', 'StateProvince', 'ShipStateProvince', 'STATE_PROVINCE'] as $name) {
            $result = $this->analyze(['record'=>$this->table('record', [$name])], [])['record'];
            self::assertSame([], $result['stateFields'], $name);
            self::assertSame([], $result['lifecycleFields'], $name);
        }
        $fields = ['state_province', 'shipStateProvince', 'workflow_state', 'workflowState',
            'shipping_status', 'status', 'state', 'province_workflow_state', 'closedAt'];
        $result = $this->analyze(['record'=>$this->table('record', $fields)], [])['record'];
        self::assertSame(['workflow_state','workflowState','shipping_status','status','state','province_workflow_state'], $result['stateFields']);
        self::assertSame(['workflow_state','workflowState','shipping_status','status','state','province_workflow_state','closedAt'], $result['lifecycleFields']);
    }
}
