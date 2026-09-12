<?php

declare(strict_types=1);

namespace App\Libraries\MyCrud\Analysis;

use App\Libraries\MyCrud\Schema\DbSchema;
use App\Libraries\MyCrud\Config\DomainRoleRepository;
use App\Libraries\MyCrud\Schema\TableFilter;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\MyCrud;

/**
 * Deterministic structural domain analysis derived from the database schema.
 *
 * V2 separates hard structural shape from the probable domain role:
 *
 * 1. structural shape: view / pivot / ordinary table / satellite-like table;
 * 2. probable role: master / transactional / dependent / lookup.
 *
 * It never invents application use-cases or business operations.
 */
final class DomainAnalyzer
{
    private const TECHNICAL_COLUMNS = [
        'created_at', 'updated_at', 'deleted_at', 'last_update',
        'created_on', 'updated_on', 'deleted_on', 'created', 'updated', 'create_date',
    ];

    private BaseConnection $db;
    private MyCrud $config;
    private DbSchema $schema;
    private DomainRoleRepository $roles;

    public function __construct(?BaseConnection $db = null, ?MyCrud $config = null, ?DomainRoleRepository $roles = null)
    {
        $this->db = $db ?? Database::connect();
        $this->config = $config ?? config('MyCrud');
        $this->schema = new DbSchema($this->db, $this->config);
        $this->roles = $roles ?? new DomainRoleRepository();
    }

    public function configurationScope(): string
    {
        $this->db->initialize();
        return hash('sha256', json_encode([
            $this->db->DBDriver, $this->db->hostname, $this->db->port,
            $this->db->database, $this->db->DBPrefix,
        ], JSON_THROW_ON_ERROR));
    }

    public function confirmRole(string $table, ?string $role, string $scope): void
    {
        if (!hash_equals($this->configurationScope(), $scope)) {
            throw new \InvalidArgumentException('The database changed. Reload the Domain Analyzer before saving.');
        }
        if (!in_array($table, TableFilter::validTables($this->db, $this->config), true)) {
            throw new \InvalidArgumentException('Unknown resource.');
        }
        if ($this->schema->getTableInfo($table)['isView']) {
            throw new \InvalidArgumentException('SQL views retain their read-only classification.');
        }
        $this->roles->save($scope, $table, $role);
    }

    /**
     * @return array{
     *   summary: array<string,int>,
     *   resources: array<string,array<string,mixed>>,
     *   relations: list<array<string,mixed>>,
     *   rootCandidates: list<array<string,mixed>>
     * }
     */
    public function analyze(): array
    {
        $tables = TableFilter::validTables($this->db, $this->config);
        $tableSet = array_fill_keys($tables, true);
        $tableInfo = [];

        foreach ($tables as $table) {
            $tableInfo[$table] = $this->schema->getTableInfo($table);
        }

        $relations = $this->relations($tableSet);
        $incoming = array_fill_keys($tables, []);
        $outgoing = array_fill_keys($tables, []);

        foreach ($relations as $relation) {
            $child = (string) $relation['childTable'];
            $parent = (string) $relation['parentTable'];
            $outgoing[$child][] = $relation;
            $incoming[$parent][] = $relation;
        }

        $components = $this->components($tables, $relations);
        $scope = $this->configurationScope();
        $resources = [];
        foreach ($tables as $table) {
            $resources[$table] = $this->classify(
                $tableInfo[$table],
                $outgoing[$table],
                $incoming[$table],
                $components[$table],
                $this->roles->load($scope, $table)
            );
        }

        uasort($resources, static function (array $a, array $b): int {
            $root = ($b['rootScore'] <=> $a['rootScore']);
            return $root !== 0 ? $root : strcasecmp((string) $a['table'], (string) $b['table']);
        });

        $summary = [
            'total' => count($resources),
            'master' => 0,
            'transactional' => 0,
            'dependent' => 0,
            'lookup' => 0,
            'pivot' => 0,
            'view' => 0,
        ];

        foreach ($resources as $resource) {
            $key = (string) $resource['classification'];
            if (isset($summary[$key])) {
                $summary[$key]++;
            }
        }

        $rootCandidates = [];
        foreach ($resources as $resource) {
            if (!(bool) $resource['rootCandidate']) {
                continue;
            }

            $rootCandidates[] = [
                'table' => $resource['table'],
                'classification' => $resource['classification'],
                'score' => $resource['rootScore'],
                'confidence' => $resource['confidence'],
            ];
        }

        usort($rootCandidates, static fn (array $a, array $b): int =>
            ($b['score'] <=> $a['score']) ?: strcasecmp((string) $a['table'], (string) $b['table'])
        );

        return [
            'configurationScope' => $scope,
            'summary' => $summary,
            'resources' => $resources,
            'relations' => $relations,
            'rootCandidates' => array_slice($rootCandidates, 0, 12),
        ];
    }

