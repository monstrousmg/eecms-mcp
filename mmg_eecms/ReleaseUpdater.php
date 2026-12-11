<?php

namespace MMG\ExpressionEngineMcp;

final class ReleaseUpdater
{
    public const REPOSITORY = 'monstrousmg/eecms-mcp';
    private const PREFERENCE = 'mmg_eecms_release_preferences';
    private const CHECK_INTERVAL = 86400;
    private const UPDATES = [
        'manifest' => 'mmg-eecms-manifest.json',
        'signature' => 'mmg-eecms-manifest.sig',
        'archive' => 'mmg-eecms-release.zip',
    ];

    public function __construct()
    {
        $this->current = (require __DIR__ . '/addon.setup.php')['version'];
    }

    private $current;

    public function settings(): array
    {
        $state = $this->record();
        $values = $state ? json_decode($state->value, true) : null;
        return (is_array($values) ? $values : []) + [
            'automatic' => false, 'checked' => 0, 'available' => null, 'message' => null,
        ];
    }

    public function ready(): bool
    {
        return function_exists('curl_init') && function_exists('openssl_verify') && class_exists('ZipArchive');
    }

    public function configure(bool $automatic): void
    {
        $this->locked(function () use ($automatic) {
            $state = $this->settings();
            $state['automatic'] = $automatic;
            $state['checked'] = 0;
            $this->saveSettings($state);
        });
    }

    public function run(string $action): array
    {
        if (!in_array($action, ['automatic', 'check', 'install'], true)) {
            throw new \DomainException('Unknown release operation.');
        }
        if (!$this->ready()) {
            return $this->settings();
        }
        return $this->locked(function () use ($action) {
            $state = $this->settings();
            if ($action === 'automatic' && $state['checked'] > time() - self::CHECK_INTERVAL) {
                return $state;
            }
            $state['checked'] = time();
            try {
                $release = $this->latest();
                $state['available'] = $release === null ? null : $release['version'];
                $state['message'] = $release === null ? 'The installed release is current.' : 'A signed release is available.';
                if ($release !== null && ($action === 'install' || ($action === 'automatic' && $state['automatic']))) {
                    if (!$release['schema_compatible']) {
                        $state['message'] = 'This release requires an administrator-managed upgrade.';
                    } else {
                        $this->apply($release);
                        $state['available'] = null;
                        $state['message'] = 'Installed the signed release ' . $release['version'] . '.';
                    }
                }
            } catch (\Throwable $exception) {
                error_log('MMG MCP release check failed (' . get_class($exception) . ')');
                $state['available'] = null;
                $state['message'] = $exception instanceof \DomainException
                    ? $exception->getMessage() : 'The release could not be verified or installed.';
            }
            $this->saveSettings($state);
            return $state;
        });
    }

