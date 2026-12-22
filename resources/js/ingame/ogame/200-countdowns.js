/* rounds end */
/**
 * convert seconds to time interval for display. Usage in formatTime
 * @param timestamp Time interval in seconds
 * @param maxDigits count of shown digits
 * @param showUnits flag to use localized units
 * @param delimiter used delimiter
 * @param zerofill flag to use two digit zerofill
 * @param approx prefix for time string
 * @returns {string}
 */
function formatTimeWrapper(timestamp, maxDigits, showUnits, delimiter, zerofill, approx) {
  let timeUnits = {
    week: 604800,
    day: 86400,
    hour: 3600,
    minute: 60,
    second: 1
  };
  let timeString = "";

  for (let k in timeUnits) {
    let nv = Math.floor(timestamp / timeUnits[k]);

    if (maxDigits > 0 && (nv > 0 || zerofill && timeString !== "")) {
      timestamp = timestamp - nv * timeUnits[k];

      if (timeString !== "") {
        timeString += delimiter;

        if (nv < 10 && nv > 0 && zerofill) {
          nv = "0" + nv;
        }

        if (nv === 0) {
          nv = "00";
        }
      }

      timeString += nv + (showUnits ? LocalizationStrings.timeunits['short'][k] : '');
      maxDigits--;
    }
  }

  if (timestamp > 0) {
    timeString = approx + timeString;
  }

  return timeString;
}
/**
 * counter finished reload page
 * @param url
 */


function reload_page(url) {
  if (timerHandler && !timerHandler.pageReloadAlreadyTriggered) {
    timerHandler.pageReloadAlreadyTriggered = true;
    openParentLocation(url);
  }
}

class SimpleCountdownTimer {
  constructor(targetName, leftoverTime, reloadPage, countdownDoneFunction) {
    // default config
    this.timestamp = 0;
    this.maxDigits = 2;
    this.delimiter = " ";
    this.approx = "";
    this.showunits = true;
    this.zerofill = false;
    this.startTime = new Date().getTime();
    this.startLeftoverTime = parseInt(leftoverTime);
    this.targetName = targetName;
    this.reloadPage = reloadPage;
    this.countdownDoneFunction = countdownDoneFunction;
    this.timer = timerHandler.appendCallback(this.updateCountdown.bind(this));
    this.updateCountdown();
  }

  get getTimer() {
    return this.timer;
  }

  get getCurrentTimestring() {
    return formatTimeWrapper(this.getLeftoverTime(), this.maxDigits, this.showunits, this.delimiter, this.zerofill, this.approx);
  }

  getLeftoverTime() {
    let currTime = new Date();
    return Math.round(this.startLeftoverTime + (currTime.getTime() - this.startTime) * -1 / 1000);
  }

  updateCountdown() {
    let timeLeftInSeconds = this.getLeftoverTime();

    if (timeLeftInSeconds > 0) {
      $(this.targetName).text(this.getCurrentTimestring);
    } else {
      $(this.targetName).text(LocalizationStrings.status.ready);

      if (typeof this.countdownDoneFunction == 'function') {
        this.countdownDoneFunction();
      }

        if (this.reloadPage != null) {
          reload_page(this.reloadPage);
        }

        timerHandler.removeCallback(this.timer);
    }
  }

}

class CountdownTimer {
  constructor(targetName, leftoverTime, reloadPage, countdownDoneFunction, primaryReloadViaWS, maxDigits = 2, countValue = -1) {
    // default config
    this.countValue = parseInt(countValue);
    this.timestamp = 0;
    this.maxDigits = parseInt(maxDigits); // with 2 seconds won't be show when time is > 1h

    this.delimiter = " ";
    this.approx = "";
    this.showunits = true;
    this.zerofill = false;
    this.startTime = new Date().getTime();
    this.startLeftoverTime = parseInt(leftoverTime);
    this.targetName = targetName;
    this.reloadPage = reloadPage;
    this.countdownDoneFunction = countdownDoneFunction;
    this.primaryReloadViaWS = primaryReloadViaWS;
    this.timer = timerHandler.appendCallback(this.updateCountdown.bind(this));
    this.updateCountdown();
  } // Getter


