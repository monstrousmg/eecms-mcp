<?php

namespace MMG\ExpressionEngineMcp;

final class SiteFiles
{
    public const MAX_TEXT = 262144;
    public const MAX_DOWNLOAD = 8388608;
    private const TEXT_EXTENSIONS = ['css', 'htm', 'html', 'js', 'json', 'map', 'md', 'txt', 'xml'];
    private const MCP_EDIT_EXTENSIONS = ['css', 'md', 'txt'];
    private const BLOCKED_DIRECTORIES = [
        'backup', 'backups', 'cache', 'config', 'credentials', 'etc', 'logs', 'mail',
        'private', 'sessions', 'secrets', 'ssl', 'vendor',
    ];

    public function roots(): array
    {
        $front = realpath(FCPATH);
        $document = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $web = $document && $front && ($document === $front || strpos($front, $document . '/') === 0)
            ? $document : $front;
        $roots = ['web' => $web, 'expressionengine' => realpath(SYSPATH)];
        $extra = ee()->config->item('mmg_mcp_site_file_roots');
        if (is_array($extra)) {
            foreach ($extra as $name => $path) {
                if (is_string($name) && preg_match('/\A[a-z][a-z0-9_-]{0,30}\z/', $name)
                    && !isset($roots[$name]) && is_string($path) && $path !== '' && $path[0] === '/') {
                    $roots[$name] = realpath($path);
                }
            }
        }
        return array_filter($roots, static function ($path) {
            return $path && $path !== '/' && is_dir($path);
        });
    }

