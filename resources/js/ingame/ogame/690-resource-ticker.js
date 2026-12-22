var metalTicker = undefined;
var crystalTicker = undefined;
var deuteriumTicker = undefined;
var populationTicker = undefined;
var foodTicker = undefined;

function ResourceTicker() {
  this.timerObj = undefined;
  this.onClickActive = false;
}

ResourceTicker.Metal = 'metal';
ResourceTicker.Crystal = 'crystal';
ResourceTicker.Deuterium = 'deuterium';
ResourceTicker.Energy = 'energy';
ResourceTicker.Population = 'population';
ResourceTicker.Food = 'food';

ResourceTicker.prototype.reload = function (data) {
  this.techs = data.techs || {};
  this.resources = data.resources || {};
  changeTooltip($("#metal_box"), data.resources.metal.tooltip);
  changeTooltip($("#crystal_box"), data.resources.crystal.tooltip);
  changeTooltip($("#deuterium_box"), data.resources.deuterium.tooltip);
  changeTooltip($("#darkmatter_box"), data.resources.darkmatter.tooltip);
  changeTooltip($("#energy_box"), data.resources.energy.tooltip);

  if ($("#population_box").length) {
    changeTooltip($("#population_box"), data.resources.population.tooltip);
  }

  if ($("#food_box").length) {
    changeTooltip($("#food_box"), data.resources.food.tooltip);
  }

  this.refresh();
};

ResourceTicker.prototype.start = function () {
  if (this.timerObj === undefined) {
    this.timerObj = timerHandler.appendCallback(this.update.bind(this));
  }
};

ResourceTicker.prototype.stop = function () {
  if (this.timerObj !== undefined) {
    timerHandler.removeCallback(this.timerObj);
    delete this.timerObj;
  }
};

ResourceTicker.prototype.restart = function () {
  this.stop();
  this.start();
};

ResourceTicker.prototype.update = function () {
  let resourceProduction = {
    metal: 0,
    crystal: 0,
    deuterium: 0
  };

  if ($("#population_box").length) {
    resourceProduction.population = 0;
  }

  for (let resource in resourceProduction) {
    if (resource === 'population') {
      // OGameX: one second of the server's model (LifeformPopulationService::settle). Food moves by what is made
      // minus what the population eats minus the scanner's food conversion, between 0 and its storage; the
      // population grows by its growth rate up to the living space, or, while the stock is empty, moves towards
      // what the production alone feeds.
      let population = this.resources['population'];
      let food = this.resources['food'];
      let stock = food.amount + food.production - population.amount * population.singleFoodConsumption;
      let drain = Math.min(food.conversion || 0, Math.max(0, stock));
      stock -= drain;
      let starving = stock < 0;
      food.amount = Math.max(0, Math.min(stock, Math.max(food.storage, food.amount)));
      let target = starving ? Math.min(population.storage, population.capableToFeed) : population.storage;

      if (population.amount < target) {
        population.amount = Math.min(target, population.amount + population.growthRate);
      } else if (population.amount > target) {
        population.amount = Math.max(target, population.amount - population.growthRate);
      }
    } else {
      resourceProduction[resource] = this.resources[resource].production;
      let newAmount = this.resources[resource].amount + resourceProduction[resource];

      if (this.resources[resource].amount < this.resources[resource].storage && resourceProduction[resource] > 0) {
        this.resources[resource].amount = Math.min(newAmount, this.resources[resource].storage);
      } else if (resourceProduction[resource] < 0) {
        this.resources[resource].amount = Math.max(newAmount, 0);
      }
    }
  }

  this.refresh();
};

ResourceTicker.prototype.refresh = function () {
  let elements = {
    metal: $('#resources_metal'),
    crystal: $('#resources_crystal'),
    deuterium: $('#resources_deuterium'),
    darkmatter: $('#resources_darkmatter'),
    energy: $('#resources_energy'),
    population: $('#resources_population'),
    food: $('#resources_food')
  }; // metal

  elements.metal.html(gfNumberGetHumanReadable(Math.floor(this.resources.metal.amount), true));
  elements.metal.removeClass('overmark middlemark');
  storageClass = this.getStorageClass(this.resources.metal.amount, this.resources.metal.storage);

  if (storageClass) {
    elements.metal.toggleClass(storageClass, true);
  } // crystal


  elements.crystal.html(gfNumberGetHumanReadable(Math.floor(this.resources.crystal.amount), true));
  elements.crystal.removeClass('overmark middlemark');
  storageClass = this.getStorageClass(this.resources.crystal.amount, this.resources.crystal.storage);

  if (storageClass) {
    elements.crystal.toggleClass(storageClass, true);
  } // deuterium


  elements.deuterium.html(gfNumberGetHumanReadable(Math.floor(this.resources.deuterium.amount), true));
  elements.deuterium.removeClass('overmark middlemark');
  storageClass = this.getStorageClass(this.resources.deuterium.amount, this.resources.deuterium.storage);

  if (storageClass) {
    elements.deuterium.toggleClass(storageClass, true);
  } // darkmatter


  elements.darkmatter.html(gfNumberGetHumanReadable(this.resources.darkmatter.amount, true)); // energy

  elements.energy.html(gfNumberGetHumanReadable(Math.floor(this.resources.energy.amount), true));
  elements.energy.toggleClass('overmark', this.resources.energy.amount < 0); // population

  if (elements.population.length) {
    elements.population.html(gfNumberGetHumanReadable(Math.floor(this.resources.population.amount), true));
    elements.population.removeClass('overmark middlemark');
    storageClass = this.getStorageClass(this.resources.population.amount, this.resources.population.storage);

    if (storageClass) {
      elements.population.toggleClass(storageClass, true);
    }
  } // food


  if (elements.food.length) {
    elements.food.html(gfNumberGetHumanReadable(Math.floor(this.resources.food.amount), true));
    elements.food.removeClass('overmark middlemark');
    storageClass = this.getStorageClass(this.resources.food.amount, this.resources.food.storage);

    if (storageClass) {
      elements.food.toggleClass(storageClass, true);
    }
  }
};

