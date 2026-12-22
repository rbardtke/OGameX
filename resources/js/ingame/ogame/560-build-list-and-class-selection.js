let buildListActionCalled = false;

function buildListActionBuild(technologyId, amount, mode, buyWithDmAmount, planetId) {
  if (typeof scheduleBuildListEntryUrl === 'undefined') {
    return;
  }

  if (buildListActionCalled) {
    return;
  }

  buildListActionCalled = true;
  let body = {
    technologyId: technologyId,
    amount: amount ? amount : 1,
    mode: mode ? mode : 1,
    _token: token
  };

  if ($(".shipyardSelection .radioShipyardSelection").length !== 0) {
    body["selectedShipyard"] = parseInt($(".shipyardSelection .radioShipyardSelection:checked").val());
  }

  if (buyWithDmAmount) {
    body["buyWithDmAmount"] = buyWithDmAmount;
  }

  if (planetId) {
    body["planetId"] = planetId;
  }

  $.ajax({
    url: scheduleBuildListEntryUrl,
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      if (json.status === "success") {
        if (json.message) {
          fadeBox(json.message);
        }

        window.location.reload();
      } else {
        token = json.newAjaxToken;

        if (json.errors && json.errors.length) {
          fadeBox(json.errors[0].message, true);
        }

        buildListActionCalled = false;
      }
    },
    error: function () {
      if (typeof LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN !== "undefined" && LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN) {
        fadeBox(LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN, true);
      }

      buildListActionCalled = false;
    }
  });
}

function buildListActionDemolish(technologyId, planetId) {
  if (typeof scheduleBuildListEntryUrl === 'undefined') {
    return;
  }

  if (buildListActionCalled) {
    return;
  }

  buildListActionCalled = true;
  let body = {
    technologyId: technologyId,
    mode: 3,
    _token: token
  };

  if (planetId) {
    body["planetId"] = planetId;
  }

  $.ajax({
    url: scheduleBuildListEntryUrl,
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      if (json.status === "success") {
        if (json.message) {
          fadeBox(json.message);
        }

        window.location.reload();
      } else {
        token = json.newAjaxToken;

        if (json.errors && json.errors.length) {
          fadeBox(json.errors[0].message, true);
        }

        buildListActionCalled = false;
      }
    },
    error: function () {
      if (typeof LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN !== "undefined" && LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN) {
        fadeBox(LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN, true);
      }

      buildListActionCalled = false;
    }
  });
}

function buildListActionCancel(technologyId, listId, planetId) {
  if (typeof cancelBuildListEntryUrl === 'undefined') {
    return;
  }

  if (buildListActionCalled) {
    return;
  }

  buildListActionCalled = true;
  let body = {
    technologyId: technologyId,
    listId: listId,
    _token: token
  };

  if (planetId) {
    body["planetId"] = planetId;
  }

  $.ajax({
    url: cancelBuildListEntryUrl,
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      if (json.status === "success") {
        if (json.message) {
          fadeBox(json.message);
        }

        window.location.reload();
      } else {
        token = json.newAjaxToken;

        if (json.errors && json.errors.length) {
          fadeBox(json.errors[0].message, true);
        }

        buildListActionCalled = false;
      }
    },
    error: function () {
      if (typeof LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN !== "undefined" && LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN) {
        fadeBox(LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN, true);
      }

      buildListActionCalled = false;
    }
  });
}
function CharacterClassBoxes(params) {
  this.loca = params.loca;
  this.init();
}

CharacterClassBoxes.prototype.init = function () {
  $(document).on('click', '.characterclass.boxes .buttons .freeselect', this.onClickFreeSelect.bind(this));
  $(document).on('click', '.characterclass.boxes .buttons .darkmatter', this.onClickDarkMatter.bind(this));
  $(document).on('click', '.characterclass.boxes .buttons .deactivate', this.onClickDeactivate.bind(this));
  $(document).on('click', '.characterclass.boxes .buttons .nodarkmatter', this.onClickNoDarkMatter.bind(this));
  $(document).on('click', '.characterclass.boxes .buttons .classchangeitem', this.onClickClassChangeItem.bind(this));
};

CharacterClassBoxes.prototype.hasActiveSelection = function () {
  return $('.characterclass.box.selected').length > 0;
};

CharacterClassBoxes.prototype.executeActionWithRedirect = function (url) {
  let that = this;
  $.post(url).done(function (data) {
    var json = $.parseJSON(data);

    if (json.status === 'success') {
      fadeBox(json.message, false, function () {
        window.location.replace(json.redirectUrl);
      }, 2000);
    } else {
      that.displayErrors(json);
    }
  });
};

CharacterClassBoxes.prototype.onClickFreeSelect = function (e) {
  let that = this;
  let url = $(e.currentTarget).attr('rel');
  $.post(url).done(function (data) {
    var json = $.parseJSON(data);

    if (json.status === 'success') {
      fadeBox(json.message, false, function () {
        window.location.replace(json.redirectUrl);
      }, 2000);
    } else {
      that.displayErrors(json);
    }
  });
};

CharacterClassBoxes.prototype.onClickDarkMatter = function (e) {
  let that = this;
  let url = $(e.currentTarget).attr('rel');
  let characterClassBox = $(e.currentTarget).closest('.characterclass.box');
  let name = characterClassBox.data('characterClassName');
  let price = characterClassBox.data('characterClassPrice');
  let label = this.loca.LOCA_CHARACTER_CLASS_NOTE_ACTIVATE_WITH_DM.replace('#characterClassName#', name).replace('#darkmatter#', tsdpkt(price));
  errorBoxDecision(this.loca.LOCA_ALL_NOTICE, label, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    that.executeActionWithRedirect(url);
  });
};

CharacterClassBoxes.prototype.onClickNoDarkMatter = function (e) {
  let that = this;
  let urlDarkMatter = $(e.currentTarget).attr('rel');
  errorBoxDecision(this.loca.LOCA_ALL_NOTICE, this.loca.LOCA_ALL_ERROR_LACKING_DM, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, redirectPremium);
};

CharacterClassBoxes.prototype.onClickDeactivate = function (e) {
  let that = this;
  let url = $(e.currentTarget).attr('rel');
  let characterClassBox = $(e.currentTarget).closest('.characterclass.box');
  let name = characterClassBox.data('characterClassName');
  let label = this.loca.LOCA_CHARACTER_CLASS_NOTE_DEACTIVATE.replace('#characterClassName#', name);
  errorBoxDecision(this.loca.LOCA_ALL_NOTICE, label, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    that.executeActionWithRedirect(url);
  });
};

CharacterClassBoxes.prototype.onClickClassChangeItem = function (e) {
  let that = this;
  let url = $(e.currentTarget).attr('rel');
  let characterClassBox = $(e.currentTarget).closest('.characterclass.box');
  let name = characterClassBox.data('characterClassName');
  let label = this.loca.LOCA_CHARACTER_CLASS_NOTE_ACTIVATE_WITH_ITEM.replace('#characterClassName#', name);
  errorBoxDecision(this.loca.LOCA_ALL_NOTICE, label, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    let params = {
      _token: token
    };
    $.post(url, params).done(function (data) {
      var json = $.parseJSON(data);
      token = json.newAjaxToken;

      if (json.status === "success") {
        window.location.reload();
      } else {
        that.displayErrors(json);
      }
    });
  });
};

CharacterClassBoxes.prototype.displayErrors = function (data) {
  let errorCode = data.errorCode || 0;
  let errorMessage = data.errorMessage || data.message || '';
  fadeBox(errorMessage, true);
};
