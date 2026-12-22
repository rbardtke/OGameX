/**
 * Created by christian.wiedemann on 15.03.2016.
 */
var TECHID_REPAIR_DOCK = 36;
var burnUpCountDownForStationScreen = {};
var repairTimeDownForStationScreen = {};

function displayBurnUpEnquiry() {
  var button = $("input.burnUpButton");
  errorBoxDecision(button.data("loca_box_text"), button.data("loca_decision_text"), button.data("loca_yes"), button.data("loca_no"), function () {
    $.ajax({
      url: button.data("url"),
      success: function (result) {
        var decoded = jQuery.parseJSON(result);

        if (decoded.success) {
          fadeBox(decoded.reason, false, function () {});
          redirectSpaceDock();
        } else {
          fadeBox(decoded.reason, true, function () {});
        }
      }
    });
  }, function () {});
}

function startWreckFieldRepairs() {
  var button = $("input.startRepairsButton");
  $.ajax({
    url: button.data("url"),
    success: function (result) {
      var decoded = jQuery.parseJSON(result);

      if (decoded.success) {
        fadeBox(decoded.reason, false, function () {});
        redirectSpaceDock();
      } else {
        fadeBox(decoded.reason, true, function () {});
      }
    }
  });
}

function reCommissionShips() {
  var button = $("input.reCommissionButton");
  $.ajax({
    url: button.data("url"),
    success: function (result) {
      var decoded = jQuery.parseJSON(result);

      if (decoded.success) {
        fadeBox(decoded.reason, false, function () {});
        redirectSpaceDock();
      } else {
        fadeBox(decoded.reason, true, function () {});
      }
    }
  });
}

function registerBurnUpCountDown(elementId) {
  var burnUpCountDownElement = $(elementId);
  var duration = $(elementId).data('duration');

  if (duration > 0) {
    if (!burnUpCountDownForStationScreen[elementId]) {
      burnUpCountDownForStationScreen[elementId] = new simpleCountdown(burnUpCountDownElement, duration, function () {
        location.reload();
      });
    }
  }
}

function registerRepairTimeCountDown(elementId) {
  var repairTimeCountDownElement = $(elementId);
  var duration = $(elementId).data('duration');

  if (duration > 0) {
    if (!repairTimeDownForStationScreen[elementId]) {
      repairTimeDownForStationScreen[elementId] = new simpleCountdown(repairTimeCountDownElement, duration, function () {
        location.reload();
      });
    }
  }
}

$(document).on("click", "div.burnUpButton", displayBurnUpEnquiry);
$(document).on("click", "div.startRepairsButton", startWreckFieldRepairs);
$(document).on("click", "div.reCommissionButton", reCommissionShips);
$(document).on("ajaxShowElement", function (event, tid) {
  if (tid == TECHID_REPAIR_DOCK) {
    registerBurnUpCountDown("#burnUpCountDownForStationScreen");
    registerRepairTimeCountDown("#repairTimeCountDownForStationScreen");
  }
});
$(document).on("ajaxShowOverlay", function (event) {
  registerBurnUpCountDown("#burnUpCountDownForRepairOverlay");
  registerRepairTimeCountDown("#repairTimeCountDownForRepairOverlay");
});
