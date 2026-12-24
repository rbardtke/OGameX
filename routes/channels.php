<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Private channel for direct messages - user can only listen to their own channel. Without a universe in front it
// is the first universe's channel: player and alliance ids repeat across universes.
Broadcast::channel('chat.user.{userId}', function ($user, $userId) {
    return config('broadcasting.channel_prefix') === '' && (int) $user->id === (int) $userId;
});

// Private channel for alliance messages - user must be a member of the alliance
Broadcast::channel('chat.alliance.{allianceId}', function ($user, $allianceId) {
    return config('broadcasting.channel_prefix') === '' && $user->alliance_id === (int) $allianceId;
});

// The same chat channels with a universe in front, used when the MultiUniverse module runs several
// universes: a player may only listen in the universe of the request.
Broadcast::channel('u.{universe}.chat.user.{userId}', function ($user, $universe, $userId) {
    return config('broadcasting.channel_prefix') === 'u.' . $universe . '.' && (int) $user->id === (int) $userId;
});

Broadcast::channel('u.{universe}.chat.alliance.{allianceId}', function ($user, $universe, $allianceId) {
    return config('broadcasting.channel_prefix') === 'u.' . $universe . '.' && $user->alliance_id === (int) $allianceId;
});
