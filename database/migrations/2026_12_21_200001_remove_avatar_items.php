<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Avatar items (profile pictures) were removed from the item catalogue: OGameX has no avatar feature. Owned avatars
 * would point at items that no longer exist, so they are deleted.
 */
return new class () extends Migration {
    private const array AVATAR_REFS = [
        'dc34fa00ba914ffab0031ac3f165e26f553d7809',
        '003db2a3d693c2d889864b76ad122b274bfd641b',
        '1c497ef926d674f2df9d96cfc58fe12f97cf4025',
        '8d514b69eb04a57495bab0c8f4b80f58294a7b17',
        'fd3b0789b5dca99e9d5b251f8bae0760ce52dea6',
        '83c4e79697a264462e3ca2e8567307e7f1d7954b',
        '2d7de180f3f3d191982294d2f8c1cd7507e90cb4',
        'c70f11e9543100622e3ef3bdcd57099a63f148bf',
        'c54d5a8f36f20373c5bb633a109241290b2e2a7a',
        'ac5bd99552a23733f7b0decac45094d5bfbfedac',
        '99f53568108115acac2d7f7425ee2ad76a6206b8',
    ];

    public function up(): void
    {
        DB::table('user_items')->whereIn('item_ref', self::AVATAR_REFS)->delete();
    }

    public function down(): void
    {
        // The deleted avatars cannot be restored.
    }
};