  get getCurrentTimestring() {
    return formatTimeWrapper(this.getLeftoverTime(), this.maxDigits, this.showunits, this.delimiter, this.zerofill, this.approx);
  } // Method


  getLeftoverTime() {
    let currTime = new Date();
    return Math.round(this.startLeftoverTime + (currTime.getTime() - this.startTime) * this.countValue / 1000);
  }

  updateCountdown() {
    let timeLeftInSeconds = this.getLeftoverTime();

    if (timeLeftInSeconds > 0) {
      $(`time.${this.targetName}`).text(this.getCurrentTimestring);
    } else {
      $(`time.${this.targetName}`).text(LocalizationStrings.status.ready);

      if (typeof this.countdownDoneFunction == 'function') {
        this.countdownDoneFunction();
      }

        if (this.reloadPage != null && !isOverlayOpen() && (!this.primaryReloadViaWS || this.primaryReloadViaWS === true && ogame.frontendActions.connected !== true)) {
          reload_page(this.reloadPage);
        }

        timerHandler.removeCallback(this.timer);
    }
  }

}

class CountdownTimerUnit {
  constructor(targetName, leftoverTime, shipCount, targetTechnologyId, timePerUnit, reloadPage, maxDigits = 2) {
    // default config
    this.timestamp = 0;
    this.maxDigits = parseInt(maxDigits); // with 2 seconds won't be show when time is > 1h

    this.delimiter = " ";
    this.approx = "";
    this.showunits = true;
    this.zerofill = false;
    this.startTime = new Date().getTime();
    this.startLeftoverTime = parseInt(leftoverTime);
    this.shipCount = shipCount;
    this.timePerUnit = timePerUnit;
    this.targetTechnologyId = targetTechnologyId;
    this.targetName = targetName;
    this.reloadPage = reloadPage;
    this.timer = timerHandler.appendCallback(this.updateCountdown.bind(this));
    this.updateCountdown();
  } // Getter


  get getCurrentTimestring() {
    return formatTimeWrapper(this.getLeftoverTime(), this.maxDigits, this.showunits, this.delimiter, this.zerofill, this.approx);
  } // Method


  getLeftoverTime() {
    let currTime = new Date();
    return Math.round(this.startLeftoverTime + (currTime.getTime() - this.startTime) * -1 / 1000);
  }

  updateCountdown() {
    let timeLeftInSeconds = this.getLeftoverTime();
    let currentShipCount = parseInt($(`li.technology[data-technology=${this.targetTechnologyId}] span.amount`).attr('data-value'));
    let factor = Math.max(0, timeLeftInSeconds) / this.timePerUnit;
    $(`time.${this.targetName}`).text(this.getCurrentTimestring);

    if (factor > 0) {
      $(`li.technology[data-technology=${this.targetTechnologyId}][data-status="active"] .cooldownBackground`).css('height', factor * 100 + "%");
    } else {
      // let targetAmount = $(`li.technology[data-technology=${this.targetTechnologyId}] span.targetamount`).data('value')
      if (this.shipCount > 0) {
        this.shipCount--; // targetAmount--

        currentShipCount++;
      }

      if (this.shipCount >= 0) {
        // $(`li.technology[data-technology=${this.targetTechnologyId}] span.targetamount`).attr('data-value', targetAmount).text(targetAmount)
        $(`.shipSumCount.${this.targetName}`).text(this.shipCount);
      }

      $(`li.technology[data-technology=${this.targetTechnologyId}] span.amount`).attr('data-value', currentShipCount);
      $(`li.technology[data-technology=${this.targetTechnologyId}] span.amount .stockAmount`).text(gfNumberGetHumanReadable(currentShipCount));

      if (this.shipCount > 0) {
        this.startTime = new Date().getTime();
        this.startLeftoverTime = this.timePerUnit; // new CountdownTimerUnit(this.targetName, this.leftoverTime, this.shipCount, this.targetTechnologyId, this.timePerUnit, this.reloadPage)

        $(`time.${this.targetName}`).text(LocalizationStrings.status.ready);
      } else {
        if (timeLeftInSeconds <= -1 && timeLeftInSeconds > -6) {
          if (this.reloadPage != null && !isOverlayOpen()) {
            reload_page(this.reloadPage);
          }

          timerHandler.removeCallback(this.timer);
        }

        $(`time.${this.targetName}`).text(LocalizationStrings.status.ready);
      }
    }
  }

}
/*
 *	allgemeiner Countdown
 */


