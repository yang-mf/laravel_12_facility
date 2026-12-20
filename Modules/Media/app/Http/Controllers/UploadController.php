<?php

declare(strict_types=1);

namespace Modules\Media\Http\Controllers;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;

class UploadController extends Controller
{
    use ApiResponse;

    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'folder' => ['nullable', 'in:products,stores,quick-entries'],
            'watermark' => ['nullable', 'boolean'],
        ]);

        $file = $request->file('file');
        $folder = $request->input('folder', 'products');
        // 第 31 行：用校验后的安全后缀，不用客户端原始后缀
        $ext = strtolower($file->extension());
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $filename = Str::uuid()->toString().'.'.$ext;
        $relativePath = "{$folder}/".date('Y/m')."/{$filename}";

        // 使用 Intervention Image v3 压缩并按门店设置合成右下角水印
        $manager = ImageManager::gd();
        $image = $manager->read($file->getRealPath());
        $image->scaleDown(width: 1440, height: 1440);

        $user = $request->user();
        $fontPath = (string) env('WATERMARK_FONT_PATH', '');
        if (
            $folder === 'products'
            && $request->boolean('watermark', true)
            && $user instanceof Admin
            && $user->store_id
            && $fontPath !== ''
            && is_file($fontPath)
        ) {
            $store = Store::query()->find($user->store_id);
            if ($store && $store->watermark_enabled && $store->watermark_text !== '') {
                $image->text($store->watermark_text, $image->width() - 24, $image->height() - 24, function ($font) use ($fontPath) {
                    $font->file($fontPath);
                    $font->size(24);
                    $font->color('rgba(255, 255, 255, 0.72)');
                    $font->align('right');
                    $font->valign('bottom');
                });
            }
        }

        $encoded = match ($ext) {
            'png' => $image->toPng(),
            'webp' => $image->toWebp(quality: 86),
            default => $image->toJpeg(quality: 86),
        };
        Storage::disk('public')->put($relativePath, (string) $encoded);

        return $this->ok([
            'path' => $relativePath,
            'url' => Storage::disk('public')->url($relativePath),
        ], '上传成功');
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:255'],
        ]);

        $path = ltrim($data['path'], '/');
        if (str_contains($path, '..')) {
            return $this->fail('非法文件路径', 422);
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        return $this->ok(null, '图片已删除');
    }
}
