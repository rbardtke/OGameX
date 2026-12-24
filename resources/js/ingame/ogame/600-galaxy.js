
function discoverPlanet(url, data, success = () => {}) {
  const discover = () => {
    $.post(url, data, function (res) {
      token = res.newAjaxToken;

      if (typeof res.response.success !== 'undefined' && res.response.success === true) {
        getAjaxEventbox();
        success();
        getAjaxResourcebox();
      }

      displayMiniFleetMessage(res.response);
      const discoveryIcons = Array.from(document.getElementsByClassName('planetDiscover'));
      discoveryIcons.forEach(icon => {
        if (icon.classList.contains('position' + res.response.coordinates.position)) {
          return;
        }

        if (res.response.discovery.canSendDiscovery !== true) {
          $(icon).replaceWith(`
                        <div class="planetDiscoverIcons planetDiscoverUnavailable tooltip icon js_hideTipOnMobile"
                            title="${res.response.discovery.canSendDiscovery}">
                        </div>
                    `);
          return;
        }

        const titleText = galaxyLoca.discoverySend + " " + res.response.discovery.discoveryCount;
        icon.title = titleText;
        changeTooltip(icon, titleText);
      });
      const targetIcon = $('.planetDiscover.position' + res.response.coordinates.position);
      targetIcon.replaceWith(`<div class="planetDiscoverIcons planetDiscoverUnavailable tooltip icon js_hideTipOnMobile"
                    title="${galaxyLoca.discoveryUnderway}">
                </div>`);
      document.getElementById('galaxyHeaderDiscoveryCount').innerHTML = res.response.discovery.galaxyHeader.LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT;
    }, "json");
  };

  if (showDiscoveryWarning) {
    errorBoxDecision(galaxyLoca.discoverQuestionTitle, galaxyLoca.discoverQuestionText, LocalizationStrings.yes, LocalizationStrings.no, discover);
  } else {
    discover();
  }
}

let sendingSystemDiscoveryMission = false;

function sendSystemDiscoveryMission() {
  if (typeof sendDiscoverSystemUrl === 'undefined' || !sendDiscoverSystemUrl) {
    return;
  }

  if (typeof galaxy === 'undefined' || !galaxy) {
    return;
  }

  if (typeof system === 'undefined' || !system) {
    return;
  }

  if (sendingSystemDiscoveryMission) {
    return;
  }

  sendingSystemDiscoveryMission = true;
  $.ajax({
    url: sendDiscoverSystemUrl,
    data: {
      galaxy: galaxy,
      system: system,
      _token: token
    },
    type: "POST",
    dataType: "json",
    success: function (res) {
      token = res.newAjaxToken;

      if (res.response.success) {
        getAjaxEventbox();
        getAjaxResourcebox();
        res.response.sentToCoordinates.map(coords => {
          displayMiniFleetMessage({ ...res.response,
            coordinates: coords
          }, false);
          const targetIcon = $('.planetDiscover.position' + coords.position);
          targetIcon.replaceWith(`
                        <div class="planetDiscoverIcons planetDiscoverUnavailable tooltip icon js_hideTipOnMobile"
                            title="${galaxyLoca.discoveryUnderway}">
                        </div>
                    `);
        });
      } else {
        fadeBox(res.response.message, true);
      }

      sendingSystemDiscoveryMission = false;
    },
    error: function () {
      sendingSystemDiscoveryMission = false;
    }
  });
}

function addToTable(strDataResult, strClass, shipCount) {
  let text = strDataResult.message || strDataResult;

  if (shipCount != null) {
    text += " (" + tsdpkt(shipCount) + ") " + LocalizationStrings.ok;
  }

  if (isMobile) {
    fadeBox(text, strClass != "success");
    return;
  }

  let currentTime = new Date();
  let id = 'fleetstatus' + currentTime.getTime();
  let idHtml = 'id="' + id + '"';
  let myClass = 'class="' + strClass + '"';
  let div = '<div ' + idHtml + ' ' + myClass + '>' + text + '</div>';

  if ($('#fleetstatusrow').has('div').length) {
    $('#fleetstatusrow').empty();
  }

  $(div).prependTo('#fleetstatusrow').fadeOut(3000, function () {
    $(this).remove();
  });
}

function setShips(ship, count) {
  var e = document.getElementById(ship);

  if (e !== null) {
    e.innerHTML = count;
  }
}

function renderContentGalaxy(json) {
  token = json.token;
  updateOverlayToken('phalanxSystemDialog', json.token);
  updateOverlayToken('phalanxDialog', json.token);
  toGalaxyLink = json.system.toGalaxyLink;
  $('#amountColonized').html(json.system.slotsColonized);
  $('#probeValue').html(json.system.availableProbes);
  $('#recyclerValue').html(json.system.availableRecyclers);
  $('#missileValue').html(json.system.availableMissiles);
  $('#slotUsed').html(json.system.usedFleetSlots);
  $('#slotValue').html(json.system.maximumFleetSlots);
  $("input#galaxy_input").val(json.system.galaxy);
  $("input#system_input").val(json.system.system);
  canSwitchGalaxy = json.system.canSwitchGalaxy;
  // TODO: re-enable
  //getAjaxResourcebox();
  $.each(json.filterSettings, function (key, value) {
    if (value) {
      $(`#filterCell #${key}`).addClass('filter_active');
    }
  });

  if (!canSwitchGalaxy) {
    fadeBox(notEnoughDeuteriumMessage, true);
  }

  if (preserveSystemOnPlanetChange) {
    $(".planetlink, .moonlink").querystring({
      galaxy: json.system.galaxy,
      system: json.system.system
    });
  }

  $('#expeditionDebris').remove();
  $('#galaxyRow17planet').remove();
  $('#galaxyRow17debris').remove();
  buildListCountdowns.map(countdownObject => {
    timerHandler.removeCallback(countdownObject.getTimer);
  });
  buildListCountdowns = [];

  for (const galaxyContentObject of json.system.galaxyContent) {
    clearPosition(galaxyContentObject.position);

    if (galaxyContentObject.position === 16) {
      $("#expeditionDebrisSlotDebrisContainer").append(`
                <div id="expeditionDebris" class="name float_left tooltipRel tooltipClose tooltipRight js_hideTipOnMobile js_bday_debris tpd-hideOnClickOutside" rel="debris16">
                    <div style="position: relative;width: 30px;height: 30px;display: inline-block;">
                        <img class="float_left" src="/img/icons/fa3e396b8af2ae31e28ef3b44eca91.gif" width="30" height="30"/>
                        ${addFleetContainer(galaxyContentObject.position, galaxyContentObject.planets.planetType)}
                    </div>
                </div>
            `);
      $("#expeditionDebris").append(getDebrisTooltip(galaxyContentObject.planets, galaxyContentObject, json.system));
      getFleetIcon(galaxyContentObject.planets.fleet, galaxyContentObject.position, galaxyContentObject.planets.planetType);
      continue;
    }

    if (galaxyContentObject.position === 17) {
      renderEventSpaceObjects(galaxyContentObject, json.system);
      continue;
    }

    $("#galaxyRow" + galaxyContentObject.position).addClass(galaxyContentObject.positionFilters);

    if (galaxyContentObject.planets.length > 0) {
      let shouldLoadPlayerToo = false;

      for (const planet of galaxyContentObject.planets) {
        switch (planet.planetType) {
          case 1:
            renderPlanet(galaxyContentObject, planet, json.system);
            shouldLoadPlayerToo = true;
            break;

          case 2:
            renderDebris(galaxyContentObject, planet, json.system);
            break;

          case 3:
            renderMoon(galaxyContentObject, planet, json.system);
            shouldLoadPlayerToo = true;
            break;
        }
      }

      if (shouldLoadPlayerToo) {
        renderPlayer(galaxyContentObject, json.system);
        colorNumberInFrontOfFriendsPlanet(galaxyContentObject);
        renderPhalanx(galaxyContentObject);
        renderAlliance(galaxyContentObject, json.system);
        renderActions(galaxyContentObject, json.system);
      } else {
        renderEmptySlot(galaxyContentObject, json.system, json.reservedPositions);
      }
    } else {
      renderEmptySlot(galaxyContentObject, json.system, json.reservedPositions);
    }
  }

  $("#galaxyLoading").hide();
  inProgress = false;

  if (typeof IPI !== 'undefined') {
    IPI.refreshHighlights();
  }
}

