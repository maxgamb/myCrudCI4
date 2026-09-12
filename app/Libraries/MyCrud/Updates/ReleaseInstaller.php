<?php

declare(strict_types=1);
namespace App\Libraries\MyCrud\Updates;

use RuntimeException;
use Throwable;
use ZipArchive;

/** Baseline-aware, managed-file updates. No SQL, Composer execution or ZIP extraction. */
final class ReleaseInstaller
{
    public function __construct(private readonly string $root)
    {
        if (!is_dir($root) || is_link($root)) throw new RuntimeException('Invalid application root.');
    }

    private static function managed(string $path): bool
    {
        return in_array($path, ['VERSION', 'app/Config/MyCrud.php', 'app/Config/MyCrudRoutes.php'], true)
            || str_starts_with($path, 'app/Libraries/MyCrud/')
            || str_starts_with($path, 'app/Controllers/MyCrud/')
            || str_starts_with($path, 'app/Views/mycrud/')
            || preg_match('~^app/Commands/MyCrud[^/]*\.php$~D', $path) === 1;
    }

    private function path(string $relative): string
    {
        if ($relative === '' || str_contains($relative, '\\') || str_starts_with($relative, '/')
            || preg_match('~(^|/)(\.|\.\.)(/|$)|[\x00-\x1f]~', $relative)) throw new RuntimeException('Unsafe update path.');
        $path = rtrim($this->root, '/');
        foreach (explode('/', $relative) as $part) {
            if ($part === '') throw new RuntimeException('Unsafe update path.');
            $path .= '/' . $part;
            if (is_link($path)) throw new RuntimeException('Symbolic links are not supported: ' . $relative);
        }
        return $path;
    }

    private function archive(string $file, string $version): array
    {
        if (!preg_match('/^\d+\.\d+\.\d+$/D', $version)) throw new RuntimeException('Installation requires a stable X.Y.Z baseline.');
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('Invalid release archive.');
        $files = []; $seen = []; $prefix = null; $total = 0;
        try {
            if ($zip->numFiles > 20000) throw new RuntimeException('Archive has too many entries.');
            for ($i=0; $i<$zip->numFiles; $i++) {
                $stat = $zip->statIndex($i); $name = $stat['name'];
                if (str_contains($name, '\\') || preg_match('~^/|(^|/)(\.|\.\.)(/|$)|[\x00-\x1f]~', $name)) throw new RuntimeException('Unsafe archive path.');
                $parts = explode('/', $name, 2);
                if (count($parts) !== 2 || $parts[0] === '') throw new RuntimeException('Expected one archive root.');
                $prefix ??= $parts[0];
                if ($prefix !== $parts[0]) throw new RuntimeException('Multiple archive roots.');
                $path = $parts[1];
                if (isset($seen[$path])) throw new RuntimeException('Duplicate archive entry.');
                $seen[$path] = true;
                $zip->getExternalAttributesIndex($i, $opsys, $attributes);
                $kind = ($attributes >> 16) & 0170000;
                if ($kind !== 0 && $kind !== 0100000 && $kind !== 0040000) throw new RuntimeException('Non-regular archive entry.');
                if ($path === '' || str_ends_with($path, '/')) continue;
                if (str_contains($path, '//') || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) throw new RuntimeException('Unsafe archive path.');
                $total += $stat['size'];
                if ($stat['size'] > 10000000 || $total > 200000000) throw new RuntimeException('Archive exceeds size limits.');
                // Read source as data only, never include release PHP.
                $data = $zip->getFromIndex($i);
                if ($data === false || strlen($data) !== $stat['size']) throw new RuntimeException('Unreadable archive entry.');
                $files[$path] = $data;
            }
        } finally { $zip->close(); }
        if (trim($files['VERSION'] ?? '') !== $version
            || !preg_match('/const\s+VERSION\s*=\s*[\'"]' . preg_quote($version, '/') . '[\'"]\s*;/', $files['app/Libraries/MyCrud/MyCrudVersion.php'] ?? '')
            || !isset($files['composer.json'])) throw new RuntimeException('Archive version does not match the requested release.');
        return $files;
    }

