function initBuyResourceOverlay(isLastBuildingSlot, showLastBuildingSlotWarning, localization) {
  $('.close_buyResourceOverlay').on('click', function () {
    $('#buyResourceOverlayBody').closest('.ui-dialog').find('.ui-icon-closethick').click();
  });

  var sendStuff = function () {
    if (isLastBuildingSlot && showLastBuildingSlotWarning) {
      errorBoxDecision(localization.allNetworkAttention, localization.slotWarning, localization.allYes, localization.allNo, sendDMAcceptanceForm);
    } else {
      sendDMAcceptanceForm();
    }
  };

  $('#premiumConfirmButton').on('click', function (event) {
    event.preventDefault();
    sendStuff();
  });
  $(document).on("ajaxShowOverlay", function (event) {
    $('#premiumConfirmButton').focus();
  });
  $('#premiumConfirmButton').on('keyup', function (event) {
    event.stopPropagation();

    if (event.keyCode == 13) {
      sendStuff();
    }
  });
}

function sendDMAcceptanceForm() {
  $('#premiumAcceptForm').submit();
}

function openBuyResourceDialog(buyResourceDialogLink) {
  openOverlay(buyResourceDialogLink, {
    'class': "buyResourceDialog"
  });
}

function abortBuyResource() {
  $('.overlaydiv .abort_button').on('click', function () {
    $('.overlaydiv').dialog('close');
  });
}

function initBuyResources() {
  refreshBars('bar_container', 'filllevel_bar');
  $('.fill_resource').on('click', '.fillup', onChangeToPremium).on('click', '.btn_premium', submitBuyRequest);
  $('.fillup').on('keyup', '.resource_name input', handleInputForResourcePackages);
  initThousandSeparator();
}

function onChangeToPremium(e) {
  var $btn = $(e.currentTarget).find('.btn_blue'),
      $fillup = $btn.closest('.fillup'),
      $premiumBar = $btn.closest('.fill_resource_ctn').find('.premium_bar'); // reset

  $('.fillup').removeClass('premium').parent().find('.current_stock span').removeClass('premium_txt').each(function () {
    // color of the current amount of the selected resource
    var $this = $(this);
    $this.text($this.data('currentAmount')); // reset stock text to current amount
  });
  $('.fill_resource .btn_premium').html(loca.fillUpResource).attr('class', 'btn_blue');
  $('.premium_bar').css('width', '0%').data('premiumPercent', 0); // do not highlight disabled buttons

  if ($btn.attr('disabled') === 'disabled') {
    return;
  }

  updateBuyTextAndActivatePackage($btn, $fillup);
  $fillup.parent().find('.current_stock span').addClass('premium_txt') // color of the current amount of the selected resource
  .text($btn.data('newValueFormatted')); // set stock text to the amount the player will have after buying the package

  $premiumBar.data('premiumPercent', $btn.data('premiumPercent'));
  changeTooltip($premiumBar, '+' + tsdpkt(Math.floor($btn.data('premiumValue'))));
  refreshBars('bar_container', 'filllevel_bar', 'premium_bar');
}

function submitBuyRequest(event, confirmedProductionLoweredWarning) {
  let $btn = $(event.currentTarget),
      userInputAmounts = {},
      changed = false;

  if ($('.buy_resources.content_inner').hasClass('productionBasedPackages') && $btn.data('sufficientDarkMatter') === 0) {
    redirectBuyPremium();
    return;
  }

  if (typeof confirmedProductionLoweredWarning === 'undefined') {
    confirmedProductionLoweredWarning = false;
  } else {
    $btn = confirmedProductionLoweredWarning;
    confirmedProductionLoweredWarning = true;
  }

  let isCapped = parseInt($btn.data('isCapped')),
      productionLowered = parseInt($btn.data('productionLowered'));
  $btn.parents('.fillup').find('.resource_box').each(function () {
    let $elem = $(this);
    let resourceName = $elem.find('.resource_name > input').data('resourceType');
    let $input = $elem.find('.resource_name input');
    userInputAmounts[resourceName] = parseInt($input.val().split(LocalizationStrings.thousandSeperator).join(''));
    changed = changed || $input.data('original') !== userInputAmounts[resourceName];
  });

  if (changed === false) {
    userInputAmounts = {};
  }

  if (productionLowered && confirmedProductionLoweredWarning !== true) {
    errorBoxDecision(loca.buyNow, loca.warnProductionLowered, loca.yes, loca.no, function () {
      submitBuyRequest(event, $btn);
    });
    return;
  }

  if (isCapped === 1 && changed === false) {
    // this can only happen for production based packages
    errorBoxDecision(loca.buyNow, loca.warnCapped, loca.yes, loca.no, function () {
      reallySubmitBuyRequest($btn);
    });
    return;
  }

  reallySubmitBuyRequest($btn, userInputAmounts);
}

function reallySubmitBuyRequest($btn, userInputAmounts) {
  let costs = $btn.data('premiumCosts'),
      itemuuid = $btn.data('itemuuid');
  $.ajax({
    url: buyResourcesLink,
    data: {
      itemUuid: itemuuid,
      costs: costs,
      _token: token,
      userInputAmounts: userInputAmounts
    },
    type: "POST",
    dataType: "json",
    success: function (dataFromBuy) {
      token = dataFromBuy.newAjaxToken;

      if (dataFromBuy.status === 'failure') {
        let error = dataFromBuy.errors[0] || undefined;

        if (error && error.message) {
          fadeBox(error.message, true);
        } else {
          fadeBox(loca["error"], true);
        }

        return;
      } else {
        window.location.reload();
      }
    },
    error: function () {}
  });
}

