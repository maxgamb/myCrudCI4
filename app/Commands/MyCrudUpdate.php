<?php

declare(strict_types=1);
namespace App\Commands;

use App\Libraries\MyCrud\MyCrudVersion;
use App\Libraries\MyCrud\Updates\ReleaseUpdater;
use App\Libraries\MyCrud\Updates\ReleaseInstaller;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

final class MyCrudUpdate extends BaseCommand
{
    protected $group = 'myCrudCI4';
    protected $name = 'mycrud:update';
    protected $description = 'Checks, downloads or installs stable generator updates with conflict checks and rollback.';
    protected $usage = 'mycrud:update [--check | --download | --install [--dry-run] | --rollback ID]';
    protected $options = [
        '--check' => 'Show installed/latest stable version and release notes (default).',
        '--download' => 'Download source ZIP only; no installation.',
        '--install' => 'Install managed generator files only when local changes do not conflict.',
        '--dry-run' => 'With --install, preview changes and conflicts without changing application files.',
        '--rollback' => 'Restore the backup ID printed by installation; later edits are protected.',
    ];

    public function run(array $params)
    {
        $options = CLI::getOptions();
        $allowed = ['check','download','install','dry-run','rollback'];
        $actions = array_intersect(array_keys($options),['check','download','install','rollback']);
        if (array_diff(array_keys($options),$allowed) !== [] || array_diff_key($params,array_fill_keys($allowed,null)) !== []
            || count($actions)>1 || (array_key_exists('dry-run',$options) && !array_key_exists('install',$options))) {
            CLI::error($this->usage); return EXIT_ERROR;
        }
        // Flag options must not silently consume accidental positional arguments.
        foreach (['check','download','install','dry-run'] as $flag) {
            if (CLI::getOption($flag) !== null && CLI::getOption($flag) !== true) { CLI::error($this->usage); return EXIT_ERROR; }
        }
        try {
            $installer = new ReleaseInstaller(ROOTPATH);
            if (array_key_exists('rollback',$options)) {
                $id = CLI::getOption('rollback');
                if (!is_string($id)) throw new RuntimeException('Provide --rollback BACKUP_ID.');
                $installer->rollback($id);
                CLI::write('Backup restored. Run --check in a new process to verify the version.', 'green');
                return EXIT_SUCCESS;
            }
            CLI::write('Installed: ' . MyCrudVersion::VERSION);
            $updater = new ReleaseUpdater(); $release = $updater->latest();
            CLI::write('Latest stable: ' . $release['tag']);
            CLI::write(ReleaseUpdater::comparison(MyCrudVersion::VERSION,$release['version']));
            CLI::write('Release notes: ' . $release['notes']);
            if (CLI::getOption('download')) {
                $result = $updater->download($release,WRITEPATH . 'updates');
                CLI::write('Downloaded: ' . $result['path'],'green');
                CLI::write('Local SHA-256: ' . $result['sha256']);
                CLI::write('Source archive only. Nothing was installed.');
            } elseif (CLI::getOption('install')) {
                if (!preg_match('/^\d+\.\d+\.\d+$/D',MyCrudVersion::VERSION)) throw new RuntimeException('Install requires an unmodified stable-version baseline.');
                if (!version_compare($release['version'],MyCrudVersion::VERSION,'>')) {
                    CLI::write('No newer stable version to install.'); return EXIT_SUCCESS;
                }
                // Fresh official archives, never silently trust a pre-existing download.
                $cache = WRITEPATH . 'updates/install-download-' . bin2hex(random_bytes(8));
                if (!mkdir($cache,0700,true)) throw new RuntimeException('Cannot create installer download directory.');
                try {
                    $base = $updater->download(['tag'=>'v' . MyCrudVersion::VERSION],$cache);
                    $target = $updater->download($release,$cache);
                    $plan = $installer->plan($base['path'],$target['path'],MyCrudVersion::VERSION,$release['version']);
                    foreach ($plan['changes'] as $path=>$change) {
                        CLI::write(($change['before'] === null ? 'ADD ' : ($change['after'] === null ? 'REMOVE ' : 'UPDATE ')) . $path);
                    }
                    if ($plan['conflicts'] !== []) throw new RuntimeException("No application files changed. Conflicts:\n" . implode("\n",$plan['conflicts']));
                    if (CLI::getOption('dry-run')) {
                        CLI::write('Preview complete. No application files changed. Run --install during maintenance to apply.');
                    } else {
                        $id = $installer->install($base['path'],$target['path'],MyCrudVersion::VERSION,$release['version']);
                        CLI::write('Installed: ' . $release['version'],'green');
                        CLI::write('Backup ID: ' . $id);
                        CLI::write('Restore: php spark mycrud:update --rollback ' . $id);
                        CLI::write('If Spark cannot start: php writable/updates/installer/recover.php ' . $id);
                        CLI::write('Restart PHP workers/OPcache if enabled, then verify your application before ending maintenance.');
                    }
                } finally {
                    foreach (glob($cache . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
                    @rmdir($cache);
                }
            }
            return EXIT_SUCCESS;
        } catch (Throwable $e) { CLI::error($e->getMessage()); return EXIT_ERROR; }
    }
}
