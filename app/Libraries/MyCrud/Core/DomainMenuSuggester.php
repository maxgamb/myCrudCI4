<?php

declare(strict_types=1);

namespace App\Libraries\MyCrud\Core;

/** Builds an optional navigation draft from effective domain roles, without writes. */
final class DomainMenuSuggester
{
    private const GROUPS = [
        'master' => ['Master data', 'bi-collection', 10],
        'transactional' => ['Operations', 'bi-arrow-left-right', 20],
        'lookup' => ['Reference data', 'bi-list-check', 30],
        'view' => ['Reports and views', 'bi-bar-chart', 40],
    ];

    /**
     * Uses only resources available in the Menu Builder. Confirmed roles already
     * replace automatic roles in DomainAnalyzer::analyze(). No business modules
     * or routes are inferred from table-name keywords.
     *
     * @return array{assignments: list<array<string,mixed>>, unassigned: list<array<string,string>>}
     */
    public function suggest(array $analysis, array $items): array
    {
        $available = array_fill_keys(array_column($items, 'table'), true);
        $resources = array_intersect_key((array) ($analysis['resources'] ?? []), $available);
        ksort($resources, SORT_STRING);
        $assignments = [];
        $unassigned = [];

        foreach ($resources as $table => $resource) {
            $role = (string) ($resource['classification'] ?? '');
            $source = (string) ($resource['classificationSource'] ?? 'automatic');
            $reason = '';
            $parent = '';
            $groupRole = $role;

            if ($role === 'pivot') {
                $reason = 'Pivot resource: assign manually if direct navigation is useful.';
            } elseif (($resource['confidence'] ?? '') === 'low' && $source !== 'confirmed' && $role !== 'view') {
                $reason = 'Low-confidence role: review or confirm it in Domain Analyzer.';
            } elseif ($role === 'dependent') {
                // Do not guess ownership among multiple parents or follow cycles.
                $parents = array_values(array_unique((array) ($resource['parents'] ?? [])));
                if (count($parents) === 1 && $parents[0] !== $table && isset($resources[$parents[0]])) {
                    $parent = (string) $parents[0];
                    $parentResource = $resources[$parent];
                    $groupRole = (string) ($parentResource['classification'] ?? '');
                    if (!in_array($groupRole, ['master', 'transactional', 'lookup'], true)
                        || (($parentResource['confidence'] ?? '') === 'low'
                            && ($parentResource['classificationSource'] ?? '') !== 'confirmed')) {
                        $reason = 'Parent role is not suitable for an automatic assignment.';
                    }
                } else {
                    $reason = 'No unique available parent: choose the navigation group manually.';
                }
            } elseif (!isset(self::GROUPS[$role])) {
                $reason = 'No supported domain classification.';
            }

            if ($reason !== '') {
                $unassigned[] = ['table' => (string) $table, 'reason' => $reason];
                continue;
            }

            [$group, $icon, $order] = self::GROUPS[$groupRole];
            $assignments[$table] = [
                'table' => (string) $table,
                'group' => $group,
                'groupIcon' => $icon,
                'groupOrder' => $order,
                'subgroup' => $parent !== '' ? Naming::human($parent) : '',
                'parent' => $parent,
                'classification' => $role,
                'source' => $source,
                'rootCandidate' => !empty($resource['rootCandidate']),
                'reason' => $parent !== ''
                    ? 'Dependent resource with a single parent: ' . $parent . '.'
                    : ($source === 'confirmed' ? 'Confirmed' : 'Suggested') . ' domain role: ' . $role . '.',
            ];
        }

        // Keep a parent and its dependents together in the draft subgroup.
        foreach ($assignments as $assignment) {
            $parent = $assignment['parent'];
            if ($parent !== '' && isset($assignments[$parent])) {
                $assignments[$parent]['subgroup'] = Naming::human($parent);
            }
        }
        $assignments = array_values($assignments);
        usort($assignments, static fn (array $a, array $b): int =>
            [$a['groupOrder'], !$a['rootCandidate'], $a['parent'] !== '', $a['table']]
            <=> [$b['groupOrder'], !$b['rootCandidate'], $b['parent'] !== '', $b['table']]
        );
        foreach (array_diff_key($available, $resources) as $table => $_) {
            $unassigned[] = ['table' => (string) $table, 'reason' => 'No domain analysis available.'];
        }
        usort($unassigned, static fn (array $a, array $b): int => strcmp($a['table'], $b['table']));

        return ['assignments' => $assignments, 'unassigned' => $unassigned];
    }
}