function renderPlanet(galaxyContentObject, planet, systemData) {
  $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName").html(`<span class="${galaxyContentObject.player.isBuddy ? "status_abbr_buddy" : ''}">${planet.planetName}</span>`);
  $("#galaxyRow" + galaxyContentObject.position + " .cellPlanet").html(`<a href="javascript: void(0);" onclick="${getEspionageMission(galaxyContentObject, planet, systemData)}"><div class="microplanet"></div></a>`);
  $("#galaxyRow" + galaxyContentObject.position + " .cellPlanet .microplanet").addClass(planet.imageInformation).append(getActivityStar(planet.activity)).append(addFleetContainer(galaxyContentObject.position, planet.planetType)).append(getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType)).attr('data-planet-id', planet.planetId).addClass('planetTooltip tooltipRel tooltipPersistent tooltipClose tooltipRight js_hideTipOnMobile').attr('rel', 'planet' + galaxyContentObject.position).append(getPlanetTooltip(planet, galaxyContentObject, systemData));
}

function renderDebris(galaxyContentObject, planet, systemData) {
  $("#galaxyRow" + galaxyContentObject.position + " .cellDebris").html(`<a href="javascript: void(0);"><div class="microdebris ${planet.imageInformation}"></div></a>`);
  $("#galaxyRow" + galaxyContentObject.position + " .cellDebris .microdebris").append(addFleetContainer(galaxyContentObject.position, planet.planetType)).append(getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType)).attr('rel', 'debris' + galaxyContentObject.position).addClass("tooltipRel tooltipClose tooltipRight js_hideTipOnMobile").append(getDebrisTooltip(planet, galaxyContentObject, systemData));
}

function renderMoon(galaxyContentObject, planet, systemData) {
  $("#galaxyRow" + galaxyContentObject.position + " .cellMoon").html(`<a href="javascript: void(0);" onclick="${getEspionageMission(galaxyContentObject, planet, systemData)}"><div class="micromoon ${planet.imageInformation}"></div></a>`);
  $("#galaxyRow" + galaxyContentObject.position + " .cellMoon .micromoon").append(getActivityStar(planet.activity)).append(addFleetContainer(galaxyContentObject.position, planet.planetType)).append(getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType)).attr('data-moon-id', planet.planetId).attr('rel', 'moon' + galaxyContentObject.position).addClass("tooltipRel tooltipClose tooltipRight js_hideTipOnMobile").append(getMoonTooltip(planet, galaxyContentObject, systemData));
}

function renderPlayer(galaxyContentObject, systemData) {
  let {
    player
  } = galaxyContentObject;

  if (player && player.playerId !== 99999) {
    $("#galaxyRow" + galaxyContentObject.position + " .cellPlayerName").html(getPlayerName(galaxyContentObject, systemData));
  }
}

function colorNumberInFrontOfFriendsPlanet(galaxyContentObject) {
  let {
    player
  } = galaxyContentObject;

  if (player.isBuddy) {
    $("#galaxyRow" + galaxyContentObject.position + " .cellPosition").addClass('status_abbr_buddy');
  }
}

function renderEmptySlot(galaxyContentObject, systemData, reservedPlanets) {
  if (galaxyContentObject.availableMissions) {
    let planetNameCell = $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName");
    planetNameCell.html('');
    let reservedPlanet = reservedPlanets[galaxyContentObject.position];

    if (reservedPlanet && reservedPlanet.isReserved && parseInt(reservedPlanet.user_id) === systemData.playerId) {
      planetNameCell.append(`
                <span class="planetMoveGalaxyCooldown" id="cooldown-${galaxyContentObject.position}">
                    ${loca.LOCA_ALL_AJAXLOAD}
                </span>
            `);
      buildListCountdowns.push(new SimpleCountdownTimer(`#cooldown-${galaxyContentObject.position}`, reservedPlanet.cooldown, toGalaxyLink));
    }

    renderEmptySlotActions(galaxyContentObject, systemData);
  }
}

function renderPhalanx(galaxyContentObject) {
  let {
    player
  } = galaxyContentObject;

  if (player && galaxyContentObject.actions.canPhalanx) {
    if (galaxyContentObject.actions.phalanxInactive) {
      // Show inactive phalanx with tooltip
      $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName").append(`<div class="tooltip js_hideTipOnMobile phalanxInctive" title="${galaxyContentObject.actions.phalanxInactiveReason}"></div>`);
    } else {
      // Show active phalanx with click handler
      $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName").append('<a class="phalanxlink" href="javascript:void(0);"></a>');
      $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName .phalanxlink").append(`<div class="tooltip js_hideTipOnMobile phalanxActive"></div>`).attr('title', 'Use phalanx');

      // Add onclick handler for phalanx scan
      $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName .phalanxlink").on('click', function(e) {
        e.preventDefault();
        scanWithPhalanx(galaxyContentObject.galaxy, galaxyContentObject.system, galaxyContentObject.position);
      });
    }
  }
}

function renderAlliance(galaxyContentObject, systemData) {
  let {
    player
  } = galaxyContentObject;

  if (player.allianceId) {
    $("#galaxyRow" + galaxyContentObject.position + " .cellAlliance").html(`
                <span
                class="${player.isAllianceMember ? "status_abbr_ally_own" : ""} tooltipRel tooltipClose tooltipRight js_hideTipOnMobile"
                rel="alliance${player.allianceId}">
                    ${escapeHtml(player.allianceTag)} ${getAllianceTooltip(galaxyContentObject, systemData)}
                </span>
            `);
  }
}

function renderActions(galaxyContentObject, systemData) {
  // Destroyed planets belong to nobody (player 99999): like on the own planets, no player actions.
  if (systemData.playerId !== galaxyContentObject.player.playerId && galaxyContentObject.player.playerId !== 99999) {
    $("#galaxyRow" + galaxyContentObject.position + " .cellAction").html(`${getActions(galaxyContentObject, systemData)}`);
  } else {
    let result = `
        ${getDiscoveryLinkIcon(galaxyContentObject)}
        ${`<div class="emptyAction"></div>`}
        ${`<div class="emptyAction"></div>`}
        ${`<div class="emptyAction"></div>`}
        ${`<div class="emptyAction"></div>`}
       `;
    $("#galaxyRow" + galaxyContentObject.position + " .cellAction").html(getDiscoveryLinkIcon(galaxyContentObject)).html(`${result}`);
  }
}

function renderEmptySlotActions(galaxyContentObject, systemData) {
  $("#galaxyRow" + galaxyContentObject.position + " .cellAction").html(`${getEmptySlotActions(galaxyContentObject, systemData)}`);
}

function getPlayerName(galaxyContentObject, systemData) {
  let {
    player
  } = galaxyContentObject;
  let playerName = "";

  if (player.rank && player.rank.hasRank) {
    playerName = `<span class="honorRank ${player.rank.rankClass} tooltip js_hideTipOnMobile" title="${player.rank.rankTitle}"></span>`;
  }

  if (player.playerId !== systemData.playerId) {
    playerName += `<span class="playerName tooltipRel tooltipClose tooltipRight js_hideTipOnMobile ${getPlayerColorClass(player)}"
           rel="player${player.playerId}">${player.playerName}${getPlayerTooltip(galaxyContentObject)}</span>`;
  } else {
    playerName += `<span class="${getPlayerColorClass(player)} ownPlayerRow">${player.playerName}</span>`;
  }

  playerName += getPlayerAbbreviations(player, galaxyContentObject);
  return playerName;
}