function oldcountdown(leftoverTime, maxDigits, countValue) {
  if (maxDigits == null || maxDigits == "") {
    maxDigits = 2;
  }

  var thisObj = this;
  thisObj.countValue = parseInt(countValue) || -1; // config

  thisObj.timestamp = 0;
  thisObj.maxDigits = parseInt(maxDigits); // bei 2 werden keine Sekunden gezeigt, wenn der Zeitraum > 1 h ist

  thisObj.delimiter = " "; // Trennzeichen

  thisObj.approx = ""; // wird vor Zeitstring angefuegt

  thisObj.showunits = true; // Einheiten zeigen

  thisObj.zerofill = false; // nullen auffuellen

  var localTime = new Date();
  thisObj.startTime = localTime.getTime(); // Script-Startzeit

  thisObj.startLeftoverTime = parseInt(leftoverTime); // Sekunden Restzeit

  this.getCurrentTimestring = function () {
    return formatTimeWrapper(thisObj.getLeftoverTime(), thisObj.maxDigits, thisObj.showunits, thisObj.delimiter, thisObj.zerofill, thisObj.approx);
  };

  this.getLeftoverTime = function () {
    var currTime = new Date();
    return Math.round(thisObj.startLeftoverTime + (currTime.getTime() - thisObj.startTime) * thisObj.countValue / 1000);
  };
}
/*
* Countdown fuer die Eventliste
*/


function eventboxCountdown(htmlObj, leftoverTime, parentElement, checkEventsUrl, checkEventIds) {
  if (typeof htmlObj !== 'object') {
    return;
  }

  var thisObj = this; // diese elemente werden veraendert

  thisObj.timeHtmlObj = htmlObj;

  this.updateCountdown = function () {
    thisObj.countdown.getCurrentTimestring();
    var timestamp = thisObj.countdown.getLeftoverTime();
    var timestring = thisObj.countdown.getCurrentTimestring();

    if (timestamp > 0) {
      $(thisObj.timeHtmlObj).html(timestring);
    } else {
      timerHandler.removeCallback(thisObj.timer);
      $(thisObj.timeHtmlObj).html(LocalizationStrings.status.ready); // checkEvents NICHT spammen:

      if (!timerHandler.checkEventsAlreadyQueued) {
        timerHandler.checkEventsAlreadyQueued = true;
        setTimeout(function () {
          $.post(checkEventsUrl, {
            ids: checkEventIds
          }, function (data) {
            var rowIDs = $.parseJSON(data);

            for (var index in rowIDs["rows"]) {
              $(parentElement).find("#eventRow-" + rowIDs["rows"][index]).remove();
              $(".union" + rowIDs["rows"][index]).remove();
            }

            $('.eventFleet').removeClass('odd');
            $('.partnerInfo').removeClass('part-even');
            $('.eventFleet:odd').addClass('odd');
            $('.partnerInfo:even').addClass('part-even');
            timerHandler.checkEventsAlreadyQueued = false;
          });
        }, 2500);
      } // else: wir sind noch innerhalb der 2,5 Sekunden vom letzten Aufruf (durch anderes Event)

    }
  };

  if (thisObj.timeHtmlObj) {
    // oldcountdown objekt
    thisObj.countdown = new oldcountdown(leftoverTime, 3);
    thisObj.timer = timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
  }
}
/*
* Einfacher Countdown mit Funktionsaufruf nach Ende des Countdowns
*/


