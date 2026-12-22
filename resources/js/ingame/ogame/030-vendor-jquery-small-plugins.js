/**
 * jquery.dump.js
 * @author Torkild Dyvik Olsen
 * @version 1.0
 *
 * A simple debug function to gather information about an object.
 * Returns a nested tree with information.
 *
 */
(function ($) {
  $.fn.dump = function () {
    return $.dump(this);
  };

  $.dump = function (object) {
    var recursion = function (obj, level) {
      if (!level) level = 0;
      var dump = '',
          p = '';

      for (i = 0; i < level; i++) p += "\t";

      t = type(obj);

      switch (t) {
        case "string":
          return '"' + obj + '"';
          break;

        case "number":
          return obj.toString();
          break;

        case "boolean":
          return obj ? 'true' : 'false';

        case "date":
          return "Date: " + obj.toLocaleString();

        case "array":
          dump += 'Array ( \n';
          $.each(obj, function (k, v) {
            dump += p + '\t' + k + ' => ' + recursion(v, level + 1) + '\n';
          });
          dump += p + ')';
          break;

        case "object":
          dump += 'Object { \n';
          $.each(obj, function (k, v) {
            dump += p + '\t' + k + ': ' + recursion(v, level + 1) + '\n';
          });
          dump += p + '}';
          break;

        case "jquery":
          dump += 'jQuery Object { \n';
          $.each(obj, function (k, v) {
            dump += p + '\t' + k + ' = ' + recursion(v, level + 1) + '\n';
          });
          dump += p + '}';
          break;

        case "regexp":
          return "RegExp: " + obj.toString();

        case "error":
          return obj.toString();

        case "document":
        case "domelement":
          dump += 'DOMElement [ \n' + p + '\tnodeName: ' + obj.nodeName + '\n' + p + '\tnodeValue: ' + obj.nodeValue + '\n' + p + '\tinnerHTML: [ \n';
          $.each(obj.childNodes, function (k, v) {
            if (k < 1) var r = 0;

            if (type(v) == "string") {
              if (v.textContent.match(/[^\s]/)) {
                dump += p + '\t\t' + (k - (r || 0)) + ' = String: ' + trim(v.textContent) + '\n';
              } else {
                r--;
              }
            } else {
              dump += p + '\t\t' + (k - (r || 0)) + ' = ' + recursion(v, level + 2) + '\n';
            }
          });
          dump += p + '\t]\n' + p + ']';
          break;

        case "function":
          var match = obj.toString().match(/^(.*)\(([^\)]*)\)/im);
          match[1] = trim(match[1].replace(new RegExp("[\\s]+", "g"), " "));
          match[2] = trim(match[2].replace(new RegExp("[\\s]+", "g"), " "));
          return match[1] + "(" + match[2] + ")";

        case "window":
        default:
          dump += 'N/A: ' + t;
          break;
      }

      return dump;
    };

    var type = function (obj) {
      var type = typeof obj;

      if (type != "object") {
        return type;
      }

      switch (obj) {
        case null:
          return 'null';

        case window:
          return 'window';

        case document:
          return 'document';

        case window.event:
          return 'event';

        default:
          break;
      }

      if (obj.jquery) {
        return 'jquery';
      }

      switch (obj.constructor) {
        case Array:
          return 'array';

        case Boolean:
          return 'boolean';

        case Date:
          return 'date';

        case Object:
          return 'object';

        case RegExp:
          return 'regexp';

        case ReferenceError:
        case Error:
          return 'error';

        case null:
        default:
          break;
      }

      switch (obj.nodeType) {
        case 1:
          return 'domelement';

        case 3:
          return 'string';

        case null:
        default:
          break;
      }

      return 'Unknown';
    };

    return recursion(object);
  };

  function trim(str) {
    return ltrim(rtrim(str));
  }

  function ltrim(str) {
    return str.replace(new RegExp("^[\\s]+", "g"), "");
  }

  function rtrim(str) {
    return str.replace(new RegExp("[\\s]+$", "g"), "");
  }
})(jQuery);
/*
 * jQuery plugin: fieldSelection - v0.1.1 - last change: 2006-12-16
 * (c) 2006 Alex Brem <alex@0xab.cd> - http://blog.0xab.cd
 */
