{{-- The "share message" dialog of a report, as live: the shared report's preview, the recipients ("all players" for
     every alliance member, and any player typed in by name) with the send button, and a comment in the game's BBCode
     editor. --}}
@php
    /** @var int $messageId */
    /** @var \OGame\GameMessages\Abstracts\GameMessage $preview */
    /** @var bool $inAlliance */
    /** @var int $maxLength */
@endphp
<div id="sharereport" class="shareReport-{{ $messageId }}" style="width: 700px; padding: 10px;">
    <div class="miniHeading">{{ __('t_ingame.messages.share_preview') }}</div>
    <div class="messageDetails">
        <ul class="tab_inner">
            <li class="msg" data-msg-id="{{ $messageId }}">
                <div class="msg_status"></div>
                <div class="msg_head">
                    @if ($preview->hasHtmlSubject())
                        <span class="msg_title blue_txt">{!! $preview->getSubject() !!}</span>
                    @else
                        <span class="msg_title blue_txt">{{ $preview->getSubject() }}</span>
                    @endif
                    <span class="fright"><span class="msg_date fright">{{ $preview->getDateFormatted() }}</span></span>
                    <br>
                    <span class="msg_sender_label">{{ __('t_ingame.messages.from') }}:</span>
                    <span class="msg_sender">{{ $preview->getFrom() }}</span>
                </div>
                <span class="msg_content">{!! $preview->getBody() !!}</span>
                <message-footer class="msg_actions">
                    <message-footer-actions>{!! $preview->getFooterActions() !!}</message-footer-actions>
                    <message-footer-details>{!! $preview->getFooterDetails() !!}</message-footer-details>
                </message-footer>
            </li>
        </ul>
    </div>
        {{-- The recipient field as live: one grey line with the chips and a small handle; the list opens on the page,
             above the dialog. --}}
        <style>
            body > .select2-container--open { z-index: 100000; }
            body > .select2-container--open .select2-dropdown,
            body > .select2-container--open .select2-results__option { color: #000; background-color: #b3c3cb; }
            body > .select2-container--open .select2-results__option--highlighted { background-color: #6f9fc8; color: #fff; }
            #sharereport .select2-selection--multiple { background-color: #b3c3cb; min-height: 26px; }
            #sharereport .select2-selection__rendered { display: flex; flex-wrap: wrap; align-items: center; }
            #sharereport .select2-search--inline { width: auto !important; }
        </style>
        <form id="newSharedReportForm-{{ $messageId }}" onsubmit="return false;">
            <div class="shareMessageContainer">
                <span>{{ __('t_ingame.messages.to') }}:</span>
                <div class="selectHolder">
                    <select multiple class="js_share_recipients" style="width: 310px;">
                        @if ($inAlliance)
                            <option value="all" selected>{{ __('t_ingame.messages.all_players') }}</option>
                        @endif
                    </select>
                </div>
                <button type="button" class="btn_blue js_share_send">{{ __('t_ingame.messages.share_send') }}</button>
            </div>
            <div class="editor_wrap">
                <textarea name="text" id="shareMessageContent-{{ $messageId }}" class="share_msg_textarea"></textarea>
            </div>
        </form>
        <script type="text/javascript">
            (function () {
                var $box = $('.shareReport-{{ $messageId }}');
                var $recipients = $box.find('.js_share_recipients');
                // "all players" or any player's name, typed in.
                $recipients.select2({tags: true});
                initBBCodeEditor(locaKeys, itemNames, false, '#shareMessageContent-{{ $messageId }}', {{ $maxLength }}, true);
                $box.on('click', '.js_share_send', function (e) {
                    e.preventDefault();
                    var $button = $(this);
                    $button.prop('disabled', true);
                    $.ajax({
                        type: 'POST',
                        url: '{{ route('messages.share') }}',
                        dataType: 'json',
                        data: {
                            messageId: {{ $messageId }},
                            recipients: $recipients.val() || [],
                            text: $('#shareMessageContent-{{ $messageId }}').val(),
                            _token: '{{ csrf_token() }}'
                        },
                        success: function (data) {
                            fadeBox(data.message, data.error);
                            if (!data.error) {
                                $box.closest('.overlayDiv').dialog('close');
                            }
                        },
                        error: function () {
                            fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
                        },
                        complete: function () {
                            $button.prop('disabled', false);
                        }
                    });
                });
            })();
        </script>
</div>
