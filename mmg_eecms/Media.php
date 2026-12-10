<?php

namespace MMG\ExpressionEngineMcp;

final class Media
{
    public const MAX_BYTES = 4194304;
    public const MAX_ENCODED = 5592408;

    private const FORMATS = [
        'jpg' => [IMAGETYPE_JPEG, 'image/jpeg', 'imagejpeg'],
        'jpeg' => [IMAGETYPE_JPEG, 'image/jpeg', 'imagejpeg'],
        'png' => [IMAGETYPE_PNG, 'image/png', 'imagepng'],
        'webp' => [IMAGETYPE_WEBP, 'image/webp', 'imagewebp'],
    ];

    private $siteId;

    public function __construct(int $siteId)
    {
        $this->siteId = $siteId;
    }

    public function destinations(int $offset = 0): array
    {
        $rows = [];
        $query = ee('Model')->get('UploadDestination')->filter('site_id', $this->siteId)
            ->order('id', 'asc')->offset($offset)->limit(51);
        $seen = 0;
        foreach ($query->all() as $destination) {
            if (++$seen > 50) {
                break;
            }
            if ($this->directory($destination) !== null) {
                $rows[] = ['id' => (int) $destination->id, 'name' => $destination->name];
            }
        }
        return ['items' => $rows, 'next_offset' => $seen > 50 ? $offset + 50 : null];
    }

    public function listing(int $destinationId, int $offset = 0): array
    {
        $destination = $this->destination($destinationId);
        $rows = [];
        $query = ee('Model')->get('File')->filter('site_id', $this->siteId)
            ->filter('upload_location_id', $destinationId)->order('file_id', 'desc')->offset($offset)->limit(51);
        $seen = 0;
        foreach ($query->all() as $file) {
            if (++$seen > 50) {
                break;
            }
            $rows[] = $this->metadata($file);
        }
        return [
            'destination' => ['id' => $destinationId, 'name' => $destination->name],
            'items' => $rows, 'next_offset' => $seen > 50 ? $offset + 50 : null,
        ];
    }

    public function uploadEncoded(int $destinationId, string $filename, string $encoded): array
    {
        if (strlen($encoded) > self::MAX_ENCODED || ($bytes = base64_decode($encoded, true)) === false
            || base64_encode($bytes) !== $encoded) {
            throw new \DomainException('Provide canonical base64 image data within the upload limit.');
        }
        return $this->upload($destinationId, $filename, $bytes);
    }

    public function upload(int $destinationId, string $filename, string $bytes, int $memberId = 0): array
    {
        if (!preg_match('/\A([a-zA-Z0-9][a-zA-Z0-9_-]{0,79})\.(jpe?g|png|webp)\z/i', $filename, $parts)) {
            throw new \DomainException('Use a simple filename with one .jpg, .jpeg, .png or .webp extension.');
        }
        $extension = strtolower($parts[2]);
        $destination = $this->destination($destinationId);
        [$normalized, $mime, $width, $height] = $this->normalize($bytes, $extension);
        if (($destination->max_size && max(strlen($normalized), strlen($bytes)) > (int) $destination->max_size * 1024)
            || ($destination->max_width && $width > (int) $destination->max_width)
            || ($destination->max_height && $height > (int) $destination->max_height)) {
            throw new \DomainException('This image exceeds the upload destination limits.');
        }

        $directory = $this->directory($destination);
        if ($directory === null) {
            throw new \RuntimeException('The upload destination changed.');
        }
        $name = $parts[1] . '-' . bin2hex(random_bytes(12)) . '.' . $extension;
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            throw new \RuntimeException('Could not create the image.');
        }

