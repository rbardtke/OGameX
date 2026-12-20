<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Messages marked as favourite (the star in a message's footer): listed in the Favourites tab and kept when old
     * messages are deleted.
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->boolean('favourite')->default(false)->after('viewed');
            $table->index(['user_id', 'favourite']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'favourite']);
            $table->dropColumn('favourite');
        });
    }
};