function getPlayerColorClass(player) {
  switch (true) {
    case player.isAdmin:
      return "status_abbr_admin";

    case player.isBanned:
      return "status_abbr_banned";

    case player.isOnVacation:
      return "status_abbr_vacation";

    case player.isLongInactive:
      return "status_abbr_longinactive";

    case player.isInactive:
      return "status_abbr_inactive";

    case player.isOutlaw:
      return "status_abbr_outlaw";

    case player.isNewbie:
      return "status_abbr_noob";

    case player.isStrong:
      return "status_abbr_strong";

    case player.isHonorableTarget:
      return "status_abbr_honorableTarget";
  }

  return "status_abbr_active";
}

function getPlayerAbbreviations(player) {
  let returnStatus = [];

  if (player.isAdmin) {
    returnStatus.push(`<span class="status_abbr_admin tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_ADMIN}">${loca.LOCA_GALAXY_PLAYER_STATUS_A}</span>`);
  } else {
    if (player.isBanned) {
      returnStatus.push(`<span class="status_abbr_banned tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_BANNED}">${loca.LOCA_GALAXY_PLAYER_STATUS_G}</span>`);
    }

    if (player.isOnVacation) {
      returnStatus.push(`<span class="status_abbr_vacation tooltip js_hideTipOnMobile" title="${loca.LOCA_STATION_JUMP_VACATION}">${loca.LOCA_GALAXY_PLAYER_STATUS_U}</span>`);
    }

    if (player.isLongInactive) {
      returnStatus.push(`<span class="status_abbr_longinactive tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_TWENTYEIGHT_DAYS_INACTIVE}">${loca.LOCA_GALAXY_PLAYER_STATUS_I_LONG}</span>`);
    } else if (player.isInactive) {
      returnStatus.push(`<span class="status_abbr_inactive tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_SEVEN_DAYS_INACTIVE}">${loca.LOCA_GALAXY_PLAYER_STATUS_I}</span>`);
    }

    if (player.isOutlaw) {
      returnStatus.push(`<span class="status_abbr_outlaw tooltipHTML" title="${loca.LOCA_GALAXY_LEGEND_OUTLAW}|${loca.LOCA_OUTLAW_EXPLANATION}">${loca.LOCA_GALAXY_PLAYER_STATUS_OUTLAW}</span>`);
    }

    if (player.isNewbie) {
      returnStatus.push(`<span class="status_abbr_noob tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_NOOB}">${loca.LOCA_GALAXY_PLAYER_STATUS_N}</span>`);
    }

    if (player.isStrong) {
      returnStatus.push(`<span class="status_abbr_strong tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_STRONG_PLAYER}">${loca.LOCA_GALAXY_PLAYER_STATUS_S}</span>`);
    }

    if (player.isHonorableTarget) {
      returnStatus.push(`<span class="status_abbr_honorableTarget tooltipHTML" title="${loca.LOCA_GALAXY_LEGEND_HONORABLE_TARGET}|${loca.LOCA_GALAXY_LEGEND_HONORABLE_TARGET_EXPLANATION}">${loca.LOCA_GALAXY_PLAYER_STATUS_EP}</span>`);
    }
  }

  return returnStatus.length ? `<pre> (${returnStatus.join()})</pre>` : "";
}

function getPlayerSelectedLanguage(player) {
  if (!player.selectedLanguageIcon) {
    return "";
  }

  return ` <selected-language-icon style="background-image: url('${player.selectedLanguageIcon}');" ></selected-language-icon> `;
}

function getActivityStar(data) {
  // Destroyed planets and moons have no activity.
  if (!data || data.showActivity === false) {
    return "";
  }

  if (data.showMinutes && data.showActivity === 60) {
    return `<div class="activity showMinutes tooltip js_hideTipOnMobile hideTooltipOnMouseenter"
                title="${loca.LOCA_ALL_ACTIVITY}">
                ${data.idleTime}
            </div>`;
  }

  return `<div class="activity minute${data.showActivity} tooltip js_hideTipOnMobile hideTooltipOnMouseenter"
            title="${loca.LOCA_ALL_ACTIVITY}">
        </div>`;
}

function addFleetContainer(planetPosition, planetType) {
  return `<div id="ownFleetStatus_${planetPosition}_${planetType}"
            class="fleetAction js_hideTipOnMobile hideTooltipOnMouseenter"
            title="">
        </div>`;
}

function getFleetIcon(fleetArray, planetPosition, planetType) {
  if (!fleetArray || !fleetArray.length) {
    return "";
  }

  $(`#ownFleetStatus_${planetPosition}_${planetType}`).removeClass('fleetNeutral').addClass('tooltip').addClass(fleetArray[0]['class']).attr('title', fleetArray[0]['text']);
}

function getPlanetTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  return `
        <div id="planet${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1>${loca.LOCA_ALL_PLANET}: <span class="textNormal">${planet.planetName}</span></h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span>[${galaxy}:${system}:${position}]</span></li>
                <li><div class="planetTooltip microplanet ${planet['imageInformation']}"></div></li>
            </ul>
            <ul class="ListLinks">
                ${getPlanetOrMoonTooltipLinks(planet, galaxyContentObject, systemData)}
            </ul>
        </div>
        `;
}

function getMoonTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  return `
        <div id="moon${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1><span class="textNormal">${planet.planetName}</span></h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span id="pos-moon">[${galaxy}:${system}:${position}]</span></li>
                <li><div class="moonTooltip micromoon ${planet['imageInformation']}"></div></li>
                <li><span id="moonsize" title="${loca.LOCA_GALAXY_MOON_DIAMETER_KM}">${planet.size} ${loca.LOCA_OVERVIEW_JS_KM}</span></li>
            </ul>
            <ul class="ListLinks">
                ${getPlanetOrMoonTooltipLinks(planet, galaxyContentObject, systemData)}
            </ul>
        </div>
        `;
}

function getPlanetOrMoonTooltipLinks(planet, galaxyContentObject, systemData) {
  let linkHTML = getActivityElement(planet.activity);
  let {
    currentPlanetId
  } = systemData;

  if (planet.planetId === currentPlanetId) {
    linkHTML += loca.LOCA_FLEET_NO_ACTION_AVAILABLE;
    return linkHTML;
  }

  let {
    galaxy,
    system,
    position,
    player
  } = galaxyContentObject;

  if (player.isOnVacation) {
    linkHTML += loca.LOCA_FLEET_PLAYER_UMODE;
    return linkHTML;
  }

  if (!systemData.canFly) {
    linkHTML += `<li>${loca.LOCA_FLEET_NO_FREE_SLOTS}</li>`;

    if (!systemData.hasAdmiral) {
      linkHTML += `<li><a href="${premiumLink}">${loca.LOCA_HEADER_GETADMIRAL}</a></li>`;
    }

    return linkHTML;
  }

  if (planet.availableMissions) {
    planet.availableMissions.map(mission => {
      if (mission.missionType === constants.espionage) {
        if (mission.canSpy) {
          let espionageMissionFunction = getEspionageMission(galaxyContentObject, planet, systemData);

          if (espionageMissionFunction) {
            linkHTML += `<li><a href="#"
                                onClick="${espionageMissionFunction}">
                                ${mission.name}
                            </a></li>`;
          }
        }

        if (mission.reportId && mission.reportLink) {
          linkHTML += `<li><a href="${mission.reportLink}" class="overlay">${loca.LOCA_MESSAGES_ESPIONAGEREPORT}</a></li>`;
        }
      } else {
        linkHTML += `<li><a href="${mission.link}">${mission.name}</a></li>`;
      }
    });

    if (galaxyContentObject.actions.canMissileAttack && !player.isAdmin && systemData.availableMissiles > 0) {
      let holdMissionAvailable = planet.availableMissions.find(availMission => availMission.missionType === 5);

      if (systemData.showOutlawWarning && !systemData.isOutlaw && player.isStrong && !holdMissionAvailable) {
        linkHTML += `<li><a href="#"
                            onClick="outlawWarning(${constants.missleattack}, ${galaxy}, ${system}, ${position}, ${planet.planetType}, ${systemData.availableMissiles});return false;">
                            ${loca.LOCA_FLEET_MISSILEATTACK}
                        </a></li>`;
      } else {
        linkHTML += `<li><a class="overlay" href="${galaxyContentObject.actions.missileAttackLink}&planetType=${planet.planetType}" data-overlay-modal='true' data-overlay-title="${loca.LOCA_FLEET_MISSILEATTACK}">${loca.LOCA_FLEET_MISSILEATTACK}</a></li>`;
      }
    }

    return linkHTML;
  }

  return loca.LOCA_FLEET_NO_ACTION_AVAILABLE;
}

