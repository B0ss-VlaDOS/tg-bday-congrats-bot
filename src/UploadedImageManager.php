<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

final class UploadedImageManager
{
    private const MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function saveUploaded(array $file, string $subdirectory): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Image upload failed.');
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');

        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new RuntimeException('Uploaded file is invalid.');
        }

        $mime = (string) mime_content_type($tmpName);
        $extension = self::MIME_TO_EXTENSION[$mime] ?? null;

        if ($extension === null) {
            throw new RuntimeException('Unsupported image format. Use JPG, PNG, GIF or WEBP.');
        }

        $directory = $this->projectRoot . '/storage/uploads/' . trim($subdirectory, '/');

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create upload directory.');
        }

        $fileName = sprintf('%s.%s', bin2hex(random_bytes(16)), $extension);
        $destination = $directory . '/' . $fileName;

        if (!move_uploaded_file($tmpName, $destination)) {
            throw new RuntimeException('Cannot move uploaded image.');
        }

        return 'storage/uploads/' . trim($subdirectory, '/') . '/' . $fileName;
    }

    public function deleteRelative(?string $relativePath): void
    {
        if ($relativePath === null || $relativePath === '') {
            return;
        }

        $absolutePath = $this->absolutePath($relativePath);

        if (is_file($absolutePath)) {
            @unlink($absolutePath);
        }
    }

    public function absolutePath(string $relativePath): string
    {
        return $this->projectRoot . '/' . ltrim($relativePath, '/');
    }
}
