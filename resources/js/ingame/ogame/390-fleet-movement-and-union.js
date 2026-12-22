function closeDetails(id, expireTime) {
  var elem = $("#fleet" + id);
  elem.children(".openDetails").children().children().attr("src", "/img/icons/de1e5f629d9e47d283488eee0c0ede.gif");
  elem.children(".quantity").show();
  elem.removeClass("detailsOpened");
  elem.addClass("detailsClosed");
  currentMovementTabExtensionStates[id] = [0, expireTime]; // set to 0 == closed

  updateCookieStatus(currentMovementTabExtensionStates);
}

function openDetails(id, expireTime) {
  var elem = $("#fleet" + id);
  elem.children(".openDetails").children().children().attr("src", "/img/icons/577565fadab7780b0997a76d0dca9b.gif");
  elem.children(".quantity").hide();
  elem.removeClass("detailsClosed");
  elem.addClass("detailsOpened");
  currentMovementTabExtensionStates[id] = [1, expireTime]; // set to 0 == closed

  updateCookieStatus(currentMovementTabExtensionStates);
}

function updateCookieStatus(tabStates) {
  var stringifiedState = JSON.stringify(tabStates);
  var stringifiedOptions = JSON.stringify({
    expires: Math.round(new Date().getTime() / 1000) + 7 * 86400
  });
  $.cookie("tabBoxFleets", stringifiedState, stringifiedOptions);
}

function openCloseDetails(id, expireTime) {
  if ($("#fleet" + id).attr("class") == "fleetDetails detailsOpened") {
    closeDetails(id, expireTime);
  } else {
    openDetails(id, expireTime);
  }
}

function preCloseMovements() {
  $.each(currentMovementTabExtensionStates, function (id, data) {
    if (data[0] == 0) {
      var elem = $("#fleet" + id + " span.openDetails a");
      var expireTime = elem.attr('data-end-time');
      closeDetails(id, expireTime);
    }
  });
}

function initMovement() {
  initToggleHeader('movement');
  preCloseMovements();

  if (showInfos == undefined) {
    var showInfos = 0;
  }

  $("a.openCloseDetails").click(function () {
    openCloseDetails($(this).attr('data-mission-id'), $(this).attr('data-end-time'));
  });
  $(".closeAll").click(function () {
    if (showInfos == 0) {
      showInfos = 1;
      $(".closeAll").children().removeClass('all_open').addClass('all_closed');
    } else {
      showInfos = 0;
      $(".closeAll").children().removeClass('all_closed').addClass('all_open');
    }

    $("a.openCloseDetails").each(function () {
      if (showInfos === 1) {
        closeDetails($(this).attr('data-mission-id'), $(this).attr('data-end-time'));
      } else if (showInfos === 0) {
        openDetails($(this).attr('data-mission-id'), $(this).attr('data-end-time'));
      }
    });
  });
  timerHandler.appendCallback(function () {});
}

function addUserToUnion() {
  $("#participantselect").append($("#buddyselect").find("li.ui-selected"));
}

function removeUserFromUnion() {
  $("#buddyselect").append($("#participantselect").find("li.ui-selected"));
}

function addUserToUnionByForm() {
  var user = $('#unionUserSearch').find('[name="addtogroup"]');
  var userName = user.val();
  var participant = $('#participantselect');

  if (participant.find('li[ref="' + userName + '"]').length == 0) {
    participant.append($(document.createElement('li')).attr('ref', userName).text(userName));
  }

  user.val('');
}

function setUnionUsers() {
  var unionUsers = '';
  $("#participantselect").find("li").each(function () {
    unionUsers += $(this).attr('ref') + ';';
  });
  unionUsers = unionUsers.substring(0, unionUsers.length - 1);
  $('#unionUsers').val(unionUsers);
}

function unionUser(response) {
  var data = $.parseJSON(response);

  if (data["status"]) {
    addUserToUnionByForm();
  } else {
    errorBoxAsArray(data["errorbox"]);
  }
}

function initFederationLayer() {
  $("#switch").click(function () {
    var searchFed = $("#searchFed");
    searchFed.find("> .wrap").toggle();
    searchFed.find("> #honorWarning").toggle();
  });
  $("#buddyselect, #participantselect").selectable({
    filter: "li:not(.undermark)"
  });
  $(document).undelegate('ul#buddyselect li', 'dblclick').delegate('ul#buddyselect li', 'dblclick', function () {
    addUserToUnion();
  }).undelegate('ul#participantselect li', 'dblclick').delegate('ul#participantselect li', 'dblclick', function () {
    removeUserFromUnion();
  });
}

function submit_unionform() {
  setUnionUsers();
  ajaxFormSubmit('unionform', $('form#unionform').attr('action'), unionEdit);
}

function recallShipCountdown(fleetId, currentRecallTime) {
  var thisObj = this;
  var $element = $(".reversal_time[ref='" + fleetId + "']");

  if (isMobile && $element.length) {
    this.updateCountdown = function () {
      var timestamp = thisObj.countdown.getLeftoverTime();
      var formattedDate = getFormatedDate(new Date(timestamp * 1000 + timeDiff), '[d].[m].[Y] [H]:[i]:[s]');
      $element.html(formattedDate);
    }; // countdown objekt


    thisObj.countdown = new oldcountdown(currentRecallTime, 3, 2);
    thisObj.timer = timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
  }
}