function getEspionageMission(galaxyContentObject, planet, systemData) {
  let {
    galaxy,
    system,
    position,
    player
  } = galaxyContentObject;
  let {
    settingsProbeCount
  } = systemData;
  let espionageMission = planet.availableMissions.find(availMission => availMission.missionType === constants.espionage);
  let holdMissionAvailable = planet.availableMissions.find(availMission => availMission.missionType === 5);

  if (espionageMission && espionageMission.canSpy && !player.isAdmin && galaxy && system && position && settingsProbeCount) {
    if (systemData.showOutlawWarning && !systemData.isOutlaw && player.isStrong && !holdMissionAvailable) {
      return `outlawWarning(${espionageMission.missionType}, ${galaxy}, ${system}, ${position}, ${planet.planetType}, ${settingsProbeCount});return false;`;
    } else {
      return `sendShips(${espionageMission.missionType}, ${galaxy}, ${system}, ${position}, ${planet.planetType}, ${settingsProbeCount});return false;`;
    }
  }

  return "";
}

function getDebrisTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  let {
    metal,
    crystal,
    deuterium
  } = planet.resources;
  let recyclersToSend = Math.min(planet.requiredShips, position === 16 ? systemData.availablePathfinders : systemData.availableRecyclers);
  let linkHTML = "";

  if (!systemData.canFly) {
    linkHTML += `<li>${loca.LOCA_FLEET_NO_FREE_SLOTS}</li>`;

    if (!systemData.hasAdmiral) {
      linkHTML += `<li><a href="${premiumLink}">${loca.LOCA_HEADER_GETADMIRAL}</a></li>`;
    }
  } else if (recyclersToSend && (position === 16 ? systemData.availablePathfinders : systemData.availableRecyclers) && planet.recyclePossible) {
    linkHTML = `<li><a href="#"
            onClick="sendShips(${8}, ${galaxyContentObject.galaxy}, ${galaxyContentObject.system}, ${galaxyContentObject.position}, ${planet.planetType}, ${recyclersToSend});return false;">
                ${loca.LOCA_GALAXY_DEBRIS_REDUCE}
            </a></li>`;
  } else {
    linkHTML = `<li><span class="inactiveLink">${loca.LOCA_GALAXY_DEBRIS_REDUCE}</span></li>`;
  }

  return `
        <div id="debris${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1>${loca.LOCA_FLEET_DEBRIS}</h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span id="pos-debris">[${galaxy}:${system}:${position}]</span></li>
                <li><div class="debrisTooltip microdebris ${planet['imageInformation']}"></div></li>
            </ul>
            <ul class="ListLinks">
                <li class="debris-content">${loca.LOCA_ALL_METAL}: ${number_format(metal.amount, 0)}</li>
                <li class="debris-content">${loca.LOCA_ALL_CRYSTAL}: ${number_format(crystal.amount, 0)}</li>
                <li class="debris-content">${loca.LOCA_ALL_DEUTERIUM}: ${number_format(deuterium.amount, 0)}</li>
                <li class="debris-recyclers">${position === 16 ? loca.LOCA_GALAXY_PATHFINDER_NEEDED : loca.LOCA_GALAXY_RECYCLER_NEEDED}: ${number_format(planet.requiredShips, 0)}</li>
                ${linkHTML}
            </ul>
        </div>
        `;
}

function getPlayerTooltip(galaxyContentObject) {
  let {
    player
  } = galaxyContentObject;
  let {
    actions
  } = player;
  let rankLink = "";

  if (actions.highscore.available) {
    rankLink = `<li class="rank">${actions.highscore.title}: <a href="${actions.highscore.link}">${actions.highscore.rank}</a></li>`;
  }

  let messageLink = "";

  if (actions.message.available) {
    if (!actions.message.disabledChatBar) {
      messageLink = `<li><a href="javascript:void(0)" class="sendMail js_openChat" data-playerId="${player.playerId}">${actions.message.title}</a></li>`;
    } else {
      messageLink = `<li><a href="${actions.message.link}" data-playerId="${player.playerId}">${actions.message.title}</a></li>`;
    }
  }

  let buddyLink = "";

  if (actions.buddies.available) {
    buddyLink = `
                <li><a href="javascript:void(0);" class="sendBuddyRequestLink" data-playerid="${actions.buddies.playerId}" data-playername="${actions.buddies.playerName}">${actions.buddies.title}</a></li>
            `;
  }

  // Support link for admins (TODO: Implement proper support contact when messaging system is ready)
  let supportLink = "";
  if (actions.support && actions.support.available) {
    supportLink = `
                <li>
                    <a style="margin-top: 4px;"
                    href="${actions.support.link}"
                    target="_blank" title="${actions.support.title}"
                    class="js_hideTipOnMobile no_decoration">
                        <span class="support_icon icon icon_mail" style="margin-top: 5px;"></span> &nbsp;
                        <div style="position:absolute; top: 32px;left:30px">${actions.support.title}</div>
                    </a>
                </li>
            `;
  }

  let ignoreLink = "";

  if (actions.ignore.available) {
    ignoreLink = `<li><a href="javascript:void(0);" class="ignorePlayerLink" data-playerid="${actions.ignore.playerId}" data-playername="${actions.ignore.playerName}">${actions.ignore.title}</a></li>`;
  }

  return `
        <div id="player${player.playerId}" style="display: none;"  class="htmlTooltip galaxyTooltip">
            <h1>${getPlayerSelectedLanguage(player)}<span>${player.playerName}</span></h1>
            <div class="splitLine"></div>
            <ul class="ListLinks">
                ${rankLink}
                ${messageLink}
                ${buddyLink}
                ${supportLink}
                ${ignoreLink}
            </ul>
        </div>
        `;
}

function renderEventSpaceObjects(galaxyContentObject, systemData) {
  galaxyContentObject.planets.map(planet => {
    switch (planet.planetType) {
      case 1:
        renderEventPlanet(planet, galaxyContentObject, systemData);
        break;

      case 2:
        renderEventDebris(planet, galaxyContentObject, systemData);
        break;
    }
  });
}

function renderEventPlanet(planet, galaxyContentObject, systemData) {
  if (!planet) {
    return;
  }

  let lastPosition = $("div.expeditionDebrisSlotBoxRow");
  let positionNumber = parseInt(lastPosition.find('.cellPosition').text()) + 1;
  lastPosition.after(`
        <div class="eventSlotRow">
            <div class="eventSlotBoxCell cellPosition">${positionNumber}</div>
            <div class="bdaySlotBox"  id="galaxyRow17planet">
                <div>
                    <h3 class="title float_left">${loca.LOCA_EVENTH_ENEMY_INFINITELY_SPACE}:</h3>
                </div>
                <div class="birthdayNameWrapper">
                    <div id="birthdayName" class="name float_left tooltipRel tooltipClose tooltipRight js_hideTipOnMobile js_bday_planet"
                       rel="planet17"
                    >
                        <div style="position: relative;width: 30px;height: 30px;display: inline-block;">
                            <img class="float_left"
                                src="${planet.imageInformation}"
                                width="30"
                                height="30"
                            />
                            ${addFleetContainer(galaxyContentObject.position, planet.planetType)}
                        </div>${planet.planetName}
                        ${getEventPlanetTooltip(planet, galaxyContentObject, systemData)}
                    </div>
                </div>
            </div>
        </div>
    `);
  getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType);
}

