<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mcp_tokens')) {
            Schema::create('mcp_tokens', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);
                $table->string('token_prefix', 24)->index();
                $table->string('token_hash', 64)->unique();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->json('scopes');
                $table->json('allowed_ips')->nullable();
                $table->unsignedInteger('rate_limit_per_minute')->default(60);
                $table->boolean('read_only')->default(false);
                $table->boolean('enabled')->default(true);
                $table->timestamp('last_used_at')->nullable();
                $table->string('last_used_ip', 45)->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mcp_audit_logs')) {
            Schema::create('mcp_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('mcp_token_id')->nullable()->index();
                $table->string('token_name', 120)->nullable();
                $table->string('method', 64)->index();
                $table->string('tool_name', 100)->nullable()->index();
                $table->string('status', 20)->index();
                $table->string('ip_address', 45)->nullable();
                $table->unsignedInteger('duration_ms')->default(0);
                $table->string('summary', 500)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_audit_logs');
        Schema::dropIfExists('mcp_tokens');
    }
};
