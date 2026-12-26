<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_tokens') && ! Schema::hasColumn('mcp_tokens', 'server_id')) {
            Schema::table('mcp_tokens', function (Blueprint $table): void {
                $table->unsignedBigInteger('server_id')->nullable()->after('user_id')->index();
            });
        }

        if (Schema::hasTable('mcp_audit_logs') && ! Schema::hasColumn('mcp_audit_logs', 'server_id')) {
            Schema::table('mcp_audit_logs', function (Blueprint $table): void {
                $table->unsignedBigInteger('server_id')->nullable()->after('mcp_token_id')->index();
            });
        }

        if (! Schema::hasTable('mcp_server_settings')) {
            Schema::create('mcp_server_settings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('server_id')->unique();
                $table->boolean('enabled')->default(false);
                $table->boolean('read_only')->default(false);
                $table->unsignedInteger('max_tokens')->default(5);
                $table->json('allowed_scopes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_server_settings');

        if (Schema::hasTable('mcp_audit_logs') && Schema::hasColumn('mcp_audit_logs', 'server_id')) {
            Schema::table('mcp_audit_logs', function (Blueprint $table): void {
                $table->dropIndex(['server_id']);
                $table->dropColumn('server_id');
            });
        }

        if (Schema::hasTable('mcp_tokens') && Schema::hasColumn('mcp_tokens', 'server_id')) {
            Schema::table('mcp_tokens', function (Blueprint $table): void {
                $table->dropIndex(['server_id']);
                $table->dropColumn('server_id');
            });
        }
    }
};
