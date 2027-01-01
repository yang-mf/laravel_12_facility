<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Validation\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * 将校验错误、HTTP 异常、权限码等统一转换为通俗易懂且提示下一步操作的中文文案
 */
class FriendlyError
{
    public const FIELD_LABELS = [
        'username' => '登录账号',
        'password' => '登录密码',
        'old_password' => '原密码',
        'new_password' => '新密码',
        'real_name' => '姓名',
        'phone' => '联系电话',
        'scope' => '账号类型',
        'code' => '编码',
        'name' => '名称',
        'logo' => '店铺门头图',
        'contact_name' => '联系人',
        'contact_phone' => '联系电话',
        'contact_wechat' => '联系微信',
        'province' => '省份',
        'city' => '城市',
        'district' => '区县',
        'address' => '详细地址',
        'latitude' => '地图纬度',
        'longitude' => '地图经度',
        'business_hours' => '营业时间',
        'watermark_enabled' => '图片水印开关',
        'watermark_text' => '水印文字',
        'skip_audit' => '免审设置',
        'is_permanent' => '长期有效设置',
        'valid_days' => '有效天数',
        'days' => '延期天数',
        'expires_at' => '到期时间',
        'mode' => '调整方式',
        'owner_username' => '店长账号',
        'owner_password' => '店长密码',
        'owner_real_name' => '店长姓名',
        'role_id' => '员工角色',
        'status' => '状态',
        'imei' => '手机串号（IMEI）',
        'title' => '标题',
        'content' => '内容',
        'category_id' => '分类',
        'category_l1_id' => '一级品类',
        'category_l2_id' => '二级品牌',
        'category_l3_id' => '三级型号',
        'parent_id' => '上级分类',
        'device_type' => '设备类型',
        'condition_grade_id' => '成色',
        'price_peer' => '同行价',
        'cost_price' => '成本价',
        'sold_price' => '成交售价',
        'stocked_at' => '入库时间',
        'images' => '商品实拍图',
        'image' => '图片',
        'file' => '图片文件',
        'folder' => '上传分类',
        'path' => '图片地址',
        'attribute_values' => '规格参数',
        'custom_attrs' => '自定义参数',
        'remark' => '备注',
        'reason' => '原因说明',
        'ids' => '所选商品',
        'permissions' => '权限选项',
        'description' => '说明',
        'input_type' => '填写方式',
        'unit' => '单位',
        'sort' => '排序值',
        'label' => '选项名称',
        'options' => '选项列表',
        'badge_color' => '标签颜色',
        'accent_bg' => '背景颜色',
        'filter_payload' => '筛选条件',
        'start_at' => '开始时间',
        'end_at' => '结束时间',
        'is_pinned' => '置顶设置',
        'store_id' => '所属门店',
        'product_id' => '商品',
        'event_type' => '操作类型',
        'add_cart_prompt_text' => '加购提示文案',
        'sensitive_keywords' => '敏感词',
        'quick_reject_reasons' => '常用驳回原因',
        'product_audit_enabled' => '商品审核开关',
        'audit_required_on_price_change' => '改价重审开关',
    ];

    public const PERMISSION_LABELS = [
        'dashboard:view' => '查看总后台数据',
        'product:audit' => '审核商品',
        'product:supervise' => '监管全平台商品',
        'catalog:manage' => '管理分类和属性',
        'store:manage' => '管理门店和账号',
        'rbac:manage' => '管理角色和权限',
        'config:manage' => '修改系统设置',
        'notice:platform' => '管理平台公告',
        'product:create' => '录入商品',
        'product:edit' => '编辑商品',
        'product:submit' => '提交审核商品',
        'product:price' => '修改同行价',
        'product:cost' => '录入和查看成本价',
        'product:sold' => '标记已售',
        'product:off_shelf' => '下架商品',
        'stats:store' => '查看本店数据看板',
        'stats:finance' => '查看成本与利润统计',
        'notice:manage' => '管理本店公告',
        'staff:manage' => '管理员工和店铺设置',
    ];

    public static function permissionLabel(string $code): string
    {
        return self::PERMISSION_LABELS[$code] ?? '相关功能';
    }

    public static function fieldLabel(string $field): string
    {
        $clean = preg_replace('/\.\d+$/', '', $field) ?? $field;
        if (isset(self::FIELD_LABELS[$clean])) {
            return self::FIELD_LABELS[$clean];
        }
        $underscore = str_replace(' ', '_', strtolower($field));
        if (isset(self::FIELD_LABELS[$underscore])) {
            return self::FIELD_LABELS[$underscore];
        }

        return '当前内容';
    }

    public static function containsChinese(string $text): bool
    {
        return preg_match('/[\x{4e00}-\x{9fa5}]/u', $text) === 1;
    }

    public static function fromValidator(Validator $validator): string
    {
        $errors = $validator->errors();
        $firstField = (string) ($errors->keys()[0] ?? '');
        $firstMsg = trim((string) $errors->first());

        if ($firstMsg === '') {
            return '填写的内容不符合要求，请检查标红或刚填写的选项后再试';
        }

        // 已经是中文提示的直接返回
        if (self::containsChinese($firstMsg)) {
            return $firstMsg;
        }

        return self::translateEnglishValidation($firstMsg, $firstField);
    }