function renderEventDebris(planet, galaxyContentObject, systemData) {
  if (!planet) {
    return;
  }

  let darkMatterObject = planet.resources.darkMatter;

  if (!darkMatterObject || !darkMatterObject.amount) {
    return;
  }

  let lastPosition = $("#galaxyRow17planet");

  if (!lastPosition.length) {
    lastPosition = $("div.expeditionDebrisSlotBoxRow");
  }

  let positionNumber = parseInt(lastPosition.find('.cellPosition').text()) + 1;
  lastPosition.after(`
        <div class="eventSlotRow">
            <div class="eventSlotBoxCell cellPosition">${positionNumber}</div>
            <div class="bdaySlotBox"  id="galaxyRow17debris">
                <div>
                    <h3 class="title float_left">${loca.LOCA_EVENTH_ENEMY_INFINITELY_SPACE}:</h3>
                </div>
                <div class="birthdayNameWrapper">
                    <div id="birthdayName" class="name float_left tooltipRel tooltipClose tooltipRight js_hideTipOnMobile js_bday_planet"
                       rel="debris17"
                    >
                        <div style="position: relative;width: 30px;height: 30px;display: inline-block;">
                            <img class="float_left" src="/img/icons/e1b6654d1b29bc65aea0b8fc79be80.png" width="30" height="30"/>
                            ${addFleetContainer(galaxyContentObject.position, planet.planetType)}
                        </div>${planet.planetName}
                        ${getEventDebrisTooltip(planet, galaxyContentObject, systemData)}
                    </div>
                </div>
            </div>
        </div>
    `);
  getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType);
}

function getEventPlanetTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  let linkHTML = '';

  if (!systemData.canFly) {
    linkHTML += `<li>${loca.LOCA_FLEET_NO_FREE_SLOTS}</li>`;

    if (!systemData.hasAdmiral) {
      linkHTML += `<li><a href="${premiumLink}">${loca.LOCA_HEADER_GETADMIRAL}</a></li>`;
    }
  } else {
    planet.availableMissions.map(mission => {
      if (mission.missionType === constants.espionage) {
        if (mission.canSpy) {
          let espionageMissionFunction = getEspionageMission(galaxyContentObject, planet, systemData);

          if (espionageMissionFunction) {
            linkHTML += `<li><a href="#"
                                onClick="${espionageMissionFunction}">
                                ${mission.name}
                            </a></li>`;
          }
        }

        if (mission.reportId && mission.reportLink) {
          linkHTML += `<li><a href="${mission.reportLink}" class="overlay">${loca.LOCA_MESSAGES_ESPIONAGEREPORT}</a></li>`;
        }
      } else {
        linkHTML += `<li><a href="${mission.link}">${mission.name}</a></li>`;
      }
    });
  }

  return `
        <div id="planet${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1>${loca.LOCA_ALL_PLANET}: <span class="textNormal">${planet.planetName}</span></h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span>[${galaxy}:${system}:${position}]</span></li>
                <li><img src="${planet['imageInformation']}" alt="" height="30" width="30"></li>
            </ul>
            <ul class="ListLinks">
                ${linkHTML}
            </ul>
        </div>
        `;
}

function getEventDebrisTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  let darkMatterObject = planet.resources.darkMatter;
  let darkmatter = number_format(darkMatterObject.amount);
  let recyclersToSend = planet.requiredShips;
  let linkHTML = "";

  if (!systemData.canFly) {
    linkHTML += `<li>${loca.LOCA_FLEET_NO_FREE_SLOTS}</li>`;

    if (!systemData.hasAdmiral) {
      linkHTML += `<li><a href="${premiumLink}">${loca.LOCA_HEADER_GETADMIRAL}</a></li>`;
    }
  } else if (systemData.availableRecyclers > 0) {
    let recyclerJS = `sendShips(${8}, ${galaxy}, ${system}, ${position}, ${planet.planetType}, ${recyclersToSend})`;
    linkHTML = `<li><a href="#" onClick="${recyclerJS};return false">${loca.LOCA_GALAXY_DEBRIS_REDUCE}</a></li>`;
  } else {
    linkHTML = `<li><span class="inactiveLink">${loca.LOCA_GALAXY_DEBRIS_REDUCE}</span></li>`;
  }

  let headline = loca.LOCA_FLEET_DEBRIS;
  return `
        <div id="debris${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1>${headline}</h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span id="pos-debris">[${galaxy}:${system}:${position}]</span></li>
                <li><img class="float_left" src="/img/icons/e1b6654d1b29bc65aea0b8fc79be80.png" width="30" height="30" alt="${headline}"/></li>
            </ul>
            <ul class="ListLinks">
                <li class="debris-content">${loca.LOCA_ALL_DARKMATTER}: ${darkmatter}</li>
                ${linkHTML}
            </ul>
        </div>
    `;
}

function getActions(galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position,
    player
  } = galaxyContentObject;
  let {
    actions
  } = player;
  let mainPlanet = galaxyContentObject.planets.find(planet => planet.planetType === 1);
  let holdMissionAvailable = mainPlanet.availableMissions.find(availMission => availMission.missionType === 5);
  let espionageReportAvailable = mainPlanet.availableMissions.find(availMission => availMission.missionType === 6 && availMission.reportId);
  let espionageClass = '';

  if (espionageReportAvailable) {
    espionageClass = 'hueRotate';
  }

  let espionageLink = "";

  if (player.isAdmin) {
    espionageLink = `<div class="emptyAction"></div>`;
  } else {
    if (galaxyContentObject.actions.canEspionage === false) {
      espionageLink = `<a class="tooltip js_hideTipOnMobile espionage"
                   title="${loca.LOCA_FLEET_NO_ESPIONAGE}"
                   href="javascript: void(0);"
                >
                    <span class="icon icon_eye grayscale"></span>
                </a>`;
    } else {
      let ipiHint = 'ipiGalaxyActionSpy';

      if (galaxyContentObject.player.isOnVacation) {
        ipiHint = 'ipiGalaxyActionSpyVacation';
      }

      espionageLink = `
                <a class="tooltip js_hideTipOnMobile espionage ipiHintable"
                       title="${loca.LOCA_FLEET_ESPIONAGE}"
                       href="javascript: void(0);"
                       onclick="${getEspionageMission(galaxyContentObject, mainPlanet, systemData)}"
                       data-ipi-hint="${ipiHint}"
                    >
                    <span class="icon icon_eye ${espionageClass}"></span>
                </a>`;
    }
  }

  let messageLink = "";

  if (actions.message.available) {
    if (!actions.message.disabledChatBar) {
      messageLink = `<a href="javascript:void(0)" class="sendMail js_openChat tooltip" data-playerId="${player.playerId}" title="${actions.message.title}"><span class="icon icon_chat"></span></a>`;
    } else {
      messageLink = `<a href="${actions.message.link}" class="tooltip" data-playerId="${player.playerId}" title="${actions.message.title}"><span class="icon icon_chat"></span></a>`;
    }
  } else if (actions.support && actions.support.available) {
    // Support button for admins (TODO: Implement proper support contact when messaging system is ready)
    messageLink = `
                <a href="${actions.support.link}"
                    target="_blank" title="${actions.support.title}"
                    class="tooltip js_hideTipOnMobile icon">
                        <span class="support_icon icon icon_mail"></span>
                </a>
            `;
  } else {
    messageLink = `<div class="emptyAction"></div>`;
  }

  let buddyLink = "";

  if (actions.buddies.available) {
    buddyLink = `
            <a class="tooltip buddyrequest ipiHintable"
               title="Buddy request to player"
               href="javascript:void(0);"
               data-playerid="${actions.buddies.playerId}"
               data-playername="${actions.buddies.playerName}"
               data-ipi-hint="ipiGalaxySendBuddyRequest"
            >
                <span class="icon icon_user"></span>
            </a>`;
  } else {
    buddyLink = `<div class="emptyAction"></div>`;
  }

  let missileLink = "";

  if (galaxyContentObject.actions.canMissileAttack && !player.isAdmin && galaxy && system && position && systemData.availableMissiles > 0) {
    if (systemData.showOutlawWarning && !systemData.isOutlaw && player.isStrong && !holdMissionAvailable) {
      missileLink = `
                <a class="tooltip js_hideTipOnMobile missleattack"
                       title="${loca.LOCA_FLEET_MISSILEATTACK}"
                       href="javascript: void(0);"
                       onclick="outlawWarning(
                       10,
                       ${galaxy},
                       ${system},
                       ${position},
                       1,
                       ${systemData.availableMissiles}
                               ); return false;"
                    >
                    <span class="icon icon_missile"></span>
                </a>`;
    } else {
      missileLink = `<a class="tooltip js_hideTipOnMobile overlay missleattack"
               title="${loca.LOCA_FLEET_MISSILEATTACK}"
               href="${galaxyContentObject.actions.missileAttackLink}&planetType=${mainPlanet.planetType}"
               data-overlay-modal='true'
               data-overlay-title="${loca.LOCA_FLEET_MISSILEATTACK}"
            >
                <span class="icon icon_missile"></span>
            </a>`;
    }
  } else if (player.isAdmin) {
    missileLink = `<div class="emptyAction"></div>`;
  } else {
    missileLink = `<a class="tooltip js_hideTipOnMobile missleattack"
               title="${loca.LOCA_FLEET_MISSILEATTACK}"
               href="javascript: void(0);"
            >
                <span class="icon icon_missile grayscale"></span>
            </a>`;
  }

  const discoverLink = getDiscoveryLinkIcon(galaxyContentObject);
  return `
        ${discoverLink}
        ${espionageLink}
        ${messageLink}
        ${buddyLink}
        ${missileLink}
        `;
}

