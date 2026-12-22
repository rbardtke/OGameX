const IPI = {
  config: null,
  loadingIndicator: null,
  highlights: [],
  highlightSteps: [],
  highlightStepIndex: 0,
  ipiCall: (url, callback) => {
    IPI.loadingIndicator.show();
    $.get(url, {}, data => {
      IPI.loadingIndicator.hide();
      const result = JSON.parse(data);
      token = result.newAjaxToken ?? token;

      if (typeof result.success === "undefined" || result.success !== true) {
        if (typeof result.error !== "undefined") {
          fadeBox(result.error, true);
        }

        return;
      }

      callback(result);
    });
  },
  trackTask: taskId => {
    IPI.ipiCall(IPI.config.trackTaskUrl + "&token=" + (token ?? "0") + "&taskId=" + taskId, result => {
      const taskElements = document.querySelectorAll('.ipiTaskItem');
      taskElements.forEach(taskElement => {
        const taskTrackElement = taskElement.querySelector('.ipiTaskItemTrack');
        const currentState = taskElement.getAttribute('data-state') ?? 'none';

        if (parseInt(taskElement.getAttribute('data-taskid')) === taskId) {
          taskElement.setAttribute('data-state', currentState === 'none' ? 'tracked' : 'none');
          taskTrackElement.textContent = currentState === 'none' ? IPI.config.loca.LOCA_IPI_UNTRACK_TASK : IPI.config.loca.LOCA_IPI_TRACK_TASK;
          IPI.showTaskDescription(taskElement);
          return;
        }

        if (currentState === 'tracked') {
          taskElement.setAttribute('data-state', 'none');
          taskTrackElement.textContent = IPI.config.loca.LOCA_IPI_TRACK_TASK;
        }
      });

      if (typeof result.trackedAction !== 'undefined') {
        const actionTitle = result.trackedAction?.title ?? '';
        const actionHighlights = result.trackedAction?.highlights ?? [];
        IPI.updateCurrentAction(actionTitle, actionHighlights);
      }
    });
  },
  collectTask: taskId => {
    IPI.ipiCall(IPI.config.collectTaskUrl + "&token=" + (token ?? "0") + "&taskId=" + taskId, result => {
      IPI.markTaskAsCollected(document.querySelector('.ipiTaskItem[data-taskid="' + taskId + '"]'));

      if (typeof result.unclaimedRewards !== 'undefined') {
        const collectHint = document.querySelector('#ipiOverviewChapters .ipiChapterItem.active .ipiHintCollect');

        if (parseInt(result.unclaimedRewards) > 0) {
          collectHint.textContent = result.unclaimedRewards;
        } else {
          collectHint.remove();
        }
      }

      getAjaxResourcebox();
      fadeBox(result.claimedRewardsRendered ?? '', false);
    });
  },
  collectChapter: chapterId => {
    if (chapterId <= 0) {
      console.error("Invalid ChapterId: " + chapterId);
      return;
    }

    IPI.ipiCall(IPI.config.collectChapterUrl + "&token=" + (token ?? "0") + "&chapterId=" + chapterId, result => {
      const collectChapterElement = document.querySelector('#ipiOverviewChapterRewards .ipiOverviewCollectRewards');
      collectChapterElement.classList.add('disabled');
      collectChapterElement.textContent = IPI.config.loca.LOCA_IPI_CHAPTER_COLLECTED;
      document.querySelectorAll('.ipiTaskItem:not([data-state="collected"])').forEach(IPI.markTaskAsCollected);
      getAjaxResourcebox();
      fadeBox(result.claimedRewardsRendered ?? '', false);
    });
  },
  initIpiLayer: config => {
    IPI.config = config;
    IPI.loadingIndicator = $("#ipiOverviewContent").ogameLoadingIndicator();
    document.querySelectorAll('.ipiOverviewSelectChapter').forEach(linkElement => {
      linkElement.addEventListener('click', event => IPI.loadingIndicator.show());
    });
    const taskItems = document.querySelectorAll('.ipiTaskItem');
    taskItems.forEach(taskItem => {
      const taskId = parseInt(taskItem.getAttribute('data-taskid') ?? 0);
      taskItem.querySelector('.ipiTaskItemTitle')?.addEventListener('click', event => {
        if (taskItem.classList.contains('active')) {
          IPI.hideTaskDescription(taskItem);
          return;
        }

        IPI.showTaskDescription(taskItem);
      });

      if (taskItem.getAttribute('data-state') === 'tracked') {
        IPI.showTaskDescription(taskItem);
      }

      if (taskId === 5001 && taskItem.getAttribute('data-state') !== 'collected') {
        IPI.showTaskDescription(taskItem);
      }

      const trackElement = taskItem.querySelector('.ipiTaskItemTrack');
      trackElement.addEventListener('click', event => {
        if (IPI.config === null) {
          console.error("IPI Config missing");
          return;
        }

        const state = taskItem.getAttribute('data-state') ?? 'none';

        if (taskId <= 0) {
          console.error("Invalid TaskId: " + taskId);
          return;
        }

        switch (state) {
          case 'none':
          case 'tracked':
            IPI.trackTask(taskId);
            break;

          case 'completed':
            IPI.collectTask(taskId);
        }
      });
      const collectElement = taskItem.querySelector('.ipiOverviewCollectRewards');
      collectElement.addEventListener('click', event => {
        if (taskItem.getAttribute('data-state') !== 'completed') {
          return;
        }

        IPI.collectTask(taskId);
      });
      const progressElement = taskItem.querySelector('.ipiTaskItemProgress');
      const progress = parseInt(progressElement.getAttribute('data-progress') ?? 0);
      const total = parseInt(progressElement.getAttribute('data-total') ?? 0);

      if (progress > 0 && total > 0 && total >= progress) {
        const progressPercent = progress / total * 100;
        let progressColor = '#5a5716';
        let backgroundColor = 'transparent';

        if (progressPercent >= 100) {
          progressColor = '#4f4f4f';
        }

        progressElement.style.background = `linear-gradient(90deg, ${progressColor} ${progressPercent}%, ${backgroundColor} ${progressPercent}%)`;
      }

      const ipiMenuWrapper = document.querySelector('#ipiMenuWrapper');

      if (ipiMenuWrapper !== null) {
        changeTooltip(ipiMenuWrapper, '');
      }
    });
    const collectChapterElement = document.querySelector('#ipiOverviewChapterRewards .ipiOverviewCollectRewards');
    collectChapterElement.addEventListener('click', event => {
      if (IPI.config === null) {
        console.error("IPI Config missing");
        return;
      }

      if (collectChapterElement.classList.contains('disabled')) {
        return;
      }

      const target = parseInt(collectChapterElement.getAttribute('data-target') ?? 0);

      if (target <= 0) {
        console.error("Invalid ChapterId: " + target);
        return;
      }

      IPI.collectChapter(target);
    });
  },
  showTaskDescription: taskItem => {
    taskItem.classList.add('active');
    const contentElement = taskItem.querySelector('.ipiTaskItemContent');
    $(contentElement).slideDown();
  },
  hideTaskDescription: taskItem => {
    taskItem.classList.remove('active');
    const contentElement = taskItem.querySelector('.ipiTaskItemContent');
    $(contentElement).slideUp();
  },
  markTaskAsCollected: taskElement => {
    const taskTrackElement = taskElement.querySelector('.ipiTaskItemTrack');
    taskElement.setAttribute('data-state', 'collected');
    taskTrackElement.textContent = IPI.config.loca.LOCA_IPI_TASK_COLLECTED;
    const claimTaskRewardsButton = taskElement.querySelector('.ipiTaskItemContentCollect .claimTaskRewards');
    claimTaskRewardsButton.textContent = IPI.config.loca.LOCA_IPI_TASK_COLLECTED;
    claimTaskRewardsButton.classList.add('disabled');
  },
  addHighlight: highlightName => {
    if (typeof highlightName === 'object' && highlightName.length > 0) {
      IPI.highlightSteps = highlightName;
      IPI.highlightStepIndex = 0;
      return IPI.addHighlight(highlightName[IPI.highlightStepIndex]);
    }

    const targets = document.querySelectorAll('.ipiHintable[data-ipi-hint="' + highlightName + '"]');

    if (targets.length <= 0) {
      return false;
    }

    targets.forEach(target => {
      target.classList.add('ipiHintActive');
    });
    return true;
  },
  nextHighlightStep: event => {
    if (IPI.highlightSteps.length <= 0 || IPI.highlightStepIndex >= IPI.highlightSteps.length) {
      return;
    }

    const step = event.target.getAttribute('data-ipi-highlight-step');
    const previousHighlights = document.querySelectorAll('.ipiHintActive[data-ipi-hint="' + step + '"]');

    if (previousHighlights.length <= 0) {
      return;
    }

    previousHighlights.forEach(target => {
      target.classList.remove('ipiHintActive');
    });
    IPI.highlightStepIndex += 1;
    IPI.addHighlight(IPI.highlightSteps[IPI.highlightStepIndex]);
  },
  initIpiHighlights: highlights => {
    IPI.highlights = highlights;
    IPI.refreshHighlights();
    document.querySelectorAll('[data-ipi-highlight-step]').forEach(target => {
      if (target.nodeName.toLowerCase() === 'input') {
        target.addEventListener('change', IPI.nextHighlightStep);
        return;
      }

      target.addEventListener('click', IPI.nextHighlightStep);
    });
  },
  refreshHighlights: () => {
    document.querySelectorAll('.ipiHintable.ipiHintActive').forEach(target => {
      target.classList.remove('ipiHintActive');
    }); //this approach is more friendly to old browsers, since they do not support Array.toReversed yet

    const tmpHighlights = Array.from(IPI.highlights).reverse();

    for (highlight of tmpHighlights) {
      if (typeof highlight === 'object') {
        let highlightAdded = false;
        highlight.forEach(sub => highlightAdded = IPI.addHighlight(sub) || highlightAdded);

        if (highlightAdded === true) {
          break;
        }

        continue;
      }

      if (IPI.addHighlight(highlight) === true) {
        break;
      }
    }
  },
  updateCurrentAction: (title, highlights) => {
    const currentTaskComponent = document.querySelector('#ipimenucomponent .ipiMenuBody');
    const currentTaskFooter = document.querySelector('#ipimenucomponent .ipiMenuFooter');
    currentTaskComponent.textContent = title;

    if (title === '') {
      currentTaskComponent.classList.add('hidden');
      currentTaskFooter.classList.add('hidden');
    } else {
      currentTaskComponent.classList.remove('hidden');
      currentTaskFooter.classList.remove('hidden');
    }

    IPI.highlights = highlights;
    IPI.refreshHighlights();
  },
  initializeMenuContent: ipiMenuConfig => {
    $.ajax({
      url: ipiMenuConfig.ipiMenuContentUrl
    }).done(response => {
      IPI.populateMenuContent(response);
    }).fail(() => {
      fadeBox(result.error, true);
      return false;
    });
    $('.ipiMenuBody').mouseover();
    IPI.initIpiHighlights(ipiMenuConfig.highlights);
  },
  populateMenuContent: content => {
    $('#ipiMenuWrapper').html(content);
  },
  updateMenuContent: content => {
    if (typeof content.unclaimedRewards !== 'undefined') {
      const collectHint = $('#ipimenucomponent .ipiHintCollect');

      if (parseInt(content.unclaimedRewards) > 0) {
        collectHint.textContent = content.unclaimedRewards;
      } else {
        collectHint.remove();
      }
    }

    if (typeof content.trackedAction !== 'undefined') {
      const actionTitle = content.trackedAction?.title ?? '';
      const actionHighlights = content.trackedAction?.highlights ?? [];
      IPI.updateCurrentAction(actionTitle, actionHighlights);
    }
  }
};
/**
 * Save the current sort order to the cookie
 *
 * @param string destination
 */