    public static function verifyManifest(string $json, string $signature, string $publicKey): array
    {
        if (strlen($json) > 4096 || strlen($signature) > 1024
            || openssl_verify($json, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            throw new \DomainException('Release manifest signature verification failed.');
        }
        $manifest = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || ($manifest['repository'] ?? null) !== self::REPOSITORY
            || ($manifest['archive'] ?? null) !== self::UPDATES['archive']
            || !is_string($manifest['version'] ?? null) || !preg_match('/\A[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}\z/', $manifest['version'])
            || !is_string($manifest['sha256'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $manifest['sha256'])
            || !is_bool($manifest['schema_compatible'] ?? null)) {
            throw new \DomainException('The signed release manifest is invalid.');
        }
        return $manifest;
    }

    private function latest(): ?array
    {
        $json = $this->request('https://api.github.com/repos/' . self::REPOSITORY . '/releases/latest', 262144);
        $release = json_decode($json, true, 12, JSON_THROW_ON_ERROR);
        $tag = $release['tag_name'] ?? null;
        if (!is_string($tag) || !preg_match('/\Av([0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4})\z/', $tag, $parts)) {
            throw new \DomainException('GitHub did not return a versioned release.');
        }
        if (version_compare($parts[1], $this->current, '<=')) {
            return null;
        }
        $assets = array_column($release['assets'] ?? [], 'id', 'name');
        $ids = [];
        foreach (self::UPDATES as $type => $name) {
            $ids[$type] = $assets[$name] ?? null;
            if (!is_int($ids[$type]) || $ids[$type] < 1) {
                throw new \DomainException('The GitHub release is missing a signed update asset.');
            }
        }
        $manifest = self::verifyManifest(
            $this->asset($ids['manifest'], $parts[1], self::UPDATES['manifest'], 4096),
            $this->asset($ids['signature'], $parts[1], self::UPDATES['signature'], 1024),
            file_get_contents(__DIR__ . '/release-public-key.pem')
        );
        if ($manifest['version'] !== $parts[1]) {
            throw new \DomainException('The release version does not match its signed manifest.');
        }
        return array_merge($manifest, ['archive_id' => $ids['archive']]);
    }

    private function asset(int $id, string $version, string $name, int $limit): string
    {
        if ($this->token() === '') {
            $url = 'https://github.com/' . self::REPOSITORY . '/releases/download/v' . rawurlencode($version) . '/' . rawurlencode($name);
            return $this->request($url, $limit, true, 'public');
        }
        return $this->request('https://api.github.com/repos/' . self::REPOSITORY . '/releases/assets/' . $id, $limit, true);
    }

    private function request(string $url, int $limit, bool $asset = false, string $origin = 'api'): string
    {
        $response = $this->fetch($url, $limit, $asset, $origin);
        if ($asset && in_array($response['status'], [301, 302, 303, 307, 308], true)) {
            $response = $this->fetch($response['redirect'], $limit, true, 'cdn');
        }
        if ($response['status'] !== 200) {
            throw new \DomainException('GitHub did not return the requested release. Check repository read access.');
        }
        return $response['body'];
    }

    private function fetch(string $url, int $limit, bool $asset, string $origin): array
    {
        $parts = parse_url($url);
        $allowedHosts = [
            'api' => ['api.github.com'],
            'public' => ['github.com'],
            'cdn' => ['release-assets.githubusercontent.com', 'objects.githubusercontent.com'],
        ];
        $hosts = $allowedHosts[$origin] ?? [];
        if (($parts['scheme'] ?? null) !== 'https' || !in_array($parts['host'] ?? '', $hosts, true)
            || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw new \DomainException('GitHub returned an unsupported release asset URL.');
        }
        $headers = ['Accept: ' . ($asset ? 'application/octet-stream' : 'application/vnd.github+json')];
        if ($origin === 'api') {
            $token = $this->token();
            if ($token !== '') {
                $headers[] = 'Authorization: Bearer ' . $token;
            }
            $headers[] = 'X-GitHub-Api-Version: 2022-11-28';
        }
        $body = '';
        $redirect = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'Monstrous-Media-Group-ExpressionEngine-MCP',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$redirect) {
                if (stripos($line, 'Location:') === 0) {
                    $redirect = trim(substr($line, 9));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, $data) use (&$body, $limit) {
                if (strlen($body) + strlen($data) > $limit) {
                    return 0;
                }
                $body .= $data;
                return strlen($data);
            },
        ]);
        try {
            if (curl_exec($curl) !== true) {
                throw new \DomainException('The GitHub request failed or the response exceeded its size limit.');
            }
            return ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'body' => $body, 'redirect' => $redirect];
        } finally {
            curl_close($curl);
        }
    }

    private function apply(array $release): void
    {
        $archive = $this->asset($release['archive_id'], $release['version'], self::UPDATES['archive'], 4194304);
        if (!hash_equals($release['sha256'], hash('sha256', $archive))) {
            throw new \DomainException('The release archive does not match the signed checksum.');
        }
        $live = __DIR__;
        if (realpath($live) !== $live || basename($live) !== 'mmg_eecms') {
            throw new \DomainException('A standard, non-linked add-on directory is required for updates.');
        }
        $suffix = bin2hex(random_bytes(12));
        $parent = dirname($live);
        $stage = $parent . '/.mmg-eecms-stage-' . $suffix;
        $backup = $parent . '/.mmg-eecms-backup-' . $suffix;
        if (!@mkdir($stage, 0700)) {
            throw new \DomainException('PHP could not create an update staging directory.');
        }
        try {
            $this->unpack($archive, $stage);
            chmod($stage, fileperms($live) & 0777);
            $module = ee('Model')->get('Module')->filter('module_name', 'Mmg_eecms')->first();
            if (!$module || $module->module_version !== $this->current || !rename($live, $backup)) {
                throw new \DomainException('The current add-on version could not be prepared for replacement.');
            }
            if (!@rename($stage, $live)) {
                if (!@rename($backup, $live)) {
                    error_log('MMG MCP release rollback could not restore the prior add-on directory.');
                }
                throw new \DomainException('The release files could not be installed.');
            }
            try {
                // Only signed schema-compatible releases reach this path.
                $module->module_version = $release['version'];
                $module->save();
            } catch (\Throwable $exception) {
                if (@rename($live, $stage)) {
                    @rename($backup, $live);
                }
                throw $exception;
            }
            if (function_exists('opcache_invalidate')) {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($live, \FilesystemIterator::SKIP_DOTS));
                foreach ($files as $file) {
                    if ($file->isFile() && $file->getExtension() === 'php') {
                        @opcache_invalidate($file->getPathname(), true);
                    }
                }
            }
        } finally {
            $this->removeStage($stage);
        }
    }

    private function unpack(string $archive, string $stage): void
    {
        $zipPath = $stage . '/.release.zip';
        if (file_put_contents($zipPath, $archive, LOCK_EX) !== strlen($archive)) {
            throw new \RuntimeException('Could not stage the archive.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS) !== true) {
            throw new \DomainException('The signed release archive could not be opened.');
        }
        $total = 0;
        $seen = [];
        try {
            if ($zip->numFiles > 120) {
                throw new \DomainException('Too many files in the release archive.');
            }
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'] ?? '';
                if (!preg_match('~\Ammg_eecms/((?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*\.php|release-public-key\.pem)\z~', $name, $parts)
                    || isset($seen[strtolower($name)]) || ($total += $entry['size']) > 4194304) {
                    throw new \DomainException('The release archive contains an unsupported path or size.');
                }
                $seen[strtolower($name)] = true;
                $path = $stage . '/' . $parts[1];
                if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true)) {
                    throw new \RuntimeException('Could not create a staging subdirectory.');
                }
                $contents = $zip->getFromIndex($i);
                if ($contents === false || file_put_contents($path, $contents, LOCK_EX) !== strlen($contents)) {
                    throw new \RuntimeException('Could not stage the signed release.');
                }
            }
        } finally {
            $zip->close();
            unlink($zipPath);
        }
        foreach (['addon.setup.php', 'mod.mmg_eecms.php', 'upd.mmg_eecms.php', 'mcp.mmg_eecms.php', 'release-public-key.pem'] as $required) {
            if (!isset($seen['mmg_eecms/' . $required])) {
                throw new \DomainException('The release archive is incomplete.');
            }
        }
    }

    private function removeStage(string $stage): void
    {
        if (!is_dir($stage)) {
            return;
        }
        $paths = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($paths as $path) {
            if ($path->isDir() && !$path->isLink()) {
                @rmdir($path->getPathname());
            } else {
                @unlink($path->getPathname());
            }
        }
        @rmdir($stage);
    }

    private function token(): string
    {
        $token = getenv('MMG_EECMS_GITHUB_TOKEN') ?: ee()->config->item('mmg_eecms_github_token');
        return is_string($token) && preg_match('/\A[a-zA-Z0-9_]{20,255}\z/', $token) ? $token : '';
    }

    private function record()
    {
        return ee('Model')->get('Config')->filter('site_id', 0)->filter('key', self::PREFERENCE)->first();
    }

    private function saveSettings(array $state): void
    {
        $record = $this->record() ?: ee('Model')->make('Config', ['site_id' => 0, 'key' => self::PREFERENCE]);
        $record->value = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $record->save();
    }

    private function locked(callable $operation)
    {
        $db = ee()->db;
        $lock = hash('sha256', 'mmg-eecms-updater:' . $db->database . ':' . __DIR__);
        if ((int) $db->query('SELECT GET_LOCK(?, 2) AS acquired', [$lock])->row('acquired') !== 1) {
            throw new \DomainException('An update check is already in progress.');
        }
        try {
            return $operation();
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