        $saved = false;
        try {
            if (fwrite($handle, $normalized) !== strlen($normalized) || !fflush($handle)) {
                throw new \RuntimeException('Could not write the complete image.');
            }
            $timestamp = time();
            $file = ee('Model')->make('File', [
                'site_id' => $this->siteId,
                'upload_location_id' => $destinationId,
                'title' => $parts[1],
                'file_name' => $name,
                'mime_type' => $mime,
                'file_size' => strlen($normalized),
                'file_hw_original' => $height . ' ' . $width,
                'uploaded_by_member_id' => $memberId,
                'modified_by_member_id' => $memberId,
                'upload_date' => $timestamp,
                'modified_date' => $timestamp,
            ]);
            $file->save();
            if (!$file->getId()) {
                throw new \RuntimeException('Could not register the image in ExpressionEngine.');
            }
            $saved = true;
            return $this->metadata($file);
        } finally {
            fclose($handle);
            if (!$saved) {
                @unlink($path);
            }
        }
    }

    public function read(int $fileId): array
    {
        $file = ee('Model')->get('File', $fileId)->filter('site_id', $this->siteId)->first();
        if (!$file) {
            throw new \DomainException('Image unavailable.');
        }
        $name = $file->file_name;
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::FORMATS[$extension]) || !preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_ .-]{0,254}\z/', $name)) {
            throw new \DomainException('Only registered JPEG, PNG, and WebP images are available.');
        }
        $directory = $this->directory($this->destination((int) $file->upload_location_id));
        if ($directory === null) {
            throw new \DomainException('Image unavailable.');
        }
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        clearstatcache(true, $path);
        $before = @lstat($path);
        if (!$before || ($before['mode'] & 0170000) !== 0100000 || $before['nlink'] !== 1
            || realpath($path) !== $path || $before['size'] > self::MAX_BYTES) {
            throw new \DomainException('Image unavailable or too large.');
        }
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            throw new \DomainException('Image unavailable.');
        }
        try {
            $stat = fstat($handle);
            if (!$stat || $stat['dev'] !== $before['dev'] || $stat['ino'] !== $before['ino'] || $stat['nlink'] !== 1) {
                throw new \DomainException('Image changed during the request.');
            }
            $bytes = stream_get_contents($handle, self::MAX_BYTES + 1);
        } finally {
            fclose($handle);
        }
        if ($bytes === false) {
            throw new \RuntimeException('Could not read the image.');
        }
        [$normalized, $mime] = $this->normalize($bytes, $extension);
        return ['file_id' => $fileId, 'mime_type' => $mime, 'data' => base64_encode($normalized)];
    }

    private function destination(int $id)
    {
        $destination = ee('Model')->get('UploadDestination', $id)->filter('site_id', $this->siteId)->first();
        if (!$destination || $this->directory($destination) === null) {
            throw new \DomainException('This upload destination is unavailable to the file manager.');
        }
        return $destination;
    }

    private function directory($destination): ?string
    {
        $webroot = realpath(FCPATH);
        $documentRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        if (defined('REQ') && REQ === 'CP' && $webroot !== false && $documentRoot !== false
            && strpos($webroot, $documentRoot . '/') === 0) {
            // A control-panel entry point under the webroot has its own FCPATH.
            $webroot = $documentRoot;
        }
        $path = rtrim((string) $destination->server_path, '/');
        if ($webroot === false || $path === '' || realpath($path) !== $path || !is_dir($path)) {
            return null;
        }
        foreach (['images/uploads', 'images/uploads_users'] as $relative) {
            $root = $webroot . '/' . $relative;
            if (realpath($root) === $root && ($path === $root || strpos($path, $root . '/') === 0)) {
                return $path;
            }
        }
        return null;
    }

    private function metadata($file): array
    {
        return [
            'id' => (int) $file->getId(), 'name' => $file->file_name, 'title' => $file->title,
            'mime_type' => $file->mime_type, 'bytes' => (int) $file->file_size,
        ];
    }

    private function normalize(string $bytes, string $extension): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new \DomainException('Images must be between 1 byte and 4 MiB.');
        }
        [$expectedType, $mime, $encode] = self::FORMATS[$extension];
        if (!function_exists('imagecreatefromstring') || !function_exists($encode)) {
            throw new \DomainException('This server needs GD support for the selected image format.');
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || $info[2] !== $expectedType || $info[0] < 1 || $info[1] < 1
            || $info[0] > 3000 || $info[1] > 3000 || $info[0] * $info[1] > 6000000) {
            throw new \DomainException('The image format or dimensions are unsupported.');
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new \DomainException('The image could not be decoded.');
        }
        ob_start();
        try {
            imagesavealpha($image, true);
            $ok = $encode($image);
            $normalized = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
        if (!$ok || !$normalized || strlen($normalized) > self::MAX_BYTES) {
            throw new \DomainException('The normalized image exceeds the 4 MiB limit or could not be encoded.');
        }
        return [$normalized, $mime, $info[0], $info[1]];
    }
}
