var javascriptAvailable = true;
var days = new Array('Mon', 'Tus', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun');
var months = new Array("Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec");

function getFormatedDate(timestamp, format) {
  var currTime = new Date();
  currTime.setTime(timestamp);
  str = format;
  str = str.replace('[d]', dezInt(currTime.getDate(), 2));
  str = str.replace('[D]', days[currTime.getDay()]);
  str = str.replace('[m]', dezInt(currTime.getMonth() + 1, 2));
  str = str.replace('[M]', months[currTime.getMonth()]);
  str = str.replace('[j]', parseInt(currTime.getDate()));
  str = str.replace('[Y]', currTime.getFullYear());
  str = str.replace('[y]', currTime.getFullYear().toString().substr(2, 4));
  str = str.replace('[G]', currTime.getHours());
  str = str.replace('[H]', dezInt(currTime.getHours(), 2));
  str = str.replace('[i]', dezInt(currTime.getMinutes(), 2));
  str = str.replace('[s]', dezInt(currTime.getSeconds(), 2));
  return str;
}
/**
 * adds prefix digits to a number ('2'->'02')
 *
 * @param int   number
 * @param int   digits
 * @param str   prefix, default is '0'
 */


function dezInt(num, size, prefix) {
  prefix = prefix ? prefix : "0";
  var minus = num < 0 ? "-" : "",
      result = prefix == "0" ? minus : "";
  num = Math.abs(parseInt(num, 10));
  size -= ("" + num).length;

  for (var i = 1; i <= size; i++) {
    result += "" + prefix;
  }

  result += (prefix != "0" ? minus : "") + num;
  return result;
}

function getFormatedTime(time) {
  hours = Math.floor(time / 3600);
  timeleft = time % 3600;
  minutes = Math.floor(timeleft / 60);
  timeleft = timeleft % 60;
  seconds = timeleft;
  return dezInt(hours, 2) + ":" + dezInt(minutes, 2) + ":" + dezInt(seconds, 2);
}
function tsdpkt(f) {
  var vz = "";

  if (f < 0) {
    vz = "-";
  }

  f = Math.abs(f);
  var r = f % 1000;

  while (f >= 1000) {
    var k1 = "";

    if (f % 1000 < 100) {
      k1 = "0";
    }

    if (f % 1000 < 10) {
      k1 = "00";
    }

    if (f % 1000 == 0) {
      k1 = "00";
    }

    f = Math.abs((f - f % 1000) / 1000);
    r = f % 1000 + LocalizationStrings['thousandSeperator'] + k1 + r;
  }

  r = vz + r;
  return r;
}

function formatTime(seconds) {
  var hours = Math.floor(seconds / 3600);
  seconds -= hours * 3600;
  var minutes = Math.floor(seconds / 60);
  seconds -= minutes * 60;
  if (minutes < 10) minutes = "0" + minutes;
  if (seconds < 10) seconds = "0" + seconds;
  return hours + ":" + minutes + ":" + seconds;
}

function round(x, n) {
  if (n < 1 || n > 14) return false;
  var e = Math.pow(10, n);
  var k = (Math.round(x * e) / e).toString();
  if (k.indexOf('.') == -1) k += '.';
  k += e.toString().substring(1);
  return k.substring(0, k.indexOf('.') + n + 1);
}

function show_hide_menus(element) {
  if ($(element).is(':visible')) {
    $(element).hide();
  } else {
    $(element).show();
  }
}

function change_class(ele) {
  if (document.getElementById(ele).className == "closed") {
    document.getElementById(ele).className = "opened";
  } else {
    document.getElementById(ele).className = "closed";
  }
}

function show_hide_tbl(id) {
  var el = document.getElementById(id);

  try {
    if (el) el.style.display = el.style.display == "none" ? "table-row" : "none";
  } catch (e) {
    // Der IE bis V7 kann kein table-row, deshalb Fallback auf 'Block'
    el.style.display = "block";
  }
}

function cntchar(inputField, m) {
  var $inputField = $(inputField);

  if ($inputField.val().length > m) {
    $inputField.val($inputField.val().substr(0, m));
  }

  $inputField.parents("form").find(".cntChars").text($inputField.val().length);
}

function showGalaxy(galaxy, system, planet) {
  openParentLocation("index.php?page=ingame&component=galaxy&no_header=1&galaxy=" + galaxy + "&system=" + system + "&planet=" + planet);
}

function openParentLocation(url) {
  try {
      document.location.href = url;
  } catch (error) {
        try {
          window.parent.document.location.href = url;
        } catch (error) {
            window.opener.document.location.href = url;

        }
  }
}

function submitOnEnter(ev) {
  // Number 13 is the "Enter" key on the keyboard
  if (ev.key === 'Enter') {
    // Cancel the default action, if needed
    ev.preventDefault(); // Trigger the button element with a click

    trySubmit();
    return false;
  } else {
    return true;
  }
}

function setMaxIntInput(formElement, data) {
  for (var techID in data) {
    if (!$(formElement).find("#ship_" + techID).attr("disabled")) {
      $(formElement).find("#ship_" + techID).val(data[techID]);
      checkIntInput($(formElement).find("ship_" + techID), 0, data[techID]);
    }
  }
}

function clearInput(id) {
  $(id).val("");
}

function checkIntInput(id, minVal, maxVal) {
  var value = $(id).val();

  if (typeof value != "undefined" && value != "") {
    intVal = Math.abs(getValue(value));

    if (maxVal != null) {
      intVal = Math.min(intVal, maxVal);
    }

    $(id).val(intVal);
  }
}

function clampInt(val, minVal, maxVal, allowEmpty) {
  if (allowEmpty && (val === '' || val === 0)) {
    return '';
  }

  let intVal = parseInt(val);

  if (isNaN(intVal)) {
    return minVal;
  }

  intVal = Math.min(intVal, maxVal);
  intVal = Math.max(intVal, minVal);
  return intVal;
}

function clampFloat(val, minVal, maxVal) {
  let floatVal = parseFloat(val);

  if (isNaN(floatVal)) {
    return minVal;
  }

  floatVal = Math.max(floatVal, minVal);
  floatVal = Math.min(floatVal, maxVal);
  return floatVal;
}

function handlerToSubmitAjaxForm(form) {
  var submitFunction = "submit_" + String(form);

  if ($.isFunction(window[submitFunction])) {
    window[submitFunction]();
  }

  return false;
}

function ajaxCall(url, targetSelector, callback) {
  if (typeof targetSelector === 'string') {
    let $targetHTMLObj = $(targetSelector);
    $targetHTMLObj.find('select').ogameDropDown('destroy');
    $targetHTMLObj.html('<p class=\"ajaxLoad\"></p>');
  }

  $.post(url, function (data) {
    if (typeof targetSelector === 'string') {
      let $targetHTMLObj = $(targetSelector);
      $targetHTMLObj.html(data);
      $targetHTMLObj.find('select').ogameDropDown();
    }

    if (typeof callback === 'function') {
      callback();
    }
  });
}

function ajaxSubmit(url, formDataOrSelector, targetSelector, callback) {
  if (typeof targetSelector === 'string') {
    let $targetHTMLObj = $(targetSelector);
    $targetHTMLObj.find('select').ogameDropDown('destroy');
    $targetHTMLObj.html("<p class=\"ajaxLoad\"><?=LOCA_ALL_AJAXLOAD ?></p>");
  }

  let formData = typeof formDataOrSelector === 'string' ? $(formDataOrSelector).serialize() : formDataOrSelector;
  $.post(url, formData, function (data) {
    if (typeof targetSelector === 'string') {
      let $targetHTMLObj = $(targetSelector);
      $targetHTMLObj.html(data);
      $targetHTMLObj.find('select').ogameDropDown();
    }

    if (typeof callback === 'function') {
      callback();
    }
  });
}

Number.prototype.isBetween = function (min, max) {
  return this >= min && this <= max;
};

function getValue(value) {
  result = parseInt(value.toString().replace(/^k$/, "1000").replace(/k/, "000").replace(/^0+/, "").replace(/[^0-9]/g, ""));
  return isNaN(result) ? 0 : result;
}
/**
 * loads an external js script and calls a function when it is loaded
 * @param url url of the script to load
 * @param callback function to call when script is loaded
 * @url http://www.nczonline.net/blog/2009/07/28/the-best-way-to-load-external-javascript/
 */


function loadScript(url, callback) {
  if (typeof loadScript.loadedScripts == 'undefined') {
    loadScript.loadedScripts = {};
  }

  if (typeof loadScript.loadedScripts[url] == 'undefined') {
    loadScript.loadedScripts[url] = true;
    var script = document.createElement("script");
    script.type = "text/javascript";

    if (script.readyState) {
      //IE
      script.onreadystatechange = function () {
        if (script.readyState == "loaded" || script.readyState == "complete") {
          script.onreadystatechange = null;
          callback();
        }
      };
    } else {
      //Others
      script.onload = function () {
        callback();
      };
    }

    script.src = url;
    var head = document.getElementsByTagName("head")[0];
    head.appendChild(script);
  } else {
    callback();
  }
}

function formatNumber(object, value) {
  var formattedValue = number_format(getValue(value), 0, LocalizationStrings['decimalPoint'], LocalizationStrings['thousandSeparator']);
  var $thisObj = $(object);
  var range = $thisObj.getSelection();

  if ($thisObj.val().length !== formattedValue.length) {
    range.start = Math.max(0, range.start + formattedValue.length - $thisObj.val().length);
    range.end = Math.max(0, range.end + formattedValue.length - $thisObj.val().length);
  }

  $thisObj.val(formattedValue);

  if ($thisObj.is(":focus")) {
    $thisObj.setSelection(range);
  }
}

function initToggleHeader(name) {
  $('a.toggleHeader[data-name=' + name + ']').click(function (e) {
    e.preventDefault();
    let toggleState = $(e.currentTarget).closest('.planet-header').hasClass('shortHeader');
    $(e.currentTarget).closest('.planet-header').toggleClass('shortHeader');
    $(".c-left").toggleClass('shortCorner');
    $(".c-right").toggleClass('shortCorner');
    changeSetting('headerImage', name + '|' + toggleState);
  });
}

function initFormValidation() {
  $("form.formValidation").validationEngine({
    validationEventTrigger: "keyup blur",
    promptPosition: "centerRight"
  });
}

Function.prototype.clone = function () {
  var fct = this;

  var clone = function () {
    return fct.apply(this, arguments);
  };

  clone.prototype = fct.prototype;

  for (var property in fct) {
    if (fct.hasOwnProperty(property) && property !== 'prototype') {
      clone[property] = fct[property];
    }
  }

  return clone;
};

function hideTipsOnTabChange() {
  $("select").ogameDropDown('hide');
  Tipped.hideAll();
}

jQuery.fn.slideFadeToggle = function (speed, easing, callback) {
  return this.animate({
    opacity: 'toggle',
    width: 'toggle'
  }, speed, easing, callback);
};

function focusOnTabChange(element, focusOnReady) {
  var focusFunction = function () {
    $(element).focus();
  };

  if (focusOnReady == true) {
    $(document).ready(focusFunction);
  }

  $(window).unbind('blur').bind('blur', focusFunction);
}
/**
 * @see http://obvcode.blogspot.de/2007/11/easiest-way-to-check-ie-version-with.html
 * @return {Number}
 */


function getIEVersion() {
  var version = 999;
  if (navigator.appVersion.indexOf("MSIE") != -1) version = parseFloat(navigator.appVersion.split("MSIE")[1]);
  return version;
}