ResourceTicker.prototype.getStorageClass = function (amount, storage) {
  if (amount >= storage) {
    return 'overmark';
  } else if (amount >= storage * 0.9) {
    return 'middlemark';
  }

  return undefined;
};

ResourceTicker.prototype.activateOnClick = function () {
  if (this.onClickActive === true) {
    return;
  }

  $("#metal_box, #crystal_box, #deuterium_box").off('click').on('click', function (event) {
    location.href = $(this).data('shopUrl');
  });
  this.onClickActive = true;
};

var resourcesBar = new ResourceTicker();

function reloadResources(data, callback) {
  if (typeof data == 'string') {
    data = $.parseJSON(data);
  }

  resourcesBar.reload(data);
  resourcesBar.activateOnClick();

  if (data.vacation === true) {
    resourcesBar.stop();
  } else {
    resourcesBar.restart();
  }

  honorScore = data.honorScore;
  darkMatter = data.resources.darkmatter.amount;

  if (typeof callback == 'function') {
    callback(data.resources);
  }
}

function getAjaxResourcebox(callback) {
    // TODO: re-enable
  /*$.get(ajaxResourceboxURI, function (data) {
    reloadResources(data, callback);
  }, "text");*/
}
window.addEventListener('load', () => {
  const formElement = document.getElementById('resourcesettingsForm');

  if (formElement === null) {
    return;
  }

  formElement.addEventListener('submit', event => {
    event.preventDefault();
    const formData = new FormData(formElement, formElement.querySelector('input[type=submit]'));
    let postData = {};

    for (const entry of formData.entries()) {
      postData[entry[0]] = entry[1];
    }

    postData['_token'] = token;
    $.post(saveResourcesettingsUrl, postData, data => {
      const result = JSON.parse(data);
      token = result.newAjaxToken ?? token;

      if (typeof result.status === "undefined" || result.status !== 'success') {
        if (typeof result.errors === "object" && result.errors.length > 0) {
          console.log(result.errors);
          fadeBox(result.errors[0].message, true);
        }

        return;
      }

      fadeBox(result.message ?? '', false);
      getAjaxResourcebox();

      if (typeof result.changes === 'undefined' || result.changes.length <= 0) {
        return;
      }

      document.querySelector('#resourcesettingscomponent .productionFactorValue').textContent = Math.floor((result.prodfactor ?? 0) * 100);

      const updateRow = (row, data) => {
        Object.entries(data).forEach(([resourceIdx, value]) => {
          const productionSpan = row.querySelector('td[data-resourceIdx="' + resourceIdx + '"] span');
          productionSpan.textContent = value.number ?? value.value ?? 0;
          changeTooltip(productionSpan, value.tooltipNumber ?? value.title ?? 0);

          if (productionSpan.classList.contains(value.class) === false) {
            productionSpan.classList.remove('undermark');
            productionSpan.classList.remove('overmark');
            productionSpan.classList.remove('normalmark');
            productionSpan.classList.add(value.class);
          }
        });
      };

      result.changes.forEach(techId => {
        if (typeof result.techlist[techId] === 'undefined') {
          return;
        }

        const techRow = document.querySelector('#resourcesettingscomponent tr[data-techid="' + techId + '"]');

        if (techRow === null) {
          return;
        }

        updateRow(techRow, result.techlist[techId].techProduction);
      });
      updateRow(document.querySelector('#resourcesettingscomponent .summaryHourly'), result.hourly);
      updateRow(document.querySelector('#resourcesettingscomponent .summaryDaily'), result.daily);
      updateRow(document.querySelector('#resourcesettingscomponent .summaryWeekly'), result.weekly); // handle ipi menu content update

      if (typeof result.ipiMenuData === 'object') {
        IPI.updateMenuContent(result.ipiMenuData);
      }
    });
    return false;
  });
});
ogame.retrieveEmail = {
  send: function () {
    $.ajax({
      type: "POST",
      url: window.location.href + '&' + $.param({
        action: 'get'
      }),
      data: {
        username: $('#username').val(),
        password: $('#password').val()
      },
      dataType: "json",
      success: function (data) {
        $('#response').html(data.response).removeClass().addClass(data.type);
      }
    });
  }
};
$(document).ready(function () {
  $('#retrieveEmailComponent #username').off().keypress(function (event) {
    if (event.which == 13) {
      event.preventDefault();
      $('#retrieveEmailComponent #password').focus();
    }
  });
  $('#retrieveEmailComponent #password').off().keypress(function (event) {
    if (event.which == 13) {
      event.preventDefault();
      ogame.retrieveEmail.send();
    }
  });
  $('#retrieve').off().on('click', function () {
    ogame.retrieveEmail.send();
  });
});