function getEmptySlotActions(galaxyContentObject, systemData) {
  let emptyLink = `<div class="emptyAction"></div>`;
  let coloniseMission = galaxyContentObject.availableMissions.find(availMission => availMission.missionType === 7);
  let colonisationLink = "";

  if (!systemData.canColonize || !coloniseMission || coloniseMission.link === "#") {
    colonisationLink = `<div class="tooltip planetMoveIcons colonize-inactive icon tpd-hideOnClickOutside"
                      title="${coloniseMission ? coloniseMission.description : loca.LOCA_GALAXY_ERROR_COLONIZATION}"></div>`;
  } else {
    colonisationLink = `<a href="${coloniseMission.link}" class="tooltip planetMoveIcons colonize-active icon tpd-hideOnClickOutside ipiHintable" data-ipi-hint="ipiGalaxyColonize">
                    <div class="tooltip planetMoveIcons colonize-active icon tpd-hideOnClickOutside"
                      title="${coloniseMission.description}"></div></a>`;
  }

  let planetMove = galaxyContentObject.availableMissions.find(availMission => availMission.missionType === 0);
  let planetMoveLink = "";

  if (planetMove === undefined) {
    planetMoveLink = `<div class="emptyAction"></div>`;
  } else if (planetMove.planetMovePossible === true) {
    planetMoveLink = `<a class="planetMoveIcons planetMoveDefault tooltip icon js_hideTipOnMobile"
               href="javascript: void(0);"
               onClick="movePlanet(
                       '${planetMove.moveLink}',
                       {'position':${galaxyContentObject.position},
                       'galaxy': ${galaxyContentObject.galaxy},
                       'system': ${galaxyContentObject.system}},
                       '${planetMove.galaxyLink}'
                       ); return false;"
               title="${planetMove.title}"
            ><div class="planetMoveIcons planetMoveDefault tooltip icon js_hideTipOnMobile"
                      title="${planetMove.title}"></div></a>`;
  } else {
    planetMoveLink = `<div class="planetMoveIcons planetMoveInactive tooltip icon"
                      title="${planetMove.title}"></div>`;
  }

  const discoverLink = getDiscoveryLinkIcon(galaxyContentObject);
  return `
        ${discoverLink}
        ${colonisationLink}
        ${planetMoveLink}
        ${emptyLink}
        ${emptyLink}
        `;
}

function getDiscoveryLinkIcon(galaxyContentObject) {
  let discoverLink = "";

  if (constants.lifeformEnabled === true) {
    const discoverMission = galaxyContentObject.availableMissions.find(mission => mission.missionType === constants.discover);

    if (typeof discoverMission !== 'undefined') {
      if (discoverMission.canSend === true) {
        const titleText = galaxyLoca.discoverySend + " " + discoverMission.discoveryCount;
        discoverLink = `<div class="planetDiscoverIcons planetDiscoverDefault icon"><a href="#"
                    class="tooltip js_hideTipOnMobile ipiHintable planetDiscover position${galaxyContentObject.position}"
                    data-ipi-hint="ipiDiscoverLifeform"
                    onClick="discoverPlanet(
                        '${discoverMission.link}',
                        {
                            'galaxy': ${galaxyContentObject.galaxy},
                            'system': ${galaxyContentObject.system},
                            'position':${galaxyContentObject.position},
                            '_token': token
                        }
                    ); return false;"
                    title="${titleText}">
                </a></div>`;
      } else {
        discoverLink = `<div class="planetDiscoverIcons planetDiscoverUnavailable tooltip ipiHintable icon js_hideTipOnMobile"
                    data-ipi-hint="ipiDiscoverLifeform"
                    title="${discoverMission.canSend}">
                </div>`;
      }
    }
  }

  return discoverLink;
}

function getAllianceTooltip(galaxyContentObject) {
  let {
    player
  } = galaxyContentObject;
  let {
    alliance
  } = player.actions;

  if (!alliance) {
    return "";
  }

  let allianceClass = "";

  if (alliance.allianceClassName && alliance.allianceClassCss) {
    allianceClass = `<li>${loca.LOCA_ALLIANCE_CLASS}: <span class="${alliance.allianceClassCss}">${alliance.allianceClassName}</span></li>`;
  }

  let infoPageLink;

  if (player.isAllianceMember) {
    infoPageLink = `<li><a href="${alliance.infoPageLink}">${alliance.infoPageTitle}</a></li>`;
  } else {
    infoPageLink = `<li><a href="/alliance/info/${player.allianceId}" target="_blank">${alliance.infoPageTitle}</a></li>`;
  }

  let applicationLink = "";

  if (alliance.applicationLink && alliance.applicationTitle) {
    applicationLink = `<li><a href="${alliance.applicationLink}">${alliance.applicationTitle}</a></li>`;
  }

  return `
        <div id="alliance${player.allianceId}" style="display: none;"  class="htmlTooltip galaxyTooltip">
            <h1>
                ${getAllianceSelectedLanguage(player)}
                ${escapeHtml(player.allianceName)}
            </h1>
            <div class="splitLine"></div>
            <ul class="ListLinks">
                <li class="rank">${loca.LOCA_GALAXY_RANK}: <a href="${alliance.highscoreLink}">${alliance.highscoreTitle}</a></li>
                <li class="members">${loca.LOCA_NETWORK_USERS}: ${alliance.memberCount}</li>
                ${allianceClass}
                ${infoPageLink}
                ${applicationLink}
            </ul>
        </div>
        `;
}

function getAllianceSelectedLanguage(player) {
  if (!player.allianceSelectedLanguage) {
    return "";
  }

  return ` <selected-language-icon style="background-image: url('${player.allianceSelectedLanguage}');" ></selected-language-icon> `;
}

