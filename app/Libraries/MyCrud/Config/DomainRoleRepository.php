<?php

declare(strict_types=1);

namespace App\Libraries\MyCrud\Config;

use InvalidArgumentException;
use RuntimeException;

/** Explicit role choices, isolated by database connection and table. */
final class DomainRoleRepository
{
    public const ROLES = ['master', 'transactional', 'dependent', 'lookup', 'pivot'];

    public function __construct(private readonly ?string $directory = null)
    {
    }

    private function path(string $scope, string $table): string
    {
        return ($this->directory ?? APPPATH . 'MyCrudConfig/Domain') . '/'
            . hash('sha256', $scope) . '/' . hash('sha256', $table) . '.json';
    }

    public function load(string $scope, string $table): ?string
    {
        $path = $this->path($scope, $table);
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || ($data['table'] ?? null) !== $table
            || !in_array($data['role'] ?? null, self::ROLES, true)) {
            throw new RuntimeException('Invalid saved domain role.');
        }
        return $data['role'];
    }

    /** Null restores automatic classification. Each table is published atomically. */
    public function save(string $scope, string $table, ?string $role): void
    {
        if ($role !== null && !in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('Invalid domain role.');
        }
        $path = $this->path($scope, $table);
        if ($role === null) {
            if (is_file($path) && !unlink($path)) {
                throw new RuntimeException('Unable to restore automatic classification.');
            }
            return;
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Unable to create domain configuration directory.');
        }
        $content = json_encode(['table'=>$table, 'role'=>$role, 'confirmedAt'=>date(DATE_ATOM)], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(8));
        try {
            if (file_put_contents($tmp, $content, LOCK_EX) !== strlen($content) || !rename($tmp, $path)) {
                throw new RuntimeException('Unable to save domain confirmation.');
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }
}