function saveImperiumOrder(destination, isMoon) {
  var typeName = "impSortOrder";

  if (isMoon) {
    typeName = "impSortOrderMoon";
  }

  $.ajax({
    url: saveUrl,
    method: "post",
    dataType: "json",
    data: {
      ajax: 1,
      type: typeName,
      planets: $(destination).sortable('toArray')
    }
  });
}
/**
 * Reset the current sort order
 *
 */


function clearImperiumOrder() {
  $.ajax({
    url: saveUrl,
    method: "post",
    dataType: "json",
    data: {
      ajax: 1,
      type: 'reset'
    },
    success: function (data) {
      if (!data.error) {
        location.reload();
      }
    }
  });
}
/**
 * Generates the summary column for the imperium overview table
 *
 * @see createImperiumHtml()
 * @param array data
 * @return string
 */


function createSummaryHtml(data) {
  // Some variables we use
  var content = '';
  var planet = null;
  var value = 0;
  var i = 0;
  var key = '';
  content = content + '<div class="planetHead">' + '<div class="planetname">' + data.translations.summary + '</div>' + '<div class="planetImg"><img src="/img/icons/7efb2e73ca11d2344bbed43668da10.jpg"/></div>' + '<div class="planetData">' + '<ul>' + '<li class="coords textLeft"></li>' + '<li class="fields textRight"></li>' + '</ul>' + '</div>' + '<div class="clearfloat"></div>' + '</div>'; // Generate the content

  for (group in data.groups) {
    content = content + '<div class="row"></div>' + '<div class="values ' + group + ' group' + group + '">';

    for (i = 0; key = data.groups[group][i]; i++) {
      if (data.translations.planets[key] == null) {
        continue;
      }

      var production = {
        hourly: 0,
        daily: 0,
        weekly: 0
      };

      if (key == 'name') {
        value = data.translations.summary;
      } else {
        value = 0;

        if (group == "research") {
          if (!isNaN(data.planets[0][key])) {
            value = data.planets[0][key];
          }
        } else {
          $.each(data.planets, function () {
            planet = this;

            if (!isNaN(planet[key])) {
              value = value + parseInt(planet[key]);

              if (group == "supply" && !isNaN(planet['production']['hourly'][key - 1])) {
                production.hourly += planet['production']['hourly'][key - 1];
                production.daily += planet['production']['daily'][key - 1];
                production.weekly += planet['production']['weekly'][key - 1];
              }
            }
          });
        }
      }

      if (group == "supply" || group == "station") {
        value = "&#x00F8; " + tsdpkt(round(value / data.planets.length, 1));
      } else if (group == "items") {
        value = "&nbsp;";
      } else {
        value = tsdpkt(value);
      }

      if (group == "supply" && key != "name" && production.hourly > 0) {
        var tooltip = '<table>' + "<tr><td>" + data.translations.production.hourly + ':</td><td style=&quot;text-align: right;&quot;>' + tsdpkt(production.hourly) + "</td></tr>" + "<tr><td>" + data.translations.production.daily + ':</td><td style=&quot;text-align: right;&quot;>' + tsdpkt(production.daily) + "</td></tr>" + "<tr><td>" + data.translations.production.weekly + ':</td><td style=&quot;text-align: right;&quot;>' + tsdpkt(production.weekly) + "</td></tr></table>";
        tooltip = tooltip.replace(/</, "&lt;").replace(/>/, "&gt;");
        content = content + '<div class="tooltipRight ' + key + '" title="' + tooltip + '">' + value + '</div>';
      } else {
        content = content + '<div class="' + key + '">' + value + '</div>';
      }
    }

    content = content + '</div>';
  } // Add the outer div to the output


  content = '<div id="planet0" class="planet summary">' + content + '</div>';
  return content;
}
/**
 * Generates the first header column for the imperium table
 *
 * @see createImerpiumHtml()
 * @param array data
 * @return string
 */


