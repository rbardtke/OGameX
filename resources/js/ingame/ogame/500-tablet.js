/*
 * author: Stefanie Knoth
 * description: scripts that are only needed for tablet here
 * date: 04:07:2012
 */
function tabletInitOverviewAdvice() {
  if (!isMobile) {
    return false;
  }

  var $adviceWrapper = $('.adviceWrapper');
  var $exodus = $adviceWrapper.find('#exodus-indicator, #exodus-timer');
  var $exodusProcessed = $adviceWrapper.find('#exodus-indicator-processed');
  $adviceWrapper.prev().before($exodus);
  $adviceWrapper.prev().before($exodusProcessed);
  $('#planetdata').after($adviceWrapper);
}

function tabletInitGalaxyDetails() {
  if (!isMobile) {
    return false;
  }

  var clickEls = ['js_planet', 'js_moon', 'js_debris', 'js_playerName', 'js_allyTag']; //    $('.js_detailRow').hide();

  $('.js_detailRow').css('display', 'none'); // $('.planetname, .planetname1').each(function() {
  //     $newNode = $('<div class="' + $(this).attr('class') + '"/>');
  //     $(this).prev().append($newNode);
  //     $newNode.html($(this).html());
  //     $(this).remove();
  // });

  $('.js_detailRow').each(function (i) {
    i = $(this).attr('rel');

    for (var j = 0; j < clickEls.length; j++) {
      var currEl = $('.' + clickEls[j] + i);

      if (currEl === undefined || currEl.length == 0) {
        if (i == 16) continue;
        if (i == 17) continue;
        return;
      }

      if (currEl.attr('class').indexOf('js_no_action') >= 0) {
        continue;
      }

      currEl.unbind();
      currEl.bind('click.planet', function (e) {
        if ($(this).hasClass('active')) {
          $('.row *.active').removeClass('active'); //                    $('.js_detailRow').hide();

          $('.js_detailRow').css('display', 'none');
        } else {
          $('.row *.active').removeClass('active');
          if ($('.bdaySlotBox')) $('.bdaySlotBox .name').removeClass('active'); //                    $('.js_detailRow').hide();

          $('.js_detailRow').css('display', 'none'); //Show Detailbox for clicked Element

          if ($(this).html().trim()) {
            $(this).addClass('active');

            if ($(this).attr('class').indexOf('js_planet') >= 0) {
              //                            $('.js_detailRowPlanet'+ i).toggle().find('.active_row_details_content');
              elem = '.js_detailRowPlanet' + i;
            } else if ($(this).attr('class').indexOf('js_moon') >= 0) {
              //                            $('.js_detailRowMoon'+ i).toggle();
              elem = '.js_detailRowMoon' + i;
            } else if ($(this).attr('class').indexOf('js_debris') >= 0) {
              //                            $('.js_detailRowDebris'+ i).toggle();
              elem = '.js_detailRowDebris' + i;
            } else if ($(this).attr('class').indexOf('js_playerName') >= 0) {
              //                            $('.js_detailRowPlayer'+ i).toggle();
              elem = '.js_detailRowPlayer' + i;
            } else if ($(this).attr('class').indexOf('js_allyTag') >= 0) {
              //                            $('.js_detailRowAlliance'+ i).toggle();
              elem = '.js_detailRowAlliance' + i;
            }

            $(elem).css('display', 'table-row');
          }
        }
      });
    }
  });
  $("a.planetMoveIcons").bind('click', function (e) {
    e.stopPropagation();
  });
}

function tabletToggleTechtreeInfos(id) {
  if (!isMobile) {
    return false;
  }

  var $techtree = $("div.techtree[data-id='" + id + "']");
  var $techDiv = $techtree.find('.techImage a');
  $techDiv.each(function () {
    var $thisObj = $(this);
    var colorClass = $thisObj.parent().hasClass('built') ? "undermark" : "overmark";
    var techName = $thisObj.data('tech-name');
    var techType = $thisObj.data('tech-type');
    $thisObj.append('<div class="short_info" style="display: none"><span class="' + colorClass + '">' + techName + '</span><br/>' + techType + '</div>');
  });

  if ($techDiv.length) {
    $techtree.append($('<a id="toggleDetails" href="javascript:void(0)" class="btn_blue">' + LocalizationStrings.moreDetails + '</a>').click(function () {
      var $shortInfo = $techtree.find('.short_info');

      if ($shortInfo.is(':visible')) {
        $(this).text(LocalizationStrings.moreDetails);
      } else {
        $(this).text(LocalizationStrings.lessDetails);
      }

      $shortInfo.toggle();
    }));
  }
}

function tabletInitEmpire() {
  if (!isMobile) {
    return false;
  }

  var width = $('#mainWrapper').width();
  width = width < 1024 ? '1024' : width;
  $('#outerWrapper').width(width);
  $('.reset').hide();
}

function tabletInitPayment() {
  if (!isMobile) {
    return false;
  }

  $("#payment").parent('.overlayDiv').dialog('option', 'title', paymentLoca.title);
  document.addEventListener("deviceready", function () {
    $("#mobilePayment a.js_buyPacket").unbind('click').bind('click', function () {
      HostApp.StartPayment($(this).attr("ref"), userData.id, constants.name, constants.language);
    });

    HostApp.OnPaymentFinished = function () {
      getAjaxResourcebox(function (resources) {
        fadeBox(paymentLoca.success, false);
        $("#payment").parent().dialog('close');
        $("#planet #content .level span").attr('class', 'undermark').text(gfNumberGetHumanReadable(resources.darkmatter.amount, isMobile));
      });
    };

    HostApp.OnPaymentFailed = function () {
      fadeBox(paymentLoca.error, true);
    };
  }, false);
}

function tabletInitGalaxy() {
  if (!isMobile) {
    return false;
  }

  $("#galaxyContent").wipetouch({
    wipeLeft: function (e) {
      if (!$("#galaxyLoading:visible").length) {
        submitOnKey('ArrowLeft');
      }
    },
    wipeRight: function (e) {
      if (!$("#galaxyLoading:visible").length) {
        submitOnKey('ArrowRight');
      }
    },
    preventDefault: false,
    preventDefaultWhenTriggering: true,
    moveX: 180,
    moveY: 60
  });
}

function initRetinaImages() {
  // we only want to replace images if we're on a retina display:
  if ($('.js_replace2x').css('font-size') == "1px") {
    $('img.js_replace2x').each(function () {
      $(this).attr('src', $(this).attr('rel'));
    });
  }
}
