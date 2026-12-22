var cancelProduction_id;
var production_listid;

function cancelProduction(id, listid, question) {
  cancelProduction_id = id;
  production_listid = listid;
  errorBoxDecision(loca.LOCA_ALL_NETWORK_ATTENTION, "" + question + "", loca.LOCA_ALL_YES, loca.LOCA_ALL_NO, cancelProductionStart);
}

function cancelProductionStart() {
  window.location.replace(urlCancleBuilding + '&techid=' + cancelProduction_id + '&listid=' + production_listid);
}
function submitOnKey(keyCode) {
  selectShipsPerFleet("0");

  if (keyCode === 'ArrowLeft') {
    system = system > 1 ? parseInt(system) - 1 : maxSystems;

    if (isMobile) {
      loadContent(galaxy, system);
    } else {
      loadContentNew(galaxy, system);
    }
  } else if (keyCode === 'ArrowRight') {
    system = system < maxSystems ? parseInt(system) + 1 : 1;

    if (isMobile) {
      loadContent(galaxy, system);
    } else {
      loadContentNew(galaxy, system);
    }
  } else if (keyCode === 'ArrowDown') {
    galaxy = galaxy > 1 ? parseInt(galaxy) - 1 : maxGalaxies;

    if (isMobile) {
      loadContent(galaxy, system);
    } else {
      loadContentNew(galaxy, system);
    }
  } else if (keyCode === 'ArrowUp') {
    galaxy = galaxy < maxGalaxies ? parseInt(galaxy) + 1 : 1;

    if (isMobile) {
      loadContent(galaxy, system);
    } else {
      loadContentNew(galaxy, system);
    }
  }
}

function keyevent(ev) {
  let keyCode;
  let focusElement = $(":focus");

  if (focusElement.closest('.ui-dialog').length) {
    return true;
  }

  if (focusElement.closest('.chat_box_textarea').length) {
    return true;
  }

  if (ev) {
    keyCode = ev.key;
  } else {
    return true;
  }

  submitOnKey(keyCode);
}

function launchMissiles(response) {
  var data = $.parseJSON(response);
  token = data.newAjaxToken;
  updateOverlayToken('phalanxSystemDialog', data.newAjaxToken);
  updateOverlayToken('phalanxDialog', data.newAjaxToken);

  if (data["status"]) {
    $("#missileValue").html(data["rockets"]);
    getAjaxEventbox();
  }

  errorBoxAsArray(data["errorbox"]);
  $("#rocketattack").closest('.ui-dialog-content').remove();
}

function movePlanet(url, data, reloadPage) {
  function movePlanetExecute() {
    $.post(url, data, function (res) {
      if (res.error == '') {
        fadeBox(galaxyLoca.reservationSuccess, false);
        setTimeout('reload_page("' + reloadPage + '")', 3000);
      } else {
        fadeBox(res.error, true);
      }
    }, "json");
  }

  errorBoxDecision(galaxyLoca.questionTitle, galaxyLoca.question, LocalizationStrings.yes, LocalizationStrings.no, movePlanetExecute);
}
