
function initIndex() {
  initConnectionErrorFunction();
  timerHandler.appendCallback(function () {
    localTime = new Date();
    serverTime = new Date(localTime.valueOf() + timeDiff);
    $('.OGameClock').html(getFormatedDate(serverTime.getTime(), '[d].[m].[Y] <span>[H]:[i]:[s]</span>'));
  });
  $('select').ogameDropDown();
  $('#planet .slot').hover(function () {
    $(this).addClass('slot-hover');
  }, function () {
    $(this).removeClass('slot-hover');
  });
  $('#eventboxFilled').hover(function () {
    $(this).addClass('eventboxHover');
  }, function () {
    $(this).removeClass('qeventboxHover');
  });
  $(document).undelegate('a.build-faster', 'click').delegate('a.build-faster', 'click', function () {
    var $thisObj = $(this);

    if (darkMatter < getFastBuildPrice($thisObj)) {
      errorBoxDecision(LocalizationStrings.error, LocalizationStrings.errorNotEnoughDM, LocalizationStrings.yes, LocalizationStrings.no, redirectPremium);
      return;
    }

    if (speedingUpBuildListEntry) {
      return;
    }

    speedingUpBuildListEntry = true;
    var referrerPage = $.deparam.querystring().page;
    errorBoxDecision(LocalizationStrings.notice, getOverlayText($thisObj), LocalizationStrings.yes, LocalizationStrings.no, function () {
      $.ajax({
        url: $thisObj.attr('rel'),
        data: {
          ajax: 1,
          _token: token,
          referrerPage: referrerPage
        },
        type: "POST",
        dataType: "json",
        error: function () {
          fadeBox(LocalizationStrings['error'], true);
          $thisObj.addClass('disabled');
          speedingUpBuildListEntry = false;
        },
        success: function (data) {
          token = data.newAjaxToken;

          if (data.error) {
            fadeBox(data.message, true);
            $thisObj.addClass('disabled');
            speedingUpBuildListEntry = false;
          } else {
            location.href = getRedirectLink();
          }
        }
      });
      return false;
    }, function () {
      speedingUpBuildListEntry = false;
    });
  }) // detail slides
  .undelegate('.slideIn', 'click').delegate('.slideIn', 'click', function () {
    $(".slideIn").removeClass("active");
    var id = $(this).attr("ref");
    $("a[ref='" + id + "']").addClass("active");
    Tipped.hideAll();
    $('html, body').animate({
      scrollTop: 0
    }, 500);
    gfSlider.slideIn(getElementByIdWithCache("detail"), id);
  }).undelegate('a.close_details', 'click').delegate('a.close_details', 'click', function () {
    if (window.gfSlider !== undefined) {
      gfSlider.hide(getElementByIdWithCache('detail'));
    }
  });
  $("#banner_skyscraper a.close_details").click(function () {
    changeSetting("hideBanner", $(this).attr("ref"), function () {
      $("#banner_skyscraper").remove();
    });
  });
  var wreckfield = $("#wreckFieldCountDown");

  if (wreckfield) {
    new simpleCountdown(wreckfield, wreckfield.data('duration'), null);
  }

  initHideElements();
  initOverlays();
  initThousandSeparator();
  initTooltips();
  initPlanetSorting(); // for Tablets only

  initRetinaImages(); //just during the birthday events

  initBDayEventHints();
}

function initPlanetSorting() {
  $("#planetList.sortable").sortable({
    start: function () {
      Tipped.hideAll();
    },
    stop: function () {
      Tipped.hideAll();
      changeSetting('customPlanetOrder', $(this).sortable('toArray'));
    }
  });

  if ($('.lockPlanets').hasClass('closed')) {
    $("#planetList.sortable").sortable('disable');
  }

  $('.lockPlanets').unbind('click').bind('click', function () {
    var $thisObj = $(this);
    changeSetting('planetOrderLocked', $thisObj.hasClass('open') ? 1 : 0, function () {
      var text;

      if ($thisObj.hasClass('open')) {
        $thisObj.removeClass('open').addClass('closed');
        $("#planetList.sortable").sortable('disable');
        text = LocalizationStrings.planetOrder.unlock;
      } else {
        $thisObj.removeClass('closed').addClass('open');
        $("#planetList.sortable").sortable('enable');
        text = LocalizationStrings.planetOrder.lock;
      }

      changeTooltip($thisObj, text);
    });
  });
}

function initHideElements() {
  $(document).undelegate('html', 'touchstart.hideElem click.hideElem').delegate('html', 'touchstart.hideElem click.hideElem', function (e) {
    e.stopPropagation();

    if ($(this).data('noclick')) {
      return;
    }

    if (isMobile) {
      var targetTagName = e.target.tagName.toUpperCase();

      if (!(targetTagName === 'TEXTAREA' || targetTagName === 'INPUT' || targetTagName === 'SELECT')) {
        document.activeElement.blur();
      }

      if (!$(e.target).parents('.markItUpHeader ul').length) {
        $('.markItUpHeader ul ul').hide();
      }
    } else {
      if ($(e.target).parents('.ui-dialog').length || $(e.target).parents('.tpd-tooltip').length) {
        // don't hide overlays when click was inside overlay itself or a tooltip
        // (tooltips might be part of the overlay even though they're technically located outside)
        return;
      }

      var $overlayDivs = $('.overlayDiv');

      if (typeof $overlayDivs.data('uiDialog') != "undefined") {
        // schliesse auch die Dropdowns sofern vorhanden
        var dropDowns = $overlayDivs.find('.markItUpDropMenu[id]');

        for (var i = 0; i < dropDowns.length; ++i) {
          var $innerUl = $('body>ul[rel=' + dropDowns[i].id + ']');
          $innerUl.hide();
        }

        $overlayDivs.dialog('close');

        if ($("#FederationLayer").length > 0) {
          $("#FederationLayer").remove();
        }
      }
    }
  });
}
