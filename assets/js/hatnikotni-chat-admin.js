(function () {
  'use strict';

  var root = document.querySelector('.hatnch-admin');
  if (!root) return;

  function all(selector, scope) {
    return Array.prototype.slice.call((scope || root).querySelectorAll(selector));
  }

  /* Settings sections: one form, switched without a reload so unsaved changes survive. */
  var panes = all('[data-hatnch-pane]');
  var links = all('[data-hatnch-nav]');
  var settingsForm = root.querySelector('form[data-hatnch-section]');
  var activeInput = root.querySelector('[data-hatnch-active-tab]');

  function hasPane(key) {
    return panes.some(function (pane) { return pane.getAttribute('data-hatnch-pane') === key; });
  }

  function activate(key) {
    panes.forEach(function (pane) { pane.hidden = pane.getAttribute('data-hatnch-pane') !== key; });
    links.forEach(function (link) {
      var isActive = link.getAttribute('data-hatnch-nav') === key;
      link.classList.toggle('is-active', isActive);
      if (isActive) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
    settingsForm.setAttribute('data-hatnch-section', key);
    if (activeInput) activeInput.value = key;
  }

  function open(key) {
    if (settingsForm.getAttribute('data-hatnch-section') === key) return;
    activate(key);
    var link = links.filter(function (item) { return item.getAttribute('data-hatnch-nav') === key; })[0];
    if (link) window.history.pushState(null, '', link.href);
  }

  if (settingsForm) {
    links.forEach(function (link) {
      var key = link.getAttribute('data-hatnch-nav');
      if (!hasPane(key)) return;
      link.addEventListener('click', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        open(key);
        var heading = root.querySelector('[data-hatnch-pane="' + key + '"] h2');
        if (heading) {
          heading.tabIndex = -1;
          heading.focus({ preventScroll: true });
        }
        window.scrollTo(0, 0);
      });
    });
    window.addEventListener('popstate', function () {
      var key = new URLSearchParams(window.location.search).get('tab') || 'setup';
      activate(hasPane(key) ? key : 'setup');
    });
    // A required or malformed field in another section must be visible to be corrected.
    settingsForm.addEventListener('invalid', function (event) {
      var pane = event.target.closest('[data-hatnch-pane]');
      if (pane && pane.hidden) open(pane.getAttribute('data-hatnch-pane'));
      var block = event.target.closest('.hatnch-dependent');
      if (block) block.hidden = false;
    }, true);
  }

  /* Options that matter only while their switch is on. Hidden fields are still submitted. */
  all('[data-hatnch-controls]').forEach(function (input) {
    var block = document.getElementById(input.getAttribute('data-hatnch-controls'));
    if (!block) return;
    function sync() { block.hidden = !input.checked; }
    input.addEventListener('change', sync);
    sync();
  });

  /* Unsaved changes. */
  all('form[data-hatnch-settings]').forEach(function (form) {
    var status = form.querySelector('[data-hatnch-unsaved]');
    var isDirty = !!form.querySelector('[aria-invalid="true"]');
    function show() {
      if (status) status.textContent = isDirty ? status.getAttribute('data-hatnch-unsaved') : '';
      form.classList.toggle('is-dirty', isDirty);
    }
    function mark() {
      if (isDirty) return;
      isDirty = true;
      show();
    }
    form.addEventListener('input', mark);
    form.addEventListener('change', mark);
    form.addEventListener('submit', function () { isDirty = false; });
    window.addEventListener('beforeunload', function (event) {
      if (!isDirty) return;
      event.preventDefault();
      event.returnValue = '';
    });
    show();
  });

  /* Preview. */
  var preview = root.querySelector('[data-hatnch-preview]');
  if (preview && settingsForm) {
    var site = preview.querySelector('.hatnch-preview__site');
    var field = function (name) { return settingsForm.elements[name]; };
    var refresh = function () {
      all('[data-hatnch-text]', preview).forEach(function (node) {
        var input = field(node.getAttribute('data-hatnch-text'));
        var value = input ? input.value.trim() : '';
        node.textContent = value || node.getAttribute('data-hatnch-fallback');
        node.classList.toggle('is-fallback', !value);
      });
      site.classList.toggle('is-off', !field('enabled').checked);
      site.classList.toggle('is-left', field('button_position').value === 'left');
      // The preview is about a third of a real page wide; 20px, the default, maps to its 16px padding.
      ['side', 'bottom'].forEach(function (edge) {
        var input = field('offset_desktop_' + edge);
        var pixels = input.value === '' ? 20 : Math.max(0, Math.min(Number(input.max), Number(input.value) || 0));
        site.style.setProperty('--hatnch-preview-' + edge, Math.min(9 + pixels * 0.35, 90) + 'px');
      });
      preview.querySelector('.hatnch-preview__card').hidden = !field('greeting_enabled').checked;
      preview.querySelector('.hatnch-preview__label').hidden = !field('button_show_label').checked;
    };
    settingsForm.addEventListener('input', refresh);
    settingsForm.addEventListener('change', refresh);
    refresh();
  }

  /* Contact menus: one open at a time, closed by Escape or a click elsewhere. */
  var menus = all('.hatnch-menu');
  document.addEventListener('click', function (event) {
    menus.forEach(function (menu) { if (!menu.contains(event.target)) menu.open = false; });
  });
  menus.forEach(function (menu) {
    menu.addEventListener('keydown', function (event) {
      if (event.key !== 'Escape' || !menu.open) return;
      menu.open = false;
      menu.querySelector('summary').focus();
    });
  });
}());