    /** @param array<string,bool> $tableSet */
    private function relations(array $tableSet): array
    {
        $rows = $this->db->query(
            'SELECT kcu.TABLE_NAME AS childTable,
                    kcu.COLUMN_NAME AS childColumn,
                    kcu.REFERENCED_TABLE_NAME AS parentTable,
                    kcu.REFERENCED_COLUMN_NAME AS parentColumn,
                    kcu.CONSTRAINT_NAME AS constraintName,
                    rc.DELETE_RULE AS deleteRule,
                    rc.UPDATE_RULE AS updateRule
             FROM information_schema.KEY_COLUMN_USAGE kcu
             LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
               ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
              AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
              AND rc.TABLE_NAME = kcu.TABLE_NAME
             WHERE kcu.TABLE_SCHEMA = DATABASE()
               AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY kcu.TABLE_NAME, kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION'
        )->getResultArray();

        $relations = [];
        foreach ($rows as $row) {
            $child = (string) ($row['childTable'] ?? '');
            $parent = (string) ($row['parentTable'] ?? '');
            if (!isset($tableSet[$child], $tableSet[$parent])) {
                continue;
            }

            $relations[] = [
                'childTable' => $child,
                'childColumn' => (string) ($row['childColumn'] ?? ''),
                'parentTable' => $parent,
                'parentColumn' => (string) ($row['parentColumn'] ?? ''),
                'constraintName' => (string) ($row['constraintName'] ?? ''),
                'deleteRule' => strtoupper((string) ($row['deleteRule'] ?? '')),
                'updateRule' => strtoupper((string) ($row['updateRule'] ?? '')),
            ];
        }

        return $relations;
    }

    /**
     * Find mutually reachable tables. Internal cycle references do not provide
     * independent evidence that a resource is referenced elsewhere.
     * @return array<string,list<string>>
     */
    private function components(array $tables, array $relations): array
    {
        $edges = array_fill_keys($tables, []);
        foreach ($relations as $relation) {
            $edges[$relation['childTable']][] = $relation['parentTable'];
        }
        $reachable = [];
        foreach ($tables as $table) {
            $seen = [];
            $pending = [$table];
            while ($pending !== []) {
                $node = array_pop($pending);
                if (isset($seen[$node])) {
                    continue;
                }
                $seen[$node] = true;
                foreach ($edges[$node] ?? [] as $parent) {
                    $pending[] = $parent;
                }
            }
            $reachable[$table] = $seen;
        }
        $components = [];
        foreach ($tables as $table) {
            $components[$table] = array_values(array_filter(
                $tables,
                static fn (string $other): bool => isset($reachable[$table][$other], $reachable[$other][$table])
            ));
            sort($components[$table]);
        }
        return $components;
    }

