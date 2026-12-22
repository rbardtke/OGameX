let characterClassArr = ['neutral', 'miner', 'warrior', 'explorer'];
let allianceClassArr = ['neutral', 'warrior', 'trader', 'explorer'];
let characterClassBonuses = {
  warrior: {
    109: 2,
    110: 2,
    111: 2
  }
};
let allianceClassBonuses = {
  warrior: {
    109: 1,
    110: 1,
    111: 1
  }
};

function isJsonString(str) {
  try {
    JSON.parse(str);
  } catch (e) {
    return false;
  }

  return true;
}

function isReportString(str) {
  let [reportType, lang, serverId, apiKey] = str.split('-');

  if (str.length !== 50 || reportType !== 'sr' || lang !== js_serverlang || serverId !== js_serverid || str.match('/sr-' + js_serverlang + '-' + js_serverid + '[A-Z]{40}/g') === false || apiKey.length !== 40) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_INVALID_DATA + ' ' + combatSimLoca.LOCA_COMBATSIM_INVALID_API, 'warning');
    return false;
  }

  return true;
}

function loadPlanetAction(planetId, currentTarget, isBaseDefender, attackType) {
  let body = {
    _token: token
  };

  if (planetId) {
    body["planetId"] = planetId;
  }

  $.ajax({
    url: simBackendUrl + '&action=loadPlanet',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      if (typeof json.planetData == 'object') {
        token = json.newAjaxToken;
        fillData($(currentTarget.closest("fleet-content")[0]), json.planetData, isBaseDefender, attackType);
        showNotification(combatSimLoca.LOCA_COMBATSIM_PLANET_LOADED, 'success');
      } else {
        token = json.newAjaxToken;

        if (json.errors && json.errors.length) {
          showNotification(json.errors[0].message, 'error');
        }
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function loadSpyReport(hashId, currentTarget, isBaseDefender, attackType) {
  if (!currentTarget || !currentTarget.length) {
    return;
  }

  let body = {
    _token: token
  };

  if (hashId) {
    body["reportHash"] = hashId;
  }

  $.ajax({
    url: simBackendUrl + '&action=loadReport',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      if (typeof json.planetData == 'object') {
        token = json.newAjaxToken;
        adjustResearchClassBonuses(json.planetData);
        fillData($(currentTarget.closest("fleet-content")[0]), json.planetData, isBaseDefender, attackType);
        $("fleet-content[data-participant-id=0][data-attack-type=2] input[name='apikey']").val(hashId);
        showNotification(json.message, 'success');
        simChanged(currentTarget);
      } else {
        token = json.newAjaxToken;

        if (json.errors && json.errors.length) {
          showNotification(json.errors[0].message, 'error');
        }
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function adjustResearchClassBonuses(planetData) {
  let className = findClassName(characterClassArr, planetData.characterClassId ?? 0);

  if (characterClassBonuses[className]) {
    Object.keys(characterClassBonuses[className]).forEach(researchId => {
      if (planetData.researches[researchId] > 0) {
        planetData.researches[researchId] = Math.max(0, planetData.researches[researchId] - characterClassBonuses[className][researchId]);
      }
    });
  }

  className = findClassName(allianceClassArr, planetData.allianceClassId ?? 0);

  if (allianceClassBonuses[className]) {
    Object.keys(allianceClassBonuses[className]).forEach(researchId => {
      if (planetData.researches[researchId] > 0) {
        planetData.researches[researchId] = Math.max(0, planetData.researches[researchId] - allianceClassBonuses[className][researchId]);
      }
    });
  }
}

function simChanged(obj) {
  if ($(obj).attr('max')) {
    $(obj).val(Math.min(parseInt($(obj).attr('max')), parseInt($(obj).val())) || 0);
  }

  if ($(obj).attr('min')) {
    $(obj).val(Math.max(parseInt($(obj).attr('min')), parseInt($(obj).val())) || $(obj).attr('min'));
  } else {
    $(obj).val(Math.max(0, $(obj).val()));
  }

  if ($("gradient-button button#saveCombatPlanning div.emoji").length === 0) {
    $('<div class="emoji warningsign tooltipLeft" title="' + combatSimLoca.LOCA_COMBATSIM_DATA_CHANGED + '"></div>').insertBefore($("gradient-button button#saveCombatPlanning span"));
  }

  combatSimChanged = true;
  $('#showCombatResultShortInfo').prop('disabled', true).data('target', '');
  $("#saveCombatPlanning").removeAttr('disabled');
  $("#simulateCombatPlanning").prop('disabled', true);
}

function switchSpaceObject(obj) {
  let currentTarget = $(obj);

  if (currentTarget.hasClass("selected")) {
    return false;
  }

  let basicData = $(currentTarget.closest("basic-data")[0]);
  basicData.find('.togglePanel ul').hide().removeClass('active');
  basicData.find('.planetSelection div').removeClass('selected');
  currentTarget.addClass('selected');
  let className = 'planet';

  if (currentTarget.hasClass("moon")) {
    className = 'moon';
  }

  basicData.find('.togglePanel ul.' + className).show().addClass('active');
  let spaceObject = basicData.find('.togglePanel').find('ul.' + className + ' li:first');
  basicData.find('.toggleLink').attr('data-selected-planetid', spaceObject.data('planetid')).data('selectedPlanetid', spaceObject.data('planetid'));
  basicData.find('.togglePanel').hide();
  basicData.find('.togglePanel li').removeClass('selected');
  basicData.find('.togglePanel ul #' + spaceObject.data('planetid')).addClass('selected');
  basicData.find('.toggleLink').html(spaceObject.html());
}

function changeClass(target, selectedClass, type) {
  let classArr = characterClassArr;
  let classBonusArr = characterClassBonuses;

  if (type === 'allianceclass') {
    classArr = allianceClassArr;
    classBonusArr = allianceClassBonuses;
  }

  const classId = findClassId(classArr, selectedClass);
  const classSelection = $(target).closest("class-selection");
  const inputField = classSelection.find("input").first();
  const fleetSection = target.closest('fleet-content');
  const currentClass = findClassName(classArr, inputField.data('classId') === '' ? 0 : parseInt(inputField.data('classId')));
  inputField.data("classId", classId);
  inputField.attr("data-class-id", classId);
  inputField.prop('checked', false);
  const icons = classSelection.find(type + '-icon');
  icons.each((idx, icon) => {
    classArr.forEach(className => {
      $(icon).removeAttr(className);
    });
    targetId = idx + 1;

    if (targetId === classId) {
      targetId = 0;
    }

    $(icon).attr(classArr[targetId], true);
  });

  if (classBonusArr[currentClass]) {
    Object.keys(classBonusArr[currentClass]).forEach(techId => {
      const researchInput = $(fleetSection).find(".technology-row input[name='amount[" + techId + "]']").first();
      const currentValue = researchInput.val().length === 0 ? 0 : parseInt(researchInput.val());
      const currentMin = (researchInput.attr('min') ?? '').length === 0 ? 0 : parseInt(researchInput.attr('min'));
      researchInput.val(Math.max(0, currentValue - classBonusArr[currentClass][techId]));
      researchInput.attr('min', Math.max(0, currentMin - classBonusArr[currentClass][techId]));
    });
  }

  if (classBonusArr[selectedClass]) {
    Object.keys(classBonusArr[selectedClass]).forEach(techId => {
      const researchInput = $(fleetSection).find(".technology-row input[name='amount[" + techId + "]']").first();
      const currentValue = researchInput.val().length === 0 ? 0 : parseInt(researchInput.val());
      const currentMin = (researchInput.attr('min') ?? '').length === 0 ? 0 : parseInt(researchInput.attr('min'));
      researchInput.val(currentValue + classBonusArr[selectedClass][techId]);
      researchInput.attr('min', currentMin + classBonusArr[selectedClass][techId]);
    });
  }

  simChanged(classSelection);
}

function fillData(fleetSection, jsonObj, isBaseDefender, attackType) {
  changeClass(fleetSection.find('characterclass-icon'), characterClassArr[0], 'characterclass');
  changeClass(fleetSection.find('allianceclass-icon'), allianceClassArr[0], 'allianceclass');
  let inputField;
  $.each(jsonObj.researches, function (index, value) {
    inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
    inputField.val(value);
  });
  let selection = 0;

  if (characterClassArr[parseInt(jsonObj.characterClassId)]) {
    selection = parseInt(jsonObj.characterClassId);
  }

  changeClass(fleetSection.find('characterclass-icon'), characterClassArr[selection], 'characterclass');

  if (allianceClassArr[parseInt(jsonObj.allianceClassId)]) {
    selection = parseInt(jsonObj.allianceClassId);
  }

  changeClass(fleetSection.find('allianceclass-icon'), allianceClassArr[selection], 'allianceclass');
  $.each(jsonObj.ships, function (index, value) {
    inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
    inputField.val(value.amount);
    inputField = $(fleetSection.find(".technology-fullrow input[name='weapon[" + index + "]']")[0]);
    inputField.val((Math.floor(value.weapon * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='shield[" + index + "]']")[0]);
    inputField.val((Math.floor(value.shield * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='armor[" + index + "]']")[0]);
    inputField.val((Math.floor(value.armor * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='cargo[" + index + "]']")[0]);
    inputField.val((Math.floor(value.cargo * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='speed[" + index + "]']")[0]);
    inputField.val((Math.floor(value.speed * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='fuel[" + index + "]']")[0]);
    inputField.val((Math.floor(value.fuel * 10000) / 100).toFixed(2));
  });
  inputField = $(fleetSection.find(".technology-fullrow input[name='classBonus[1]']")[0]);
  inputField.val((Math.floor(jsonObj.bonuses.characterClassBooster[1] * 10000) / 100).toFixed(2));
  inputField = $(fleetSection.find(".technology-fullrow input[name='classBonus[2]']")[0]);
  inputField.val((Math.floor(jsonObj.bonuses.characterClassBooster[2] * 10000) / 100).toFixed(2));
  inputField = $(fleetSection.find(".technology-fullrow input[name='classBonus[3]']")[0]);
  inputField.val((Math.floor(jsonObj.bonuses.characterClassBooster[3] * 10000) / 100).toFixed(2));
  inputField = $(fleetSection.find("fleetspeed-section input[value='" + jsonObj.fleetspeed + "']")[0]);
  inputField.prop('checked', true);
  let coords = {};

  if (typeof jsonObj.coords == 'object') {
    coords[0] = jsonObj.coords.galaxy;
    coords[1] = jsonObj.coords.system;
    coords[2] = jsonObj.coords.position;
  } else {
    coords = jsonObj.coords.split(':');
  }

  $(fleetSection.find("coordinates-section input[name='galaxy']")[0]).val(coords[0]);
  $(fleetSection.find("coordinates-section input[name='system']")[0]).val(coords[1]);
  $(fleetSection.find("coordinates-section input[name='position']")[0]).val(coords[2]);

  if (isBaseDefender === true) {
    fleetSection = $("combatsim-section[base-defender] fleet-content");
    $.each(jsonObj.resources, function (index, value) {
      inputField = $(fleetSection.find(".resource-row input[name='resource[" + index + "]']")[0]);
      inputField.val(value);
    });
    $.each(jsonObj.ships, function (index, value) {
      inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
      inputField.val(value.amount);
    });
    $.each(jsonObj.defenses, function (index, value) {
      inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
      inputField.val(value.amount);
      inputField = $(fleetSection.find(".technology-fullrow input[name='weapon[" + index + "]']")[0]);
      inputField.val((Math.floor(value.weapon * 10000) / 100).toFixed(2));
      inputField = $(fleetSection.find(".technology-fullrow input[name='shield[" + index + "]']")[0]);
      inputField.val((Math.floor(value.shield * 10000) / 100).toFixed(2));
      inputField = $(fleetSection.find(".technology-fullrow input[name='armor[" + index + "]']")[0]);
      inputField.val((Math.floor(value.armor * 10000) / 100).toFixed(2));
    });
    inputField = $(fleetSection.find(".technology-fullrow input[name='special[11112]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.lifeformProtection * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='special[12112]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.spaceDockExtender * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='special[13112]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.recycleAttackerFleet * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='special[14112]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.moonChanceIncrease * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='denCapacity[22]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.denCapacity.metal * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='denCapacity[23]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.denCapacity.crystal * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='denCapacity[24]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.denCapacity.deuterium * 10000) / 100).toFixed(2));
    $.each(jsonObj.missiles, function (index, value) {
      inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
      inputField.val(value.amount);
    });
  }

  simChanged(fleetSection);
}

function clearPlayer(obj) {
  let participantId = $(obj).data('participantId');
  let attackType = $(obj).data('attackType');
  $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "] fleetspeed-section input").prop('checked', false);
  $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "] fleetspeed-section input[value='10']").prop('checked', true);
  let fleetSection = $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "]");
  changeClass(fleetSection.find('characterclass-icon'), characterClassArr[0], 'characterclass');
  changeClass(fleetSection.find('allianceclass-icon'), allianceClassArr[0], 'allianceclass');
  fleetSection.find("research-section input").val('');
  fleetSection.find("ship-section input").val('');
  fleetSection.find("defense-section input").val('');
  fleetSection.find("coordinates-section input").val('');
  fleetSection.find("lifeform-data input").val('');
  simChanged(obj);
}

function clearTechnologies(obj) {
  let participantId = $(obj).data('participantId');
  let attackType = $(obj).data('attackType');
  $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "] ship-section input").val('');
  $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "] defense-section input").val('');
  simChanged(obj);
}

function expandLifeforms(obj) {
  let combatsimSection = $(obj).closest("combatsim-section");

  if (combatsimSection.attr("show-lifeform") === "1") {
    combatsimSection.attr("show-lifeform", "0");
  } else {
    combatsimSection.attr("show-lifeform", "1");
  }
}

function showSpaceObjectSelection(obj) {
  let basicData = $($(obj).closest("basic-data")[0]);
  let togglePanel = basicData.find('.js_togglePanel');
  togglePanel.toggle();
}

function selectSpaceObject(obj) {
  let currentTarget = $(obj);
  let basicData = currentTarget.closest("basic-data");
  basicData.find('.toggleLink').attr('data-selected-planetid', currentTarget.data('planetid')).data('selectedPlanetid', currentTarget.data('planetid'));
  basicData.find('.togglePanel').hide();
  basicData.find('.togglePanel li').removeClass('selected');
  basicData.find('.togglePanel ul #' + currentTarget.data('planetid')).addClass('selected');
  basicData.find('.toggleLink').html(currentTarget.html());
}

function loadPlanetInfo(obj) {
  let loadDataSection = $(obj).closest("div.selectWrapper");
  let inputField = loadDataSection.find(".toggleLink").first();
  let attackType = $(obj).data('attackType');
  let isBaseDefender = attackType === 2 && $(obj).data('participantId') === $('fleet-content[data-attack-type=2]').first().data('participantId');
  loadPlanetAction(inputField.data('selectedPlanetid'), $(obj), isBaseDefender, attackType);
  simChanged(obj);
}

function loadInfoParticipant(obj) {
  let loadDataSection = $(obj).closest("div.load_data");
  let inputField = loadDataSection.find("input").first();
  let attackType = inputField.data('attackType');
  let isBaseDefender = attackType === 2 && inputField.data('participantId') === $('fleet-content[data-attack-type=2]').first().data('participantId');

  if (isJsonString(inputField.val())) {
    fillData($(obj).closest("fleet-content"), JSON.parse(inputField.val()), isBaseDefender, attackType);
  } else if (isReportString(inputField.val())) {
    loadSpyReport(inputField.val(), $(obj), isBaseDefender, attackType);
  }
}

function selectCharacterClass(obj) {
  let selection = 'neutral';
  characterClassArr.forEach(characterClass => {
    if (obj.attributes[characterClass]) selection = characterClass;
  });
  changeClass(obj, selection, 'characterclass');
}

function selectAllianceClass(obj) {
  let selection = 'neutral';
  allianceClassArr.forEach(allianceClass => {
    if (obj.attributes[allianceClass]) selection = allianceClass;
  });
  changeClass(obj, selection, 'allianceclass');
}

function switchParticipant(obj) {
  if ($(obj).hasClass('active')) {
    return;
  }

  let attackType = $(obj).data('attackType');
  let participantId = $(obj).data('participantId');
  let combatsimSection = $(obj).closest("combatsim-section");
  $('participant-header[data-attack-type="' + attackType + '"]').removeClass('active');
  $('participant-header[data-attack-type="' + attackType + '"][data-participant-id="' + participantId + '"]').addClass('active');
  $('fleet-content[data-attack-type="' + attackType + '"]:not(fleet-content[base-defender])').hide();
  $('fleet-content[data-attack-type="' + attackType + '"][data-participant-id="' + participantId + '"]').show(); //adjust buttons

  $(combatsimSection.find("fleet-section-clear .clearPlayer")).attr('data-participant-id', participantId).data('participantId', participantId).attr('data-attack-type', attackType).data('attackType', attackType);
  $(combatsimSection.find("fleet-section-clear .clearTechnologies")).attr('data-participant-id', participantId).data('participantId', participantId).attr('data-attack-type', attackType).data('attackType', attackType);
}

function deleteRequest(obj) {
  let simId = $(obj).data('simulationId');

  if (simId === 0) {
    return;
  }

  let creation = $("single-simulation[data-simulation-id=" + simId + "] .creation").html();
  let target = $("single-simulation[data-simulation-id=" + simId + "] .target span").html();
  let question = combatSimLoca.LOCA_COMBATSIM_DELETE_REQUEST.replace('#date#', creation).replace('#target#', target);
  errorBoxDecision(combatSimLoca.LOCA_COMBATSIM_DELETE, question, jsloca.LOCA_ALL_YES, jsloca.LOCA_ALL_NO, function () {
    deleteSim(simId);
  });
}

function deleteSim(simId) {
  let body = {
    _token: token,
    simId: simId
  };
  $.ajax({
    url: simBackendUrl + '&action=deleteSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');
        return;
      }

      if (json.status === 'success') {
        $("combatsim-list single-simulation[data-simulation-id=" + json.simId + "]").remove();
        showNotification(json.message, 'success');

        if (combatSimId === json.simId) {
          combatSimId = 0;
          loadSimDetails();
          $('#deleteCombatPlanning').attr('disabled', true).attr('data-simulation-id', 0).data('simulationId', 0);
          newCombatPlanning();
        }

        if ($("combatsim-list owned-sims single-simulation").length === 0) {
          $("combatsim-list owned-sims").append('<div className="noentries">' + combatSimLoca.LOCA_COMBATSIM_NO_SIMS_FOUND + '</div>');
        }

        $("combatsim-list .entryCount .current").html($("combatsim-list single-simulation").length);
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function saveSimName(obj) {
  let simId = $(obj).data('simulationId');

  if (simId === 0 || simId !== combatSimId) {
    return;
  }

  let simName = $('combatsim-name input[name=simulationName]').val();
  let body = {
    _token: token,
    simId: simId,
    simName: simName
  };
  $.ajax({
    url: simBackendUrl + '&action=saveSimName',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');
        return;
      }

      if (json.status === 'success') {
        $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .state span.simName").text(' - ' + json.simData.simName);
        $("combatsim-shortinfo .shortName span").text(json.simData.simName);
        showNotification(json.message, 'success');
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function filterPlayerNames(obj) {
  if ($(obj).val().length >= 3) {
    const filtered = Object.values(playerNames).filter(user => user.name.toLowerCase().includes($(obj).val().toLowerCase())).filter(function (user) {
      if (this.count < 5 && user.id > 0) {
        this.count++;
        return true;
      }

      return false;
    }, {
      count: 0
    });
    showUsers(filtered);
  }
}

function loadSimInfo(obj) {
  let simId = $(obj).data('simulationId');

  if (combatSimChanged === true) {
    let creation = $("single-simulation[data-simulation-id=" + simId + "] .creation").html();
    let target = $("single-simulation[data-simulation-id=" + simId + "] .target span").html();
    let question = combatSimLoca.LOCA_COMBATSIM_UNSAVED.replace('#date#', creation).replace('#target#', target);
    errorBoxDecision(jsloca.LOCA_NOTIFY_WARNING, question, jsloca.LOCA_ALL_YES, jsloca.LOCA_ALL_NO, function () {
      loadSim(simId);
    });
  } else {
    loadSim(simId);
  }
}

function saveRequest() {
  let simId = combatSimId;

  if (combatSimProgress === true) {
    let creation = $("single-simulation[data-simulation-id=" + simId + "] .creation").html();
    let target = $("single-simulation[data-simulation-id=" + simId + "] .target span").html();
    let question = combatSimLoca.LOCA_COMBATSIM_RESULTS_ERASE.replace('#date#', creation).replace('#target#', target);
    errorBoxDecision(jsloca.LOCA_NOTIFY_WARNING, question, jsloca.LOCA_ALL_YES, jsloca.LOCA_ALL_NO, function () {
      saveSim();
    });
  } else {
    saveSim();
  }
}

function saveSim() {
  let completeCombatsSim = $("div#combatsim");
  let fleetContent, participantId, attackType;
  let attackerObj = {},
      defenderObj = {};
  let currentObject;
  let totalShipCount = 0;
  let firstDefender = $(completeCombatsSim.find("combatsim-section[base-defender] fleet-content")[0]);
  let mainDefenderParticipantId = firstDefender.data('participantId');
  firstDefender = $('fleet-content[data-attack-type="2"][data-participant-id="' + mainDefenderParticipantId + '"]:not(fleet-content[base-defender])');

  if ($(firstDefender.find("coordinates-section input[name='galaxy']")[0]).val().length === 0 || $(firstDefender.find("coordinates-section input[name='system']")[0]).val().length === 0 || $(firstDefender.find("coordinates-section input[name='position']")[0]).val().length === 0) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_INVALID_TARGET, 'warning');
    return;
  }

  completeCombatsSim.find("fleet-content").each(function () {
    fleetContent = $(this);
    participantId = fleetContent.data('participantId');

    if (typeof participantId === 'undefined') {
      return;
    }

    attackType = fleetContent.data('attackType');

    if (attackType === 1) {
      currentObject = attackerObj;
    } else {
      currentObject = defenderObj;
    }

    if (!currentObject[participantId]) {
      currentObject[participantId] = {
        resources: {},
        researches: {},
        ships: {},
        defenses: {},
        missiles: {},
        bonuses: {},
        fleetspeed: 10,
        allianceClassId: $(fleetContent.find("basic-data class-selection input.allianceClass")[0]).data('classId'),
        characterClassId: $(fleetContent.find("basic-data class-selection input.characterClass")[0]).data('classId'),
        coords: {
          galaxy: $(fleetContent.find("coordinates-section input[name='galaxy']")[0]).val(),
          system: $(fleetContent.find("coordinates-section input[name='system']")[0]).val(),
          position: $(fleetContent.find("coordinates-section input[name='position']")[0]).val()
        }
      };
    }

    let fleetSpeedElement = $(fleetContent.find("fleetspeed-section")[0]);

    if (fleetSpeedElement.length) {
      currentObject[participantId].fleetspeed = fleetSpeedElement.find("input[name='speed[" + attackType + "][" + participantId + "]']:checked").val();
    }

    let technologyId, classId;
    $(fleetContent.find("research-section")[0]).find("input").each(function () {
      technologyId = $(this).data('technologyId');

      if (technologyId >= 100 && technologyId < 200) {
        currentObject[participantId].researches[technologyId] = parseInt($(this).val().length === 0 ? 0 : $(this).val());
        const characterClassName = findClassName(characterClassArr, currentObject[participantId]['characterClassId']);

        if (characterClassBonuses[characterClassName] && characterClassBonuses[characterClassName][technologyId]) {
          currentObject[participantId].researches[technologyId] = Math.max(0, currentObject[participantId].researches[technologyId] - characterClassBonuses[characterClassName][technologyId]);
        }

        const allianceClassName = findClassName(allianceClassArr, currentObject[participantId]['allianceClassId']);

        if (allianceClassBonuses[allianceClassName] && allianceClassBonuses[allianceClassName][technologyId]) {
          currentObject[participantId].researches[technologyId] = Math.max(0, currentObject[participantId].researches[technologyId] - allianceClassBonuses[allianceClassName][technologyId]);
        }
      }
    });
    let lfData = fleetContent.find("lifeform-data").first();
    $(fleetContent.find("ship-section")[0]).find("input").each(function () {
      technologyId = $(this).data('technologyId');

      if (technologyId >= 200 && technologyId < 300) {
        totalShipCount += parseInt($(this).val().length === 0 ? 0 : $(this).val());
        currentObject[participantId].ships[technologyId] = {
          amount: parseInt($(this).val().length === 0 ? 0 : $(this).val()),
          weapon: lfData.find("input[name='weapon[" + technologyId + "]']").val() / 100,
          shield: lfData.find("input[name='shield[" + technologyId + "]']").val() / 100,
          armor: lfData.find("input[name='armor[" + technologyId + "]']").val() / 100,
          cargo: lfData.find("input[name='cargo[" + technologyId + "]']").val() / 100,
          speed: lfData.find("input[name='speed[" + technologyId + "]']").val() / 100,
          fuel: lfData.find("input[name='fuel[" + technologyId + "]']").val() / 100
        };
      }
    });
    fleetContent.find(".resource-row input").each(function () {
      if ($(this).data('resource')) {
        currentObject[participantId].resources[$(this).data('resource')] = parseInt($(this).val().length === 0 ? 0 : $(this).val());
      }
    });
    lfData.find("characterclass-bonus input").each(function () {
      classId = $(this).data('classId');

      if (classId > 0) {
        currentObject[participantId].bonuses.characterClassBooster = {
          1: parseFloat(lfData.find("input[name='classBonus[1]']").val().length === 0 ? 0 : lfData.find("input[name='classBonus[1]']").val() / 100),
          2: parseFloat(lfData.find("input[name='classBonus[2]']").val().length === 0 ? 0 : lfData.find("input[name='classBonus[2]']").val() / 100),
          3: parseFloat(lfData.find("input[name='classBonus[3]']").val().length === 0 ? 0 : lfData.find("input[name='classBonus[3]']").val() / 100)
        };
      }
    });
    $(fleetContent.find("defense-section")[0]).find("input").each(function () {
      technologyId = $(this).data('technologyId');

      if (technologyId >= 200 && technologyId < 300) {
        totalShipCount += parseInt($(this).val().length === 0 ? 0 : $(this).val());
        currentObject[participantId].ships[technologyId] = {
          amount: parseInt($(this).val().length === 0 ? 0 : $(this).val()),
          weapon: firstDefender.find("lifeform-data input[name='weapon[" + technologyId + "]']").val() / 100,
          shield: firstDefender.find("lifeform-data input[name='shield[" + technologyId + "]']").val() / 100,
          armor: firstDefender.find("lifeform-data input[name='armor[" + technologyId + "]']").val() / 100,
          cargo: firstDefender.find("lifeform-data input[name='cargo[" + technologyId + "]']").val() / 100,
          speed: firstDefender.find("lifeform-data input[name='speed[" + technologyId + "]']").val() / 100,
          fuel: firstDefender.find("lifeform-data input[name='fuel[" + technologyId + "]']").val() / 100
        };
      }

      if (technologyId >= 400 && technologyId < 500) {
        totalShipCount += parseInt($(this).val().length === 0 ? 0 : $(this).val());
        currentObject[participantId].defenses[technologyId] = {
          amount: parseInt($(this).val().length === 0 ? 0 : $(this).val()),
          weapon: lfData.find("input[name='weapon[" + technologyId + "]']").val() / 100,
          shield: lfData.find("input[name='shield[" + technologyId + "]']").val() / 100,
          armor: lfData.find("input[name='armor[" + technologyId + "]']").val() / 100
        };
      }

      if (technologyId >= 500 && technologyId < 600) {
        currentObject[participantId].missiles[technologyId] = {
          amount: parseInt($(this).val().length === 0 ? 0 : $(this).val())
        };
      }

      currentObject[participantId].bonuses.denCapacity = {
        metal: parseFloat(lfData.find("input[name='denCapacity[22]']").val().length === 0 ? 0 : lfData.find("input[name='denCapacity[22]']").val() / 100),
        crystal: parseFloat(lfData.find("input[name='denCapacity[23]']").val().length === 0 ? 0 : lfData.find("input[name='denCapacity[23]']").val() / 100),
        deuterium: parseFloat(lfData.find("input[name='denCapacity[24]']").val().length === 0 ? 0 : lfData.find("input[name='denCapacity[24]']").val() / 100)
      };
      currentObject[participantId].bonuses.lifeformProtection = parseFloat(lfData.find("input[name='special[11112]']").val().length === 0 ? 0 : lfData.find("input[name='special[11112]']").val() / 100);
      currentObject[participantId].bonuses.moonChanceIncrease = parseFloat(lfData.find("input[name='special[12112]']").val().length === 0 ? 0 : lfData.find("input[name='special[12112]']").val() / 100);
      currentObject[participantId].bonuses.recycleAttackerFleet = parseFloat(lfData.find("input[name='special[13112]']").val().length === 0 ? 0 : lfData.find("input[name='special[13112]']").val() / 100);
      currentObject[participantId].bonuses.spaceDockExtender = parseFloat(lfData.find("input[name='special[14112]']").val().length === 0 ? 0 : lfData.find("input[name='special[14112]']").val() / 100);
    });
    let miscSection = $(fleetContent.find("misc-section")[0]);

    if (miscSection.length) {
      currentObject[participantId].engineerActive = $("#square-checkboxEngineer").is(':checked');
      currentObject[participantId].lootFood = $("#square-checkboxFoodLoot").is(':checked');
      currentObject[participantId].lootModifier = $('misc-section input[name=lootModifier]:checked').val();
    }

    if (attackType === 1) {
      attackerObj = currentObject;
    } else {
      defenderObj = currentObject;
    }
  });

  if (Object.keys(attackerObj).length + Object.keys(defenderObj).length > combatSimMaxParticipants) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_TOO_MUCH_PARTICIPANTS.replace("#number#", combatSimMaxParticipants), 'error');
    return;
  }

  if (totalShipCount > combatSimMaxShips) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_TOO_MUCH_SHIPS.replace("#number#", combatSimMaxShips.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".")), 'error');
    return;
  }

  let body = {
    _token: token,
    simId: combatSimId,
    participants: JSON.stringify({
      attacker: attackerObj,
      defender: defenderObj
    })
  };
  $.ajax({
    url: simBackendUrl + '&action=saveSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (typeof json.simData == 'object') {
        combatSimChanged = false;
        let combatSimIdBeforeSave = combatSimId;
        $("gradient-button button#saveCombatPlanning div.emoji").remove();
        $("#saveCombatPlanning").prop('disabled', true);
        showNotification(json.message, 'success'); // update short info

        $('combatsim-shortinfo .shortSimId span').html(json.simData.simId);
        $('combatsim-shortinfo .shortTarget span').html(json.simData.simName + ' ' + json.simData.target);
        $('combatsim-shortinfo .shortAttackerCount span').html(json.simData.attackerCount);
        $('combatsim-shortinfo .shortDefenderCount span').html(json.simData.defenderCount);
        $('combatsim-shortinfo .shortShipCount span').html(json.simData.shipCount);
        combatSimId = json.simData.simId;
        $('#deleteCombatPlanning').attr('data-simulation-id', combatSimId).data('simulationId', combatSimId);

        if (json.simData.isOwner === 0) {
          $('#deleteCombatPlanning').removeAttr('disabled');
          $("#simulateCombatPlanning").removeAttr('disabled');

          if ($("combatsim-list owned-sims .noentries").length === 1) {
            $("combatsim-list owned-sims .noentries").remove();
          }
        } else {
          $("#deleteCombatPlanning").prop('disabled', true);
          $("#simulateCombatPlanning").prop('disabled', true);
        } // update overview


        if ($("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "]").length === 0) {
          if (json.simData.isOwner === 0) {
            $("combatsim-list owned-sims").append(json.simData.singleSimTemplate);
          }
        } else {
          $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .target span").html(json.simData.target);
          $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .attackerCount span").html(json.simData.attackerCount);
          $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .defenderCount span").html(json.simData.defenderCount);
          $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .shipCount span").html(json.simData.shipCount);
        }

        $("combatsim-list .entryCount .current").html($("combatsim-list owned-sims single-simulation").length);

        if (combatSimIdBeforeSave !== combatSimId) {
          loadSimDetails();
        }
      }

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');

        if (json.errors[0].error === 280001) {
          newCombatPlanning();
          $("combatsim-list single-simulation[data-simulation-id=" + body.simId + "]").remove();
        }
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function removeCombatSim(simId) {
  if (combatSimId === simId) {
    combatSimId = 0;
    newCombatPlanning();
  }

  $(`combatsim-list single-simulation[data-simulation-id="${simId}"]`).remove();
}

function changeCombatSimState(simId, state) {
  let element = $(`combatsim-section[overview] single-simulation[data-simulation-id='${simId}'] .state .status`);
  let action = $(`combatsim-section[overview] single-simulation[data-simulation-id='${simId}'] sim-actions button.overlay`);
  let shortAction = $('#showCombatResultShortInfo');
  action.hide();

  switch (state) {
    case 1:
      element.text(jsloca.COMBATSIM_PENDING).removeClass('planning done').addClass('pending');
      break;

    case 2:
      element.text(jsloca.COMBATSIM_DONE).removeClass('planning pending').addClass('done');
      action.show();
      shortAction.removeAttr('disabled').attr('data-target', action.data('target'));
      break;

    default:
      element.text(jsloca.COMBATSIM_PLANNING).removeClass('pending done').addClass('planning');
  }
}

function loadSim(simId) {
  let body = {
    _token: token,
    simId: simId
  };
  $.ajax({
    url: simBackendUrl + '&action=loadSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'success') {
        newCombatPlanning(); // update short info

        $('combatsim-shortinfo .shortSimId span').html(json.simData.simId);
        $('combatsim-shortinfo .shortName span').html(json.simData.simName);
        $('combatsim-shortinfo .shortTarget span').html('[' + json.simData.galaxy + ':' + json.simData.system + ':' + json.simData.position + ']');
        $('combatsim-shortinfo .shortAttackerCount span').html(json.simData.attackerCount);
        $('combatsim-shortinfo .shortDefenderCount span').html(json.simData.defenderCount);
        $('combatsim-shortinfo .shortShipCount span').html(json.simData.shipCount);
        combatSimId = json.simData.simId;
        $('#deleteCombatPlanning').removeAttr('disabled').attr('data-simulation-id', combatSimId).data('simulationId', combatSimId);
        let combatSimSection;

        if (json.simData.attackerCount > 1) {
          combatSimSection = $("combatsim-section[data-attack-type=1]").first();
          Object.keys(json.simData.data.attacker).slice(1).forEach(participantId => {
            addParticipant(combatSimSection, participantId);
          });
        }

        if (json.simData.defenderCount > 1) {
          combatSimSection = $("combatsim-section[data-attack-type=2]").first();
          Object.keys(json.simData.data.defender).slice(1).forEach(participantId => {
            addParticipant(combatSimSection, participantId);
          });
        }

        let attackType = 1;
        let isBaseDefender = false;
        Object.keys(json.simData.data.attacker).forEach(index => {
          adjustResearchClassBonuses(json.simData.data.attacker[index]);
          fillData($("fleet-content[data-participant-id=" + index + "][data-attack-type=1]").first(), json.simData.data.attacker[index], isBaseDefender, attackType);
        });
        attackType = 2;
        isBaseDefender = true;
        Object.keys(json.simData.data.defender).forEach(index => {
          adjustResearchClassBonuses(json.simData.data.defender[index]);
          const element = json.simData.data.defender[index];

          if (isBaseDefender === true) {
            index = 0;

            if (element.engineerActive === true) {
              $("#square-checkboxEngineer").attr('checked', true);
            } else {
              $("#square-checkboxEngineer").removeAttr('checked');
            }

            if (element.lootFood === true) {
              $("#square-checkboxFoodLoot").attr('checked', true);
            } else {
              $("#square-checkboxFoodLoot").removeAttr('checked');
            }

            $("fleet-content[base-defender] misc-section input[name='lootModifier']").removeAttr('checked');
            $("#round-radioLootModifier" + Math.floor((element.lootModifier - 0.25) / 0.25)).attr('checked', true);
          }

          fillData($("fleet-content[data-participant-id=" + index + "][data-attack-type=2]").first(), element, isBaseDefender, attackType);
          isBaseDefender = false;
        });
        combatSimChanged = false;
        $("gradient-button button#saveCombatPlanning div.emoji").remove();

        if (parseInt(json.simData.type) === 0) {
          $("#deleteCombatPlanning").removeAttr('disabled');

          if (json.simStateProgress === true) {
            $("#simulateCombatPlanning").prop('disabled', true);
          } else {
            $("#simulateCombatPlanning").removeAttr('disabled');
          }
        } else {
          $("#deleteCombatPlanning").prop('disabled', true);
          $("#simulateCombatPlanning").prop('disabled', true);
        }

        $("#saveCombatPlanning").prop('disabled', true);
        loadSimDetails();
        showNotification(json.message, 'success');
      } else {
        showNotification(json.errors[0].message, 'error');

        if (json.errors[0].error === 280001) {
          newCombatPlanning();
          $("combatsim-list single-simulation[data-simulation-id=" + simId + "]").remove();
        }
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function addParticipant(combatsimSection, participantId = null) {
  let attackType = combatsimSection.data('attackType');
  combatsimSection.attr('show-lifeform', '0');
  combatsimSection.find("participants-headline").show();
  combatsimSection.find(".removeParticipantBtn").removeClass('disabled');

  if (participantId === null) {
    participantId = combatsimSection.find("participants-headline participant-header").last().data('participantId') + 1;
  }

  if ($("participant-header").length >= combatSimMaxParticipants) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_TOO_MUCH_PARTICIPANTS.replace("#number#", combatSimMaxParticipants), 'error');
    return;
  } // handle participants


  $(combatsimSection.find("participant-header")).removeClass('active');
  let newParticipant = [{
    attackType: attackType,
    participantId: participantId
  }].map(participantHeaderTemplate).join('');
  let cloneParticipant = combatsimSection.find("participants-headline participant-header").last().clone(true);
  cloneParticipant.attr('data-participant-id', $(newParticipant).data('participantId')).data('participantId', $(newParticipant).data('participantId')).attr('data-attack-type', $(newParticipant).data('attackType')).data('attackType', $(newParticipant).data('attackType')).addClass('active').html($(newParticipant).html()).insertAfter(combatsimSection.find("participants-headline participant-header").last()); // handle new fleet

  let newFleetSection = [{
    attackType: attackType,
    participantId: participantId
  }].map(fleetContentTemplate).join('');

  if (attackType === 2) {
    newFleetSection = newFleetSection.replace(/tabindex=\"(\d.*?)\"/g, function (i, match) {
      return "tabindex=\"" + (parseInt(match) + 200) + "\"";
    });
  }

  let cloneFleet = combatsimSection.find("fleet-content").last().clone(true);
  let newElement = $(newFleetSection);
  $(combatsimSection.find("fleet-content")).hide();
  newElement.find("lifeform-data technology-icon[solarsatellite]").closest('div.technology-fullrow').hide();
  newElement.find("lifeform-data technology-icon[resbuggy]").closest('div.technology-fullrow').hide();
  cloneFleet.attr('data-participant-id', newElement.data('participantId')).data('participantId', newElement.data('participantId')).attr('data-attack-type', newElement.data('attackType')).data('attackType', newElement.data('attackType')).html(newElement.html()).show().insertAfter(combatsimSection.find("fleet-content").last());
  combatsimSection.find("participants-headline participant-header p").each(function (index, element) {
    $(element).html(index + 1);
  }); //adjust buttons

  $(combatsimSection.find("fleet-section-clear .clearPlayer")).attr('data-participant-id', participantId).data('participantId', participantId).attr('data-attack-type', attackType).data('attackType', attackType);
  $(combatsimSection.find("fleet-section-clear .clearTechnologies")).attr('data-participant-id', participantId).data('participantId', participantId).attr('data-attack-type', attackType).data('attackType', attackType);
  simChanged(combatsimSection);
}

function newCombatPlanning() {
  let participantId = 0,
      attackType;
  let completeCombatsSim = $("div#combatsim");
  completeCombatsSim.find("combatsim-section:not(combatsim-section[base-defender]):not(combatsim-section[overview])").each((index, element) => {
    const combatsimSection = $(element);
    combatsimSection.attr('show-lifeform', '0');
    attackType = $(combatsimSection.find("thick-headline-background")[0]).data('attackType'); // remove header

    combatsimSection.find("participants-headline participant-header").remove();
    let newParticipant = [{
      attackType: attackType,
      participantId: participantId
    }].map(participantHeaderTemplate).join('');
    combatsimSection.find("participants-headline").hide().append(newParticipant);
    combatsimSection.find("participants-headline participant-header p").each(function (index, element) {
      $(element).html(index + 1);
    }); // remove fleet sections

    let newFleetSection = [{
      attackType: attackType,
      participantId: participantId
    }].map(fleetContentTemplate).join('');

    if (attackType === 2) {
      newFleetSection = newFleetSection.replace(/tabindex=\"(\d.*?)\"/g, function (i, match) {
        return "tabindex=\"" + (parseInt(match) + 200) + "\"";
      });
    }

    combatsimSection.find("fleet-content").remove();
    let newElement = $(newFleetSection);

    if (attackType !== 2) {
      newElement.find("lifeform-data technology-icon[solarsatellite]").closest('div.technology-fullrow').hide();
      newElement.find("lifeform-data technology-icon[resbuggy]").closest('div.technology-fullrow').hide();
    }

    newElement.insertBefore(combatsimSection.find("fleet-section-clear")); //adjust buttons

    $(combatsimSection.find("fleet-section-clear .clearPlayer")).attr('data-participant-id', 0).data('participantId', 0).attr('data-attack-type', attackType).data('attackType', attackType);
    $(combatsimSection.find("fleet-section-clear .clearTechnologies")).attr('data-participant-id', 0).data('participantId', 0).attr('data-attack-type', attackType).data('attackType', attackType);
  });
  completeCombatsSim.find("fleet-content[base-defender] misc-section input").removeAttr('checked');
  completeCombatsSim.find("fleet-content[base-defender] misc-section #round-radioLootModifier2").attr('checked', true);
  completeCombatsSim.find("combatsim-section[base-defender] basic-data .resource-row input").val('');
  completeCombatsSim.find("combatsim-section[base-defender] basic-data defense-section input").val('');
  completeCombatsSim.find("combatsim-section[base-defender] lifeform-data input").val('');
  completeCombatsSim.find("combatsim-section[base-defender] lifeform-data").hide();
  completeCombatsSim.find("combatsim-section[base-defender]").attr('show-lifeform', '0');
  combatSimChanged = false;
  $("gradient-button button#saveCombatPlanning div.emoji").remove();
  combatSimId = 0;
  loadSimDetails();
  $('#deleteCombatPlanning').attr('disabled', true).attr('data-simulation-id', 0).data('simulationId', 0);
  $("combatsim-shortinfo div > span").html('-');
  $('#showCombatResultShortInfo').prop('disabled', true).attr('data-target', '');
  $("#saveCombatPlanning").prop('disabled', true);
  $("#simulateCombatPlanning").prop('disabled', true);
  $(".removeParticipantBtn").addClass('disabled');
}

function resetAnim(obj) {
  let currentTarget = $(obj);
  currentTarget.find('.togglePanel').hide();
  currentTarget.find('class-selection input').prop('checked', false);
}

function invitePlayerToSim(obj) {
  let simId = $(obj).data('simulationId');
  let playerId = $(obj).data('playerId');

  if ($("shared-participant").length >= combatSimMaxParticipants) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_TOO_MUCH_PARTICIPANTS.replace("#number#", combatSimMaxParticipants), 'error');
    return;
  }

  if (combatSimId !== 0 && simId === combatSimId) {
    let body = {
      _token: token,
      simId: simId,
      playerId: playerId
    };
    $.ajax({
      url: simBackendUrl + '&action=invitePlayer',
      data: body,
      type: "POST",
      dataType: "json",
      success: function (json) {
        token = json.newAjaxToken;

        if (json.status === 'failure') {
          showNotification(json.errors[0].message, 'error');
          return;
        }

        if (json.status === 'success') {
          showNotification(json.message, 'success');
          loadSimDetails();
        }
      }
    });
  }
}

function removeParticipant(obj) {
  let simId = $(obj).data('simulationId');
  let playerId = $(obj).data('playerId');

  if (combatSimId !== 0 && simId === combatSimId) {
    let body = {
      _token: token,
      simId: simId,
      playerId: playerId
    };
    $.ajax({
      url: simBackendUrl + '&action=removePlayer',
      data: body,
      type: "POST",
      dataType: "json",
      success: function (json) {
        token = json.newAjaxToken;

        if (json.status === 'failure') {
          showNotification(json.errors[0].message, 'error');
          return;
        }

        if (json.status === 'success') {
          showNotification(json.message, 'success');
          loadSimDetails();
        }
      }
    });
  }
}

function loadSimDetails() {
  if (combatSimId === 0) {
    $("fleet-content[siminfo]").html('<div class="noentries">' + combatSimLoca.LOCA_COMBATSIM_NO_SIMS_FOUND + '</div>');
  } else {
    let body = {
      _token: token,
      simId: combatSimId
    };
    $.ajax({
      url: simInfoUrl,
      data: body,
      type: "POST",
      dataType: "json",
      success: function (json) {
        token = json.newAjaxToken;
        $("fleet-content[siminfo]").html(json.content[json.target]);
        updateSimShortInfo($('combatsim-intro combatsim-shortinfo'));

        if (combatSimProgress) {
          let action = $(`combatsim-section[overview] single-simulation[data-simulation-id='${combatSimId}'] sim-actions button.overlay`);
          let shortAction = $('#showCombatResultShortInfo');
          shortAction.removeAttr('disabled').attr('data-target', action.data('target'));
        }
      }
    });
  }
}

function updateSimShortInfo(element) {
  if (!element || !element.length) {
    return;
  }

  $('combatsim-shortinfo .shortSimId span').text(element.find('.shortSimId span').first().text());
  $('combatsim-shortinfo .shortTarget span').text(element.find('.shortTarget span').first().text());
  $('combatsim-shortinfo .shortAttackerCount span').text(element.find('.shortAttackerCount span').first().text());
  $('combatsim-shortinfo .shortDefenderCount span').text(element.find('.shortDefenderCount span').first().text());
  $('combatsim-shortinfo .shortShipCount span').text(element.find('.shortShipCount span').first().text());
}

function joinCombatSim(simId, playerId) {
  let body = {
    _token: token,
    simId: simId,
    playerId: playerId
  };
  $.ajax({
    url: simBackendUrl + '&action=joinSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');
        return;
      }

      if (json.status === 'success') {
        showNotification(json.message, 'success');
        window.open(combatSimUrl);
      }
    },
    error: function () {}
  });
}

function startSimulation(obj) {
  let body = {
    _token: token,
    simId: combatSimId
  };
  $.ajax({
    url: simBackendUrl + '&action=startSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');
        return;
      }

      if (json.status === 'success') {
        loadSimDetails();
        $("#simulateCombatPlanning").prop('disabled', true);
        showNotification(json.message, 'success');
      }
    },
    error: function () {}
  });
}

$(function () {
  $('thick-headline-background .minimizeBtn').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();

    if ($(event.currentTarget).hasClass('minimized')) {
      $(event.currentTarget).removeClass('minimized').html('&#128469;&#xFE0E;');
      $("combatsim-section[overview] combatsim-list").show();
      $("combatsim-section[overview] combatsim-shortinfo").show();
      $("combatsim-section[overview] combatsim-actions").removeAttr('style');
      $("combatsim-section[overview]").removeAttr('minimized');
    } else {
      $(event.currentTarget).addClass('minimized').html('&#128470;&#xFE0E;');
      $("combatsim-section[overview] combatsim-list").hide();
      $("combatsim-section[overview] combatsim-shortinfo").hide();
      $("combatsim-section[overview] combatsim-actions").css('flex-direction', 'row').css('width', '100%');
      $("combatsim-section[overview]").attr('minimized', true);
    }
  });
  $('thick-headline-background .addParticipantBtn').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();
    let combatsimSection = $($(event.currentTarget).closest("combatsim-section")[0]);
    addParticipant(combatsimSection);
  });
  $('thick-headline-background .removeParticipantBtn').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();
    let attackType = $(event.currentTarget).closest('thick-headline-background').data('attackType');
    let combatsimSection = $(event.currentTarget).closest("combatsim-section");

    if (combatsimSection.find("participant-header").length === 1) {
      return;
    }

    let currentActive = combatsimSection.find("participant-header.active").first();
    let participantId = currentActive.data('participantId');
    const sectionToRemove = combatsimSection.find("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "]");
    const previousCoords = {
      galaxy: sectionToRemove.find("coordinates-section input[name='galaxy']").first().val(),
      system: sectionToRemove.find("coordinates-section input[name='system']").first().val(),
      position: sectionToRemove.find("coordinates-section input[name='position']").first().val()
    };
    sectionToRemove.remove();
    currentActive.remove();
    combatsimSection.find("participants-headline participant-header p").each(function (index, element) {
      $(element).html(index + 1);
    });
    let newActive = combatsimSection.find("fleet-content").first().data('participantId');
    combatsimSection.find("fleet-content[data-participant-id=" + newActive + "][data-attack-type=" + attackType + "]").show();
    combatsimSection.find("participants-headline participant-header[data-participant-id=" + newActive + "][data-attack-type=" + attackType + "]").addClass('active').show();

    if (combatsimSection.find("participant-header").length === 1) {
      combatsimSection.find("participants-headline").hide();
      combatsimSection.find(".removeParticipantBtn").addClass('disabled');
    } //adjust buttons


    $(combatsimSection.find("fleet-section-clear .clearPlayer")).attr('data-participant-id', newActive).data('participantId', newActive).attr('data-attack-type', attackType).data('attackType', attackType);
    $(combatsimSection.find("fleet-section-clear .clearTechnologies")).attr('data-participant-id', newActive).data('participantId', newActive).attr('data-attack-type', attackType).data('attackType', attackType); //adjust base defender

    let firstDefender = $("fleet-content[data-attack-type=2]:not(fleet-content[base-defender])").first();
    firstDefender.find("lifeform-data technology-icon[solarsatellite]").closest('div.technology-fullrow').show();
    firstDefender.find("lifeform-data technology-icon[resbuggy]").closest('div.technology-fullrow').show();
    let coordsGalaxy = firstDefender.find("coordinates-section input[name='galaxy']").first();
    let coordsSystem = firstDefender.find("coordinates-section input[name='system']").first();
    let coordsPosition = firstDefender.find("coordinates-section input[name='position']").first();

    if (coordsGalaxy.val() === '' || coordsSystem.val() === '' || coordsPosition.val() === '') {
      coordsGalaxy.val(previousCoords.galaxy);
      coordsSystem.val(previousCoords.system);
      coordsPosition.val(previousCoords.position);
    }

    $("fleet-content[base-defender]").attr('data-participant-id', firstDefender.data('participantId')).data('participantId', firstDefender.data('participantId'));
    simChanged(combatsimSection);
  });
  $('gradient-button #newCombatPlanning').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();
    newCombatPlanning();
  });
  $('gradient-button #saveCombatPlanning').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();
  });
});
$(document).ready(function () {
  let params = new URL(document.location).searchParams;
  let reportHash = params.get('reportHash');

  if (reportHash) {
    loadSpyReport(reportHash, $("fleet-content[data-participant-id=0][data-attack-type=2] .loadInfoParticipant"), true, 2);
  }
});

