<?php

declare(strict_types=1);
namespace App\Commands;

use App\Libraries\MyCrud\MyCrudVersion;
use App\Libraries\MyCrud\Updates\ReleaseUpdater;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

final class MyCrudUpdate extends BaseCommand
{
    protected $group = 'myCrudCI4';
    protected $name = 'mycrud:update';
    protected $description = 'Checks the latest stable GitHub release or downloads its source ZIP without installing it.';
    protected $usage = 'mycrud:update [--check | --download]';
    protected $options = [
        '--check' => 'Show installed/latest stable version and release notes (default).',
        '--download' => 'Download the stable source ZIP to writable/updates; do not extract or install.',
    ];

    public function run(array $params)
    {
        if (array_diff_key($params, ['check' => null, 'download' => null]) !== [] || (CLI::getOption('check') && CLI::getOption('download'))) {
            CLI::error('Use php spark mycrud:update [--check | --download].');
            return EXIT_ERROR;
        }
        CLI::write('Installed: ' . MyCrudVersion::VERSION);
        try {
            $updater = new ReleaseUpdater();
            $release = $updater->latest();
            CLI::write('Latest stable: ' . $release['tag']);
            CLI::write(ReleaseUpdater::comparison(MyCrudVersion::VERSION, $release['version']));
            CLI::write('Release notes: ' . $release['notes']);
            if (CLI::getOption('download')) {
                CLI::write('Downloading release source archive (no installation)...');
                $result = $updater->download($release, WRITEPATH . 'updates');
                CLI::write('Downloaded: ' . $result['path'], 'green');
                CLI::write('Local SHA-256: ' . $result['sha256']);
                CLI::write('Source archive only: dependencies are not bundled. Nothing was extracted or installed.');
            }
            return EXIT_SUCCESS;
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            return EXIT_ERROR;
        }
    }
}
