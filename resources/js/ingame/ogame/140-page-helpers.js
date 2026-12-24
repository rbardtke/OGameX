function reloadRightmenu(url) {
  $.get(url, {}, displayRightmenu);
}

function displayRightmenu(data) {
  $("#rechts").replaceWith(data);
  initPlanetSorting();
}

function ajaxFormSubmit(form, url, okFunction, additionalParams) {
  var params = $("#" + form + "").serialize();

  if (typeof additionalParams === 'object') {
    for (var key in additionalParams) {
      if (!additionalParams.hasOwnProperty(key)) {
        continue;
      }

      params += '&' + key + '=' + additionalParams[key];
    }
  }

  var successFunction = null;

  if (okFunction != null && typeof okFunction == "function") {
    successFunction = okFunction;
  }

  $.ajax({
    type: "POST",
    url: url,
    data: params,
    success: successFunction
  });
}

/**
 * Text written by a player, for use in HTML built as a string (also inside a quoted attribute).
 */
function escapeHtml(text) {
  const entities = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'};

  return String(text ?? '').replace(/[&<>"']/g, character => entities[character]);
}

function initConnectionErrorFunction() {
  if (isMobile) {
    document.addEventListener("deviceready", function () {
      $(document).ajaxError(function (e, xhr, settings, exception) {
        HostApp.ShowNoConnectionScreen();
      });
    }, false);
  }
}
// page: ainfo.js
function initAllianceInfo() {
  initConnectionErrorFunction();
  initTooltips();
  initOverlays();
  initHideElements();
}

$('[data-homepage-link]').on('click', function (e) {
  e.preventDefault();
  errorBoxDecision(LocalizationStrings.attention, LocalizationStrings.redirectMessage, LocalizationStrings.yes, LocalizationStrings.no, function () {
    window.location.href = 'redir.php?url=' + encodeURIComponent(allyHome);
  }, false, false);
});