function closeCombatSimResultOverlay() {
  if (!$(".overlayDiv.combatSimResultOverlay").length) {
    return;
  }

  $(".overlayDiv.combatSimResultOverlay").remove();
}
/* Rounds start */


function getRoundData(round, participant, side = "attacker") {
  let remainingTechs = {};
  let lostTechs = {};
  let roundData = {};

  if (typeof combatData === 'undefined') {
    return roundData;
  }

  let {
    combatRounds
  } = combatData;

  if (!combatRounds[round]) {
    return roundData;
  }

  let currentRound = combatRounds[round];

  if (participant !== 'all') {
    if (currentRound[`${side}Ships`] && currentRound[`${side}Ships`][participant]) {
      remainingTechs = currentRound[`${side}Ships`][participant];
    }

    if (currentRound[`${side}Losses`] && currentRound[`${side}Losses`][participant]) {
      lostTechs = currentRound[`${side}Losses`][participant];
    }
  } else {
    if (currentRound[`${side}ShipsTotal`]) {
      remainingTechs = currentRound[`${side}ShipsTotal`];
    }

    if (currentRound[`${side}LossesInThisRoundTotal`]) {
      lostTechs = currentRound[`${side}LossesInThisRoundTotal`];
    }
  }

  Object.keys(remainingTechs).map(techId => {
    if (!roundData[techId]) {
      roundData[techId] = {
        "remaining": 0,
        "lost": 0
      };
    }

    roundData[techId].remaining = remainingTechs[techId];
  });
  Object.keys(lostTechs).map(techId => {
    if (!roundData[techId]) {
      roundData[techId] = {
        "remaining": 0,
        "lost": 0
      };
    }

    roundData[techId].lost = lostTechs[techId];
  });
  return roundData;
}