    /** Count constraints, preserving all column rows for payload/PK analysis. */
    private function constraintCount(array $relations): int
    {
        $constraints = [];
        foreach ($relations as $relation) {
            $constraints[json_encode([
                $relation['childTable'],
                $relation['parentTable'],
                $relation['constraintName'] ?? $relation['childColumn'],
            ])] = true;
        }
        return count($constraints);
    }

    /**
     * @param array<string,mixed> $info
     * @param list<array<string,mixed>> $outgoing
     * @param list<array<string,mixed>> $incoming
     * @param list<string> $component Tables in the same strongly connected component.
     * @return array<string,mixed>
     */
    private function classify(array $info, array $outgoing, array $incoming, array $component = [], ?string $confirmedRole = null): array
    {
        $table = (string) $info['name'];
        $columns = (array) ($info['columns'] ?? []);
        $columnNames = array_map(
            static fn (array $column): string => strtolower((string) ($column['name'] ?? '')),
            $columns
        );
        $pkColumns = array_map('strtolower', (array) ($info['primaryKeys'] ?? []));
        $fkColumns = array_map(
            static fn (array $fk): string => strtolower((string) ($fk['childColumn'] ?? '')),
            $outgoing
        );

        $parentTables = array_values(array_unique(array_map(
            static fn (array $fk): string => (string) $fk['parentTable'],
            $outgoing
        )));
        $childTables = array_values(array_unique(array_map(
            static fn (array $fk): string => (string) $fk['childTable'],
            $incoming
        )));
        sort($parentTables, SORT_NATURAL | SORT_FLAG_CASE);
        sort($childTables, SORT_NATURAL | SORT_FLAG_CASE);

        $outCount = $this->constraintCount($outgoing);
        $inCount = $this->constraintCount($incoming);
        $distinctParents = count($parentTables);

        $originalNames = array_column($columns, 'name');
        $lifecycle = $this->lifecycleColumns($originalNames);
        $stateFields = $this->stateColumns($originalNames);
        $temporalFields = array_values(array_diff($lifecycle, $stateFields));
        $technical = array_map('strtolower', array_values(array_filter(
            $originalNames,
            fn (string $name): bool => in_array($this->normalizeColumn($name), self::TECHNICAL_COLUMNS, true)
        )));
        $nonStructural = array_values(array_diff($columnNames, $pkColumns, $fkColumns, $technical));
        $meaningfulCount = count($nonStructural);

        $autoIncrementPk = $this->hasAutoIncrementPrimaryKey($columns, $pkColumns);
        $cascadeIncoming = $this->constraintCount(array_filter(
            $incoming,
            static fn (array $r): bool => ($r['deleteRule'] ?? '') === 'CASCADE'
        ));
        $cascadeOutgoing = $this->constraintCount(array_filter(
            $outgoing,
            static fn (array $r): bool => ($r['deleteRule'] ?? '') === 'CASCADE'
        ));

        $scores = [
            'master' => 0,
            'transactional' => 0,
            'dependent' => 0,
            'lookup' => 0,
            'pivot' => 0,
            'view' => 0,
        ];
        $evidence = [];
        if (in_array('state', $columnNames, true) && !in_array('state', array_map('strtolower', $stateFields), true)) {
            $evidence[] = 'State beside multiple geographic fields is treated as geographic context, not lifecycle evidence.';
        }


        if ((bool) ($info['isView'] ?? false)) {
            $scores['view'] = 100;
            $evidence[] = 'Database object is a SQL VIEW, therefore it is classified separately from writable resources.';
        } else {
            /*
             * STAGE A — structural shape.
             *
             * Strong shapes are handled before softer business-role heuristics.
             */
            $keyDominatedByForeignKeys = $pkColumns !== [] && array_diff($pkColumns, $fkColumns) === [];

            if ($distinctParents >= 2 && $keyDominatedByForeignKeys) {
                $scores['pivot'] += $meaningfulCount <= 1 ? 10 : 2;
                $evidence[] = sprintf('References %d distinct parent resources and its key is dominated by foreign keys.', $distinctParents);

                if ($meaningfulCount <= 1) {
                    $scores['pivot'] += 4;
                    $evidence[] = 'Contains almost no autonomous business columns beyond PK/FK/technical fields.';
                }

                if ((bool) ($info['compositePrimaryKey'] ?? false)) {
                    $scores['pivot'] += 2;
                    $evidence[] = 'Uses a composite foreign-key identity; payload determines whether this is a simple pivot or an attributed relation.';
                }
            }

            if ($distinctParents >= 2 && $keyDominatedByForeignKeys && $meaningfulCount > 1) {
                $scores['dependent'] += 6;
                $evidence[] = 'Foreign-key identity with multiple payload columns suggests an attributed detail rather than a simple pivot.';
            }

            $externalChildren = array_values(array_diff($childTables, $component ?: [$table]));
            $independentReferenceEvidence = $autoIncrementPk
                && array_intersect($pkColumns, $fkColumns) === []
                && $scores['pivot'] < 10
                && $cascadeOutgoing === 0
                && count($externalChildren) >= 2;
            if ($independentReferenceEvidence && $distinctParents >= 2 && $meaningfulCount <= 1) {
                $evidence[] = 'Own generated identity and references from at least two distinct tables outside its cycle counter sparse-payload dependency evidence.';
            }

            /*
             * Autonomy: own identity + own state + being referenced by others.
             * This prevents "many FKs = transaction" from dominating resources
             * such as catalog/master tables.
             */
            $autonomyScore = 0;
            $autonomyScore += $autoIncrementPk ? 2 : 0;
            $autonomyScore += $meaningfulCount >= 5 ? 4 : ($meaningfulCount >= 3 ? 3 : ($meaningfulCount >= 2 ? 2 : ($meaningfulCount === 1 ? 1 : 0)));
            $autonomyScore += $inCount >= 3 ? 3 : ($inCount >= 1 ? 2 : 0);
            $autonomyScore -= $cascadeOutgoing > 0 ? 1 : 0;
            $autonomyScore = max(0, min(10, $autonomyScore));

            /*
             * Transactional resource:
             * - parent relations (one may suffice with corroborating evidence);
             * - temporal/state-shaped columns, interpreted as structural hints;
             * - often children of its own.
             *
             * V2 intentionally does NOT treat words such as "rental_rate" or
             * "rental_duration" as lifecycle evidence. Only temporal/status
             * shaped fields count.
             */
            if ($outCount >= 2) {
                $scores['transactional'] += 3;
            }
            if (count($lifecycle) >= 1) {
                $scores['transactional'] += 4;
                $evidence[] = 'Contains lifecycle/event fields: ' . implode(', ', $lifecycle) . '.';
            }
            if ($inCount >= 1 && $outCount >= 2) {
                $scores['transactional'] += 2;
            }
            if ($meaningfulCount >= 1) {
                $scores['transactional'] += 1;
            }
            if ($outCount >= 2 && count($lifecycle) >= 1 && $scores['pivot'] < 10) {
                $scores['transactional'] += 4;
                $evidence[] = 'Combines multiple parent relations with explicit lifecycle/event state.';
            }

            // A single parent can support an event; require temporal evidence
            // and payload beyond the event/state columns, not a state name alone.
            if ($outCount === 1 && $temporalFields !== []
                && count(array_diff($nonStructural, array_map('strtolower', $lifecycle))) >= 1
                && $scores['pivot'] < 10) {
                $scores['transactional'] += 4;
                $evidence[] = 'One parent, temporal evidence and additional payload support an event resource.';
            }
            if ($outCount >= 1 && $temporalFields !== []
                && (count($temporalFields) >= 2 || $stateFields !== []) && $scores['pivot'] < 10) {
                $scores['transactional'] += 3;
                $evidence[] = 'Multiple temporal fields or temporal and state fields provide corroborating process evidence.';
            }

            /*
             * Master / autonomous business resource.
             */
            if ($inCount >= 3) {
                $scores['master'] += 6;
                $evidence[] = sprintf('Is referenced by %d foreign-key relations.', $inCount);
            } elseif ($inCount >= 1) {
                $scores['master'] += 3;
            }

            if ($meaningfulCount >= 5) {
                $scores['master'] += 6;
                $evidence[] = sprintf('Owns %d autonomous descriptive/business columns.', $meaningfulCount);
            } elseif ($meaningfulCount >= 3) {
                $scores['master'] += 4;
                $evidence[] = sprintf('Owns %d autonomous descriptive/business columns.', $meaningfulCount);
            } elseif ($meaningfulCount === 2) {
                $scores['master'] += 2;
            }

            if ($autoIncrementPk) {
                $scores['master'] += 2;
            }
            if ($autonomyScore >= 7) {
                $scores['master'] += 3;
                $evidence[] = sprintf('High structural autonomy score: %d/10.', $autonomyScore);
            }

            /*
             * Lookup/reference:
             * compact dictionary-like tables should normally have no more than
             * one parent. Two or more parent references are a strong signal
             * against a simple lookup classification.
             */
            if ($inCount >= 1 && $distinctParents <= 1 && count($columns) <= 6 && $meaningfulCount <= 1) {
                $scores['lookup'] += 8;
                $evidence[] = 'Compact reference-shaped table with one-or-zero parent dependencies and very little autonomous state.';
            } elseif ($inCount >= 1 && $distinctParents <= 1 && count($columns) <= 6 && $meaningfulCount === 2) {
                $scores['lookup'] += 4;
            }
            if ($distinctParents <= 1 && count($lifecycle) === 0) {
                $scores['lookup'] += 2;
            }
            if ($distinctParents >= 2) {
                $scores['lookup'] = max(0, $scores['lookup'] - 5);
            }

            /*
             * Dependent resource:
             * own row identity exists, but most of its meaning comes from
             * parent resources. Multiple parents with almost no autonomous
             * columns are especially strong dependency evidence.
             */
            if ($outCount >= 1) {
                $scores['dependent'] += 3;
            }
            if ($distinctParents >= 2 && $meaningfulCount <= 1 && $scores['pivot'] < 10 && !$independentReferenceEvidence) {
                $scores['dependent'] += 7;
                $evidence[] = 'Depends on multiple parent resources while owning very little autonomous business state.';
            } elseif ($outCount >= $inCount && $outCount > 0) {
                $scores['dependent'] += 2;
            }
            if ($cascadeOutgoing > 0) {
                $scores['dependent'] += 3;
                $evidence[] = sprintf('%d outgoing FK(s) use ON DELETE CASCADE.', $cascadeOutgoing);
            }
            if ($meaningfulCount <= 2) {
                $scores['dependent'] += 2;
            }

            /*
             * Satellite-like table:
             * no FK is declared, no other table references it, the PK is not
             * auto-generated, and only a small payload is stored. This is a
             * general signal for auxiliary/search/text extension tables.
             */
            if (
                $outCount === 0
                && $inCount === 0
                && !$autoIncrementPk
                && $pkColumns !== []
                && $meaningfulCount <= 3
                && count($columns) <= 5
            ) {
                $scores['dependent'] += 6;
                $scores['master'] = max(0, $scores['master'] - 2);
                $evidence[] = 'Looks satellite-like: non-generated primary key, no graph ownership, and a small auxiliary payload.';
            }

            /*
             * Guard rails between competing roles.
             */
            if ($scores['pivot'] >= 10) {
                $scores['transactional'] = max(0, $scores['transactional'] - 7);
                $scores['dependent'] = max(0, $scores['dependent'] - 3);
                $scores['master'] = max(0, $scores['master'] - 3);
            }

            if ($autonomyScore >= 7 && count($lifecycle) === 0 && $meaningfulCount >= 3) {
                $scores['transactional'] = max(0, $scores['transactional'] - 3);
            }

            if ($distinctParents >= 2 && $meaningfulCount <= 1 && count($lifecycle) === 0 && $scores['pivot'] < 10 && !$independentReferenceEvidence) {
                $scores['master'] = max(0, $scores['master'] - 2);
            }
        }

        arsort($scores);
        $classification = (string) array_key_first($scores);
        $topScore = (int) reset($scores);
        $nextScore = (int) (array_values($scores)[1] ?? 0);
        $gap = $topScore - $nextScore;

        $confidence = match (true) {
            $classification === 'view' => 'high',
            $topScore >= 12 && $gap >= 4 => 'high',
            $topScore >= 8 && $gap >= 2 => 'medium',
            default => 'low',
        };

        if ($stateFields !== [] && $temporalFields === [] && $confidence === 'high' && $classification === 'transactional') {
            $confidence = 'medium';
        }

        $rootScore = $this->rootScore(
            $classification,
            $inCount,
            $outCount,
            count($lifecycle),
            count($nonStructural),
            (bool) ($info['hasPrimaryKey'] ?? false),
            $autoIncrementPk,
            $cascadeIncoming
        );

        $automatic = [
            'classification' => $classification,
            'classificationLabel' => $this->label($classification),
            'confidence' => $confidence,
            'rootScore' => $rootScore,
        ];
        $alternatives = [];
        foreach ($scores as $role => $score) {
            if ($role !== $classification && $score > 0 && $topScore - $score <= 2) {
                $alternatives[] = ['classification' => $role, 'label' => $this->label($role), 'score' => $score];
            }
        }
        $confirmed = !(bool) ($info['isView'] ?? false)
            && in_array($confirmedRole, DomainRoleRepository::ROLES, true);
        if ($confirmed) {
            $classification = $confirmedRole;
            $rootScore = $this->rootScore($classification, $inCount, $outCount, count($lifecycle),
                $meaningfulCount, (bool) ($info['hasPrimaryKey'] ?? false), $autoIncrementPk, $cascadeIncoming);
            $evidence[] = 'Role explicitly confirmed by the user. Scores and confidence describe the automatic proposal.';
        }

        $rootCandidate = !in_array($classification, ['pivot', 'lookup', 'dependent', 'view'], true)
            && $rootScore >= 8;

        $evidence = array_values(array_unique($evidence));
        $evidence[] = sprintf('Structural score: %s.', $this->scoreText($scores));

        return [
            'table' => $table,
            'classification' => $classification,
            'classificationLabel' => $this->label($classification),
            'classificationSource' => $confirmed ? 'confirmed' : 'automatic',
            'automatic' => $automatic,
            'alternatives' => $alternatives,
            'confidence' => $confidence,
            'rootCandidate' => $rootCandidate,
            'rootScore' => $rootScore,
            'parents' => $parentTables,
            'children' => $childTables,
            'outgoingCount' => $outCount,
            'incomingCount' => $inCount,
            'lifecycleFields' => $lifecycle,
            'stateFields' => $stateFields,
            'meaningfulColumns' => $nonStructural,
            'rowEstimate' => (int) ($info['rowEstimate'] ?? 0),
            'evidence' => $evidence,
            'scores' => $scores,
        ];
    }

