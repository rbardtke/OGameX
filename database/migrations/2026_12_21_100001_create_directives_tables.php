<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Directives (live's guided tasks): per player and task, which of its missions are done and when its rewards
        // were collected; per player and directive, when its completion reward was claimed.
        Schema::create('user_directive_tasks', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('task_id');
            $table->json('done_actions')->nullable();
            $table->unsignedInteger('collected_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'task_id']);
        });
        Schema::create('user_directive_chapters', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('chapter_id');
            $table->unsignedInteger('collected_at');
            $table->timestamps();
            $table->unique(['user_id', 'chapter_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('directive_tracked_task_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('directive_tracked_task_id');
        });
        Schema::dropIfExists('user_directive_chapters');
        Schema::dropIfExists('user_directive_tasks');
    }
};
