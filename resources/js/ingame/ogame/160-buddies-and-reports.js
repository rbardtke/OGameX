
function initInviteCodes() {
  $("#buddyinvite .code").click(function () {
    $(this).selectText();
  });
}

function incrementBuddyCount() {
  var buddyCount = parseInt($("#buddyCount").text()) + 1;
  var requestCount = parseInt($("#newRequestCount").text()) - 1;
  updateRequestCount(requestCount);
  updateBuddyCount(buddyCount);
}

function updateRequestCount(count) {
  $("#newRequestCount").html(count);
}

function updateBuddyCount(count) {
  $("#buddyCount").html(count);
}

function reportMessage(id, fromPlayer, toPlayer) {
  $.ajax({
    type: 'POST',
    url: '?page=reportSpam_ajax',
    dataType: 'json',
    data: {
      messageId: id,
      from: fromPlayer,
      to: toPlayer
    },
    success: function (data) {
      fadeBox(data.message, !data.result);
    },
    error: function () {}
  });
}

function reportAllyMessage(id, fromPlayer) {
  $.ajax({
    type: 'POST',
    url: '?page=reportSpam_ajax',
    dataType: 'json',
    data: {
      messageId: id,
      from: fromPlayer
    },
    success: function (data) {
      fadeBox(data.message, !data.result);
    },
    error: function () {}
  });
}

var elem, messageId, senderId;

function reportAllyRoundMessage(_elem, _messageId, _senderId, _question) {
  elem = _elem;
  messageId = _messageId;
  senderId = _senderId;
  errorBoxDecision(LocalizationStrings.attention, _question, LocalizationStrings.yes, LocalizationStrings.no, reportMessageCallback);
}

function reportMessageCallback() {
  elem.hide();
  reportAllyMessage(messageId, senderId);
}

function requestsReady() {
  $(document).on('click', '.acceptRequest', acceptRequest);
  $(document).on('click', '.rejectRequest', rejectRequest);
  $(document).on('click', '.cancelRequest', cancelRequest);
  $(document).on('click', '.reportRequest', reportRequest);
}

function initBuddyRequestForm() {
  $(".overlayDiv .buddyRequest form").unbind('submit').bind('submit', function (e) {
    var $thisObj = $(this);
    e.preventDefault();
    $.post($thisObj.attr('action'), $thisObj.serialize(), "html").done(function (data) {
      document.open();
      document.write(data);
      document.close();
    }).fail(function () {
      var currentlocation = window.location.href;
      window.location = currentlocation.substring(0, currentlocation.indexOf('?')) + '?page=ingame&component=buddies';
    }).always(function () {
      return false;
    });
  });
  $('.buddyRequest').each(function () {
    var $thisObj = $(this);
    var $overlayTitle = $thisObj.parents('.ui-dialog').find('.ui-dialog-title');

    if (!$overlayTitle.find('span.buddyName').length) {
      $overlayTitle.append($(document.createElement('span')).addClass('buddyName').text(' (' + $thisObj.attr('data-title') + ')'));
    }
  });
}