function createHeaderHtml(data) {
  // Some variables we use
  var content = '';
  var i = 0;
  var key = '';
  content = content + '<div id="wrapTL">' + '<div id="tab-left">' + '<a id="planetsTab" href="javascript:void(0);" class="active" title="">' + '<span>' + data.translations['planetsTab'] + '</span>' + '</a>' + '<a id="moonsTab" href="javascript:void(0);" title="" class="">' + '<span>' + data.translations['moonsTab'] + '</span>' + '</a>' + '</div>' + '</div>'; // Generate the content

  for (group in data.groups) {
    content = content + '<div id="' + group + '" class="firstCat headers ' + group + ' headers' + group + '" group="' + group + '">' + '<h3 class="open">' + '<span>' + data.translations.groups[group] + '</span>' + '</h3>' + '<ul class="secondCat ' + group + ' group' + group + '">';

    for (i = 0; key = data.groups[group][i]; i++) {
      if (data.translations.planets[key] == null) {
        continue;
      }

      content += '<li class="' + key + '">';

      if (data.translations.planets[key + '_full'] != data.translations.planets[key]) {
        content += '<span class="tooltipLeft" title="' + data.translations.planets[key + '_full'] + '">' + data.translations.planets[key] + '</span>';
      } else {
        content += '<span>' + data.translations.planets[key] + '</span>';
      }

      content += '</li>';
    }

    content = content + '</ul>' + '</div>';
  } // Add the outer div to the output


  content = '<div id="empireTab">' + '<div class="wrapTab">' + '<div class="tab-part01"></div>' + '<h2>' + data.translations.header + '</h2>' + '<span class="reset"><img src="/img/icons/f805c477d15ae3131b7c39c7d70e48.gif" width="16" height="16"><a href="javascript:void(0);" onClick="clearImperiumOrder(); return false;">' + data.translations.reset + '</a></span>' + '<div class="wrapCorner"></div>' + '<br class="clearfloat"/>' + '</div>' + '</div>' + '<div class="header">' + content + '</div>'; // Return the content

  return content;
}
/**
 * Generates all the planet columns for the imperium overview table
 *
 * @see createImperiumHtml()
 * @param array data
 * @return string
 */


