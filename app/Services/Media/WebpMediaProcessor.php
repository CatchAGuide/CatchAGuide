<?php

namespace App\Services\Media;

use App\Contracts\Media\MediaProcessorInterface;
use App\Contracts\Storage\ObjectStorageInterface;
use Illuminate\Http\UploadedFile;
use Intervention\Image\Facades\Image;
use InvalidArgumentException;
use RuntimeException;

class WebpMediaProcessor implements MediaProcessorInterface
{
    private const MAX_FILE_SIZE_BYTES = 2048 * 1024;

    private ?int $maxWidth = null;

    private bool $keepFilename = false;

    /** Copy that scales images wider than $maxWidth down (aspect ratio kept, never upscaled). */
    public function withMaxWidth(?int $maxWidth): static
    {
        $copy = clone $this;
        $copy->maxWidth = $maxWidth && $maxWidth > 0 ? $maxWidth : null;

        return $copy;
    }

    /**
     * Copy that stores the file under the given name (made safe, plus ".webp") instead of an md5 hash,
     * for images whose file name is part of the page (image SEO). The caller keeps the name unique.
     */
    public function keepingFilename(): static
    {
        $copy = clone $this;
        $copy->keepFilename = true;

        return $copy;
    }

    public function process(
        mixed $source,
        string $directory,
        ?string $filename,
        int $quality,
        ?int $id,
        ObjectStorageInterface $storage
    ): string {
        $image = $this->loadImage($source, $filename);
        $filename = $filename ?: $this->defaultFilename($source);

        if ($this->maxWidth !== null && $image->width() > $this->maxWidth) {
            $image->resize($this->maxWidth, null, function ($constraint) {
                $constraint->aspectRatio();
                $constraint->upsize();
            });
        }

        $encoded = $image->encode('webp', $quality)->encoded;
        if (strlen($encoded) > self::MAX_FILE_SIZE_BYTES) {
            $ratio = sqrt(self::MAX_FILE_SIZE_BYTES / strlen($encoded));
            $image->resize(
                (int) round($image->width() * $ratio),
                (int) round($image->height() * $ratio)
            );
            $encoded = $image->encode('webp', $quality)->encoded;
        }

        $baseName = $this->keepFilename
            ? (preg_replace('/[^a-z0-9_-]+/i', '-', pathinfo($filename, PATHINFO_FILENAME)) ?: 'image')
            : md5(pathinfo($filename, PATHINFO_FILENAME) . time());
        $webpImageName = $baseName . ($id ? '_' . $id : '') . '.webp';
        $relativePath = trim($directory, '/') . '/' . $webpImageName;

        $storage->makeDirectory($directory);

        if ($storage->exists($relativePath)) {
            $storage->delete($relativePath);
        }

        $stored = $storage->write($relativePath, $encoded, [
            'visibility' => config('media_storage.object_visibility', 'public'),
        ]);

        if (! $stored) {
            throw new RuntimeException("Failed to upload image to storage at [{$relativePath}]");
        }

        return $relativePath;
    }

    private function loadImage(mixed $source, ?string &$filename)
    {
        if (filter_var($source, FILTER_VALIDATE_URL)) {
            if (! $filename) {
                $filename = basename(parse_url($source, PHP_URL_PATH));
            }

            return Image::make($source);
        }

        if ($source instanceof UploadedFile) {
            if (! $filename) {
                $filename = $source->getClientOriginalName();
            }

            return Image::make($source->getRealPath());
        }

        throw new InvalidArgumentException('Invalid input: must be a URL or an uploaded file');
    }

    private function defaultFilename(mixed $source): string
    {
        if ($source instanceof UploadedFile) {
            return $source->getClientOriginalName();
        }

        if (is_string($source) && filter_var($source, FILTER_VALIDATE_URL)) {
            return basename(parse_url($source, PHP_URL_PATH)) ?: 'image.jpg';
        }

        return 'image.jpg';
    }
}
