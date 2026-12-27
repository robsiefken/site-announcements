/* Compatibility loader for old cached Site Announcements pages. Loads the current Site Announcements popup script. */
(function () {
  'use strict';

  if (document.querySelector('script[src*="/assets/site-announcements.js"]')) return;

  var current = document.currentScript;
  var base = '/wp-content/plugins/site-announcements/';
  if (current && current.src) {
    base = current.src.replace(/\?.*$/, '').replace(/public\/js\/[^/]*$/, '');
  }

  function load() {
    if (document.querySelector('script[src*="/assets/site-announcements.js"]')) return;

    if (!document.querySelector('link[href*="/assets/site-announcements.css"]')) {
      var link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = base + 'assets/site-announcements.css?ver=1.1.0';
      document.head.appendChild(link);
    }

    var script = document.createElement('script');
    script.src = base + 'assets/site-announcements.js?ver=1.1.0';
    document.head.appendChild(script);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', load);
  } else {
    load();
  }
})();
