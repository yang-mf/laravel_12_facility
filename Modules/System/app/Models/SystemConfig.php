<?php

declare(strict_types=1);

namespace Modules\System\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SystemConfig extends Model
{
    protected $table = 'system_configs';

    protected $fillable = ['key', 'value', 'description'];

    protected $casts = [
        'value' => 'array',
    ];

    public const CACHE_KEY = 'system:config:all';

    public static function defaults(): array
    {
        return [
            'product_audit_enabled' => true,
            'audit_required_on_price_change' => false,
            'add_cart_prompt_text' => '如需购买该设备，请直接联系门店获取最新库存与成交价。',
            'sensitive_keywords' => ['加微信', '私聊', '私下转账', 'WX', 'vx', '闲鱼', '假一赔百', '绝对最低'],
            'quick_reject_reasons' => [
                '实拍图含第三方二维码或引流信息',
                '实拍图模糊或缺少背面/参数图',
                '备注含引导私下联系的敏感词',
                '价格填写明显异常，请核实',
                '型号/成色与实拍图明显不符',
            ],
        ];
    }

    public static function allCached(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $stored = static::query()->pluck('value', 'key')->all();
            return array_merge(static::defaults(), $stored);
        });
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $all = static::allCached();
        return $all[$key] ?? $default;
    }

    public static function putMany(array $pairs): array
    {
        foreach ($pairs as $key => $value) {
            static::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }
        Cache::forget(self::CACHE_KEY);

        return static::allCached();
    }

    public static function detectSensitiveKeywords(string $text): array
    {
        $keywords = static::getValue('sensitive_keywords', []);
        $lower = mb_strtolower($text);
        $hits = [];

        foreach ($keywords as $kw) {
            $kw = trim((string) $kw);
            if ($kw !== '' && str_contains($lower, mb_strtolower($kw))) {
                $hits[] = $kw;
            }
        }

        return array_values(array_unique($hits));
    }
}
