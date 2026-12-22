function initNotesForm() {
  $('select').ogameDropDown();
  $("#createNote .text").trigger("keyup");

  if ($('#popupContent').length) {
    initNotes();
  }
}

function initNotes() {
  $('select').ogameDropDown();

  function formHasChanges(form) {
    var hasChanges = false;
    $(form).find(':input').each(function () {
      if (typeof $(this).data('value') != 'undefined') {
        if ($(this).data('value') != $(this).val()) {
          hasChanges = true;
        }
      }
    });
    return hasChanges;
  }

  var $overlayDiv = $('.overlayDiv.notices');
  $overlayDiv.find('.openOverlay').unbind('click').bind('click', function () {
    var overlayClass = $(this).attr('data-overlay-class');
    var options = {
      title: $(this).attr('data-title'),
      close: function () {
        var $thisObj = $('.' + overlayClass);

        if (formHasChanges($thisObj.find('form'))) {
          errorBoxDecision(LocalizationStrings.question, locaNotes.changesNotSaved + "<br/><br/>" + locaNotes.questionSaveChanges, LocalizationStrings.yes, LocalizationStrings.no, function () {
            $thisObj.find('form').trigger('submit');
            $thisObj.remove();
          }, function () {
            $thisObj.remove();
          }, true);
        } else {
          $thisObj.remove();
        }
      },
      'class': overlayClass
    };
    openOverlay($(this).attr('href'), options);

    if (overlayClass.indexOf('newNote-') === 0) {
      var number = parseInt(overlayClass.replace(/^newNote-/, '')) + 1;
      $(this).attr('data-overlay-class', 'newNote-' + number);
    }

    return false;
  });
  $(document).undelegate('#noteList form', 'submit').delegate('#noteList form', 'submit', function () {
    $.post($('#noteList').attr('rel'), $(this).serialize(), function (data) {
      $overlayDiv.html(data);
    });
  }).undelegate('#createNote form [type=submit]', 'click').delegate('#createNote form [type=submit]', 'click', function (e) {
    e.preventDefault();
    $(this).parents('form').submit();
  }).undelegate('#createNote form', 'submit').delegate('#createNote form', 'submit', function (e) {
    e.preventDefault();
    var $thisObj = $(this);
    $.ajax({
      url: $(this).attr('rel'),
      type: "post",
      data: $thisObj.serialize(),
      dataType: "json",
      error: function () {
        fadeBox(LocalizationStrings.error, true);
      },
      success: function (data) {
        if (data.error != null) {
          fadeBox(data.error, true);
        } else {
          if ($('#popupContent').length) {
            $(window).unbind("beforeunload.checkChanges");
            location.href = $thisObj.attr('rel') + "&popup=1";
          } else {
            if ($thisObj.parents('.overlayDiv').is(':visible')) {
              $thisObj.parents('.overlayDiv').dialog('option', 'close', function () {
                $(this).remove();
              }).dialog('close');
            }

            if (data.success != null) {
              fadeBox(data.success, false);
            }

            $overlayDiv.load($overlayDiv.find('#noteList').attr('rel'));
          }
        }
      }
    });
    return false;
  }).undelegate('#createNote .textBox', 'keyup touchstart change').delegate('#createNote .textBox', 'keyup touchstart change', function () {
    var sum = $(this).val().length;
    var max = $(this).attr('data-max-length');

    if (sum > max) {
      var range = $(this).getSelection();
      $(this).val($(this).val().substr(0, max));
      sum = max;
      $(this).setSelection(range);
    }

    $(this).parents("form").find(".cntChars").text(sum);
  });
  $(window).unbind("beforeunload.checkChanges").bind("beforeunload.checkChanges", function () {
    var hasChanges = false;
    $('#createNote form').each(function () {
      if (formHasChanges(this)) {
        hasChanges = true;
      }
    });

    if (hasChanges) {
      return locaNotes.changesNotSaved;
    }
  });
}
function getAjaxEventbox() {
  if (typeof ajaxEventboxURI === 'undefined') {
    return;
  }

  $.get(ajaxEventboxURI, reloadEventbox, "text");
}

let reloadEventBoxTimer = null;