function createPlanetsHtml(data) {
  // Some basic variables we use
  var planet = '';
  var shortname = '';
  var content = '';
  var headerKey = '';
  var newContent = '';
  var i = 0;
  var key = ''; // Iterate over the planets

  $.each(data.planets, function () {
    planet = this;
    content = '';
    headerKey = '';
    shortname = planet.name.length > 13 ? planet.name.substr(0, 11) + '...' : planet.name;
    content += '<div class="planetHead">';

    if (planet.name != shortname) {
      content += '<div class="planetname tooltip" title="' + planet.name + '">' + shortname + '</div>';
    } else {
      content += '<div class="planetname">' + shortname + '</div>';
    }

    if (isMobile) {
      content += '<div class="planetImg"><img class="' + planet.border + '" src="' + planet.image + '"/></div>' + '<div class="planetData">' + '<div class="planetDataTop odd">' + '<ul>' + '<li class="coords textLeft"><a class="dark_highlight_tablet" href="' + planet.coordinatesLink + '" >' + planet.coordinates + '</a></li>' + '<li class="coords">' + '<span class="dark_highlight_tablet energy tooltipRight" title="' + (planet.type == 3 ? planet.diameterTooltip : planet.energyTooltip) + '">' + (planet.type == 3 ? "\u2300: " + planet.diameter : planet.energyDescr + planet.energy) + '</span>' + '</li>' + '</ul>' + '</div>' + '<div class="planetDataTop">' + '<ul class="planet_data_2">' + '<li class="fields textLeft">' + planet.fieldUsed + '/' + planet.fieldMax + '</li>' + '<li class="fields textLeft">' + planet.temperature + '</li>' + '</ul>' + '</div>' + '</div>' + '<div class="clearfloat"></div>' + '</div>';
    } else {
      content += '<div class="planetImg"><img class="' + planet.border + '" src="' + planet.image + '"/></div>' + '<div class="planetData">' + '<div class="planetDataTop odd">' + '<ul>' + '<li class="coords textLeft"><a href="' + planet.coordinatesLink + '" >' + planet.coordinates + '</a></li>' + '<li class="fields textRight">' + planet.fieldUsed + '/' + planet.fieldMax + '</li>' + '</ul>' + '</div>' + '<div class="planetDataTop">' + '<ul>' + '<li class="coords textLeft">' + (planet.type == 3 ? planet.diameterDescr : planet.energyDescr) + '</li>' + '<li class="coords textRight">' + (planet.type == 3 ? planet.diameter : planet.energy) + '</li>' + '</ul>' + '</div>' + '<div class="planetDataBottom odd">' + '<ul>' + '<li class="fields textCenter">' + planet.temperature + '</li>' + '</ul>' + '</div>' + '</div>' + '<div class="clearfloat"></div>' + '</div>';
    } // Generate the content


    for (var group in data.groups) {
      content = content + '<div class="row"></div>' + '<div class="values ' + group + ' group' + group + '">';

      for (i = 0; key = data.groups[group][i]; i++) {
        key = String(key); // We have some special html for this!

        if (planet[key + '_html'] != null) {
          key = key + '_html';
        } // Define the header key


        headerKey = key;

        if (key.substring(key.length - 5) == '_html') {
          headerKey = key.substring(0, key.length - 5);
        }

        content = content + '<div class="' + headerKey + '">' + planet[key] + '</div>';
      }

      content = content + '</div>';
    } // And add the planet to the planetlist


    newContent = newContent + '<div id="planet' + this.id + '" class="planet">' + content + '</div>';
  });
  return newContent;
}
/**
 * Generates the imperium overview table
 *
 * @param string destination
 * @param string loading
 * @param array data
 */


