<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lobby tables of the MultiUniverse module. They live in the lobby database and are run by
 * "php artisan ogamex:universe:install", not by the universes' own migrations.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('lobby_universes', function (Blueprint $table) {
            $table->increments('id');
            $table->string('slug', 20)->unique();
            $table->string('name', 50);
            $table->string('database', 64)->unique();
            $table->string('host')->nullable()->unique();
            $table->boolean('is_open')->default(true);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('lobby_accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('lang', 5)->default('en');
            $table->boolean('is_admin')->default(false);
            $table->timestamps();
        });

        Schema::create('lobby_players', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('account_id');
            $table->unsignedInteger('universe_id');
            $table->unsignedInteger('user_id');
            $table->timestamps();
            $table->unique(['account_id', 'universe_id']);
            $table->unique(['universe_id', 'user_id']);
            $table->foreign('account_id')->references('id')->on('lobby_accounts')->cascadeOnDelete();
            $table->foreign('universe_id')->references('id')->on('lobby_universes')->cascadeOnDelete();
        });

        Schema::create('lobby_login_tokens', function (Blueprint $table) {
            $table->increments('id');
            $table->string('token_hash', 64)->unique();
            $table->unsignedInteger('account_id');
            $table->unsignedInteger('universe_id');
            $table->unsignedInteger('expires_at');
        });

        // Login sessions are shared by all universes, so they live in the lobby.
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        // Queued jobs of every universe; each job carries the universe it belongs to.
        Schema::create('jobs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('lobby_login_tokens');
        Schema::dropIfExists('lobby_players');
        Schema::dropIfExists('lobby_accounts');
        Schema::dropIfExists('lobby_universes');
    }
};