function reloadEventbox(data) {
  var evalData;

  if (typeof data === 'string') {
    evalData = $.parseJSON(data);
  } else {
    evalData = data;
  }

  var type = typeof evalData["eventText"];
  var actionSum = parseInt(evalData["friendly"]) + parseInt(evalData["neutral"]) + parseInt(evalData["hostile"]);

  if (actionSum > 0) {
    var $eventList;
    var $eventDetails = $('<p class="event_list">');

    if ($('body').attr('id') === 'galaxy') {
      $eventDetails.append('<span class="next_event">' + eventboxLoca.nextEvent + ': <span class="countdown" id="tempcounter" name="countdown"></span></span>').append('<span class="next_event">' + eventboxLoca.nextEventText + ': <span class="' + evalData["eventType"] + '">' + evalData["eventText"] + '</span></span>');
      $eventList = $eventDetails;
    } else {
      var missions = actionSum === 1 ? eventboxLoca.mission : eventboxLoca.missions;
      $eventList = $('<p class="event_list">' + actionSum + ' ' + missions + ': </p>');

      if (evalData["friendly"]) {
        $eventList.append('<span class="undermark">' + evalData["friendly"] + ' ' + eventboxLoca.friendly + '</span>');
      }

      if (evalData["neutral"]) {
        if (evalData["friendly"]) {
          $eventList.append(', ');
        }

        $eventList.append('<span class="middlemark">' + evalData["neutral"] + ' ' + eventboxLoca.neutral + '</span>');
      }

      if (evalData["hostile"]) {
        if (evalData["friendly"] || evalData["neutral"]) {
          $eventList.append(', ');
        }

        $eventList.append('<span class="overmark">' + evalData["hostile"] + ' ' + eventboxLoca.hostile + '</span>');
      }

      $eventDetails.append('<span class="next_event">' + eventboxLoca.nextEvent + ': <span class="countdown" id="tempcounter" name="countdown"></span></span>').append('<span class="next_event">' + eventboxLoca.nextEventText + ': <span class="' + evalData["eventType"] + '">' + evalData["eventText"] + '</span></span>');
      $eventList.append($eventDetails);
    }

    $('#eventboxFilled p.event_list').remove();
    $('#eventboxFilled').prepend($eventList);
  }

  if (type === "string" || type === "undefined") {
    $("#eventboxLoading").hide();

    if (actionSum > 0) {
      $("#eventboxBlank").hide();
      $("#eventboxFilled").show(); // Dieser Countdown sorgt dafuer, dass nach dem Ablauf des aktuell angezeigten Events jeweils das naechste
      // geladen wird. Das 3 Sek. Delay sorgt dafuer, dass es nicht beliebig haeufig deswegen neu laedt...
      // Da es immer nur eine Eventbox gibt, muss der Kram im Gegensatz zu der Eventliste nicht weiter
      // abgesichert werden.

      if (reloadEventBoxTimer !== null) {
        timerHandler.removeCallback(reloadEventBoxTimer.timer);
      }

      reloadEventBoxTimer = new simpleCountdown(getElementByIdWithCache("tempcounter"), evalData["eventTime"], function () {
        setTimeout(getAjaxEventbox, 3000);
      });
    } else {
      $("#eventboxBlank").show();
      $("#eventboxFilled").hide();
    }
  }
}

(function ($) {
  $(document).undelegate('.eventToggle', 'click').delegate('.eventToggle', 'click', function () {
    toggleEvents();
    return false;
  });
  $(document).undelegate('#eventboxContent .toggleDetails', 'click').delegate('#eventboxContent .toggleDetails', 'click', function () {
    toggleDetails.call(this);
    return false;
  });
  $(function () {
    if ($("#eventboxContent").is(":visible")) {
      toggleEvents.loaded = true;
      $('#js_eventDetailsClosed').hide();
      $('#js_eventDetailsOpen').show();
    }

    if (window.isStandalonePage === undefined || window.isStandalonePage === false) {
      //This loads notification bar
      getAjaxEventbox(); // this loads even list (notification bar !== event list)

      refreshFleetEvents(true);
    }
  });
})(jQuery);
