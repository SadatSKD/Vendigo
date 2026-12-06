<?php

namespace App\Services;

use Cloudinary\Cloudinary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The single place that uploads and removes Vendigo images. New image types can
 * use another folder without adding Cloudinary code to their controllers.
 */
class CloudinaryImageService
{
    public function isConfigured(): bool
    {
        $settings = config('services.cloudinary');

        return filled($settings['cloud_name'] ?? null)
            && filled($settings['api_key'] ?? null)
            && filled($settings['api_secret'] ?? null);
    }

    /** @return array{public_id: string, url: string} */
    public function upload(UploadedFile $file, string $folder): array
    {
        $result = $this->client()->uploadApi()->upload($file->getRealPath(), [
            'folder' => 'vendigo/'.$folder,
            'resource_type' => 'image',
            'overwrite' => false,
        ]);

        if (empty($result['public_id']) || empty($result['secure_url'])) {
            throw new RuntimeException('Cloudinary did not return an image reference.');
        }

        return ['public_id' => $result['public_id'], 'url' => $result['secure_url']];
    }

    public function delete(?string $publicId): void
    {
        if ($publicId) {
            $this->client()->uploadApi()->destroy($publicId, ['resource_type' => 'image', 'invalidate' => true]);
        }
    }

    public function replace(Model $model, UploadedFile $file, string $folder): void
    {
        $oldPublicId = $model->image_public_id;
        $image = $this->upload($file, $folder);

        try {
            $model->forceFill([
                'image_public_id' => $image['public_id'],
                'image_url' => $image['url'],
            ])->save();
        } catch (Throwable $exception) {
            // The database still points at the old image, so remove the unused new upload.
            $this->deleteQuietly($image['public_id']);
            throw $exception;
        }

        $this->deleteQuietly($oldPublicId);
    }

    public function remove(Model $model): void
    {
        $oldPublicId = $model->image_public_id;
        $model->forceFill(['image_public_id' => null, 'image_url' => null])->save();
        $this->deleteQuietly($oldPublicId);
    }

    public function deleteQuietly(?string $publicId): void
    {
        if (! $publicId) {
            return;
        }

        try {
            $this->delete($publicId);
        } catch (Throwable $exception) {
            // A failed remote cleanup must not undo an otherwise successful record change.
            Log::warning('Cloudinary image cleanup failed.', ['public_id' => $publicId, 'exception' => $exception::class]);
        }
    }

    private function client(): Cloudinary
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Cloudinary image storage is not configured.');
        }

        return new Cloudinary([
            'cloud' => config('services.cloudinary'),
            'url' => ['secure' => true],
        ]);
    }
}
