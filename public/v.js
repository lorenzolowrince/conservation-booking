/*! Website Visits counter | docs/website-visits.md
 * Counts page views and time on page. Stores nothing on the device (no
 * cookies, no localStorage) and sends no personal data. Not loaded for
 * signed-in staff. Honours Global Privacy Control and Do Not Track.
 */
(function (w, d) {
  'use strict';
  var n = w.navigator;
  if (n.globalPrivacyControl === true || n.doNotTrack === '1' || n.doNotTrack === 'yes' || w.doNotTrack === '1') return;

  var endpoint = '/v', page = null;

  function id() {
    var c = 'abcdefghijklmnopqrstuvwxyz0123456789', out = '', b = new Uint8Array(12);
    (w.crypto || w.msCrypto).getRandomValues(b);
    for (var i = 0; i < 12; i++) out += c[b[i] % 36];
    return out;
  }

  function send(body) {
    if (n.webdriver) body.wd = 1;
    if (n.maxTouchPoints > 1) body.m = 1;
    var json = JSON.stringify(body);
    try {
      if (n.sendBeacon && n.sendBeacon(endpoint, new Blob([json], { type: 'text/plain' }))) return;
    } catch (e) { /* fall through */ }
    if (w.fetch) {
      w.fetch(endpoint, { method: 'POST', body: json, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } }).catch(function () {});
    }
  }

  // Time the page was actually visible, sent when it is hidden or left.
  function flush() {
    if (!page) return;
    if (page.since) { page.ms += Date.now() - page.since; page.since = d.visibilityState === 'visible' ? Date.now() : 0; }
    var s = Math.round(page.ms / 1000);
    if (s > page.sent) { page.sent = s; send({ k: 'en', p: page.id, u: page.url, e: s }); }
  }

  function pageview() {
    page = { id: id(), url: w.location.href.split('#')[0], ms: 0, sent: 0, since: d.visibilityState === 'visible' ? Date.now() : 0 };
    send({ k: 'pv', p: page.id, u: page.url, r: d.referrer || '' });
  }

  d.addEventListener('visibilitychange', function () {
    if (!page) return;
    if (d.visibilityState === 'hidden') flush(); else page.since = Date.now();
  });
  w.addEventListener('pagehide', flush);

  // A page prerendered by the browser is counted only if it is actually shown.
  if (d.prerendering) d.addEventListener('prerenderingchange', pageview, { once: true });
  else pageview();
})(window, document);