function handleInputForResourcePackages(e) {
  let regex;

  if (LocalizationStrings.thousandSeperator === '.') {
    regex = new RegExp('\\' + LocalizationStrings.thousandSeperator, 'g');
  } else {
    regex = new RegExp(LocalizationStrings.thousandSeperator, 'g');
  }

  let $input = $(e.target),
      val = parseInt($input.val().replace(regex, '')) || 0,
      original = $input.data('original'),
      modified = false;

  if (e.which !== 75 && e.which >= 65 && e.which <= 90) {
    // prevent a-z. "k" is handled before.
    val = 0;
    modified = true;
  }

  if (val > original) {
    val = original;
    modified = true;
  }

  if (modified === true) {
    $input.val(tsdpkt(val));
  }

  updateCostsAfterUserModification($input);
}

function updateCostsAfterUserModification($clickedInput) {
  let $package = $clickedInput.parents('.fillup'),
      $button = $package.find('.btn_wrap>a'),
      $priceDisplay = $package.find('.premium_txt'),
      $resourceBoxes = $package.find('.resource_box'),
      newPrice = 0,
      darkMatter = $('.buy_resources').data('darkMatter');
  $resourceBoxes.each(function () {
    let $input = $(this).find('.resource_name input');
    let currentInputValue = parseInt($input.val().split(LocalizationStrings.thousandSeperator).join('')) || 0;
    let currentPrice = 0;

    if ($input.data('original') > 0) {
      currentPrice = Math.round($input.data('originalPrice') * currentInputValue / $input.data('dailyProduction'));
    }

    if (currentInputValue > 0 && currentPrice < $button.data('minPremiumCosts')) {
      currentPrice = $button.data('minPremiumCosts');
    }

    newPrice += currentPrice;
  });
  $priceDisplay.html(tsdpkt(newPrice));
  $button.data('premiumCosts', newPrice);

  if (darkMatter < newPrice) {
    $priceDisplay.addClass('overmark');
    $button.data('sufficientDarkMatter', 0);
  } else {
    $priceDisplay.removeClass('overmark');
    $button.data('sufficientDarkMatter', 1);
  } // switch text and set to premium


  updateBuyTextAndActivatePackage($button, $package);
}

function updatePercentageBasedPackages(dataFromBuy, myPackageType, $myButton, $currentPackage, $largePackageNumber) {
  if (!dataFromBuy['isBuyable']) {
    $myButton.attr('disabled', 'disabled');
    $currentPackage.attr('disabled', 'disabled');
    $currentPackage.addClass('disabled');
  }

  $myButton.data('premiumCosts', dataFromBuy['costs']);
  $myButton.data('premiumValue', dataFromBuy['resources']);
  $myButton.data('newValueFormatted', dataFromBuy['newValueFormatted']);

  if (dataFromBuy['displayCosts']) {
    $currentPackage.find('.fillup_cost .premium_txt').html(dataFromBuy['formattedCosts']);
  } else {
    $currentPackage.find('.fillup_cost').addClass('overmark').html('-'); // also kills span with .premium_txt
  }

  if (myPackageType === $largePackageNumber) {
    var buyButtonClass = $myButton.data('buyButtonClass');

    if (!dataFromBuy['isCapped'] && $currentPackage.children("." + buyButtonClass).length) {
      // package was capped but isn't capped anymore
      $currentPackage.children("." + buyButtonClass).removeClass(buyButtonClass).addClass('fillup_100percent');
      $currentPackage.children('.fillup_txt').html(loca.fillUpTo);
    }
  }
}

function updateProductionBasedPackages(collectionData, myPackageType, $myButton, $currentPackage, darkMatter) {
  if (!collectionData['isBuyable']) {
    $myButton.attr('disabled', 'disabled');
    $currentPackage.attr('disabled', 'disabled');
    $currentPackage.addClass('disabled');
    $currentPackage.find('.fillup_cost').addClass('overmark').html('-');
  } else if (darkMatter < collectionData['displayCosts']) {
    $currentPackage.find('.fillup_cost .premium_txt').addClass('overmark').html(tsdpkt(collectionData['displayCosts']));
    $currentPackage.find('.btn_wrap>a').data('sufficientDarkMatter', 0);
  } else {
    $currentPackage.find('.fillup_cost .premium_txt').html(tsdpkt(collectionData['displayCosts']));
  }

  $myButton.data('premiumCosts', collectionData['displayCosts']);
  $currentPackage.find('.resource_box').each(function () {
    let $box = $(this);

    for (let resourceName in collectionData['amounts']) {
      if ($box.find('.resource_img').hasClass(resourceName)) {
        let $amountDisplay = $box.find('.resource_name');
        $amountDisplay.find('input').val(collectionData['amounts'][resourceName]).data('original', collectionData['amounts'][resourceName]);

        if (collectionData['isResourceCapped'][resourceName]) {
          $amountDisplay.addClass('overmark');
        }

        if (collectionData['isCapped']) {
          $myButton.data('isCapped', 1);
        } else {
          $myButton.data('isCapped', 0);
        }
      }
    }
  });
}

function updateBuyTextAndActivatePackage($buttonElem, $package) {
  $buttonElem.html(!$('.buy_resources.content_inner').hasClass('productionBasedPackages') || $buttonElem.data('sufficientDarkMatter') ? loca.buyNow : loca.getDM).attr('class', 'btn_premium small');
  $package.addClass('premium');
}