function selectRound(round) {
  let attacker = 'all';

  if ($('#combatSimReport .attacker .participant_select').length) {
    attacker = $('#combatSimReport .attacker .participant_select').val();
  }

  displayRoundData(round, attacker, 'attacker');
  let defender = 'all';

  if ($('#combatSimReport .defender .participant_select').length) {
    defender = $('#combatSimReport .defender .participant_select').val();
  }

  displayRoundData(round, defender, 'defender');
  displayRoundStatistics(round);
  $('.selectRoundBtn').removeAttr('disabled');
  $(`.selectRoundBtn[data-round-number=${round}]`).prop('disabled', true);
}

function displayRoundData(round, participant, side = "attacker") {
  let roundData = getRoundData(round, participant, side); // let shownTechIds = Object.keys(roundData)

  $(`#combatSimRounds .combat_participant.${side} .military_ships > li`).hide().removeClass('even odd');
  $(`#combatSimRounds .combat_participant.${side} .civil_ships > li`).hide().removeClass('even odd');
  $(`#combatSimRounds .combat_participant.${side} .defence_techs > li`).hide().removeClass('even odd');
  Object.keys(roundData).map(techId => {
    let {
      remaining,
      lost
    } = roundData[techId];

    if (remaining || lost) {
      $(`#${side}CombatSimTechRow_${techId}`).show();
      $(`#${side}CombatSimTechRow_${techId} .detail_shipsleft`).text(remaining);
      $(`#${side}CombatSimTechRow_${techId} .detail_shipslost`).text(-lost);
    }
  });
  let participantNumber = 0;

  if (participant !== 'all') {
    participantNumber = participant;
  }

  $(`.${side}CharacterClass characterclass-icon`).removeAttr(characterClassArr.join(' ')).attr(findClassName(characterClassArr, combatData[side][participantNumber].characterClassId), true);
  $(`.${side}AllianceClass allianceclass-icon`).removeAttr(allianceClassArr.join(' ')).attr(findClassName(allianceClassArr, combatData[side][participantNumber].allianceClassId), true);
  let visibleIterator = 0;
  $(`#combatSimRounds .combat_participant.${side} .military_ships li`).each(function (index, obj) {
    if ($(obj).is(':visible')) {
      if (visibleIterator % 2 === 0) {
        $(obj).addClass('odd');
      } else {
        $(obj).addClass('even');
      }

      visibleIterator++;
    }
  });
  $(`#combatSimRounds .combat_participant.${side} .combatShipsTitle`).show();

  if (!visibleIterator) {
    $(`#combatSimRounds .combat_participant.${side} .combatShipsTitle`).hide();
  }

  visibleIterator = 0;
  $(`#combatSimRounds .combat_participant.${side} .civil_ships li`).each(function (index, obj) {
    if ($(obj).is(':visible')) {
      if (visibleIterator % 2 === 0) {
        $(obj).addClass('odd');
      } else {
        $(obj).addClass('even');
      }

      visibleIterator++;
    }
  });
  $(`#combatSimRounds .combat_participant.${side} .civilShipsTitle`).show();

  if (!visibleIterator) {
    $(`#combatSimRounds .combat_participant.${side} .civilShipsTitle`).hide();
  }

  visibleIterator = 0;
  $(`#combatSimRounds .combat_participant.${side} .defence_techs li`).each(function (index, obj) {
    if ($(obj).is(':visible')) {
      if (visibleIterator % 2 === 0) {
        $(obj).addClass('odd');
      } else {
        $(obj).addClass('even');
      }

      visibleIterator++;
    }
  });
  $(`#combatSimRounds .combat_participant.${side} .defenceTechsTitle`).show();

  if (!visibleIterator) {
    $(`#combatSimRounds .combat_participant.${side} .defenceTechsTitle`).hide();
  }
}

