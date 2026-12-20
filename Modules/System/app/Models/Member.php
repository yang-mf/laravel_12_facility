<?php

declare(strict_types=1);

namespace Modules\System\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Member extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'members';

    protected $fillable = [
        'openid',
        'unionid',
        'nickname',
        'avatar',
        'last_store_id',
        'status',
    ];

    public function boundAdmin(): HasOne
    {
        return $this->hasOne(Admin::class, 'member_id');
    }
}
