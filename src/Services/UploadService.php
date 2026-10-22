<?php

namespace App\Services;

use App\Config\Config;
use App\Helpers\Logger;
use RuntimeException;
use Throwable;

final class UploadService
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function giftImage(array $file): string
    {
        return $this->image($file, 'gifts');
    }

    public function image(array $file, string $directory): string
    {
        try {
            if (!in_array($directory, ['gifts', 'branding'], true)) {
                $this->fail('Destination de téléversement invalide.', 'unsupported upload directory', ['directory' => $directory]);
            }
            $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadError !== UPLOAD_ERR_OK) {
                $this->fail('Le téléversement a échoué.', 'PHP upload error', ['upload_error' => $uploadError]);
            }
            $temporaryFile = (string) ($file['tmp_name'] ?? '');
            if ($temporaryFile === '' || !is_file($temporaryFile)) {
                $this->fail('Le téléversement a échoué.', 'temporary upload file is missing');
            }
            $actualSize = filesize($temporaryFile);
            $maxBytes = (int) Config::get('app.upload_max_bytes', 5242880);
            if ($actualSize === false || $actualSize > $maxBytes) {
                Logger::error('Image upload failed: file exceeds configured limit', null, ['size' => $actualSize, 'limit' => $maxBytes]);
                throw new RuntimeException('Image trop volumineuse.');
            }
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($temporaryFile);
            if (!is_string($mime) || !isset(self::TYPES[$mime]) || @getimagesize($temporaryFile) === false) {
                Logger::error('Image upload failed: invalid image MIME or content', null, ['mime' => $mime]);
                throw new RuntimeException('Format d’image invalide. Utilisez JPEG, PNG ou WebP.');
            }

            $uploadDirectory = $this->uploadDirectory($directory);
            if (!is_dir($uploadDirectory) && !@mkdir($uploadDirectory, 0775, true) && !is_dir($uploadDirectory)) {
                $this->fail('Impossible d’enregistrer l’image.', 'destination directory could not be created', ['destination' => $uploadDirectory]);
            }
            if (!is_dir($uploadDirectory)) {
                $this->fail('Impossible d’enregistrer l’image.', 'destination path is not a directory', ['destination' => $uploadDirectory]);
            }
            if (!is_writable($uploadDirectory)) {
                $this->fail('Impossible d’enregistrer l’image.', 'destination directory is not writable', ['destination' => $uploadDirectory]);
            }

            $filename = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
            $target = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
            if (!@move_uploaded_file($temporaryFile, $target)) {
                $this->fail('Impossible d’enregistrer l’image.', 'move_uploaded_file failed', [
                    'destination' => $uploadDirectory,
                    'last_error' => error_get_last()['message'] ?? null,
                ]);
            }
            return 'uploads/' . $directory . '/' . $filename;
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            Logger::error('Image upload failed unexpectedly', $e, ['directory' => $directory]);
            throw new RuntimeException('Impossible d’enregistrer l’image.');
        }
    }

    public function deleteManagedImage(?string $relativePath, string $directory): void
    {
        if (!is_string($relativePath) || !in_array($directory, ['gifts', 'branding'], true)) {
            return;
        }
        $pattern = '#^uploads/' . preg_quote($directory, '#') . '/[a-f0-9]{32}\.(?:jpg|png|webp)$#i';
        if (!preg_match($pattern, $relativePath)) {
            return;
        }
        $root = realpath($this->uploadDirectory($directory));
        $file = realpath($this->projectRoot() . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if ($root === false || $file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) {
            return;
        }
        if (!@unlink($file)) {
            Logger::error('Managed image cleanup failed', null, ['file' => $file]);
        }
    }

    private function uploadDirectory(string $directory): string
    {
        return $this->projectRoot() . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $directory;
    }

    private function projectRoot(): string
    {
        return realpath(BASE_PATH) ?: BASE_PATH;
    }

    private function fail(string $publicMessage, string $technicalMessage, array $context = []): never
    {
        Logger::error('Image upload failed: ' . $technicalMessage, null, $context);
        throw new RuntimeException($publicMessage);
    }
}
