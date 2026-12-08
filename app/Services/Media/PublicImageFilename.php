<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Builds a safe file name for an image that is saved under public/.
 *
 * The extension comes from the file's detected content, never from the name the
 * browser sent: a JPEG/PHP polyglot named "x.php" passes Laravel's `image` rule
 * and, saved under its own name, would execute from the web root.
 */
class PublicImageFilename
{
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp'];

    public static function make(UploadedFile $file): string
    {
        $extension = strtolower((string) $file->guessExtension());

        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw new InvalidArgumentException('Uploaded file is not a supported image.');
        }

        return time() . '_' . Str::random(16) . '.' . $extension;
    }
}
