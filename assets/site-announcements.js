/* Site Announcements: load the current announcement and show it in a popup. */
(function () {
  'use strict';

  var config = window.siteAnnouncementsConfig || {};
  var endpoint = config.endpoint || '/wp-json/site-announcements/v1/current';
  var overlay = null;
  var lastFocus = null;

  function getFocusable() {
    if (!overlay) return [];
    var nodes = overlay.querySelectorAll('a[href], button');
    return Array.prototype.slice.call(nodes).filter(function (node) {
      return !node.disabled && node.offsetParent !== null;
    });
  }

  function onKeydown(event) {
    if (!overlay) return;

    if (event.key === 'Escape') {
      event.preventDefault();
      closePopup();
      return;
    }

    if (event.key !== 'Tab') return;

    var focusable = getFocusable();
    if (!focusable.length) {
      event.preventDefault();
      return;
    }
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    var dialog = overlay.querySelector('.site-announcement-dialog');
    if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }

  function closePopup() {
    if (!overlay) return;
    var node = overlay;
    overlay = null;
    node.classList.remove('is-visible');
    document.body.classList.remove('site-announcement-open');
    document.removeEventListener('keydown', onKeydown, true);
    window.setTimeout(function () {
      if (node.parentNode) node.parentNode.removeChild(node);
    }, 200);
    if (lastFocus) lastFocus.focus({ preventScroll: true });
    lastFocus = null;
  }

  function openPopup(data) {
    var titleText = data.title.trim();
    var messageHtml = data.message.trim();
    if (!titleText && !messageHtml) return;

    lastFocus = document.activeElement;

    overlay = document.createElement('div');
    overlay.className = 'site-announcement-overlay';
    overlay.id = 'site-announcement';

    var dialog = document.createElement('div');
    dialog.className = 'site-announcement-dialog';
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('tabindex', '-1');

    if (titleText) {
      var title = document.createElement('h2');
      title.className = 'site-announcement-title';
      title.id = 'site-announcement-title';
      title.textContent = titleText;
      dialog.appendChild(title);
      dialog.setAttribute('aria-labelledby', 'site-announcement-title');
    } else {
      dialog.setAttribute('aria-label', 'Site announcement');
    }

    if (messageHtml) {
      var message = document.createElement('div');
      message.className = 'site-announcement-message';
      message.id = 'site-announcement-message';
      message.innerHTML = messageHtml;
      dialog.appendChild(message);
      dialog.setAttribute('aria-describedby', 'site-announcement-message');
    }

    var closeX = document.createElement('button');
    closeX.type = 'button';
    closeX.className = 'site-announcement-close';
    closeX.setAttribute('aria-label', 'Close announcement');
    closeX.textContent = '\u00d7';
    closeX.addEventListener('click', closePopup);
    dialog.appendChild(closeX);

    var actions = document.createElement('div');
    actions.className = 'site-announcement-actions';
    var closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'site-announcement-button';
    closeButton.textContent = 'Close';
    closeButton.addEventListener('click', closePopup);
    actions.appendChild(closeButton);
    dialog.appendChild(actions);

    overlay.appendChild(dialog);
    overlay.addEventListener('click', function (event) {
      if (event.target === overlay) closePopup();
    });

    document.body.appendChild(overlay);
    document.body.classList.add('site-announcement-open');
    document.addEventListener('keydown', onKeydown, true);

    window.requestAnimationFrame(function () {
      if (!overlay) return;
      overlay.classList.add('is-visible');
      closeX.focus({ preventScroll: true });
    });
  }

  function loadAnnouncement() {
    var separator = endpoint.indexOf('?') === -1 ? '?' : '&';
    window.fetch(endpoint + separator + '_sa=' + Date.now(), { cache: 'no-store' })
      .then(function (response) {
        if (!response.ok) throw new Error('Announcement request failed');
        return response.json();
      })
      .then(function (data) {
        if (data && data.active === true) openPopup(data);
      })
      .catch(function () {
        /* Keep the site usable if the announcement cannot load. */
      });
  }

  loadAnnouncement();
})();
