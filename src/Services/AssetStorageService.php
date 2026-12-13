<?php

declare(strict_types=1);

namespace BadRush\Grapher\Services;

use BadRush\Grapher\Models\GrapherAsset;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;

/**
 * Stores and serves raster-only vendor icons (PNG, JPEG, WebP) re-encoded via GD.
 * SVG files are strictly rejected to prevent XSS via embedded scripts.
 */
final class AssetStorageService
{
    public const int MAX_BYTES = 2 * 1024 * 1024; // 2 MB

    public const int MAX_ICON_DIMENSION = 256;

    /** @var list<string> */
    private const array ALLOWED_MIMES = [
        'image/png',
        'image/jpeg',
        'image/webp',
    ];

    /** @var list<string> */
    private const array ALLOWED_EXTENSIONS = [
        'png',
        'jpg',
        'jpeg',
        'webp',
    ];

    public function storageBaseDir(): string
    {
        return storage_path('app/grapher');
    }

    public function vendorDropDir(): string
    {
        return $this->storageBaseDir().'/assets/vendors';
    }

    public function storeUpload(UploadedFile $file, string $kind, ?int $userId): GrapherAsset
    {
        if (! in_array($kind, GrapherAsset::ALLOWED_KINDS, true)) {
            throw new InvalidArgumentException('Invalid asset kind.');
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw new InvalidArgumentException('Image exceeds maximum allowed size of 2 MB.');
        }

        $mime = (string) ($file->getMimeType() ?? '');
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('Only PNG, JPEG, and WebP images are allowed. SVG files are rejected.');
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '') {
            throw new InvalidArgumentException('Could not read uploaded image.');
        }

        $rawBytes = file_get_contents($realPath);
        if (! is_string($rawBytes) || $rawBytes === '') {
            throw new InvalidArgumentException('Could not read uploaded image.');
        }

        return $this->storeSanitizedBytes($rawBytes, $file->getClientOriginalName(), $kind, $userId);
    }

    /**
     * @return array{imported: int, skipped: int, errors: list<string>, dir: string}
     */
    public function syncVendorFolder(?int $userId = null): array
    {
        $dir = $this->vendorDropDir();
        File::ensureDirectoryExists($dir, 0750);

        $entries = @scandir($dir);
        if (! is_array($entries)) {
            return [
                'imported' => 0,
                'skipped' => 0,
                'errors' => ['Unable to read vendor icons directory.'],
                'dir' => $dir,
            ];
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }

            $fullPath = $dir.DIRECTORY_SEPARATOR.$entry;
            if (! is_file($fullPath)) {
                continue;
            }

            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                $skipped++;

                continue;
            }

            $stem = pathinfo($entry, PATHINFO_FILENAME);
            if (preg_match('/^[a-f0-9]{64}$/', $stem) === 1) {
                $existing = GrapherAsset::query()->where('sha256', $stem)->first();
                if ($existing instanceof GrapherAsset) {
                    $skipped++;

                    continue;
                }
            }

            $bytes = @file_get_contents($fullPath);
            if (! is_string($bytes) || $bytes === '') {
                $errors[] = "{$entry}: unreadable file";

                continue;
            }

            if (strlen($bytes) > self::MAX_BYTES) {
                $errors[] = "{$entry}: exceeds 2 MB limit";

                continue;
            }

            try {
                $beforeCount = GrapherAsset::query()->count();
                $this->storeSanitizedBytes($bytes, $entry, GrapherAsset::KIND_VENDOR, $userId);
                $afterCount = GrapherAsset::query()->count();
                if ($afterCount > $beforeCount) {
                    $imported++;
                } else {
                    $skipped++;
                }
            } catch (\Throwable $e) {
                $errors[] = "{$entry}: {$e->getMessage()}";
            }
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'dir' => $dir,
        ];
    }

    public function storeSanitizedBytes(string $rawBytes, string $originalName, string $kind, ?int $userId): GrapherAsset
    {
        if (! in_array($kind, GrapherAsset::ALLOWED_KINDS, true)) {
            throw new InvalidArgumentException('Invalid asset kind.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->buffer($rawBytes);
        if (! is_string($detectedMime) || ! in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('Only PNG, JPEG, and WebP raster images are allowed. SVG files are rejected.');
        }

        $info = @getimagesizefromstring($rawBytes);
        if (! is_array($info) || $info[0] <= 0 || $info[1] <= 0) {
            throw new InvalidArgumentException('Invalid or corrupted image file.');
        }

        $src = @imagecreatefromstring($rawBytes);
        if ($src === false) {
            throw new InvalidArgumentException('Unable to decode raster image.');
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);

        $scale = min(1.0, self::MAX_ICON_DIMENSION / max($srcW, $srcH));
        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));

        $dst = imagecreatetruecolor($dstW, $dstH);
        if ($dst === false) {
            imagedestroy($src);
            throw new RuntimeException('Failed to allocate GD canvas.');
        }

        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        if ($transparent !== false) {
            imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);
        }
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);

        ob_start();
        imagepng($dst, null, 6);
        $pngBytes = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        if (! is_string($pngBytes) || $pngBytes === '') {
            throw new RuntimeException('Failed to re-encode PNG image.');
        }

        $sha256 = hash('sha256', $pngBytes);
        $existing = GrapherAsset::query()->where('sha256', $sha256)->first();
        if ($existing instanceof GrapherAsset) {
            return $existing;
        }

        $dir = $this->vendorDropDir();
        File::ensureDirectoryExists($dir, 0750);

        $relPath = 'assets/vendors/'.$sha256.'.png';
        $fullPath = $this->storageBaseDir().DIRECTORY_SEPARATOR.$relPath;
        file_put_contents($fullPath, $pngBytes);

        $cleanName = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($originalName));
        $cleanName = is_string($cleanName) && $cleanName !== '' ? substr($cleanName, 0, 180) : $sha256.'.png';

        $asset = new GrapherAsset([
            'kind' => $kind,
            'original_name' => $cleanName,
            'disk_path' => $relPath,
            'mime' => 'image/png',
            'sha256' => $sha256,
            'width' => $dstW,
            'height' => $dstH,
            'size_bytes' => strlen($pngBytes),
            'created_by' => $userId,
        ]);
        $asset->save();

        return $asset;
    }

    public function resolveLocalPathById(int $assetId): ?string
    {
        if ($assetId <= 0) {
            return null;
        }

        /** @var GrapherAsset|null $asset */
        $asset = GrapherAsset::query()->find($assetId);
        if (! $asset instanceof GrapherAsset) {
            return null;
        }

        return $this->resolveLocalPath($asset);
    }

    public function resolveLocalPath(GrapherAsset $asset): ?string
    {
        $baseReal = realpath($this->storageBaseDir().'/assets');
        if ($baseReal === false) {
            return null;
        }

        $candidate = realpath($this->storageBaseDir().DIRECTORY_SEPARATOR.ltrim($asset->disk_path, '/'));
        if ($candidate === false || ! str_starts_with($candidate, $baseReal.DIRECTORY_SEPARATOR) || ! is_file($candidate)) {
            return null;
        }

        return $candidate;
    }

    public function deleteAsset(GrapherAsset $asset): void
    {
        $fullPath = $this->resolveLocalPath($asset);
        if ($fullPath !== null && is_file($fullPath)) {
            @unlink($fullPath);
        }

        $asset->delete();
    }
}