function getRoundStatistic(round) {
  let statistic = {
    absorbedDamageAttacker: 0,
    absorbedDamageDefender: 0,
    fullStrengthAttacker: 0,
    fullStrengthDefender: 0,
    hitsAttacker: 0,
    hitsDefender: 0
  };

  if (typeof combatData === 'undefined') {
    return statistic;
  }

  let {
    combatRounds
  } = combatData;

  if (!combatRounds[round]) {
    return statistic;
  }

  let currentRound = combatRounds[round];

  if (currentRound.statistic) {
    statistic = currentRound.statistic;
  }

  return statistic;
}

function displayRoundStatistics(round) {
  let statistic = getRoundStatistic(round);
  Object.keys(statistic).map(statisticKey => {
    $(`#${statisticKey}`).text(statistic[statisticKey]);
  });
}

function getCombatResearchPercentages(side, participant = 'all') {
  let combatResearchPercentages = {
    weaponPercentage: 0,
    shieldPercentage: 0,
    armorPercentage: 0
  };

  if (typeof combatData === 'undefined') {
    return combatResearchPercentages;
  }

  if (!combatData[side]) {
    return combatResearchPercentages;
  }

  if (participant === 'all') {
    combatData[side].map(participantData => {
      if (participantData.weaponPercentage) {
        combatResearchPercentages.weaponPercentage += participantData.weaponPercentage;
      }

      if (participantData.shieldPercentage) {
        combatResearchPercentages.shieldPercentage += participantData.shieldPercentage;
      }

      if (participantData.armorPercentage) {
        combatResearchPercentages.armorPercentage += participantData.armorPercentage;
      }
    });
    combatResearchPercentages.weaponPercentage /= combatData[side].length;
    combatResearchPercentages.shieldPercentage /= combatData[side].length;
    combatResearchPercentages.armorPercentage /= combatData[side].length;
  } else {
    if (combatData[side] && combatData[side][participant]) {
      let participantData = combatData[side][participant];

      if (participantData.weaponPercentage) {
        combatResearchPercentages.weaponPercentage = participantData.weaponPercentage;
      }

      if (participantData.shieldPercentage) {
        combatResearchPercentages.shieldPercentage = participantData.shieldPercentage;
      }

      if (participantData.armorPercentage) {
        combatResearchPercentages.armorPercentage = participantData.armorPercentage;
      }
    }
  }

  return combatResearchPercentages;
}

function displayCombatResearchPercentages(side, participant) {
  let combatResarchPercentages = getCombatResearchPercentages(side, participant);
  $(`#combatSimRounds .combat_participant.${side} .${side}Weapon span`).text(`${combatResarchPercentages.weaponPercentage}%`);
  $(`#combatSimRounds .combat_participant.${side} .${side}Shield span`).text(`${combatResarchPercentages.shieldPercentage}%`);
  $(`#combatSimRounds .combat_participant.${side} .${side}Cover span`).text(`${combatResarchPercentages.armorPercentage}%`);
}

function findClassName(classArr, id) {
  return classArr[id] ?? classArr[0];
}

function findClassId(classArr, name) {
  return Math.max(0, classArr.indexOf(name));
}