function createImperiumHtml(destination, loading, data, isMoon) {
  // Set width to wrapper
  var planetCount = 0;

  if (typeof data.planets != "undefined") {
    planetCount = data["planets"].length;
  }

  var wrapperWidth = 345 + planetCount * 165;
  $("#mainWrapper").attr("style", "width: " + wrapperWidth + "px"); // Show the loading "screen"

  $(loading).show(); // Lets build up the new content

  var newContent = createHeaderHtml(data) + '<div class="planetWrapper">' + createPlanetsHtml(data) + createSummaryHtml(data) + '</div>' + '<br class="clearfloat"/>'; // Update the destination with the new content

  $(destination).append(newContent); // Finally we need the whole planetlist to be sortable

  $(destination + ' .planetWrapper').sortable({
    start: function () {
      removeTooltip(getTooltipSelector());
    },
    update: function () {
      saveImperiumOrder(destination + ' .planetWrapper', isMoon);
    }
  }).disableSelection(); // Make the groups clickable and load the toggle state

  for (group in data.groups) {
    $(destination + ' .headers' + group).click(function () {
      var selector = destination + ' .group' + $(this).attr('group');
      var selectorHeader = "#" + $(this).attr('group') + " h3";
      $(selector).toggle();
      $(selectorHeader).removeClass('openhover').removeClass('closehover').removeClass('close').removeClass('open');

      if ($(selector).attr('style').toLowerCase().substr(9, 4) == 'none') {
        $(selectorHeader).addClass("close");
        $.cookie('impToggleState' + $(this).attr('group'), '1', {
          expires: 365
        });
      } else {
        $(selectorHeader).addClass("open");
        $.cookie('impToggleState' + $(this).attr('group'), '0', {
          expires: 365
        });
      }
    });
    var cookie = $.cookie('impToggleState' + group);

    if (cookie != null && cookie == '1') {
      $("#" + group + " > h3").removeClass('open');
      $("#" + group + " > h3").addClass('close');
      $(destination + ' .group' + group).toggle();
    }
  } // Hide the loading "screen"


  $(loading).hide();
  var summaryIndex = $.inArray(0, empireOrder);

  if (summaryIndex > -1) {
    $('.planetWrapper .planet:eq(' + summaryIndex + '):not(:last-child)').before($("#planet0"));
  } // Load Tooltips


  initTooltips();
}