function getActivityElement(activityObject) {
  // Destroyed planets and moons have no activity.
  if (!activityObject) {
    return "";
  }

  let {
    idleTime,
    showActivity
  } = activityObject;

  if (showActivity) {
    let idle;

    if (showActivity === 60) {
      idle = loca.LOCA_ALL_ACTIVITY + ": " + idleTime + loca.LOCA_ALL_TIME_MINUTE;
    } else {
      idle = loca.LOCA_ALL_ACTIVITY + ":<div class=\"alert_triangle\"><img src='/img/icons/b4c8503dd1f37dc9924909d28f3b26.gif'/></div>";
    }

    return `<li>${idle}</li>`;
  }

  return "";
}

function clearPosition(position) {
  $("#galaxyRow" + position + " .cellPosition").removeClass('status_abbr_buddy');
  $("#galaxyRow" + position + " .cellPlanet").html("");
  $("#galaxyRow" + position + " .cellPlayerName").html("");
  $("#galaxyRow" + position + " .cellPlanetName").html("");
  $("#galaxyRow" + position + " .cellMoon").html("");
  $("#galaxyRow" + position + " .cellDebris").html("");
  $("#galaxyRow" + position + " .cellAlliance").html("");
  $("#galaxyRow" + position + " .cellAction").html("");
  let rowElement = $("#galaxyRow" + position);
  rowElement.removeClass('inactive_filter');
  rowElement.removeClass('filtered_filter_inactive');
  rowElement.removeClass('vacation_filter');
  rowElement.removeClass('filtered_filter_vacation');
  rowElement.removeClass('strong_filter');
  rowElement.removeClass('filtered_filter_strong');
  rowElement.removeClass('newbie_filter');
  rowElement.removeClass('filtered_filter_newbie');
  rowElement.removeClass('empty_filter');
  rowElement.removeClass('filtered_filter_empty');
}

function displayContentGalaxy(data) {
  // var selector = getTooltipSelector("#inhalt");
  //removeTooltip(selector);
  var json = $.parseJSON(data);
  $("#galaxyContent").html(json.galaxy);
  $('galaxyContent').find('script').each(function () {
    // http://perfectionkills.com/global-eval-what-are-the-options/
    $.globalEval($(this).text());
  });
  tabletInitGalaxyDetails(); //just for the event

  eventBDayInitGalaxy();
  $("#galaxyLoading").hide();

  if (preserveSystemOnPlanetChange) {
    $(".planetlink, .moonlink").querystring({
      galaxy: galaxy,
      system: system
    });
  }

  getAjaxResourcebox();
}

function submitForm() {
  galaxy = $("#galaxy_input").val();
  system = $("#system_input").val();

  if (0 === galaxy.length || !$.isNumeric(+galaxy)) {
    galaxy = 1;
  }

  if (0 === system.length || !$.isNumeric(+system)) {
    system = 1;
  }

  if (mobile) {
    loadContent(galaxy, system);
  } else {
    loadContentNew(galaxy, system);
  }
}

function loadContent(galaxy, system) {
  $("#galaxyLoading").show();

  if (0 === galaxy.length || !$.isNumeric(+galaxy)) {
    galaxy = 1;
  }

  if (0 === system.length || !$.isNumeric(+system)) {
    system = 1;
  }

  $("#galaxy_input").val(galaxy);
  $("#system_input").val(system);
  let phalanxSystemLink = $('#galaxyHeader .phalanxlink.btn_system_action');

  if (phalanxSystemLink.length) {
    phalanxSystemLink.attr('href', phalanxSystemLink.attr('href').replace(/(galaxy=)\d+/, "$1" + galaxy).replace(/(system=)\d+/, "$1" + system));
  }

  $.post(contentLink, {
    galaxy: galaxy,
    system: system,
    _token: token
  }, displayContentGalaxy);
}

function loadContentNew(galaxy, system) {
  if (!canSwitchGalaxy && notEnoughDeuteriumMessage) {
    fadeBox(notEnoughDeuteriumMessage, true);
    return;
  }

  $("#galaxyLoading").show();

  if (0 === galaxy.length || $.isNumeric(+galaxy) === false) {
    galaxy = 1;
  }

  if (0 === system.length || $.isNumeric(+system) === false) {
    system = 1;
  }

  $("input#galaxy_input").val(galaxy);
  $("input#system_input").val(system);
  let phalanxSystemLink = $('#galaxyHeader .phalanxlink.btn_system_action');

  if (phalanxSystemLink.length) {
    phalanxSystemLink.attr('href', phalanxSystemLink.attr('href').replace(/(galaxy=)\d+/, "$1" + galaxy).replace(/(system=)\d+/, "$1" + system));
  }

  if (inProgress === false) {
    inProgress = true;
    $.post(galaxyContentLink, {
        galaxy: galaxy,
        system: system,
        _token: token
    }, renderContentGalaxy);
  }
}

function errorBoxDeuterium() {
  fadeBox(galaxyLoca.deuteriumNeeded, true); // getAjaxResourcebox();
}

function doScan(position, planettype) {
  sendShips(constants.espionage, galaxy, system, position, planettype, spionageAmount);
}

function initPhalanx() {
  getAjaxResourcebox();
  $('.eventFleet:odd').addClass('odd');
  $('.partnerInfo:even').addClass('part-even');
  $(".toggleInfos").click(function () {
    id = $(this).attr("rel");

    if ($(this).attr("class") == "toggleInfos infosOpen") {
      $(this).removeClass("infosOpen");
      $(this).addClass("infosClosed");
      $(this).children().attr("src", '/img/icons/de1e5f629d9e47d283488eee0c0ede.gif');
      $("." + id).attr("style", "display: none;");
    } else {
      $(this).addClass("infosOpen");
      $(this).removeClass("infosClosed");
      $(this).children().attr("src", '/img/icons/577565fadab7780b0997a76d0dca9b.gif');
      $("." + id).attr("style", "display: block;");
    }
  });
  var $titleBar = $(".overlayDiv.phalanx").siblings('.ui-dialog-titlebar');

  if ($titleBar.find('.refreshPhalanxLink').length) {
    $("#phalanxWrap .refreshPhalanxLink").remove();
  } else {
    $titleBar.find('.ui-dialog-title').append($("#phalanxWrap .refreshPhalanxLink"));
  }
}

function initSpySystem() {
  $('#galaxyHeader').off('click').on('click', '.spysystemlink', function (event) {
    event.preventDefault();
    event.stopPropagation();
    let $target = $(event.target);
    let targetUrl = $target.data('targetUrl');

    if (!targetUrl) {
      targetUrl = $target.parents().data('targetUrl');
    }

    if (!targetUrl) {
      return;
    }

    $.post(targetUrl, {
      galaxy: $("#galaxy_input").val(),
      system: $("#system_input").val(),
      _token: token
    }, 'json').done(function (jsoned) {
      let data = JSON.parse(jsoned);
      token = data.newAjaxToken;
      updateOverlayToken('phalanxDialog', data.newAjaxToken);
      updateOverlayToken('phalanxSystemDialog', data.newAjaxToken);

      for (let i = 0; i < data.planets.length; ++i) {
        $('#ownFleetStatus_' + data.planets[i].position + '_' + data.planets[i].type).removeClass("fleetNeutral").attr('title', galaxyLoca.fleetAttacking).addClass('fleetHostile').addClass('tooltip');
      }

      addToTable(data.text, data.count <= 0 ? 'error' : 'success');

      if (data.count > 0) {
        getAjaxEventbox();
      }
    });
  });
}

