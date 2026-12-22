function initItemActivation(currItemUuid) {
  inventoryObj.initalizeSlider(inventoryObj.items_inventory, "js_activeItemSlider", 395, 172, ' ', true, ' ', true, true);

  if (typeof currItemUuid == 'undefined' || currItemUuid.length == 0 || currItemUuid == 1) {
    // we can use this selector, because all Items in the set can be activated
    var $firstItem = $('.item_img_box .detail_button').filter(':first'); // there can only be no items if we're on a moon:

    if ($firstItem.length === 0) {
      $('#noItems').show();
      $('#itemDetailBox').hide();
      return;
    } else {
      $.bbq.pushState({
        'item': $firstItem.attr('ref')
      });
    }
  } else {
    $.bbq.pushState({
      'item': currItemUuid
    });
    $(window).trigger('hashchange');
  } // show cooldown for all active items:


  $('#activeBuffDetails .js_is_active').each(function () {
    $durationEl = $(this).parent().siblings('.js_duration');
    $pusherEl = $(this).parent().siblings('.pusher');
    startCooldown($durationEl, $pusherEl, 75);
  });
  $(document).undelegate('#activeBuffDetails .detail_button', 'click.updateItemDetails').delegate('#activeBuffDetails .detail_button', 'click.updateItemDetails', function () {
    if ($(this).hasClass('active')) {
      return;
    }

    $('#activeBuffDetails .detail_button').removeClass('active');
    $(this).addClass('active');
    $.bbq.pushState({
      'item': $(this).attr('ref')
    });
  }).undelegate('#activeBuffDetails .build-it', 'click.activateItem').delegate('#activeBuffDetails .build-it', 'click.activateItem', function () {
    activateItem($(this).attr('ref'));
  }).undelegate('#activeBuffDetails .buyAndActivate.dm.build-it_disabled', 'click.activateItem').delegate('#activeBuffDetails .buyAndActivate.dm.build-it_disabled', 'click.activateItem', function () {
    if (vacation) {
      return;
    }

    var uuid = $(this).attr('ref');

    if ($("#js_activeItemSlider>li a[ref='" + uuid + "']").length == 0) {
      return;
    }

    errorBoxDecision(LocalizationStrings.error, translation.buyDMDecision, LocalizationStrings.yes, LocalizationStrings.no, function () {
      window.location.href = $("#darkmatter_box a").attr("href");
    });
  }).undelegate('#activeBuffDetails .close_detail', 'click.changeHash').delegate('#activeBuffDetails .close_detail', 'click.changeHash', function () {
    $.bbq.pushState({
      'item': ''
    });
  });
}

function initBuffBar() {
  let slider = $('.sliderWrapper .active_items');
  slider.anythingSlider({
    buildNavigation: false,

    /* keine navigation zu einzelnen seiten */
    buildStartStop: false,

    /* keine start oder stop buttons */
    infiniteSlides: false,

    /* round robin abschalten */
    stopAtEnd: true
    /* zurueckspulen verhindern */

  });
  slider.removeClass('hidden');
  $(window).unbind("hashchange.openBuffBar").bind("hashchange.openBuffBar", function (hash) {
    var url = $.deparam.fragment(hash.fragment);

    if (typeof url['item'] != 'undefined') {
      var $activateItem = $('#buffBar .activate_item');
      $("#buffBar a").removeClass('active');
      var itemUuid = url['item'];

      if (itemUuid != '') {
        if ($("#activeBuffDetails:visible").length) {
          if (typeof inventoryObj.items_inventory[itemUuid] == 'undefined') {
            var $firstItem = $('#activeBuffDetails .detail_button').filter(':first');
            $.bbq.pushState({
              'item': $firstItem.attr('ref')
            });
            return;
          }

          $("#buffBar a[ref='" + url['item'] + "']").addClass('active');
          $activateItem.addClass('active');
          $('#noItems').hide();
          $('#itemDetailBox').show();
          updateItemDetails(itemUuid);
        } else {
          $("#buffBar a[ref='" + url['item'] + "']").addClass('active');
          $activateItem.addClass('active');
          gfSlider.slideIn(getElementByIdWithCache("detail"), itemUuid);
        }
      } else {
        if ($('#activeBuffDetails .detail_button').filter(':first').length === 0) {
          $('#noItems').show();
          $('#itemDetailBox').hide();
        }

        $("#activeBuffDetails .close_details").click();
        $activateItem.removeClass('active');
      }
    }
  });
  $(document).undelegate('#buffBar a', 'click.openDetails').delegate('#buffBar a', 'click.openDetails', function () {
    if ($(this).hasClass('active')) {
      $.bbq.pushState({
        'item': ''
      });
    } else {
      $.bbq.pushState({
        'item': $(this).attr('ref')
      });
    }
  });
  $('#buffBar').unbind('click.openDetails').bind('click.openDetails', function (event) {
    if (!$(event.target).is('#buffBar .activate_item') && !$(event.target).is('.arrow a')) {
      $('#buffBar .activate_item').click();
    }
  });
  $('#buffBar .active_items div:not(.activate_item)').each(function () {
    $durationEl = $(this).find('.js_duration');
    $pusherEl = $(this).find('.pusher');
    startCooldown($durationEl, $pusherEl, 32);
  });
  $(window).trigger('hashchange');
}

