<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Images uploaded from the admin WYSIWYG editor (RichEditor / Jodit). Converted to WebP, scaled down to
 * media_storage.editor_images.max_width and written to the configured upload storage (DO Spaces in
 * production) under {folder}/{Y}/{m}/. The file keeps a readable name from the upload ("hecht-schweden-…")
 * because image file names count for image search. Not a sitewide_folders entry (see config).
 */
class EditorImageUploadService
{
    public function __construct(
        private readonly MediaWriteStorageResolver $storageResolver,
        private readonly WebpMediaProcessor $processor,
    ) {}

    public static function folder(): string
    {
        return trim((string) config('media_storage.editor_images.folder', 'editor-images'), '/');
    }

    /**
     * @return array{path: string, url: string, width: int, height: int}
     */
    public function store(UploadedFile $file): array
    {
        $storage = $this->storageResolver->forUploads();
        $directory = self::folder().'/'.now()->format('Y/m');

        $path = $this->processor
            ->withMaxWidth((int) config('media_storage.editor_images.max_width', 1600))
            ->keepingFilename()
            ->process(
                $file,
                $directory,
                self::readableName($file->getClientOriginalName()).'-'.Str::lower(Str::random(8)),
                (int) config('media_storage.editor_images.quality', 82),
                null,
                $storage
            );

        [$width, $height] = $this->dimensions($file);

        return [
            'path' => $path,
            'url' => $storage->url($path),
            'width' => $width,
            'height' => $height,
        ];
    }

    /** "Hecht in Schweden (2).JPG" → "hecht-in-schweden-2"; umlauts spelled out (ä → ae). */
    public static function readableName(string $originalName): string
    {
        $slug = Str::slug(pathinfo($originalName, PATHINFO_FILENAME), '-', 'de');

        return Str::limit($slug, 60, '') ?: 'image';
    }

    /**
     * Width and height after the max-width scaling, for the <img> attributes (they stop the page from
     * jumping while the image loads).
     *
     * @return array{0: int, 1: int}
     */
    private function dimensions(UploadedFile $file): array
    {
        $size = @getimagesize($file->getRealPath()) ?: [0, 0];
        [$width, $height] = [(int) $size[0], (int) $size[1]];
        $max = (int) config('media_storage.editor_images.max_width', 1600);

        if ($max > 0 && $width > $max && $height > 0) {
            $height = (int) round($height * $max / $width);
            $width = $max;
        }

        return [$width, $height];
    }
}
