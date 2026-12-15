/* Google Tag Manager events for the landing page: fills window.dataLayer, nothing else.
 * Loaded only when GTM is on (Admin → Settings), after landing.js. Independent of the Meta Pixel:
 * works with Meta on or off and never calls fbq.
 * view_item, add_to_cart, begin_checkout: GA4 e-commerce format, once per page view.
 * section_view, video_progress, cta_click, contact_click, returning_visitor: behaviour.
 * "purchase" is written by the order page (partials/gtm.blade.php). */
(function () {
  'use strict';
  var cfgEl = document.getElementById('hh-config');
  if (!cfgEl) return;
  var P = JSON.parse(cfgEl.textContent).product, done = {};
  var dl = window.dataLayer = window.dataLayer || [];

  function eventId(name) { return name + '.' + Date.now().toString(36) + '.' + Math.random().toString(36).slice(2, 12); }
  function visitor() {
    var H = window.HHT;
    return H ? { visitor_id: H.visitorId(), visitor_type: H.returning() ? 'returning' : 'new' } : {};
  }
  function push(name, data) {
    var o = visitor(), k;
    o.event = name; o.event_id = eventId(name);
    for (k in (data || {})) o[k] = data[k];
    dl.push(o);
  }
  function commerce(name) {
    if (done[name]) return;
    done[name] = true;
    var item = { item_id: P.contentId, item_name: P.name, price: P.price, quantity: 1 };
    if (P.category) item.item_category = P.category;
    dl.push({ ecommerce: null }); // clear the previous event's data
    // Same data in two shapes: "ecommerce" for GA4 / Google Ads, the plain keys for TikTok and others.
    push(name, {
      ecommerce: { currency: P.currency, value: P.price, items: [item] },
      value: P.price, currency: P.currency, content_type: 'product',
      contents: [{ content_id: P.contentId, content_name: P.name, content_type: 'product', price: P.price, quantity: 1 }]
    });
  }

  /* view_item: the product section has been on screen for 1 second */
  var details = document.getElementById('product-details');
  if (details && 'IntersectionObserver' in window) {
    var timer = null, io = new IntersectionObserver(function (en) {
      if (en[en.length - 1].isIntersecting) timer = timer || setTimeout(function () { commerce('view_item'); io.disconnect(); }, 1000);
      else { clearTimeout(timer); timer = null; }
    }, { threshold: 0.2 });
    io.observe(details);
  }

  /* add_to_cart: first order button click. contact_click: WhatsApp / Messenger / call. */
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-order-cta]')) { commerce('add_to_cart'); return; }
    var c = e.target.closest('a[data-clarity-event]');
    if (c) push('contact_click', { method: c.getAttribute('data-clarity-event').split('_')[0] });
  });

  /* begin_checkout: the visitor touches or types in the form (not our auto-focus from the sticky button) */
  var form = document.getElementById('checkoutForm');
  if (form) {
    var start = function (e) { if (e.target.closest('.fld')) { commerce('add_to_cart'); commerce('begin_checkout'); } };
    form.addEventListener('pointerdown', start);
    form.addEventListener('input', start);
  }

  /* Behaviour events: tracker.js reports them through window.HHMeta. Listen in, then pass every call on unchanged. */
  var NAMES = { SectionView: 'section_view', VideoProgress: 'video_progress', CTAClick: 'cta_click' }, next = window.HHMeta;
  if (typeof next === 'function') {
    window.HHMeta = function (name, params) {
      try { if (NAMES[name]) push(NAMES[name], params); } catch (e) {}
      return next.apply(this, arguments);
    };
  }
  if (window.HHT && window.HHT.returning()) push('returning_visitor');
})();