function getItem(uuid) {
  if (typeof inventoryObj.items_inventory[uuid] != 'undefined') {
    return inventoryObj.items_inventory[uuid];
  }

  return null;
}

function updateItemDetails(uuid) {
  var item = getItem(uuid);
  $('#activeBuffDetails .detail_button').removeClass('active');
  $('#activeBuffDetails .detail_button[ref="' + uuid + '"]').addClass('active');
  $('#activeBuffDetails .js_itemName').html(item.name);
  $('#activeBuffDetails .js_itemEffect').html(item.effect);
  $('#activeBuffDetails .js_itemAmount').html(item.amount);

  if (item.firstStatus) {
    $('#activeBuffDetails .js_itemDurationStatus').html(translation.durationType[item.firstStatus]);
  } else {
    $('#activeBuffDetails .js_itemDurationStatus').html(translation.durationType.effecting);
  }

  if (item.duration) {
    if (item.durationExtension) {
      $('#activeBuffDetails .js_itemDuration').html(formatTimeWrapper(item.duration, 2, true, " ", false, "") + item.durationExtension);
    } else {
      $('#activeBuffDetails .js_itemDuration').html(formatTimeWrapper(item.duration, 2, true, " ", false, ""));
    }
  } else if (item.duration === null) {
    if (item.moonOnlyItem) {
      $('#activeBuffDetails .js_itemDuration').html(translation.permanentMoon);
    } else {
      $('#activeBuffDetails .js_itemDuration').html(translation.permanent);
    }
  } else {
    $('#activeBuffDetails .js_itemDuration').html(translation.now);
  }

  if (item.timeLeft) {
    $('#activeBuffDetails .js_itemTimeLeftTxt').show();
    $('#activeBuffDetails .js_itemTimeLeft').html(formatTimeWrapper(item.timeLeft, 2, true, " ", false, ""));
  } else {
    $('#activeBuffDetails .js_itemTimeLeftTxt').hide();
  }

  var $activateBtn = $('#activationButton');
  $activateBtn.attr('ref', uuid);
  $activateBtn.removeClass('buyAndActivate activateItem build-it_disabled build-it dm bp').addClass(item.currency);

  if (item.amount > 0) {
    $activateBtn.addClass('activateItem').html('<span>' + (item.timeLeft > 0 && item.extendable ? translation.extend : translation.activate) + '</span>').addClass(item.canBeActivated ? 'build-it' : 'build-it_disabled');
  } else {
    var buyString = item.timeLeft > 0 && item.extendable ? translation.buyAndExtend : translation.buyAndActivate;
    buyString = buyString.replace(/%price%/, tsdpkt(item.costs));
    buyString = buyString.replace(/%currency%/, translation.currencies[item.currency]);
    $activateBtn.addClass('buyAndActivate').html('<span>' + buyString + '</span>').addClass(item.canBeBoughtAndActivated && item.hasEnoughCurrency ? 'build-it' : 'build-it_disabled');
  }
}

