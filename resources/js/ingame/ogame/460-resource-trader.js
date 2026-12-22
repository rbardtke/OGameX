function initResourceTrader() {
  $(".big_tabs").tabs({
    activate: hideTipsOnTabChange
  });
  $('.resource_link').on('click', onSelectResource);
  $('.btn_calltrader').on('click', callTrader);
}

function onSelectResource(e) {
  var $resource = $(e.currentTarget); // if trader was not previously selected

  if (!$resource.hasClass('active')) {
    // mark new resource as active
    $('.resource_link').removeClass('active');
    $resource.addClass('active'); // blue
    // make the button sharp

    $('.btn_calltrader').attr('disabled', false).data('offerId', $resource.data('resourceId'));
    var $getNewTrader = $('.getNewTraderDiv'); // if the get-new-trader-button is hidden XOR we click on the resource of our last (still active) trader

    if ($getNewTrader.hasClass('hidden') && !$resource.hasClass('oldTraderActive') || !$getNewTrader.hasClass('hidden') && $resource.hasClass('oldTraderActive')) {
      // switch visibility of get-new-trader-button and open-last-trader-button
      $getNewTrader.parent().children().toggleClass('hidden');
    }
  }
}

function showTradeNowButton() {
  if ($("#callTrader").hasClass("traderActive")) {
    $("#callTrader").show();
  } else {
    $("#callTrader").hide();
  }
}
/* ******** Code from Old Trader = Resource Trader ******* */


function calcCosts(id, amount) {
  return Math.ceil(amount * factor[offer_id] / factor[id]);
}

function calcInputFromCosts(id, amount) {
  return Math.max(Math.floor(amount / factor[offer_id] * factor[id]), 0);
}

function setValue(id, value) {
  if (offer_id == id) {
    $("#" + id + "_value_label").html(number_format(value, 0, loca['decimalPoint'], loca['thousandsSeparator']));
  } else {
    formatNumber("#" + id + '_value', value);
  }
}

function checkValue(id) {
  setValue(id, Math.min(getValue($("#" + id + "_value").val()), Math.round(freeStorage[id])));
  free_id = 6 - id - offer_id;
  offer_costs = calcCosts(free_id, getValue($("#" + free_id + "_value").val()));
  costs = calcCosts(id, getValue($("#" + id + "_value").val()));
  freeOfferCosts = Math.round(offer_amount - offer_costs);

  if (costs > freeOfferCosts) {
    setValue(id, calcInputFromCosts(id, freeOfferCosts));
    costs = calcCosts(id, getValue($("#" + id + "_value").val()));
  }

  offer_costs = offer_costs + costs;
  setValue(offer_id, offer_costs);
  document.getElementById(id + '_storage').innerHTML = number_format(freeStorage[id] - getValue($("#" + id + "_value").val()), 0, loca['decimalPoint'], loca['thousandsSeparator']);
}

function setMaxValue(id) {
  setValue(id, freeStorage[id]);
  checkValue(id);
}

function callTrader(e) {
  if ($(e.currentTarget).attr('disabled') == 'disabled') {
    return;
  }

  var id = $(e.currentTarget).data('offerId'),
      askOverwrite = $(e.currentTarget).data('askOverwrite');

  if (typeof askOverwrite == 'undefined') {
    askOverwrite = true;
  }

  if (darkMatter < traderCosts) {
    errorBoxDecision(LocalizationStrings.error, loca.errorNotEnoughDM, LocalizationStrings.yes, LocalizationStrings.no, redirectBuyPremium);
    return;
  }

  function newTrader() {
    if (!$('.call_trader_box .getNewTraderDiv').hasClass('hidden')) {
      $('.call_trader_box').children().toggleClass('hidden');
    }

    $('.resource_list .resource_link').removeClass('oldTraderActive').filter(function (index) {
      return $(this).data('resourceId') == id;
    }).addClass('oldTraderActive'); // remove class from all resources, add to active trader

    $.post(traderCallLink, {
      offer_id: id,
      _token: token
    }, function (data) {
      data = $.parseJSON(data);
      token = data.newAjaxToken;

      if (data["status"] == "1") {
        $('#callTrader').show().addClass('traderActive');
        traderObj.reloadResources();
        $("#callTrader").addClass("traderActive").show();
        openOverlay(traderOverlayLink, {
          'class': "traderlayer"
        });
        var $activeTrader = $("#activeTrader");
        var resourceName = "metal";
        var headline = loca.traderResourceTitleMetal;

        switch (id) {
          case 2:
            resourceName = "crystal";
            headline = loca.traderResourceTitleCrystal;
            break;

          case 3:
            resourceName = "deut";
            headline = loca.traderResourceTitleDeuterium;
            break;
        }

        $activeTrader.find('.left_content #material').attr('class', resourceName);
        $activeTrader.find('p.stimulus').html(headline);
        $activeTrader.show();
        $("#boxHeader, #boxFooter").show();
      } else {
        errorBoxAsArray(data["errorbox"]);
      }
    });
  }

  if (askOverwrite && $("#callTrader").is(':visible')) {
    errorBoxDecision(loca.traderResourceNewQuestionHeadline, loca.traderResourceNewQuestion, LocalizationStrings.yes, LocalizationStrings.no, newTrader);
  } else {
    newTrader();
  }
}

function tradeDone(data) {
  data = $.parseJSON(data);
  token = data.token;

  if (data.status === true) {
    closeTradeResourcesOverlay();
  }

  errorBoxAsArray(data["errorbox"]);
}

function closeTradeResourcesOverlay(doNotDisableCallTrader) {
  $(".overlayDiv.traderlayer").remove();
  traderObj.reloadResources();

  if (!doNotDisableCallTrader) {
    $('.call_trader_box').children().toggleClass('hidden');
    $("#callTrader").removeClass('traderActive').hide();
    $('.btn_calltrader').attr('disabled', true);
    $('.resource_link').removeClass('oldTraderActive active');
    $("#activeTrader").hide();
  }
}
function closeSearch() {
  if (currentPage !== undefined) {
    if (currentPage == 'fleet1' || currentPage == 'fleet2') {
      $('a#continue').focus();
    } else if (currentPage == 'fleet3') {
      $('a#start').focus();
    }
  }
}
