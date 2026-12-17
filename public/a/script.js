/*! Website analytics tracker v1.0.0 | docs/analytics.md
 *
 * <script defer src="https://YOUR-ANALYTICS-HOST/a/script.js" data-site-id="TRK-XXXXXXXXXXXX"></script>
 *
 * Options (attributes on the script tag):
 *   data-site-id   the website's tracking ID (required)
 *   data-consent   "ask" (default): keep a lasting visitor ID only after Analytics.consent(true);
 *                  "granted": the site has its own consent, keep it; "none": never keep it
 *   data-spa       "off" to stop counting history.pushState changes as page views
 *   data-endpoint  a different receiving URL (default: this script's host + /a/event)
 *   data-debug     log every hit and the server's reply in the browser console
 *
 * API: Analytics.track(name, {key: value}), Analytics.pageview(),
 *      Analytics.consent(true|false), Analytics.consentStatus()
 * Never put names, emails, phone numbers or payment details in event properties.
 */
(function (w, d) {
  'use strict';
  var script = d.currentScript || d.querySelector('script[data-site-id]');
  if (!script || (w.Analytics && w.Analytics.version)) return;

  var VERSION = '1.0.0';
  var site = script.getAttribute('data-site-id');
  var endpoint = script.getAttribute('data-endpoint') || script.src.replace(/^(https?:\/\/[^\/]+).*$/, '$1') + '/a/event';
  var consentMode = script.getAttribute('data-consent') || 'ask';
  var debug = script.hasAttribute('data-debug');
  var VID = '_sa_vid', CONSENT = '_sa_consent';
  var early = (w.Analytics && w.Analytics.q) || [];
  var page = null, lastUrl = null;

  function log() { if (debug && w.console) console.log.apply(console, ['[analytics]'].concat([].slice.call(arguments))); }
  function storage() { try { return w.localStorage; } catch (e) { return null; } }
  function randomId(n) {
    var chars = 'abcdefghijklmnopqrstuvwxyz0123456789', out = '', bytes = new Uint8Array(n);
    (w.crypto || w.msCrypto).getRandomValues(bytes);
    for (var i = 0; i < n; i++) out += chars[bytes[i] % 36];
    return out;
  }
  function privacySignal() {
    var n = w.navigator;
    return n.globalPrivacyControl === true || n.doNotTrack === '1' || n.doNotTrack === 'yes' || w.doNotTrack === '1';
  }
  function consentStatus() {
    if (consentMode === 'none' || privacySignal()) return 'denied';
    if (consentMode === 'granted') return 'granted';
    var s = storage(), v = s && s.getItem(CONSENT);
    return v === 'granted' || v === 'denied' ? v : null;
  }
  function visitorId() {
    if (consentStatus() !== 'granted') return undefined;
    var s = storage();
    if (!s) return undefined;
    var v = s.getItem(VID);
    if (!v || !/^[a-z0-9]{24}$/.test(v)) { v = randomId(24); s.setItem(VID, v); }
    return v;
  }
  function currentUrl() { return w.location.href.split('#')[0]; }

  function send(body) {
    if (!site) return;
    body.s = site;
    body.v = visitorId();
    if (w.navigator.webdriver) body.wd = 1;
    if (w.navigator.maxTouchPoints > 1) body.m = 1;
    var json = JSON.stringify(body);
    log(body.k, body);
    if (debug && w.fetch) {
      w.fetch(endpoint, { method: 'POST', body: json, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } })
        .then(function (r) { return r.json(); }).then(function (j) { log('server:', j); })
        .catch(function (e) { log('could not reach the server:', e); });
      return;
    }
    try {
      if (w.navigator.sendBeacon && w.navigator.sendBeacon(endpoint, new Blob([json], { type: 'text/plain' }))) return;
    } catch (e) { /* fall through */ }
    if (w.fetch) {
      w.fetch(endpoint, { method: 'POST', body: json, keepalive: true, mode: 'no-cors', credentials: 'omit', headers: { 'Content-Type': 'text/plain' } })
        .catch(function () {});
    }
  }

  // Time the page was actually visible, sent when it is hidden or left.
  function flush() {
    if (!page) return;
    if (page.since) { page.ms += Date.now() - page.since; page.since = d.visibilityState === 'visible' ? Date.now() : 0; }
    var seconds = Math.round(page.ms / 1000);
    if (seconds > page.sent) { page.sent = seconds; send({ k: 'en', p: page.id, u: page.url, e: seconds }); }
  }

  function pageview() {
    var url = currentUrl();
    if (page && page.url === url) return;
    flush();
    var referrer = lastUrl || d.referrer || '';
    page = { id: randomId(12), url: url, ms: 0, sent: 0, since: d.visibilityState === 'visible' ? Date.now() : 0 };
    lastUrl = url;
    send({ k: 'pv', p: page.id, u: url, r: referrer, t: (d.title || '').slice(0, 300) });
  }

  function track(name, properties) {
    if (typeof name !== 'string' || !name) return;
    send({ k: 'ev', n: name.slice(0, 64), d: properties && typeof properties === 'object' ? properties : undefined, p: page && page.id, u: currentUrl() });
  }

  function consent(granted) {
    var s = storage();
    if (!s) return;
    s.setItem(CONSENT, granted ? 'granted' : 'denied');
    if (!granted) s.removeItem(VID);
  }

  d.addEventListener('visibilitychange', function () {
    if (!page) return;
    if (d.visibilityState === 'hidden') flush(); else page.since = Date.now();
  });
  w.addEventListener('pagehide', flush);

  // Single-page apps: count client-side navigation as page views.
  if (script.getAttribute('data-spa') !== 'off' && w.history && w.history.pushState) {
    var wrap = function (method) {
      var original = w.history[method];
      w.history[method] = function () {
        var result = original.apply(this, arguments);
        setTimeout(pageview, 0);
        return result;
      };
    };
    wrap('pushState');
    wrap('replaceState');
    w.addEventListener('popstate', function () { setTimeout(pageview, 0); });
  }

  w.Analytics = { version: VERSION, track: track, pageview: pageview, consent: consent, consentStatus: consentStatus };

  if (d.visibilityState === 'prerender') {
    d.addEventListener('visibilitychange', function once() {
      if (d.visibilityState === 'prerender') return;
      d.removeEventListener('visibilitychange', once);
      pageview();
    });
  } else {
    pageview();
  }

  // Calls made before the script loaded: window.Analytics = {q: [['track', 'name', {...}]]}
  for (var i = 0; i < early.length; i++) {
    var call = early[i];
    if (call && w.Analytics[call[0]]) w.Analytics[call[0]].apply(null, [].slice.call(call, 1));
  }
})(window, document);
