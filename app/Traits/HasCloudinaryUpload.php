<?php

namespace App\Traits;

use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

trait HasCloudinaryUpload
{
    private function cloudinary(): Cloudinary
    {
        return new Cloudinary(config('cloudinary.cloud_url'));
    }

    /**
     * Upload gambar ke Cloudinary dan kembalikan URL aman (https).
     */
    public function uploadImage(UploadedFile $file, string $folder = 'laravel-api'): string
    {
        $result = $this->cloudinary()->uploadApi()->upload($file->getRealPath(), [
            'folder' => $folder,
            'resource_type' => 'image',
        ]);

        return $result['secure_url'];
    }

    /**
     * Hapus gambar di Cloudinary berdasarkan URL yang tersimpan di database.
     * Gagal menghapus tidak boleh menggagalkan request (hanya dicatat di log).
     */
    public function deleteImage(?string $imageUrl): void
    {
        if (! $imageUrl) {
            return;
        }

        $path = parse_url($imageUrl, PHP_URL_PATH);

        if (! $path || ! preg_match('#/upload/(?:v\d+/)?(.+)\.[a-zA-Z0-9]+$#', $path, $matches)) {
            return;
        }

        try {
            $this->cloudinary()->uploadApi()->destroy($matches[1], ['invalidate' => true]);
        } catch (Throwable $e) {
            Log::warning('Gagal menghapus gambar Cloudinary', ['url' => $imageUrl, 'error' => $e->getMessage()]);
        }
    }
}
