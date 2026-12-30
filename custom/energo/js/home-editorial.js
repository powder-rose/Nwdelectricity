(function () {
  'use strict';

  // Enhance the existing CMS list only when its known structure is present.
  // The original list and image remain available if the content is edited.
  function enhanceEquipment() {
    var section = document.querySelector('.page-home--service-redesign .group-content--block');
    var list = section && section.querySelector('.group-content__text > .custom-list');
    var visual = section && section.querySelector('.group-content__picture');
    if (!list || !visual || section.classList.contains('home-equipment--enhanced')) { return; }
    var items = Array.prototype.slice.call(list.children);
    var prefixes = [
      'Минимизация издержек, связанных с содержанием сотрудников ремонтной службы',
      'Главные и вторичные распределительные щитки:',
      'Приборы учета электроэнергии.',
      'Приборы учета электроэнергии.',
      'Аппараты защиты',
      'Электропроводка',
      'Кабельные линии внутри зданий.',
      'Рекламное освещение.',
      'Внутреннее освещение:',
      'Электротехническая арматура.',
      'Электрические приборы.'
    ];
    if (items.length !== prefixes.length || !items.every(function (item, index) {
      return item.tagName === 'LI' && item.textContent.trim().indexOf(prefixes[index]) === 0;
    })) { return; }

    var diagram = document.createElement('div');
    diagram.className = 'home-equipment-diagram';
    diagram.setAttribute('role', 'img');
    diagram.setAttribute('aria-label', 'Условная схема по перечню обслуживаемого оборудования: распределительные щитки, аппараты защиты, кабельные линии, освещение, приборы учета электроэнергии.');
    // Fixed labels from the approved schematic; no CMS text is interpolated.
    diagram.innerHTML = '<div class="home-diagram-title">Электроустановки</div>' +
      '<div class="home-diagram-root">Главные и вторичные распределительные щитки</div>' +
      '<div class="home-diagram-branch" aria-hidden="true"></div>' +
      '<div class="home-diagram-children"><div>Аппараты защиты</div><div>Кабельные линии</div><div>Освещение</div></div>' +
      '<div class="home-diagram-output">Приборы учета электроэнергии</div>';

    var emphasis = document.createElement('ul');
    emphasis.className = 'home-equipment-emphasis';
    emphasis.appendChild(items[0]);
    visual.appendChild(diagram);
    visual.appendChild(emphasis);

    items[1].classList.add('home-equipment-primary');
    // Give the existing distribution-board label hierarchy without changing its text.
    if (items[1].childNodes.length === 1 && items[1].firstChild.nodeType === 3) {
      var text = items[1].firstChild.nodeValue;
      var labelEnd = text.indexOf(':') + 1;
      if (labelEnd > 0) {
        var label = document.createElement('strong');
        label.textContent = text.slice(0, labelEnd);
        items[1].firstChild.nodeValue = text.slice(labelEnd);
        items[1].insertBefore(label, items[1].firstChild);
      }
    }
    // Keep the duplicate source node; display an exact repeat just once.
    if (items[2].textContent.trim() === items[3].textContent.trim() &&
        items[2].childElementCount === 0 && items[3].childElementCount === 0) {
      items[3].hidden = true;
    }
    var groups = document.createElement('div');
    groups.className = 'home-equipment-groups';
    var pair;
    var visibleItems = items.slice(2).filter(function (item) { return !item.hidden; });
    visibleItems.forEach(function (item, index) {
      if (index % 2 === 0) {
        pair = document.createElement('ul');
        pair.className = 'home-equipment-pair';
        groups.appendChild(pair);
      }
      item.classList.add('home-equipment-detail');
      pair.appendChild(item);
    });
    list.parentNode.appendChild(groups);
    section.classList.add('home-equipment--enhanced');
  }

  function enhanceProcedure() {
    var picture = document.querySelector('.page-home--service-redesign .group-content--maintenance-steps .group-content__picture img');
    if (!picture || !/\/105_margin\.png(?:[?#]|$)/.test(picture.getAttribute('src') || '')) { return; }
    // Reuse the existing laboratory photo; retain the original CMS image on failure.
    var original = picture.getAttribute('src');
    var replacement = '/custom/energo/images/about-final-laboratory-w768.webp';
    var preload = new Image();
    preload.onload = function () {
      picture.addEventListener('error', function restore() {
        picture.removeEventListener('error', restore);
        picture.setAttribute('src', original);
      });
      picture.setAttribute('src', replacement);
    };
    preload.src = replacement;
  }

  function enhanceReasons() {
    var first = document.querySelector('.page-home--service-redesign .reasons__item:first-child');
    if (!first || !/Более\s+25\s+городов/i.test(first.textContent)) { return; }
    var count = document.createElement('span');
    count.className = 'home-reason-count';
    count.setAttribute('aria-hidden', 'true');
    count.textContent = '25+';
    first.insertBefore(count, first.firstChild);
    first.classList.add('home-reason--count');
  }

  function initHomeEnhancements() {
    enhanceEquipment();
    enhanceProcedure();
    enhanceReasons();
    var serviceItems = document.querySelectorAll('.page-home .group-content--block:not(.home-equipment--enhanced) .custom-list__item');
    if ('IntersectionObserver' in window && serviceItems.length) {
      var activeService = null;
      var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            if (activeService) { activeService.classList.remove('is-current'); }
            activeService = entry.target;
            activeService.classList.add('is-current');
          } else if (activeService === entry.target) {
            activeService.classList.remove('is-current');
            activeService = null;
          }
        });
      }, { rootMargin: '-35% 0px -50% 0px', threshold: 0 });
      Array.prototype.forEach.call(serviceItems, function (item) { observer.observe(item); });
    }

    var citySection = document.querySelector('.page-home .representatives');
    if (citySection) {
      var cityList = citySection.querySelector('.representatives__list');
      var cityToggle = citySection.querySelector('.representatives__spoiler-more');
      if (cityList && cityToggle && cityList.children.length > 18) {
        cityList.id = cityList.id || 'home-cities';
        cityToggle.setAttribute('role', 'button');
        cityToggle.setAttribute('aria-controls', cityList.id);
        cityToggle.setAttribute('aria-expanded', 'false');
        citySection.classList.add('representatives--compact');
        cityToggle.addEventListener('click', function (event) {
          event.preventDefault();
          event.stopImmediatePropagation();
          var expanded = cityToggle.getAttribute('aria-expanded') === 'true';
          cityToggle.setAttribute('aria-expanded', String(!expanded));
          cityToggle.textContent = expanded ? 'Смотреть все города' : 'Свернуть';
          citySection.classList.toggle('representatives--expanded', !expanded);
        }, true);
        cityToggle.addEventListener('keydown', function (event) {
          if (event.key === ' ') { event.preventDefault(); cityToggle.click(); }
        });
      }
    }

    var clients = document.querySelector('.page-home .clients');
    var list = clients && clients.querySelector('.clients__list');
    if (list) {
      list.setAttribute('tabindex', '0');
      list.setAttribute('aria-label', 'Логотипы клиентов');
    }
    if (list && list.children.length && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      Array.prototype.slice.call(list.children).forEach(function (item) {
        var copy = item.cloneNode(true);
        copy.setAttribute('aria-hidden', 'true');
        list.appendChild(copy);
      });
      clients.classList.add('clients--marquee');
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initHomeEnhancements);
  } else {
    initHomeEnhancements();
  }
}());
