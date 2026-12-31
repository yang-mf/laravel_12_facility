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
use Symfony\Component\HttpFoundation\Response;

class UploadController extends Controller
{
    use ApiResponse;

    private const SAFE_PATH_PATTERN = '#^(products|stores|quick-entries|announcements)/\d{4}/\d{2}/[a-zA-Z0-9._-]+$#';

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

    /**
     * 公开只读图片输出兜底（仅允许访问白名单目录内的安全文件名）
     */
    public function serve(string $path): Response
    {
        $cleanPath = ltrim(rawurldecode($path), '/');
        if (
            $cleanPath === ''
            || str_contains($cleanPath, '..')
            || str_contains($cleanPath, '\\')
            || ! preg_match(self::SAFE_PATH_PATTERN, $cleanPath)
        ) {
            abort(404);
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($cleanPath)) {
            abort(404);
        }

        $fullPath = $disk->path($cleanPath);
        $ext = strtolower(pathinfo($cleanPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/jpeg',
        };

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:255'],
        ]);

        $path = $data['path'];
        if (str_contains($path, '/api/media/file/')) {
            $path = (string) Str::after($path, '/api/media/file/');
        } elseif (str_contains($path, '/storage/')) {
            $path = (string) Str::after($path, '/storage/');
        }
        $path = ltrim((string) strtok($path, '?#'), '/');
        if ($path === '' || str_contains($path, '..') || ! preg_match(self::SAFE_PATH_PATTERN, $path)) {
            return $this->fail('非法文件路径', 422);
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        return $this->ok(null, '图片已删除');
    }

    /**
     * 确保存储 URL 为可直接访问的完整地址：
     * - 兼容反代 X-Forwarded-Proto 与生产环境强制 HTTPS，避免混合内容拦截
     * - 兼容 APP_URL 误配为 localhost / http:// 时自动修正为当前真实域名与 https://
     */
    private function resolvePublicUrl(Request $request, string $relativePath): string
    {
        $forwardedProto = strtolower(trim(explode(',', (string) $request->header('X-Forwarded-Proto', ''))[0]));
        $forwardedSsl = strtolower((string) $request->header('X-Forwarded-Ssl', ''));
        $appUrlIsHttps = str_starts_with(strtolower((string) config('app.url', '')), 'https://');
        $requestIsLocal = in_array($request->getHost(), ['localhost', '127.0.0.1'], true);
        $isHttps = $forwardedProto === 'https'
            || $forwardedSsl === 'on'
            || $request->isSecure()
            || ($appUrlIsHttps && ! $requestIsLocal)
            || (config('app.env') === 'production' && ! $requestIsLocal);

        $url = (string) Storage::disk('public')->url($relativePath);
        $isAbsolute = str_starts_with($url, 'http://') || str_starts_with($url, 'https://');
        $pointsToLocal = str_contains($url, '://localhost') || str_contains($url, '://127.0.0.1');

        if ($isAbsolute && (! $pointsToLocal || $requestIsLocal)) {
            if ($isHttps && str_starts_with($url, 'http://') && ! $pointsToLocal) {
                return 'https://'.substr($url, 7);
            }

            return $url;
        }

        $scheme = $isHttps ? 'https' : $request->getScheme();

        return $scheme.'://'.$request->getHttpHost().'/storage/'.ltrim($relativePath, '/');
    }
}