    public function listing(string $root, string $path, int $offset = 0): array
    {
        $directory = $this->locate($root, $path);
        if (!is_dir($directory)) {
            throw new \DomainException('Choose a directory.');
        }
        $items = [];
        $visible = 0;
        $visited = 0;
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $child) {
            if (++$visited > 10000) {
                throw new \DomainException('This directory is too large to list.');
            }
            $name = $child->getFilename();
            if (!$this->allowedPart($name) || $child->isLink() || (!$child->isDir() && !$child->isFile())) {
                continue;
            }
            if ($visible++ < $offset) {
                continue;
            }
            if (count($items) === 100) {
                break;
            }
            $relative = $path === '' ? $name : $path . '/' . $name;
            $items[] = [
                'name' => $name, 'path' => $relative, 'directory' => $child->isDir(),
                'bytes' => $child->isDir() ? null : $child->getSize(),
            ];
        }
        return ['root' => $root, 'path' => $path, 'items' => $items, 'next_offset' => $visible > $offset + 100 ? $offset + 100 : null];
    }

    public function readText(string $root, string $path, bool $fromMcp = false): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $extensions = $fromMcp ? self::MCP_EDIT_EXTENSIONS : array_merge(self::TEXT_EXTENSIONS, ['php']);
        if (!in_array($extension, $extensions, true)) {
            throw new \DomainException('This file type has no text preview for this session.');
        }
        $text = $this->readBytes($root, $path, self::MAX_TEXT);
        if (strpos($text, "\0") !== false || !preg_match('//u', $text)) {
            throw new \DomainException('The file is not UTF-8 text.');
        }
        return [
            'root' => $root, 'path' => $path, 'text' => $text, 'sha256' => hash('sha256', $text),
            'editable' => $this->canWrite($path, $fromMcp),
        ];
    }

    public function download(string $root, string $path): string
    {
        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)),
            array_merge(self::TEXT_EXTENSIONS, ['php', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf']), true)) {
            throw new \DomainException('This file type is unavailable for download.');
        }
        return $this->readBytes($root, $path, self::MAX_DOWNLOAD);
    }

    public function mkdir(string $root, string $path): void
    {
        $directory = $this->locate($root, $path, true);
        if ($path === '' || file_exists($directory) || !@mkdir($directory, 0755)) {
            throw new \DomainException('Could not create a new directory at this path.');
        }
    }

    public function writeText(string $root, string $path, string $text, string $expected, bool $fromMcp = false): array
    {
        if (!$this->canWrite($path, $fromMcp) || strlen($text) > self::MAX_TEXT
            || strpos($text, "\0") !== false || !preg_match('//u', $text)
            || ($expected !== '' && !preg_match('/\A[0-9a-f]{64}\z/', $expected))) {
            throw new \DomainException('This edit requires a supported UTF-8 file type, size, and current revision.');
        }
        if (stripos($text, '<?') !== false && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php') {
            throw new \DomainException('PHP tags are unavailable in this file type.');
        }

        $destination = $this->locate($root, $path, true);
        $db = ee()->db;
        $lock = hash('sha256', 'mmg-eecms-site-file:' . $destination);
        if ((int) $db->query('SELECT GET_LOCK(?, 4) AS acquired', [$lock])->row('acquired') !== 1) {
            throw new \RuntimeException('File is busy.');
        }
        try {
            clearstatcache(true, $destination);
            if ($expected !== '') {
                $current = $this->readText($root, $path, $fromMcp);
                if (!hash_equals($current['sha256'], $expected)) {
                    throw new \DomainException('The file has changed. Open its current version before saving.');
                }
            }
            $this->publish($destination, $text, $expected !== '');
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        return ['root' => $root, 'path' => $path, 'sha256' => hash('sha256', $text)];
    }

    public function move(string $root, string $source, string $target, bool $copy, string $expected): void
    {
        if (!$this->canWrite($source, false) || !$this->canWrite($target, false)
            || strtolower(pathinfo($source, PATHINFO_EXTENSION)) !== strtolower(pathinfo($target, PATHINFO_EXTENSION))) {
            throw new \DomainException('Choose editable text files with the same extension.');
        }
        $from = $this->locate($root, $source);
        $to = $this->locate($root, $target, true);
        $original = $this->readText($root, $source);
        if (!hash_equals($original['sha256'], $expected)) {
            throw new \DomainException('The source file changed. Open its current version before copying or moving it.');
        }
        $this->publish($to, $original['text'], false);
        if (!$copy && (!hash_equals($expected, $this->readText($root, $source)['sha256']) || !@unlink($from))) {
            throw new \RuntimeException('The new file was created, but the original could not be removed.');
        }
    }

    private function publish(string $destination, string $bytes, bool $replace): void
    {
        $directory = dirname($destination);
        $temporary = $directory . '/.mmg-file-' . bin2hex(random_bytes(12)) . '.tmp';
        $handle = @fopen($temporary, 'xb');
        if (!$handle) {
            throw new \RuntimeException('Cannot open a temporary file.');
        }
        try {
            if (fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle) || !fclose($handle)) {
                throw new \RuntimeException('Cannot write a complete file.');
            }
            $handle = null;
            $mode = $replace ? fileperms($destination) & 0777 : 0644;
            if (!chmod($temporary, $mode)) {
                throw new \RuntimeException('Cannot set the published file permissions.');
            }
            if ($replace ? !@rename($temporary, $destination) : !@link($temporary, $destination)) {
                throw new \DomainException('The destination could not be saved. Check for a conflicting file.');
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function readBytes(string $root, string $path, int $limit): string
    {
        $file = $this->locate($root, $path);
        $before = @lstat($file);
        if (!$before || ($before['mode'] & 0170000) !== 0100000 || $before['nlink'] !== 1 || $before['size'] > $limit) {
            throw new \DomainException('The file is unavailable or exceeds the size limit.');
        }
        $handle = @fopen($file, 'rb');
        if (!$handle) {
            throw new \RuntimeException('Could not open the file.');
        }
        try {
            $info = fstat($handle);
            if (!$info || $info['dev'] !== $before['dev'] || $info['ino'] !== $before['ino'] || $info['nlink'] !== 1) {
                throw new \DomainException('The file changed during this request.');
            }
            $bytes = stream_get_contents($handle, $limit + 1);
        } finally {
            fclose($handle);
        }
        if ($bytes === false || strlen($bytes) > $limit) {
            throw new \DomainException('The file could not be read within the size limit.');
        }
        return $bytes;
    }

    private function locate(string $root, string $path, bool $allowMissing = false): string
    {
        $directory = $this->roots()[$root] ?? null;
        if (!$directory || strlen($path) > 900) {
            throw new \DomainException('The selected root or path is unavailable.');
        }
        if ($path === '') {
            return $directory;
        }
        $parts = explode('/', $path);
        $last = count($parts) - 1;
        foreach ($parts as $index => $part) {
            if (!$this->allowedPart($part)) {
                throw new \DomainException('The selected path is unavailable.');
            }
            $directory .= '/' . $part;
            clearstatcache(true, $directory);
            if ($allowMissing && $index === $last && @lstat($directory) === false && !is_link($directory)) {
                return $directory;
            }
            if (realpath($directory) !== $directory || is_link($directory)
                || ($index < $last && !is_dir($directory))) {
                throw new \DomainException('The selected path is unavailable.');
            }
        }
        return $directory;
    }

    private function allowedPart(string $part): bool
    {
        return preg_match('/\A[a-z0-9_][a-z0-9_ .()@-]{0,179}\z/i', $part)
            && !in_array(strtolower($part), self::BLOCKED_DIRECTORIES, true)
            && !preg_match('/(?:^|[_.-])(?:passwords?|secrets?|credentials?|tokens?|database|wp-config)(?:[_.-]|$)/i', $part)
            && !preg_match('/\.(?:bak|log|pem|key|sql|sqlite3?|ini|p12|env)\z/i', $part)
            && !preg_match('/\.(?:php[0-9s]*|phtml|phar|cgi|shtml)\./i', $part)
            && !in_array(strtolower($part), ['config.php', 'mmg_eecms'], true);
    }

    private function canWrite(string $path, bool $fromMcp): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return $fromMcp
            ? in_array($extension, self::MCP_EDIT_EXTENSIONS, true)
            : in_array($extension, self::TEXT_EXTENSIONS, true)
                || ($extension === 'php' && ee()->config->item('mmg_mcp_allow_php_file_edits') === 'y');
    }
}