    /**
     * Explicit state-like columns only.
     *
     * Temporal/event columns such as payment_date, rental_date or return_date
     * are lifecycle signals but do not define a state transition by themselves.
     *
     * @param list<string> $columnNames
     * @return list<string>
     */
    private function stateColumns(array $columnNames): array
    {
        $normalized = array_map($this->normalizeColumn(...), $columnNames);
        $geographic = count(array_intersect($normalized, ['city', 'country', 'postal_code', 'zip_code'])) >= 2;
        return array_values(array_filter($columnNames, function (string $column) use ($geographic): bool {
            $name = $this->normalizeColumn($column);
            // An explicit geographic compound is independent of surrounding columns.
            // Anchor at the end so workflow/event names are not broadly suppressed.
            return preg_match('/(^|_)state_province$/', $name) !== 1
                && !($geographic && $name === 'state')
                && preg_match('/(^|_)(status|state|stato|stage|phase|fase)(_|$)/', $name) === 1;
        }));
    }

    private function normalizeColumn(string $column): string
    {
        $column = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', $column);
        return strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $column));
    }

    /** Preserve database spelling in output; normalize only for recognition. */
    private function lifecycleColumns(array $columnNames): array
    {
        $states = $this->stateColumns($columnNames);
        $normalized = array_map($this->normalizeColumn(...), $columnNames);
        $validity = [];
        // Require a recognizable pair, not arbitrary columns ending in from/to.
        foreach (['valid', 'effective'] as $prefix) {
            if (in_array($prefix . '_from', $normalized, true) && in_array($prefix . '_to', $normalized, true)) {
                $validity[] = $prefix . '_from';
                $validity[] = $prefix . '_to';
            }
        }
        return array_values(array_filter($columnNames, function (string $column) use ($states, $validity): bool {
            $name = $this->normalizeColumn($column);
            if (in_array($name, self::TECHNICAL_COLUMNS, true)) {
                return false;
            }
            return in_array($column, $states, true)
                || in_array($name, $validity, true)
                || preg_match('/_(date|datetime|timestamp|time|at|on)$/', $name) === 1
                || in_array($name, ['date', 'datetime', 'timestamp', 'time'], true);
        }));
    }

    /**
     * @param list<array<string,mixed>> $columns
     * @param list<string> $pkColumns
     */
    private function hasAutoIncrementPrimaryKey(array $columns, array $pkColumns): bool
    {
        if ($pkColumns === []) {
            return false;
        }

        foreach ($columns as $column) {
            $name = strtolower((string) ($column['name'] ?? ''));
            if (!in_array($name, $pkColumns, true)) {
                continue;
            }

            $extra = strtolower((string) ($column['extra'] ?? ''));
            if (str_contains($extra, 'auto_increment')) {
                return true;
            }
        }

        return false;
    }

    private function rootScore(
        string $classification,
        int $incoming,
        int $outgoing,
        int $lifecycleCount,
        int $meaningfulCount,
        bool $hasPrimaryKey,
        bool $autoIncrementPk,
        int $cascadeIncoming
    ): int {
        if (in_array($classification, ['pivot', 'lookup', 'dependent', 'view'], true)) {
            return 0;
        }

        $score = 0;

        // Root candidacy is deliberately different from graph centrality.
        $score += min(5, $incoming);
        $score += $hasPrimaryKey ? 2 : 0;
        $score += $autoIncrementPk ? 2 : 0;
        $score += min(5, $meaningfulCount);
        $score += $lifecycleCount > 0 ? 2 : 0;
        $score += $classification === 'master' ? 2 : 3;

        // Too many parent dependencies reduce root autonomy.
        $score -= max(0, $outgoing - 1);
        $score += min(1, $cascadeIncoming);

        return max(0, min(20, $score));
    }

    /** @param array<string,int> $scores */
    private function scoreText(array $scores): string
    {
        $parts = [];
        foreach ($scores as $type => $score) {
            if ($score <= 0) {
                continue;
            }
            $parts[] = $type . '=' . $score;
        }

        return implode(', ', $parts);
    }

    private function label(string $classification): string
    {
        return match ($classification) {
            'master' => 'Master resource',
            'transactional' => 'Transactional resource',
            'dependent' => 'Dependent resource',
            'lookup' => 'Lookup / reference',
            'pivot' => 'Pivot / relation',
            'view' => 'SQL view',
            default => ucfirst($classification),
        };
    }
}
