{{-- The "share message" dialog of a report: the buddies and alliance members it can go to, and a comment. --}}
@php
    /** @var int $messageId */
    /** @var array{buddies: array<int, string>, alliance: array<int, string>} $recipients */
    /** @var int $maxLength */
@endphp
<div id="sharereport" class="shareReport-{{ $messageId }}" style="width: 340px; padding: 10px;">
    @if ($recipients['buddies'] === [] && $recipients['alliance'] === [])
        <p>{{ __('t_ingame.messages.share_nobody') }}</p>
    @else
        <textarea id="shareMessageContent-{{ $messageId }}" maxlength="{{ $maxLength }}" rows="5" style="width: 330px;"></textarea>
        <div class="shareMessageContainer">
            <span>{{ __('t_ingame.messages.to') }}:</span>
            <div class="selectHolder shareRecipients" style="max-height: 180px; overflow-y: auto; padding: 4px; border: 1px solid #1d2731;">
                @if ($recipients['alliance'] !== [])
                    <div style="font-weight: bold; margin: 2px 0;">{{ __('t_ingame.messages.share_alliance') }}</div>
                    <label style="display: block;"><input type="checkbox" class="js_share_recipient js_share_alliance" value="alliance"> {{ __('t_ingame.messages.share_all_members') }}</label>
                    @foreach ($recipients['alliance'] as $userId => $name)
                        <label style="display: block;"><input type="checkbox" class="js_share_recipient js_share_member" value="{{ $userId }}"> {{ $name }}</label>
                    @endforeach
                @endif
                @if ($recipients['buddies'] !== [])
                    <div style="font-weight: bold; margin: 6px 0 2px;">{{ __('t_ingame.messages.share_buddies') }}</div>
                    @foreach ($recipients['buddies'] as $userId => $name)
                        <label style="display: block;"><input type="checkbox" class="js_share_recipient" value="{{ $userId }}"> {{ $name }}</label>
                    @endforeach
                @endif
            </div>
            <button type="button" class="btn_blue js_share_send">{{ __('t_ingame.messages.send') }}</button>
        </div>
        <script type="text/javascript">
            (function () {
                var $box = $('.shareReport-{{ $messageId }}');
                // "All members" covers every alliance member.
                $box.on('change', '.js_share_alliance', function () {
                    $box.find('.js_share_member').prop('checked', this.checked).prop('disabled', this.checked);
                });
                $box.on('click', '.js_share_send', function (e) {
                    e.preventDefault();
                    var $button = $(this);
                    var recipients = $box.find('.js_share_recipient:checked:not(:disabled)').map(function () {
                        return this.value;
                    }).get();
                    $button.prop('disabled', true);
                    $.ajax({
                        type: 'POST',
                        url: '{{ route('messages.share') }}',
                        dataType: 'json',
                        data: {
                            messageId: {{ $messageId }},
                            recipients: recipients,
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
    @endif
</div>