let startedActivation = false;

function noHandlerItemActivation() {
  startedActivation = false;
}

function activateItem(uuid) {
  if (startedActivation) {
    return;
  }

  startedActivation = true;
  var dataObject = {
    _token: token,
    itemUuid: uuid,
    referrerPage: $.deparam.querystring().page
  };
  var item = getItem(uuid);
  let action = 'buyAndActivate';

  if (item.amount > 0) {
    action = 'activate';
  }

  function updateItemAjax() {
    $.ajax({
      cache: false,
      url: inventoryObj.inventoryUrl + `&itemUuid=${uuid}&action=${action}`,
      data: dataObject,
      type: "GET",
      dataType: "json",
      success: function (data, textStatus, jqXHR) {
        token = data.newAjaxToken;

        if (data.status != 'success') {
          fadeBox(data.message, true);
          return;
        }

        if (data.reload) {
          location.href = getRedirectLink();
          return;
        }

        fadeBox(data.message, false);

        if (data.buff !== false) {
          // animate buff activation
          var item = getItem(data.buff);
          var isNew = true;
          var $activeItems = $('.active_items');
          var activeItemsSlider = $activeItems.data('AnythingSlider');
          var $buffElement;
          $activeItems.find('li a').removeClass('active');
          $activeItems.find('li a.activate_item').addClass('active'); // Prolong existing buff

          $activeItems.find('div[data-id=' + data.buffId + ']').each(function () {
            $(this).hide().show('pulsate').find('a').addClass('active');
            isNew = false;
            $buffElement = $(this);
          }); // Add a new buff

          if (isNew == true) {
            var $newItem = $('<div data-uuid="' + data.buff + '" data-id="' + data.buffId + '">' + '<div class="js_duration" style="display: none;"></div>' + '<a href="javascript:void(0);" ref="' + data.buff + '" class="detail_button slideIn active_item active r_' + data.item.rarity + ' border3px tooltipHTML" title=\'' + data.tooltip + '\'>' + '<div class="pusher" style="height: 0%; "></div>' + '<img src="/cdn/img/item-images/' + data.item.image + '-small.png" alt=""/>' + '</a>' + '</div>');
            var numberOfVisibleItemsInARow = 14; // gleicher Name in PHP
            // Store the number of the currently viewed page
            // In case the new item is appended to the page we already see, do not animate the slider
            // when switching to the new last page after repagination

            var currentSliderPage = activeItemsSlider.currentPage;
            var sliderAnimationTime = activeItemsSlider.options.animationTime; // If the new item leads to removal of existing buffs, handle that first

            if (data.upgraded) {
              $activeItems.find('div[data-id=' + data.upgraded + ']').remove();
            } // Add new item


            var numberOfBuffsInLastPage = $activeItems.children().last().children().length;

            if (numberOfBuffsInLastPage < numberOfVisibleItemsInARow) {
              // Item can be appended to existing last page
              $newItem.hide().appendTo($activeItems.children().last()).show('pulsate');

              if (currentSliderPage == activeItemsSlider.pages) {
                activeItemsSlider.options.animationTime = 0;
              }

              activeItemsSlider.gotoPage(activeItemsSlider.pages);

              if (currentSliderPage == activeItemsSlider.pages) {
                activeItemsSlider.options.animationTime = sliderAnimationTime;
              }
            } else {
              // Item does not fit into last page, so create new page
              $newItem = $newItem.hide().wrap('<li/>');
              $newItem.parent().appendTo($activeItems).children().last();
              activeItemsSlider.updateSlider();

              if (currentSliderPage == activeItemsSlider.pages) {
                activeItemsSlider.options.animationTime = 0;
              }

              activeItemsSlider.gotoPage(activeItemsSlider.pages);

              if (currentSliderPage == activeItemsSlider.pages) {
                activeItemsSlider.options.animationTime = sliderAnimationTime;
              }

              $newItem.show('pulsate');
            }

            $buffElement = $newItem;
          } else {
            var $oldItem = $('<div data-uuid="' + item.ref + '" data-id="' + data.buffId + '">' + '<div class="js_duration" style="display: none;"></div>' + '<a href="javascript:void(0);" ref="' + item.ref + '" class="detail_button slideIn active_item active r_' + data.item.rarity + ' border3px tooltipHTML" title="' + data.item.toolTip + '">' + '<div class="pusher" style="height: 0%; "></div>' + '<img src="/cdn/img/item-images/' + item.image + '-small.png" alt=""/>' + '</a>' + '</div>');
            var upgradedUuid = item.ref;
            $activeItems.find('div[data-uuid=' + upgradedUuid + ']').remove();
            $oldItem.hide().appendTo($activeItems.children().last()).show('pulsate');
            $buffElement = $oldItem;
          }

          var $pusherElement = $buffElement.find('.pusher');
          var $durationElement = $buffElement.find('.js_duration');
          $durationElement.attr('data-total-duration', data.duration).text(data.item.timeLeft);
          startCooldown($durationElement, $pusherElement, 32); // renew item buff box

          getAjaxResourcebox();
          $.ajax({
            type: "POST",
            url: detailUrl,
            data: {
              type: uuid
            },
            beforeSend: function () {
              $('#detailWrapper .detail_screen').html('<div id="techDetailLoading"></div>');
            },
            success: function (data) {
              $('#detailWrapper .detail_screen').html(data);
            }
          });
        }

        startedActivation = false;
      },
      error: function (data) {
        fadeBox("Error!", true);
        startedActivation = false;
      }
    });
  }

  if (item.isAnUpgrade) {
    errorBoxDecision(LocalizationStrings.activateItem.upgradeItemQuestionHeader, LocalizationStrings.activateItem.upgradeItemQuestion, LocalizationStrings.yes, LocalizationStrings.no, updateItemAjax, noHandlerItemActivation);
  } // character class items need extra confirmation box
  else if (item.isCharacterClassItem) {
    if (item.amount > 0) {
      errorBoxDecision(LocalizationStrings.notice, LocalizationStrings.characterClassItem.activateItemQuestion.replace('#characterClassName#', item.name), LocalizationStrings.yes, LocalizationStrings.no, updateItemAjax, noHandlerItemActivation);
    } else {
      errorBoxDecision(LocalizationStrings.notice, LocalizationStrings.characterClassItem.buyAndActivateItemQuestion.replace('#characterClassName#', item.name).replace('#darkmatter#', tsdpkt(item.costs)), LocalizationStrings.yes, LocalizationStrings.no, updateItemAjax, noHandlerItemActivation);
    }
  } // same as character class items
  else if (item.isAllianceClassItem) {
    if (item.amount > 0) {
      fetchDataAboutCurrentAllianceClass(item.name, updateItemAjax, 'activateItemQuestion', null);
    } else {
      fetchDataAboutCurrentAllianceClass(item.name, updateItemAjax, 'buyAndActivateItemQuestion', item.costs);
    }
  } else {
    updateItemAjax();
  }
}

function initEmpireEquipment() {
  $(".overview_equipment .item_img_box .hidden").each(function () {
    startCooldown($(this), $(this).parent().parent().find('.pusher'), 32);
  });
}

function startCooldown($durationEl, $pusherEl, maxHeight) {
  if ($.trim($durationEl.text()).match(/^\d+$/)) {
    var countdown = new countdownWithTickFunction($durationEl[0], parseInt($.trim($durationEl.text())), parseInt($durationEl.attr("data-total-duration")), function () {
      location.href = getRedirectLink(); // reload, damit das item verschwindet
    }, function (duration, totalDuration) {
      var faktor = 1 - duration / totalDuration;
      var realHeight = Math.floor(maxHeight * faktor);
      $pusherEl.css("height", realHeight + "px");
    });
  }
}

let activatingItem = false;
