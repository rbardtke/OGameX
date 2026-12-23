/**
 * Connection to the chat server (Laravel Reverb) through Laravel Echo.
 *
 * The page layout sets the variables reverbAppKey, reverbHost, reverbPort and
 * reverbScheme after this bundle has loaded, so the connection is only created
 * when the chat starts (ogame.chat.initConnection). Without a host the chat
 * server is reached through the game's own address (the web server passes /app
 * on to Reverb).
 */
var chatEcho = null;

/** The connection, created on the first call; null when the universe has no chat server. */
function getChatEcho() {
    if (chatEcho || typeof reverbAppKey === 'undefined' || !reverbAppKey || typeof Echo === 'undefined') {
        return chatEcho;
    }

    var tls = reverbHost ? reverbScheme === 'https' : window.location.protocol === 'https:';
    var port = reverbHost ? reverbPort : window.location.port || (tls ? 443 : 80);
    // Newer versions of the library export a module object with the class as its default.
    var EchoClass = Echo.default || Echo;

    chatEcho = new EchoClass({
        broadcaster: 'reverb',
        // Event names are relative to the namespace of the game's event classes.
        namespace: 'OGame.Events',
        key: reverbAppKey,
        wsHost: reverbHost || window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: tls,
        enabledTransports: ['ws', 'wss'],
    });

    return chatEcho;
}