function initExpeditionFleetTemplates() {
  $('#expeditionFleetTemplateSelect').on('change', function (e) {
    let expeditionFleetTemplateId = getValue($('#expeditionFleetTemplateSelect').val());

    if (expeditionFleetTemplateId === 0) {
      $('#expeditionbutton').show();
      $('#sendExpeditionFleetTemplateFleet').hide().attr('disabled', true);
    } else {
      let expeditionFleetTemplate = expeditionFleetTemplates.find(template => template.id === expeditionFleetTemplateId);

      if (!expeditionFleetTemplate) {
        $('#expeditionbutton').show();
        $('#sendExpeditionFleetTemplateFleet').hide().attr('disabled', true);
      } else {
        $('#expeditionbutton').hide();
        $('#sendExpeditionFleetTemplateFleet').show();
        galaxyCheckTarget(expeditionFleetTemplateId, galaxy, system);
      }
    }
  });
}

let checkingTarget = false;

function galaxyCheckTarget(expeditionFleetTemplateId, selectedGalaxy, selectedSystem) {
  if (!selectedGalaxy) {
    return;
  }

  if (!selectedSystem) {
    return;
  }

  let expeditionFleetTemplate = expeditionFleetTemplates.find(template => template.id === expeditionFleetTemplateId);

  if (!expeditionFleetTemplate) {
    return;
  }

  if (checkingTarget) {
    return;
  }

  checkingTarget = true;
  let params = {
    'galaxy': selectedGalaxy,
    'system': selectedSystem,
    'position': expeditionPosition,
    'type': spaceObjectTypePlanet,
    'mission': missionExpedition,
    'speed': expeditionFleetTemplate.fleetSpeed,
    '_token': token
  };
  let ships = expeditionFleetTemplate.ships;
  Object.keys(ships).forEach(function (shipId) {
    params['am' + shipId] = ships[shipId];
  });
  $.ajax({
    url: checkTargetUrl,
    type: 'POST',
    dataType: "json",
    data: params,
    success: function (response) {
      if (selectedGalaxy === galaxy && selectedSystem === system && expeditionFleetTemplateId === getValue($('#expeditionFleetTemplateSelect').val())) {
        if (response.targetOk) {
          $('#sendExpeditionFleetTemplateFleet').removeAttr('disabled');
        } else {
          let responseError = response.errors[0];
          showNotification(responseError ? responseError.message : undefined, 'error');
        }
      }

      token = response.newAjaxToken;
      checkingTarget = false;
    },
    error: function (e) {
      showNotification(undefined, 'error');
      checkingTarget = false;
    }
  });
}

function sendExpedtionFleetFromTemplate() {
  let selectedExpedtionFleetTemplateId = getValue($('#expeditionFleetTemplateSelect').val());

  if (!selectedExpedtionFleetTemplateId) {
    return;
  }

  let expeditionFleetTemplate = expeditionFleetTemplates.find(template => template.id === selectedExpedtionFleetTemplateId);

  if (!expeditionFleetTemplate) {
    return;
  }

  let ships = expeditionFleetTemplate.ships;
  let additionalParams = {
    'speed': expeditionFleetTemplate.fleetSpeed / 10,
    'holdingtime': expeditionFleetTemplate.expeditionTime
  };
  Object.keys(ships).forEach(function (shipId) {
    additionalParams['am' + shipId] = ships[shipId];
  });
  sendShips(missionExpedition, galaxy, system, expeditionPosition, spaceObjectTypePlanet, 0, additionalParams);
}

function initMissleAttackLayer() {
  $("#rocketattack").closest('.ui-dialog-content').dialog('option', 'title', $('#rocketattack').data('title'));
  $("#rocketattack input#missileCount").keyup(function () {
    checkIntInput($(this), 1, $(this).data("max"));
  }).change(function () {
    checkIntInput($(this), 1, $(this).data("max"));
  }).focus();
  $("#rocketattack #number").bind('click', function () {
    var $input = $("#rocketattack input#missileCount");

    if (parseInt($input.val()) != $input.data('max')) {
      $input.val($input.data('max'));
    } else {
      $input.val('1');
    }
  });
  $("#rocketattack #priority a").bind('click', function () {
    var $this = $(this);
    var $primaryTarget = $('#primaryTarget');
    $("#rocketattack #priority a").not($this).removeClass('active');

    if ($this.hasClass('active')) {
      $this.removeClass('active');
      $primaryTarget.val('');
      $("#noPriorityInfo").show();
    } else {
      $this.addClass('active');
      $primaryTarget.val($this.attr('ref'));
      $("#noPriorityInfo").hide();
    }
  });
  $("form#rocketForm").submit(function () {
    $.post($(this).attr("action"), $(this).serialize(), function (response) {
      if (response) {
        launchMissiles(response);
      }
    });
    return false;
  });

  function updateArrivalTime() {
    var $timer = $("#rocketattack #arrivalTime #timer");
    $timer.html(getFormatedDate(serverTime.getTime() + 1000 * $timer.data('duration'), '[d].[m].[y] [G]:[i]:[s]'));
  }

  timerHandler.appendCallback(updateArrivalTime);
  updateArrivalTime();
}

function displayMiniFleetMessage(response, addCoordinatesToMessage = true) {
  var message = response.message;

  if (addCoordinatesToMessage && typeof response.coordinates != 'undefined' && response.coordinates) {
    message += ' [' + response.coordinates.galaxy + ':' + response.coordinates.system + ':' + response.coordinates.position + ']';
  }

  if (response.success) {
    var symbolSelector = '#ownFleetStatus_' + response.coordinates.position + '_' + response.planetType;

    switch (response.type) {
      case 1:
        $(symbolSelector).removeClass("fleetNeutral");
        $(symbolSelector).attr('title', galaxyLoca.fleetAttacking).addClass('fleetHostile').addClass('tooltip');
        break;

      case 2:
        $(symbolSelector).attr('title', galaxyLoca.fleetUnderway).addClass('fleetNeutral').addClass('tooltip');
        break;

      case 3:
        $(symbolSelector).attr('title', galaxyLoca.fleetUnderway).addClass('fleetNeutral').addClass('tooltip');
        break;

      case 4:
        $(symbolSelector).attr('title', galaxyLoca.fleetUnderway).addClass('fleetNeutral').addClass('tooltip');
        break;
    }

    addToTable(message, "success", response.shipsSent);
    showNotification(message, "success");
    $("#slotUsed").html(tsdpkt(response.slots));
    setShips("probeValue", tsdpkt(response.probes));
    setShips("recyclerValue", tsdpkt(response.recyclers));
    setShips("missileValue", tsdpkt(response.missiles));
  } else {
    addToTable(message, "error");
    showNotification(message, "error");
  }

  shipsendingDone = 1;
}

function getFilterClass(filterId) {
  let filterClass;

  switch (filterId) {
    case 'filter_empty':
      filterClass = '.empty_filter';
      break;

    case 'filter_inactive':
      filterClass = '.inactive_filter';
      break;

    case 'filter_vacation':
      filterClass = '.vacation_filter';
      break;

    case 'filter_strong':
      filterClass = '.strong_filter';
      break;

    case 'filter_newbie':
      filterClass = '.newbie_filter';
      break;
  }

  return filterClass;
}

function filterToggle(event) {
  let filterTarget = event.target;
  let filterClass = getFilterClass(filterTarget.id);
  filterTarget = $(filterTarget);

  if (filterTarget.hasClass('filter_active')) {
    filterTarget.removeClass('filter_active');
    $(filterClass).each(function (i, obj) {
      $(this).removeClass('filtered_' + $(event.target)[0].id);
    });
    sendFilterToggle($(event.target)[0].id, 0);
    event.stopPropagation();
  } else {
    filterTarget.addClass('filter_active');
    $(filterClass).each(function (i, obj) {
      $(this).addClass('filtered_' + $(event.target)[0].id);
    });
    sendFilterToggle($(event.target)[0].id, 1);
    event.stopPropagation();
  }
}

function sendFilterToggle(id, state) {
  $.ajax({
    type: 'POST',
    url: '?page=togglefilter',
    dataType: 'json',
    data: {
      id: id,
      state: state
    },
    success: function (data) {},
    error: function () {}
  });
}
