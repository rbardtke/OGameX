{{-- BBCode parser for buddy request previews --}}
<script type="text/javascript">
    // With the same tags and limits as BbCodeParserService. The text is
    // escaped first, so only the tags below become HTML.
    window.buddyBBCodeParser = function(text) {
        if (!text) return '';
        var html = String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;')
            .replace(/\[b\](.*?)\[\/b\]/gi, '<strong style="font-weight:bold">$1</strong>')
            .replace(/\[i\](.*?)\[\/i\]/gi, '<em style="font-style:italic">$1</em>')
            .replace(/\[u\](.*?)\[\/u\]/gi, '<span style="text-decoration:underline">$1</span>')
            .replace(/\[s\](.*?)\[\/s\]/gi, '<span style="text-decoration:line-through">$1</span>')
            .replace(/\[sup\](.*?)\[\/sup\]/gi, '<sup>$1</sup>')
            .replace(/\[sub\](.*?)\[\/sub\]/gi, '<sub>$1</sub>')
            .replace(/\[color=([a-zA-Z0-9#]+)\](.*?)\[\/color\]/gi, '<span style="color:$1">$2</span>')
            .replace(/\[size=(\d+)\](.*?)\[\/size\]/gi, '<span style="font-size:$1px">$2</span>')
            .replace(/\[url=(https?:\/\/[^\s\]]+)\](.*?)\[\/url\]/gi, '<a href="$1" target="_blank" rel="noopener noreferrer" style="color:#6f9fc8;text-decoration:underline">$2</a>')
            .replace(/\[url\](https?:\/\/[^\s\[]+)\[\/url\]/gi, '<a href="$1" target="_blank" rel="noopener noreferrer" style="color:#6f9fc8;text-decoration:underline">$1</a>')
            .replace(/\n/g, '<br>');
        return '<div style="color:#fff;padding:5px">' + html + '</div>';
    };
</script>