    public static function translateEnglishValidation(string $msg, string $field = ''): string
    {
        $label = $field !== '' ? self::fieldLabel($field) : '当前内容';

        if (preg_match('/^The (.+?) field is required when (.+)\.$/i', $msg, $m)) {
            return '请先填写'.self::fieldLabel($m[1]).'，再保存提交';
        }
        if (preg_match('/^The (.+?) field is required\.$/i', $msg, $m)) {
            return '请先填写或选择'.self::fieldLabel($m[1]);
        }
        if (preg_match('/^The (.+?) has already been taken\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1]).'已经被使用了，请换一个再试';
        }
        if (preg_match('/^The selected (.+?) is invalid\.$/i', $msg, $m)) {
            return '选择的'.self::fieldLabel($m[1]).'不存在或已失效，请刷新页面后重新选择';
        }
        if (preg_match('/^The (.+?) field must be an image\.$/i', $msg, $m)) {
            return '请上传图片文件（支持 JPG、PNG、WebP），不要上传视频或文档';
        }
        if (preg_match('/^The (.+?) field must be a file of type: (.+)\.$/i', $msg, $m)) {
            return '图片格式不支持，请换成 JPG、PNG 或 WebP 格式的照片后再上传';
        }
        if (preg_match('/^The (.+?) field must not be greater than (\d+) kilobytes\.$/i', $msg, $m)) {
            $mb = max(1, (int) round(((int) $m[2]) / 1024));
            return self::fieldLabel($m[1])."太大了，请压缩到 {$mb}MB 以内后再上传";
        }
        if (preg_match('/^The (.+?) field must be at least (\d+) characters\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1])."太短了，至少需要填写 {$m[2]} 个字符";
        }
        if (preg_match('/^The (.+?) field must not be greater than (\d+) characters\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1])."太长了，最多只能填写 {$m[2]} 个字符";
        }
        if (preg_match('/^The (.+?) field must have at least (\d+) items\.$/i', $msg, $m)) {
            return "请至少选择或上传 {$m[2]} 项".self::fieldLabel($m[1]);
        }
        if (preg_match('/^The (.+?) field must not have more than (\d+) items\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1])."最多只能有 {$m[2]} 项，请删减后再提交";
        }
        if (preg_match('/^The (.+?) field must be at least (-?\d+(?:\.\d+)?)\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1])."不能小于 {$m[2]}，请重新填写";
        }
        if (preg_match('/^The (.+?) field must not be greater than (-?\d+(?:\.\d+)?)\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1])."不能大于 {$m[2]}，请检查数字是否正确";
        }
        if (preg_match('/^The (.+?) field must be between (-?\d+(?:\.\d+)?) and (-?\d+(?:\.\d+)?)\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1])."需要在 {$m[2]} 到 {$m[3]} 之间，请重新填写";
        }
        if (preg_match('/^The (.+?) field must have (\d+) decimal places|decimal/i', $msg)) {
            return "{$label}最多只能保留两位小数（如 3299.50），请修改后再试";
        }
        if (preg_match('/^The (.+?) field must be a number|numeric/i', $msg)) {
            return "{$label}请填写有效的数字（如 100 或 99.50）";
        }
        if (preg_match('/^The (.+?) field must be an integer\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1]).'请填写整数，不要带小数点';
        }
        if (preg_match('/^The (.+?) field must be a valid date\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1]).'格式不对，请重新点击选择日期';
        }
        if (preg_match('/^The (.+?) field format is invalid\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1]).'格式不符合要求，请按输入框提示重新填写';
        }
        if (preg_match('/^The (.+?) field must be true or false\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1]).'选项异常，请刷新页面后重试';
        }
        if (preg_match('/^The (.+?) field must be an array\.$/i', $msg, $m)) {
            return self::fieldLabel($m[1]).'格式不对，请刷新页面后重新操作';
        }
        if (preg_match('/^The (.+?) field must be a string\.$/i', $msg, $m)) {
            return '请正确填写'.self::fieldLabel($m[1]);
        }

        return "{$label}填写不符合要求，请检查修改后再试";
    }

    public static function forStatus(int $status, string $rawMessage = ''): string
    {
        $trimmed = trim($rawMessage);
        if ($trimmed !== '' && self::containsChinese($trimmed)) {
            return $trimmed;
        }

        return match ($status) {
            400 => '提交的内容有误，请检查填写信息后再试',
            401 => '您还没有登录，或登录已过期，请重新登录账号',
            403 => '您当前的账号没有权限做这个操作，如需开通请联系店长或平台管理员',
            404 => '找不到要查看的内容，可能已被删除或地址有误，请返回刷新重试',
            405 => '当前操作方式暂不支持，请刷新页面后再试',
            408 => '操作等待超时了，请检查网络后再试一次',
            413 => '上传的图片太大了，请压缩或换一张小一点的照片再传（不超过 6MB）',
            419 => '页面停留太久已失效，请刷新页面后重新操作',
            422 => '填写的内容不符合要求，请检查后再提交',
            429 => '操作太频繁了，请稍等几秒钟再试',
            500 => '服务器开了点小差，请稍后再试；如果一直这样请联系管理员',
            502, 503, 504 => '系统暂时繁忙或正在维护，请稍等片刻后刷新重试',
            default => '操作没有成功，请稍后再试；如果一直这样请联系管理员',
        };
    }

    public static function fromHttpException(HttpException $e): string
    {
        return self::forStatus($e->getStatusCode(), $e->getMessage());
    }
}
