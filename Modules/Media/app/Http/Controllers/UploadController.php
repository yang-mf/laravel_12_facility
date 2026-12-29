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
            'folder' => ['nullable', 'in:products,stores,quick-entries,announcements'],
            'watermark' => ['nullable', 'boolean'],
        ]);

        $file = $request->file('file');
        $folder = (string) $request->input('folder', 'products');
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }
        $normalizedExt = $ext === 'jpeg' ? 'jpg' : $ext;
        $filename = Str::uuid()->toString().'.'.$normalizedExt;
        $relativePath = "{$folder}/".date('Y/m')."/{$filename}";

        $user = $request->user();
        if ($user instanceof Admin && $user->store_id !== null) {
            if (! in_array($folder, ['products', 'stores', 'announcements'], true)) {
                return $this->fail('门店账号无权上传至该目录', 403);
            }
            $storeCheck = Store::query()->find($user->store_id);
            if (! $storeCheck || (int) $storeCheck->status !== 1 || $storeCheck->isExpired()) {
                return $this->fail('门店已停用或已到期，暂停上传图片', 403);
            }
        }

        // 使用 Intervention Image v3 压缩并按门店设置合成右下角水印
        $manager = ImageManager::gd();
        $image = $manager->read($file->getRealPath());
        $image->scaleDown(width: 1440, height: 1440);

        $fontPath = (string) config('app.watermark_font_path', env('WATERMARK_FONT_PATH', ''));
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

        // 按实际后缀编码，避免 PNG 透明底（Logo / 金刚区图标）被压成黑底 JPG
        $encoded = match ($normalizedExt) {
            'png' => $image->toPng(),
            'webp' => $image->toWebp(quality: 86),
            default => $image->toJpeg(quality: 86),
        };
        Storage::disk('public')->put($relativePath, (string) $encoded);

        return $this->ok([
            'path' => $relativePath,
            'url' => $this->resolvePublicUrl($request, $relativePath),
        ], '上传成功');
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:255'],
        ]);

        $path = $data['path'];
        if (str_contains($path, '/storage/')) {
            $path = (string) Str::after($path, '/storage/');
        }
        $path = ltrim($path, '/');
        if ($path === '' || str_contains($path, '..') || ! preg_match('#^(products|stores|quick-entries|announcements)/\d{4}/\d{2}/[a-zA-Z0-9._-]+$#', $path)) {
            return $this->fail('非法文件路径', 422);
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        return $this->ok(null, '图片已删除');
    }

    /**
     * 确保存储 URL 为可直接访问的完整地址：
     * - 若已配置非 localhost 的 APP_URL / OSS 域名，直接使用 Storage::url()
     * - 否则回退到当前请求的协议与域名（兼容反代 X-Forwarded-Proto），避免返回 localhost
     */
    private function resolvePublicUrl(Request $request, string $relativePath): string
    {
        $url = (string) Storage::disk('public')->url($relativePath);
        $isAbsolute = str_starts_with($url, 'http://') || str_starts_with($url, 'https://');
        $pointsToLocal = str_contains($url, '://localhost') || str_contains($url, '://127.0.0.1');
        $requestIsLocal = in_array($request->getHost(), ['localhost', '127.0.0.1'], true);

        if ($isAbsolute && (! $pointsToLocal || $requestIsLocal)) {
            return $url;
        }

        $forwardedProto = strtolower(trim(explode(',', (string) $request->header('X-Forwarded-Proto', ''))[0]));
        $forwardedSsl = strtolower((string) $request->header('X-Forwarded-Ssl', ''));
        $appUrlIsHttps = str_starts_with(strtolower((string) config('app.url', '')), 'https://');
        $isHttps = $forwardedProto === 'https'
            || $forwardedSsl === 'on'
            || $request->isSecure()
            || ($appUrlIsHttps && ! $requestIsLocal)
            || (config('app.env') === 'production' && ! $requestIsLocal);
        $scheme = $isHttps ? 'https' : $request->getScheme();

        return $scheme.'://'.$request->getHttpHost().'/storage/'.ltrim($relativePath, '/');
    }
}
