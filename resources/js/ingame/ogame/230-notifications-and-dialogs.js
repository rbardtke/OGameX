function errorBoxAsArray(data) {
  if (data["type"] == "notify") {
    notifyBoxAsArray(data);
  } else if (data["type"] == "decision") {
    decisionBoxAsArray(data);
  } else if (data["type"] == "fadeBox") {
    fadeBox(data["text"], data["failed"]);
  }
}

function notifyBoxAsArray(data) {
  errorBoxNotify(data["title"], data["text"], data["buttonOk"], String(data["okFunction"]), data["removeOpen"], data["modal"]);
}

function fadeBox(message, failed, callback, duration) {
  if (failed) {
    $("#fadeBoxStyle").attr("class", "failed");
  } else {
    $("#fadeBoxStyle").attr("class", "success");
  }

  $("#fadeBoxContent").html(message);
  $("#fadeBox").stop(false, true).show().fadeOut(duration || 10000, callback);
}

let NotificationTimers = {};

function showNotification(message, type = 'info', headline = null) {
  let boxType = {
    error: {
      sign: '&#x2716;',
      cssClass: 'notification-error',
      headline: headline ?? jsloca.LOCA_NOTIFY_ERROR
    },
    info: {
      sign: '&#x2139;',
      cssClass: 'notification-info',
      headline: headline ?? jsloca.LOCA_NOTIFY_INFO
    },
    success: {
      sign: '&#x2714;',
      cssClass: 'notification-success',
      headline: headline ?? jsloca.LOCA_NOTIFY_SUCCESS
    },
    warning: {
      sign: '&#x2755;',
      cssClass: 'notification-warning',
      headline: headline ?? jsloca.LOCA_NOTIFY_WARNING
    }
  };
  let boxData = boxType[type] ?? boxType['info'];
  let notifyBoxId = Date.now();
  let notifyBox = `<notification id="${notifyBoxId}" class="${boxData.cssClass}">
            <notification-content>
                <notification-sign>${boxData.sign}</notification-sign>
                <notification-message>
                    <span class="headline">${boxData.headline}</span>
                    <span>${message}</span>
                </notification-message>
            </notification-content>
            <notification-close onclick="removeNotification(${notifyBoxId})">&#x2717;</notification-close>
            <notification-progress class=""></notification-progress>
        </notification>`;
  $("notification-container").append(notifyBox);
  let timer1 = setTimeout(() => {
    $("notification-container notification#" + notifyBoxId).addClass('active');
    $("notification-container notification#" + notifyBoxId + " notification-progress").addClass('active');
  }, 10);
  let timer2 = setTimeout(() => {
    $("notification-container notification#" + notifyBoxId).removeClass('active');
  }, 5010);
  let timer3 = setTimeout(() => {
    removeNotification(notifyBoxId);
  }, 5300);
  NotificationTimers[notifyBoxId] = {
    timer1: timer1,
    timer2: timer2,
    timer3: timer3
  };
}

function removeNotification(notifyBoxId) {
  $("notification-container notification#" + notifyBoxId).remove();
  clearTimeout(NotificationTimers[notifyBoxId].timer1);
  clearTimeout(NotificationTimers[notifyBoxId].timer2);
  clearTimeout(NotificationTimers[notifyBoxId].timer3);
  delete NotificationTimers[notifyBoxId];
}

function decisionBoxAsArray(data) {
  errorBoxDecision(data["title"], data["text"], data["buttonOk"], data["buttonNOk"], String(data["okFunction"]), String(data["nokFunction"]), data["removeOpen"]);
}

function errorBoxDecision(head, content, yes, no, yesHandler, noHandler, useHashCharacter) {
  var useHash = getIEVersion() <= 9 && (useHashCharacter || false);
  var errorBox = $("#errorBoxDecision");
  errorBox.find("#errorBoxDecisionHead").html(head);
  errorBox.find("#errorBoxDecisionContent").html(content);

  var yesFunction = function (e) {
    e.stopPropagation();

    if (typeof errorBox.data('uiDialog') != 'undefined') {
      errorBox.dialog('destroy');
    }

    if (typeof yesHandler == 'function') {
      yesHandler();
    }

    if (yesHandler == 'submit_planet_delete_form') {
      $('#planetMaintenanceDelete').submit();
    }
  };

  var noFunction = function (e) {
    e.stopPropagation();

    if (typeof errorBox.data('uiDialog') != 'undefined') {
      errorBox.dialog('destroy');
    }

    if (noHandler == 'reload') {
      location.reload();
    }

    if (typeof noHandler == 'function') {
      noHandler();
    }
  }; // workaround for firefox instantly firing yes on click event when the error box was opened via keyboard enter event:
  // setting a timeout with the event bindings


  errorBox.find(".yes, .no").unbind('click');
  errorBox.unbind('keydown.yesHandler');
  setTimeout(function () {
    var $yesButton = errorBox.find('.yes');
    var $noButton = errorBox.find('.no');
    $yesButton.unbind('click').bind('click', yesFunction).focus().find("#errorBoxDecisionYes").html(yes);
    $noButton.unbind('click').bind('click', noFunction).find("#errorBoxDecisionNo").html(no);

    if (useHash) {
      $yesButton.attr('href', '#');
      $noButton.attr('href', '#');
    } else {
      $yesButton.attr('href', 'javascript:void(0);');
      $noButton.attr('href', 'javascript:void(0);');
    }

    errorBox.bind('keydown.yesHandler', function (e) {
      if (e.which == KeyEvent.DOM_VK_RETURN) {
        errorBox.find('.yes').trigger('click');
      }
    });
  }, 100);
  Tipped.hideAll();
  errorBox.dialog({
    resizable: false,
    modal: true,
    title: head,
    close: noFunction,
    width: 400,
    dialogClass: 'errorBox'
  });
}

function errorBoxNotify(head, content, ok, okHandler, useHashCharacter) {
  var useHash = getIEVersion() <= 9 && (useHashCharacter || false);
  var errorBox = $("#errorBoxNotify");
  errorBox.find("#errorBoxNotifyHead").html(head);
  errorBox.find("#errorBoxNotifyContent").html(content);

  var okFunction = function (e) {
    e.stopPropagation();
    errorBox.dialog('destroy');

    if (typeof okHandler == 'function') {
      okHandler();
    } else if (typeof window[okHandler] == "function") {
      window[okHandler]();
    }
  };

  var $okButton = errorBox.find('.ok');
  $okButton.unbind('click').bind('click', okFunction).find("#errorBoxNotifyOk").html(ok);

  if (useHash) {
    $okButton.attr('href', '#');
  } else {
    $okButton.attr('href', 'javascript:void(0);');
  }

  Tipped.hideAll();
  errorBox.dialog({
    resizable: false,
    modal: true,
    title: head,
    close: okFunction,
    width: 400,
    dialogClass: 'errorBox'
  });
}
