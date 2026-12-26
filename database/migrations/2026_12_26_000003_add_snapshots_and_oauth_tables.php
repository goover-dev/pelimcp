<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mcp_file_snapshots')) {
            Schema::create('mcp_file_snapshots', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('server_id')->index();
                $table->unsignedBigInteger('mcp_token_id')->nullable()->index();
                $table->string('token_name', 120)->nullable();
                $table->string('file_path', 500);
                $table->longText('previous_content');
                $table->unsignedInteger('previous_bytes')->default(0);
                $table->unsignedInteger('new_bytes')->default(0);
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (! Schema::hasTable('mcp_oauth_clients')) {
            Schema::create('mcp_oauth_clients', function (Blueprint $table): void {
                $table->id();
                $table->string('client_id', 80)->unique();
                $table->string('client_name', 160);
                $table->json('redirect_uris');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mcp_oauth_codes')) {
            Schema::create('mcp_oauth_codes', function (Blueprint $table): void {
                $table->id();
                $table->string('code_hash', 64)->unique();
                $table->string('client_id', 80)->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('server_id')->nullable()->index();
                $table->json('scopes');
                $table->string('code_challenge', 128);
                $table->string('code_challenge_method', 16)->default('S256');
                $table->string('redirect_uri', 500);
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_oauth_codes');
        Schema::dropIfExists('mcp_oauth_clients');
        Schema::dropIfExists('mcp_file_snapshots');
    }
};