(function () {
  var fieldSelection = {
    getSelection: function () {
      var e = this.jquery ? this[0] : this;
      return (
      /* mozilla / dom 3.0 */
      'selectionStart' in e && function () {
        var l = e.selectionEnd - e.selectionStart;
        return {
          start: e.selectionStart,
          end: e.selectionEnd,
          length: l,
          text: e.value.substr(e.selectionStart, l)
        };
      } || document.selection && function () {
        e.focus();
        var r = document.selection.createRange();

        if (r === null) {
          return {
            start: 0,
            end: e.value.length,
            length: 0
          };
        }

        var re = e.createTextRange();
        var rc = re.duplicate();
        re.moveToBookmark(r.getBookmark());
        rc.setEndPoint('EndToStart', re);
        return {
          start: rc.text.length,
          end: rc.text.length + r.text.length,
          length: r.text.length,
          text: r.text
        };
      } ||
      /* browser not supported */
      function () {
        return null;
      })();
    },
    setSelection: function () {
      var e = this.jquery ? this[0] : this;
      var args = arguments[0] || {};
      return (
      /* mozilla / dom 3.0 */
      'selectionStart' in e && function () {
        var start = typeof args == 'object' ? args.start : args;

        if (start != undefined) {
          e.selectionStart = start;
        }

        if (args.end != undefined) {
          e.selectionEnd = args.end;
        }

        e.focus();
        return this;
      } || document.selection && function () {
        e.focus();
        var r = document.selection.createRange();

        if (r === null) {
          return this;
        }

        var start = typeof args == 'object' ? args.start : args;

        if (start != undefined) {
          r.moveStart('character', -e.value.length);
          r.moveStart('character', start);
          r.collapse();
        }

        if (args.end != undefined) {
          r.moveEnd('character', args.end - start);
        }

        r.select();
        return this;
      } ||
      /* browser not supported */
      function () {
        e.focus();
        return jQuery(e);
      })();
    },
    replaceSelection: function () {
      var e = this.jquery ? this[0] : this;
      var text = arguments[0] || '';
      return (
      /* mozilla / dom 3.0 */
      'selectionStart' in e && function () {
        e.value = e.value.substr(0, e.selectionStart) + text + e.value.substr(e.selectionEnd, e.value.length);
        return this;
      } || document.selection && function () {
        e.focus();
        document.selection.createRange().text = text;
        return this;
      } ||
      /* browser not supported */
      function () {
        e.value += text;
        return jQuery(e);
      })();
    }
  };
  jQuery.each(fieldSelection, function (i) {
    jQuery.fn[i] = this;
  });
})();
/**
* hoverIntent is similar to jQuery's built-in "hover" function except that
* instead of firing the onMouseOver event immediately, hoverIntent checks
* to see if the user's mouse has slowed down (beneath the sensitivity
* threshold) before firing the onMouseOver event.
*
* hoverIntent r6 // 2011.02.26 // jQuery 1.5.1+
* <http://cherne.net/brian/resources/jquery.hoverIntent.html>
*
* hoverIntent is currently available for use in all personal or commercial
* projects under both MIT and GPL licenses. This means that you can choose
* the license that best suits your project, and use it accordingly.
*
* // basic usage (just like .hover) receives onMouseOver and onMouseOut functions
* $("ul li").hoverIntent( showNav , hideNav );
*
* // advanced usage receives configuration object only
* $("ul li").hoverIntent({
*	sensitivity: 7, // number = sensitivity threshold (must be 1 or higher)
*	interval: 100,   // number = milliseconds of polling interval
*	over: showNav,  // function = onMouseOver callback (required)
*	timeout: 0,   // number = milliseconds delay before onMouseOut function call
*	out: hideNav    // function = onMouseOut callback (required)
* });
*
* @param  f  onMouseOver function || An object with configuration options
* @param  g  onMouseOut function  || Nothing (use configuration options object)
* @author    Brian Cherne brian(at)cherne(dot)net
*/
(function ($) {
  $.fn.hoverIntent = function (f, g) {
    // default configuration options
    var cfg = {
      sensitivity: 7,
      interval: 100,
      timeout: 0
    }; // override configuration options with user supplied object

    cfg = $.extend(cfg, g ? {
      over: f,
      out: g
    } : f); // instantiate variables
    // cX, cY = current X and Y position of mouse, updated by mousemove event
    // pX, pY = previous X and Y position of mouse, set by mouseover and polling interval

    var cX, cY, pX, pY; // A private function for getting mouse position

    var track = function (ev) {
      cX = ev.pageX;
      cY = ev.pageY;
    }; // A private function for comparing current and previous mouse position


    var compare = function (ev, ob) {
      ob.hoverIntent_t = clearTimeout(ob.hoverIntent_t); // compare mouse positions to see if they've crossed the threshold

      if (Math.abs(pX - cX) + Math.abs(pY - cY) < cfg.sensitivity) {
        $(ob).unbind("mousemove", track); // set hoverIntent state to true (so mouseOut can be called)

        ob.hoverIntent_s = 1;
        return cfg.over.apply(ob, [ev]);
      } else {
        // set previous coordinates for next time
        pX = cX;
        pY = cY; // use self-calling timeout, guarantees intervals are spaced out properly (avoids JavaScript timer bugs)

        ob.hoverIntent_t = setTimeout(function () {
          compare(ev, ob);
        }, cfg.interval);
      }
    }; // A private function for delaying the mouseOut function


    var delay = function (ev, ob) {
      ob.hoverIntent_t = clearTimeout(ob.hoverIntent_t);
      ob.hoverIntent_s = 0;
      return cfg.out.apply(ob, [ev]);
    }; // A private function for handling mouse 'hovering'


    var handleHover = function (e) {
      // copy objects to be passed into t (required for event object to be passed in IE)
      var ev = jQuery.extend({}, e);
      var ob = this; // cancel hoverIntent timer if it exists

      if (ob.hoverIntent_t) {
        ob.hoverIntent_t = clearTimeout(ob.hoverIntent_t);
      } // if e.type == "mouseenter"


      if (e.type == "mouseenter") {
        // set "previous" X and Y position based on initial entry point
        pX = ev.pageX;
        pY = ev.pageY; // update "current" X and Y position based on mousemove

        $(ob).bind("mousemove", track); // start polling interval (self-calling timeout) to compare mouse coordinates over time

        if (ob.hoverIntent_s != 1) {
          ob.hoverIntent_t = setTimeout(function () {
            compare(ev, ob);
          }, cfg.interval);
        } // else e.type == "mouseleave"

      } else {
        // unbind expensive mousemove event
        $(ob).unbind("mousemove", track); // if hoverIntent state is true, then call the mouseOut function after the specified delay

        if (ob.hoverIntent_s == 1) {
          ob.hoverIntent_t = setTimeout(function () {
            delay(ev, ob);
          }, cfg.timeout);
        }
      }
    }; // bind the function to the two event listeners


    return this.bind('mouseenter', handleHover).bind('mouseleave', handleHover);
  };
})(jQuery);
/*
 * jQuery JSONP Core Plugin 2.4.0 (2012-08-21)
 *
 * https://github.com/jaubourg/jquery-jsonp
 *
 * Copyright (c) 2012 Julian Aubourg
 *
 * This document is licensed as free software under the terms of the
 * MIT License: http://www.opensource.org/licenses/mit-license.php
 */
