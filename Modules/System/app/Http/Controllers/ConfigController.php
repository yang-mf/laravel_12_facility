<?php

declare(strict_types=1);

namespace Modules\System\Http\Controllers;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\System\Models\SystemConfig;

class ConfigController extends Controller
{
    use ApiResponse;

    public function show(): JsonResponse
    {
        return $this->ok(SystemConfig::allCached());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_audit_enabled' => ['sometimes', 'boolean'],
            'audit_required_on_price_change' => ['sometimes', 'boolean'],
            'add_cart_prompt_text' => ['sometimes', 'string', 'max:200'],
            'sensitive_keywords' => ['sometimes', 'array'],
            'sensitive_keywords.*' => ['string', 'max:50'],
            'quick_reject_reasons' => ['sometimes', 'array'],
            'quick_reject_reasons.*' => ['string', 'max:120'],
        ]);

        if (isset($data['sensitive_keywords'])) {
            $data['sensitive_keywords'] = array_values(array_unique(array_filter(
                array_map(fn ($v) => trim((string) $v), $data['sensitive_keywords'])
            )));
        }

        if (isset($data['quick_reject_reasons'])) {
            $data['quick_reject_reasons'] = array_values(array_unique(array_filter(
                array_map(fn ($v) => trim((string) $v), $data['quick_reject_reasons'])
            )));
        }

        return $this->ok(SystemConfig::putMany($data), '系统配置已保存');
    }
}
