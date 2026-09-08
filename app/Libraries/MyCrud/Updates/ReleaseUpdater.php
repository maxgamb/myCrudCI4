<?php

declare(strict_types=1);
namespace App\Libraries\MyCrud\Updates;

use Closure;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Downloads release source archives only; never installs or extracts them. */
final class ReleaseUpdater
{
    private const API = 'https://api.github.com/repos/maxgamb/myCrudCI4';
    private Closure $request;

    public function __construct(?Closure $request = null)
    {
        $this->request = $request ?? Closure::fromCallable([$this, 'request']);
    }

    public function latest(): array
    {
        $release = json_decode(($this->request)(self::API . '/releases/latest', null), true, 512, JSON_THROW_ON_ERROR);
        $tag = $release['tag_name'] ?? null;
        if (!is_string($tag) || preg_match('/^v?(\d+\.\d+\.\d+)$/D', $tag, $match) !== 1
            || !empty($release['draft']) || !empty($release['prerelease'])) {
            throw new RuntimeException('GitHub did not return a supported stable release (expected vX.Y.Z).');
        }
        return ['tag' => $tag, 'version' => $match[1],
            'notes' => 'https://github.com/maxgamb/myCrudCI4/releases/tag/' . rawurlencode($tag)];
    }

    public static function comparison(string $installed, string $latest): string
    {
        if (version_compare(ltrim($installed, 'v'), $latest, '<')) return 'A newer stable version is available.';
        if (version_compare(ltrim($installed, 'v'), $latest, '>')) return 'Installed version is ahead of the latest stable release (possibly a development version).';
        return 'Installed version matches the latest stable release.';
    }

    public function download(array $release, string $directory): array
    {
        $tag = (string) ($release['tag'] ?? '');
        if (preg_match('/^v?\d+\.\d+\.\d+$/D', $tag) !== 1) throw new RuntimeException('Invalid release tag.');
        if (!class_exists(ZipArchive::class)) throw new RuntimeException('PHP ZIP extension is required to validate the download.');
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) throw new RuntimeException('Cannot create download directory: ' . $directory);
        if (!is_writable($directory)) throw new RuntimeException('Download directory is not writable: ' . $directory);
        $target = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'myCrudCI4-' . $tag . '-source.zip';
        if (file_exists($target) || is_link($target)) throw new RuntimeException('Download already exists; it was not overwritten: ' . $target);
        $temporary = tempnam($directory, '.mycrud-download-');
        if ($temporary === false) throw new RuntimeException('Cannot create temporary download file.');
        try {
            ($this->request)(self::API . '/zipball/' . rawurlencode($tag), $temporary);
            $zip = new ZipArchive();
            if ($zip->open($temporary, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('Downloaded file is not a valid ZIP archive.');
            try {
                $hasComposer = false;
                $hasVersion = false;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    $hasComposer = $hasComposer || preg_match('~^[^/]+/composer\.json$~', $name) === 1;
                    $hasVersion = $hasVersion || preg_match('~^[^/]+/app/Libraries/MyCrud/MyCrudVersion\.php$~', $name) === 1;
                }
                if (!$hasComposer || !$hasVersion) throw new RuntimeException('Archive does not contain the expected myCrudCI4 source files.');
            } finally {
                $zip->close();
            }
            $hash = hash_file('sha256', $temporary);
            // Exclusive publication: a concurrent download must never be overwritten.
            if (!@link($temporary, $target)) throw new RuntimeException('Cannot publish download, or destination already exists: ' . $target);
            return ['path' => $target, 'sha256' => $hash];
        } finally {
            @unlink($temporary);
        }
    }

    private function request(string $url, ?string $destination): string
    {
        if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL extension is required.');
        $curl = curl_init($url);
        $file = $destination !== null ? fopen($destination, 'wb') : null;
        if ($destination !== null && $file === false) throw new RuntimeException('Cannot write temporary download.');
        $body = ''; $bytes = 0;
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 180,
            CURLOPT_USERAGENT => 'myCrudCI4-release-checker',
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'],
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($file, &$body, &$bytes): int {
                $length = strlen($chunk); $bytes += $length;
                if ($bytes > ($file ? 200_000_000 : 2_000_000)) return 0;
                if ($file) return (int) fwrite($file, $chunk);
                $body .= $chunk;
                return $length;
            },
        ]);
        try {
            $ok = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($status === 404) throw new RuntimeException('No published stable GitHub release was found, or the repository is unavailable. Tags alone are not releases.');
            if ($status === 403 || $status === 429) throw new RuntimeException('GitHub denied the request or its API rate limit was reached. Retry later.');
            if ($ok === false) throw new RuntimeException('Download/network error: ' . curl_error($curl));
            if ($status !== 200) throw new RuntimeException('GitHub returned HTTP ' . $status . '.');
            return $body;
        } finally {
            curl_close($curl);
            if (is_resource($file)) fclose($file);
        }
    }
}