    public function plan(string $baseline, string $target, string $installed, string $latest): array
    {
        if (!version_compare($latest, $installed, '>')) throw new RuntimeException('Only upgrades to a newer stable release are supported.');
        $old = $this->archive($baseline, $installed); $new = $this->archive($target, $latest);
        $changes = []; $conflicts = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $relative) {
            $before = $old[$relative] ?? null; $after = $new[$relative] ?? null;
            if ($before === $after) continue;
            if (!self::managed($relative)) {
                // Never claim completion if framework/dependency changes were omitted.
                if (str_starts_with($relative, 'app/') || str_starts_with($relative, 'public/')
                    || in_array($relative, ['composer.json','composer.lock','spark'], true)) {
                    $conflicts[] = $relative . ': unsupported runtime/dependency change; manual update required';
                }
                continue;
            }
            $path = $this->path($relative);
            $current = $this->read($relative);
            if ($current !== $before && $current !== $after) {
                $conflicts[] = $relative . ': locally modified or missing baseline file';
                continue;
            }
            if ($current === $after) continue;
            $parent = dirname($path);
            while (!is_dir($parent)) $parent = dirname($parent);
            if (!is_writable($parent) || (is_file($path) && !is_writable($path))) {
                $conflicts[] = $relative . ': not writable'; continue;
            }
            $changes[$relative] = ['before'=>$current, 'after'=>$after, 'mode'=>is_file($path) ? fileperms($path) & 0777 : 0644];
        }
        // Publish version indicators last; a journal also protects interrupted updates.
        uksort($changes, static fn ($a,$b) => (in_array($a,['VERSION','app/Libraries/MyCrud/MyCrudVersion.php'],true) <=> in_array($b,['VERSION','app/Libraries/MyCrud/MyCrudVersion.php'],true)) ?: strcmp($a,$b));
        return ['installed'=>$installed,'latest'=>$latest,'changes'=>$changes,'conflicts'=>$conflicts];
    }

    private function read(string $relative): ?string
    {
        $path = $this->path($relative);
        if (!file_exists($path)) return null;
        if (!is_file($path)) throw new RuntimeException('Expected a regular file: ' . $relative);
        $data = file_get_contents($path);
        if ($data === false) throw new RuntimeException('Cannot read: ' . $relative);
        return $data;
    }

    private function write(string $relative, ?string $data, int $mode = 0644): void
    {
        $path = $this->path($relative);
        if ($data === null) {
            if (file_exists($path) && !unlink($path)) throw new RuntimeException('Cannot remove: ' . $relative);
            return;
        }
        if (!is_dir(dirname($path)) && !mkdir(dirname($path),0755,true) && !is_dir(dirname($path))) throw new RuntimeException('Cannot create target directory.');
        $tmp = $path . '.update-' . bin2hex(random_bytes(6));
        try {
            if (file_put_contents($tmp,$data,LOCK_EX) !== strlen($data) || !chmod($tmp,$mode) || !rename($tmp,$path)) throw new RuntimeException('Cannot publish: ' . $relative);
            if (function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
        } finally { if (is_file($tmp)) unlink($tmp); }
    }

    private function locked(callable $operation): mixed
    {
        $directory = $this->path('writable/updates/installer');
        if (!is_dir($directory) && !mkdir($directory,0700,true) && !is_dir($directory)) throw new RuntimeException('Cannot create backup directory.');
        $lockPath = $this->path('writable/updates/installer/.lock');
        $lock = fopen($lockPath,'c');
        if (!$lock) throw new RuntimeException('Cannot open installer lock.');
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Another update is running.');
            return $operation();
        } finally { fclose($lock); }
    }

    public function install(string $baseline, string $target, string $installed, string $latest): string
    {
        return $this->locked(function () use ($baseline,$target,$installed,$latest): string {
            foreach (glob($this->path('writable/updates/installer') . '/*.json') ?: [] as $file) {
                $previous = json_decode((string) file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
                if (($previous['status'] ?? '') === 'applying') throw new RuntimeException('Interrupted update found. Run --rollback ' . basename($file,'.json') . ' first.');
            }
            $plan = $this->plan($baseline,$target,$installed,$latest);
            if ($plan['conflicts'] !== []) throw new RuntimeException("Update blocked:\n" . implode("\n",$plan['conflicts']));
            if ($plan['changes'] === []) throw new RuntimeException('No files need updating.');
            $id = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
            $journal = ['status'=>'applying','root'=>realpath($this->root),'from'=>$installed,'to'=>$latest,'files'=>[]];
            foreach ($plan['changes'] as $path=>$change) {
                $journal['files'][$path] = ['before'=>$change['before'] === null ? null : base64_encode($change['before']),
                    'afterHash'=>$change['after'] === null ? null : hash('sha256',$change['after']), 'mode'=>$change['mode']];
            }
            $journalPath = 'writable/updates/installer/' . $id . '.json';
            $this->write('writable/updates/installer/RecoveryInstaller.php', (string) file_get_contents(__FILE__), 0600);
            $recovery = '<?php require __DIR__ . "/RecoveryInstaller.php"; '
                . 'try { (new \App\Libraries\MyCrud\Updates\ReleaseInstaller(dirname(__DIR__, 3)))->rollback($argv[1] ?? ""); echo "Restored.\n"; } '
                . 'catch (\Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }';
            $this->write('writable/updates/installer/recover.php', $recovery, 0600);
            $this->write($journalPath,json_encode($journal,JSON_THROW_ON_ERROR),0600);
            try {
                foreach ($plan['changes'] as $path=>$change) {
                    if ($this->read($path) !== $change['before']) throw new RuntimeException('File changed during update: ' . $path);
                    $this->write($path,$change['after'],$change['mode']);
                }
                $journal['status']='installed';
                $this->write($journalPath,json_encode($journal,JSON_THROW_ON_ERROR),0600);
                return $id;
            } catch (Throwable $e) {
                try { $this->restore($id); }
                catch (Throwable $restore) { throw new RuntimeException('Update interrupted. Backup ' . $id . ': ' . $restore->getMessage(),0,$e); }
                throw new RuntimeException('Update failed; original files restored. ' . $e->getMessage(),0,$e);
            }
        });
    }

    public function rollback(string $id): void
    {
        $this->locked(fn () => $this->restore($id));
    }

    private function restore(string $id): void
    {
        if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/D',$id)) throw new RuntimeException('Invalid backup ID.');
        $relative = 'writable/updates/installer/' . $id . '.json';
        $journal = json_decode($this->read($relative) ?? '',true,512,JSON_THROW_ON_ERROR);
        if (($journal['root'] ?? null) !== realpath($this->root) || !in_array($journal['status'] ?? '',['applying','installed'],true) || empty($journal['files'])) throw new RuntimeException('Backup is not restorable.');
        $restores=[];
        foreach ($journal['files'] as $path=>$record) {
            if (!self::managed($path)) throw new RuntimeException('Invalid backup path.');
            $before = $record['before'] === null ? null : base64_decode($record['before'],true);
            if ($before === false) throw new RuntimeException('Invalid backup content.');
            $current = $this->read($path);
            if ($current !== $before && ($current === null ? null : hash('sha256',$current)) !== $record['afterHash']) throw new RuntimeException('Rollback would overwrite later edits: ' . $path);
            $restores[$path]=[$before,$record['mode'] & 0777];
        }
        $journal['status']='applying';
        $this->write($relative,json_encode($journal,JSON_THROW_ON_ERROR),0600);
        foreach ($restores as $path=>[$data,$mode]) $this->write($path,$data,$mode);
        $journal['status']='rolled_back';
        $this->write($relative,json_encode($journal,JSON_THROW_ON_ERROR),0600);
    }
}
