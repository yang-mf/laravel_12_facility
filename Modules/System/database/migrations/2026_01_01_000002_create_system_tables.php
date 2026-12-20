<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id')->nullable()->comment('NULL=总后台账号；非空=门店账号');
            $table->string('username', 64)->unique()->comment('登录账号（创建后禁止修改）');
            $table->string('password')->comment('bcrypt 哈希密码');
            $table->string('real_name', 50)->comment('姓名');
            $table->string('phone', 30)->nullable()->comment('手机号');
            $table->string('avatar', 255)->nullable();
            $table->unsignedBigInteger('member_id')->nullable()->comment('绑定的小程序微信用户ID');
            $table->boolean('is_store_owner')->default(false)->comment('是否为店长主账号');
            $table->unsignedBigInteger('role_id')->nullable()->comment('关联角色ID');
            $table->unsignedTinyInteger('status')->default(1)->comment('1=启用 0=禁用');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['store_id', 'status']);
            $table->index('member_id');
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('openid', 64)->unique()->comment('微信 OpenID');
            $table->string('unionid', 64)->nullable();
            $table->string('nickname', 64)->nullable();
            $table->string('avatar', 255)->nullable();
            $table->unsignedBigInteger('last_store_id')->nullable()->comment('最近访问门店ID');
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('system_configs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->json('value');
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_configs');
        Schema::dropIfExists('members');
        Schema::dropIfExists('admins');
    }
};