function displayMessage(response) {
  // bei Upgrades steht in der response nur 1 oder nichts... nichts was man anzeigen sollte. also nur reload
  location.reload(true); // true == NICHT aus dem Cache ^^
}

function doUpgrade(technologyId, planetId, mode, listId, showSlotWarning) {
  let warning;

  if (planetType === 1) {
    warning = LocalizationStrings.lastSlotWarningMoon;
  } else {
    warning = LocalizationStrings.lastSlotWarningPlanet;
  }

  if (showSlotWarning && lastBuildingSlot.shouldWarnForTechnologyId(technologyId)) {
    errorBoxDecision(LocalizationStrings.attention, warning, LocalizationStrings.yes, LocalizationStrings.no, function () {
      executeBuildAction(technologyId, planetId, mode, listId);
    });
  } else {
    executeBuildAction(technologyId, planetId, mode, listId);
  }
}

function executeBuildAction(technologyId, planetId, mode, listId) {
  if (mode === 1) {
    buildListActionBuild(technologyId, null, null, null, planetId);
  } else if (mode === 3) {
    buildListActionDemolish(technologyId, planetId);
  } else if (mode === 2 && listId) {
    buildListActionCancel(technologyId, listId, planetId);
  }
}

function initEmpire() {
  initConnectionErrorFunction();
  $(".secondCat").each(function () {
    $(this).find('li:last').addClass("catbox-end");
  });
  $('.values').each(function () {
    if (!$(this).hasClass('groupitems')) {
      $(this).find('div:even').addClass('even');
      $(this).find('div:odd').addClass('odd');
      $(this).find('div:last').addClass('box-end');
    }

    if ($(this).children().hasClass('equipment')) {
      $(this).children('.equipment').addClass('box-end');
    }
  });
  $("#settings li:last").addClass("set-end");
  $('.header h3').hover(function () {
    $(this).addClass($(this).attr('class') + 'hover');
  }, function () {
    $(this).removeClass('openhover').removeClass('closehover');
  });
  $('.header h3').click(function () {
    $(this).removeClass('openhover').removeClass('closehover');
    var actualClass = $(this).attr('class');

    if (actualClass == "open") {
      $(this).addClass("close");
    } else {
      $(this).addClass("open");
    }

    $(this).removeClass(actualClass);
  });
  $(".planet").hover(function () {
    $(this).addClass("move");
  }, function () {
    $(this).removeClass("move");
  });
  $('.values div img').hover(function () {
    $(this).addClass('imghover');
  }, function () {
    $(this).removeClass('imghover');
  });
  $("#planetsTab").click(function () {
    window.location.href = empireUrl + "&planetType=0";
  });

  if (moonCount > 0) {
    $("#moonsTab").click(function () {
      window.location.href = empireUrl + "&planetType=1";
    });
  } else {
    $("#moonsTab").addClass('nomoons');
  }

  if (planetType == 1) {
    $("#planetsTab").removeClass('active');
    $("#moonsTab").addClass('active');
  }

  initBuffBarEmpire();
}

function initBuffBarEmpire() {
  $('.empireItems').removeClass('hidden');
}

function changeSetting(key, value, success, error, showError) {
  $.ajax({
    type: 'POST',
    url: changeSettingsLink,
    dataType: 'json',
    data: {
      _token: changeSettingsToken,
      key: key,
      value: value
    },
    success: function (data) {
      changeSettingsToken = data.newToken;

      if (data.message.length > 0) {
        fadeBox(data.message, data.error);
      }

      if (!data.error && typeof success == 'function') {
        success();
      } else if (data.error && typeof error == 'function') {
        error();
      }
    },
    error: function (data) {
      if (typeof showError == 'undefined' || showError) {
        fadeBox(LocalizationStrings['error'], true);
      }

      if (data.error && typeof error == 'function') {
        error();
      }
    }
  });
}