(function ($) {
  // ###################### UTILITIES ##
  // Noop
  function noop() {} // Generic callback


  function genericCallback(data) {
    lastValue = [data];
  } // Call if defined


  function callIfDefined(method, object, parameters) {
    return method && method.apply(object.context || object, parameters);
  } // Give joining character given url


  function qMarkOrAmp(url) {
    return /\?/.test(url) ? "&" : "?";
  }

  var // String constants (for better minification)
  STR_ASYNC = "async",
      STR_CHARSET = "charset",
      STR_EMPTY = "",
      STR_ERROR = "error",
      STR_INSERT_BEFORE = "insertBefore",
      STR_JQUERY_JSONP = "_jqjsp",
      STR_ON = "on",
      STR_ON_CLICK = STR_ON + "click",
      STR_ON_ERROR = STR_ON + STR_ERROR,
      STR_ON_LOAD = STR_ON + "load",
      STR_ON_READY_STATE_CHANGE = STR_ON + "readystatechange",
      STR_READY_STATE = "readyState",
      STR_REMOVE_CHILD = "removeChild",
      STR_SCRIPT_TAG = "<script>",
      STR_SUCCESS = "success",
      STR_TIMEOUT = "timeout",
      // Window
  win = window,
      // Deferred
  Deferred = $.Deferred,
      // Head element
  head = $("head")[0] || document.documentElement,
      // Page cache
  pageCache = {},
      // Counter
  count = 0,
      // Last returned value
  lastValue,
      // ###################### DEFAULT OPTIONS ##
  xOptionsDefaults = {
    //beforeSend: undefined,
    //cache: false,
    callback: STR_JQUERY_JSONP,
    //callbackParameter: undefined,
    //charset: undefined,
    //complete: undefined,
    //context: undefined,
    //data: "",
    //dataFilter: undefined,
    //error: undefined,
    //pageCache: false,
    //success: undefined,
    //timeout: 0,
    //traditional: false,
    url: location.href
  },
      // opera demands sniffing :/
  opera = win.opera,
      // IE < 10
  oldIE = !!$("<div>").html("<!--[if IE]><i><![endif]-->").find("i").length; // ###################### MAIN FUNCTION ##

  function jsonp(xOptions) {
    // Build data with default
    xOptions = $.extend({}, xOptionsDefaults, xOptions); // References to xOptions members (for better minification)

    var successCallback = xOptions.success,
        errorCallback = xOptions.error,
        completeCallback = xOptions.complete,
        dataFilter = xOptions.dataFilter,
        callbackParameter = xOptions.callbackParameter,
        successCallbackName = xOptions.callback,
        cacheFlag = xOptions.cache,
        pageCacheFlag = xOptions.pageCache,
        charset = xOptions.charset,
        url = xOptions.url,
        data = xOptions.data,
        timeout = xOptions.timeout,
        pageCached,
        // Abort/done flag
    done = 0,
        // Life-cycle functions
    cleanUp = noop,
        // Support vars
    supportOnload,
        supportOnreadystatechange,
        // Request execution vars
    firstChild,
        script,
        scriptAfter,
        timeoutTimer; // If we have Deferreds:
    // - substitute callbacks
    // - promote xOptions to a promise

    Deferred && Deferred(function (defer) {
      defer.done(successCallback).fail(errorCallback);
      successCallback = defer.resolve;
      errorCallback = defer.reject;
    }).promise(xOptions); // Create the abort method

    xOptions.abort = function () {
      !done++ && cleanUp();
    }; // Call beforeSend if provided (early abort if false returned)


    if (callIfDefined(xOptions.beforeSend, xOptions, [xOptions]) === !1 || done) {
      return xOptions;
    } // Control entries


    url = url || STR_EMPTY;
    data = data ? typeof data == "string" ? data : $.param(data, xOptions.traditional) : STR_EMPTY; // Build final url

    url += data ? qMarkOrAmp(url) + data : STR_EMPTY; // Add callback parameter if provided as option

    callbackParameter && (url += qMarkOrAmp(url) + encodeURIComponent(callbackParameter) + "=?"); // Add anticache parameter if needed

    !cacheFlag && !pageCacheFlag && (url += qMarkOrAmp(url) + "_" + new Date().getTime() + "="); // Replace last ? by callback parameter

    url = url.replace(/=\?(&|$)/, "=" + successCallbackName + "$1"); // Success notifier

    function notifySuccess(json) {
      if (!done++) {
        cleanUp(); // Pagecache if needed

        pageCacheFlag && (pageCache[url] = {
          s: [json]
        }); // Apply the data filter if provided

        dataFilter && (json = dataFilter.apply(xOptions, [json])); // Call success then complete

        callIfDefined(successCallback, xOptions, [json, STR_SUCCESS, xOptions]);
        callIfDefined(completeCallback, xOptions, [xOptions, STR_SUCCESS]);
      }
    } // Error notifier


    function notifyError(type) {
      if (!done++) {
        // Clean up
        cleanUp(); // If pure error (not timeout), cache if needed

        pageCacheFlag && type != STR_TIMEOUT && (pageCache[url] = type); // Call error then complete

        callIfDefined(errorCallback, xOptions, [xOptions, type]);
        callIfDefined(completeCallback, xOptions, [xOptions, type]);
      }
    } // Check page cache


    if (pageCacheFlag && (pageCached = pageCache[url])) {
      pageCached.s ? notifySuccess(pageCached.s[0]) : notifyError(pageCached);
    } else {
      // Install the generic callback
      // (BEWARE: global namespace pollution ahoy)
      win[successCallbackName] = genericCallback; // Create the script tag

      script = $(STR_SCRIPT_TAG)[0];
      script.id = STR_JQUERY_JSONP + count++; // Set charset if provided

      if (charset) {
        script[STR_CHARSET] = charset;
      }

      opera && opera.version() < 11.60 ? (scriptAfter = $(STR_SCRIPT_TAG)[0]).text = "document.getElementById('" + script.id + "')." + STR_ON_ERROR + "()" : script[STR_ASYNC] = STR_ASYNC; // Internet Explorer: event/htmlFor trick

      if (oldIE) {
        script.htmlFor = script.id;
        script.event = STR_ON_CLICK;
      } // Attached event handlers


      script[STR_ON_LOAD] = script[STR_ON_ERROR] = script[STR_ON_READY_STATE_CHANGE] = function (result) {
        // Test readyState if it exists
        if (!script[STR_READY_STATE] || !/i/.test(script[STR_READY_STATE])) {
          try {
            script[STR_ON_CLICK] && script[STR_ON_CLICK]();
          } catch (_) {}

          result = lastValue;
          lastValue = 0;
          result ? notifySuccess(result[0]) : notifyError(STR_ERROR);
        }
      }; // Set source


      script.src = url; // Re-declare cleanUp function

      cleanUp = function (i) {
        timeoutTimer && clearTimeout(timeoutTimer);
        script[STR_ON_READY_STATE_CHANGE] = script[STR_ON_LOAD] = script[STR_ON_ERROR] = null;
        head[STR_REMOVE_CHILD](script);
        scriptAfter && head[STR_REMOVE_CHILD](scriptAfter);
      }; // Append main script


      head[STR_INSERT_BEFORE](script, firstChild = head.firstChild); // Append trailing script if needed

      scriptAfter && head[STR_INSERT_BEFORE](scriptAfter, firstChild); // If a timeout is needed, install it

      timeoutTimer = timeout > 0 && setTimeout(function () {
        notifyError(STR_TIMEOUT);
      }, timeout);
    }

    return xOptions;
  } // ###################### SETUP FUNCTION ##


  jsonp.setup = function (xOptions) {
    $.extend(xOptionsDefaults, xOptions);
  }; // ###################### INSTALL in jQuery ##


  $.jsonp = jsonp;
})(jQuery);
