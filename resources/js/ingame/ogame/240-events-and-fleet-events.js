/*
    Document   : eventBirthday
    Created on : 31.08.2012, 12:16:13
    Author     : stefanie.knoth
    Description:
        This file contains the javascript that is neccessary for the Birthday
        Event
*/
function eventBDayInitGalaxy() {
  if (isMobile) {
    $('.js_bday_details').hide();
    $('.bdaySlotBox .name').click(function (e) {
      $('.row').children().each(function () {
        if ($(this).html().trim()) $(this).removeClass('active');
      });
      $('.bdaySlotBox .name').removeClass('active');
      $('.js_detailRow').hide();
      $(this).toggleClass('active');

      if ($(e.target).attr('class').indexOf('planet') !== -1) {
        $('.js_detailRowPlanet17').toggle();
      } else if ($(e.target).attr('class').indexOf('debris') !== -1) {
        $('.js_detailRowDebris17').toggle();
      }
    });
  }
}

function eventBDayInit() {
  var $event_box = $('.event_box');
  $('#eventBDayWrapper').click(function (e) {
    if ($(e.target).attr('id') === 'BDayContent' || $(e.target).attr('id') === 'BDayEventClose' || $(e.target).closest('#BDayHeader').length > 0) {
      $event_box.hide();
      $('.bday_box').removeClass('active');
    }

    e.stopPropagation();
  });
  $('.bday_box').click(function (e) {
    $('.bday_box').removeClass('active');
    var boxId = $(e.target).closest('.bday_box').attr('id').replace('box', '');
    $event_box.removeClass().addClass('event_box ' + eventBoxData[boxId].eventTypeClass);

    if (eventBoxData[boxId] !== undefined) {
      $event_box.attr('id', 'eventBox' + boxId).show();
      $('#box' + boxId).addClass('active');

      if (eventBoxData[boxId].eventTypeClass !== 'future') {
        $('#eventBox' + boxId + ' #BDayEventDate').html(eventBoxData[boxId].date + ': ');
      } else {
        $('#eventBox' + boxId + ' #BDayEventDate').html('');
      }

      $('#eventBox' + boxId + ' #BDayEventTitle').html(eventBoxData[boxId].title);
      $('#eventBox' + boxId + ' #BDayofficerImg').attr('src', eventBoxData[boxId].eventOfficerImgSrc);

      if (eventBoxData[boxId].eventTypeClass !== 'future' || eventBoxData[boxId].txtChronic !== undefined) {
        $('#eventBox' + boxId + ' #BDayEventTxtChronic').html(eventBoxData[boxId].txtChronic);
        $('#eventBox' + boxId + ' #BDayChronic').show();
      } else {
        $('#eventBox' + boxId + ' #BDayChronic').hide();
      }

      if (eventBoxData[boxId].eventImgSrc === undefined && eventBoxData[boxId].eventTypeClass === 'future') {
        $('#eventBox' + boxId + ' #BDayEventImg').attr('src', '/img/icons/d995359d038c9a0c21aed16b3cc162.png');
      } else {
        $('#eventBox' + boxId + ' #BDayEventImg').attr('src', eventBoxData[boxId].eventImgSrc);
      }

      if (eventBoxData[boxId].eventTxtDesc === undefined) {
        $('#eventBox' + boxId + ' #BDayEventTxtDesc').html('');
      } else {
        $('#eventBox' + boxId + ' #BDayEventTxtDesc').html(eventBoxData[boxId].eventTxtDesc);
      }

      $('#eventBox' + boxId + ' #BDayEventPastTxt').hide();

      if (eventBoxData[boxId].eventTypeClass === 'past') {
        $('#eventBox' + boxId + ' #BDayEventPastTxt').html(eventPastTxt).show();
      }

      $('#eventBox' + boxId + ' #BDayEventBtnCTA').hide();

      if (eventBoxData[boxId].eventTypeClass !== ('past' || 'future') && eventBoxData[boxId].btnCTA !== undefined) {
        $('#eventBox' + boxId + ' #BDayEventBtnCTA').html(eventBoxData[boxId].btnCTA).attr('href', eventBoxData[boxId].btnCTALink).show();
      }
    }
  });
}

function initBDayEventHints() {
  $(document).undelegate('.event_build_faster, .event_active_hint', 'click').delegate('.event_build_faster, .event_active_hint', 'click', function (e) {
    e.stopPropagation();

    if ($(this).parent().attr('id') === 'expeditionbutton') {
      doExpedition();
    } else {
      $(this).siblings('.detail_button').click();
    }
  });
}
function toggleEvents(doNotClose) {
  if ($("#eventboxContent").is(":hidden")) {
    $("#eventboxContent").slideDown('fast');
    $('#js_eventDetailsClosed').hide();
    $('#js_eventDetailsOpen').show();

    if (typeof toggleEvents.loaded == 'undefined' || !toggleEvents.loaded) {
      refreshFleetEvents();
    }
  } else {
    if (doNotClose) {
      return;
    }

    $("#eventboxContent").slideUp('fast');
    $('#js_eventDetailsClosed').show();
    $('#js_eventDetailsOpen').hide();
  }

  $("#contentWrapper select").ogameDropDown('hide');
}

function refreshFleetEvents(force) {
  if (typeof eventlistLink === 'undefined') {
    return;
  }

  if (!$("#eventboxContent").is(":hidden") || force === true) {
    $("#eventboxContent").html('<img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif" />');
    $.ajax({
      url: eventlistLink,
      success: function (response) {
        $("#eventboxContent").html(response);
        toggleEvents.loaded = true;
      }
    });
  }
}

function toggleDetails() {
  var relTr = $(".partnerInfo." + $(this).attr("rel"));

  if ($(relTr).is(":hidden")) {
    $(relTr).show();
    $(this).parents("tr").addClass("detailsOpened").removeClass("detailsClosed");
  } else {
    $(relTr).hide();
    $(this).parents("tr").addClass("detailsClosed").removeClass("detailsOpened");
  }
}