function simpleCountdown(htmlObj, leftoverTime, countdownDoneFunction, countdownTickFunction) {
  if (typeof htmlObj !== 'object') {
    return;
  }

  var thisObj = this; // diese elemente werden veraendert

  thisObj.timeHtmlObj = $(htmlObj)[0];

  this.updateCountdown = function () {
    var timestamp = thisObj.countdownObject.getLeftoverTime();
    var timestring = thisObj.countdownObject.getCurrentTimestring();

    if (timestamp > 0) {
      $('#' + thisObj.timeHtmlObj.id).text(timestring);

      if (typeof countdownTickFunction == "string" && $.isFunction(window[countdownTickFunction])) {
        window[countdownTickFunction]();
      } else if ($.isFunction(countdownTickFunction)) {
        countdownTickFunction();
      }
    } else {
      timerHandler.removeCallback(thisObj.timer);
      $('#' + thisObj.timeHtmlObj.id).text(LocalizationStrings.status.ready);

      if (typeof countdownDoneFunction == "string" && $.isFunction(window[countdownDoneFunction])) {
        window[countdownDoneFunction]();
      } else if ($.isFunction(countdownDoneFunction)) {
        countdownDoneFunction();
      }
    }
  };

  if (typeof thisObj.timer != 'undefined') {
    timerHandler.removeCallback(thisObj.timer);
  }

  if (thisObj.timeHtmlObj) {
    // oldcountdown objekt
    thisObj.countdownObject = new oldcountdown(leftoverTime, 3);
    thisObj.timer = timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
  }
}

function countdownWithTickFunction(htmlObj, leftoverTime, totalTime, countdownDoneFunction, countdownTickFunction, maxDigits) {
  if (typeof htmlObj !== 'object') {
    return;
  }

  var thisObj = this; // diese elemente werden veraendert

  thisObj.timeHtmlObj = htmlObj;

  if (typeof $(htmlObj).attr("data-oldcountdown") != 'undefined') {
    timerHandler.removeCallback($(htmlObj).attr("data-oldcountdown"));
  }

  this.updateCountdown = function () {
    timestamp = thisObj.countdown.getLeftoverTime();
    timestring = thisObj.countdown.getCurrentTimestring();

    if (timestamp > 0) {
      thisObj.timeHtmlObj.innerHTML = timestring;

      if (typeof countdownTickFunction == "string" && $.isFunction(window[countdownTickFunction])) {
        window[countdownTickFunction](timestamp, totalTime);
      } else if ($.isFunction(countdownTickFunction)) {
        countdownTickFunction(timestamp, totalTime);
      }
    } else {
      timerHandler.removeCallback(thisObj.timer);
      thisObj.timeHtmlObj.innerHTML = LocalizationStrings.status.ready;

      if (typeof countdownDoneFunction == "string" && $.isFunction(window[countdownDoneFunction])) {
        window[countdownDoneFunction]();
      } else if ($.isFunction(countdownDoneFunction)) {
        countdownDoneFunction();
      }
    }
  };

  if (thisObj.timeHtmlObj) {
    // oldcountdown objekt
    thisObj.countdown = new oldcountdown(leftoverTime, maxDigits);
    thisObj.timer = timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
    $(htmlObj).attr("data-oldcountdown", thisObj.timer);
  }

  return thisObj;
}

function movementImageCountdown(htmlObj, leftoverTime, duration, isReturn, isRTL, routeLength) {
  if (typeof htmlObj !== 'object') {
    return;
  }

  var thisObj = this; // diese elemente werden veraendert

  thisObj.timeHtmlObj = htmlObj;

  this.updateCountdown = function () {
    thisObj.countdown.getCurrentTimestring();
    var timestamp = thisObj.countdown.getLeftoverTime();
    var timestring = thisObj.countdown.getCurrentTimestring();

    if (timestamp > 0) {
      percent = clampFloat(timestamp / duration, 0.0, 1.0);

      if (!isReturn) {
        pixel = Math.abs(routeLength - routeLength * percent);
      } else {
        pixel = Math.abs(routeLength * percent);
      }

      pixel = clampInt(Math.round(pixel), 0, routeLength);

      if (isRTL) {
        thisObj.timeHtmlObj.style['marginRight'] = pixel + 'px';
      } else {
        thisObj.timeHtmlObj.style['marginLeft'] = pixel + 'px';
      }
    }
  };

  if (thisObj.timeHtmlObj) {
    // oldcountdown objekt
    thisObj.countdown = new oldcountdown(leftoverTime, 3);
    timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
  }
}
