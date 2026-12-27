// MoslaMart Google Tag Manager helper (dataLayer events). Plain JS, no libraries, no network calls.
// Every handler is wrapped in try/catch so tracking can never break the cart, search or checkout.
//
// Browser events (GA4 recommended names/shapes):
//   add_to_cart / remove_from_cart : the retail cart store (window.msCart) — only real user actions
//   view_cart                      : the retail cart drawer is opened with items inside
//   search                         : settled product-search text (1.5 s pause or Enter)
//   select_item                    : click on a product card link (list -> product page)
//   whatsapp_click / phone_click   : click on a WhatsApp / tel: link
// Server-built events (view_item, begin_checkout, purchase, login, sign_up, contact_form_submit)
// are pushed by partials/analytics/gtm-events.blade.php.
// page_view is NOT sent from here: the GA4 Google tag in GTM sends it (All Pages).
(function () {
    var cfg = window.MoslaGtmConfig || {};
    var currency = cfg.currency || 'BDT';
    window.dataLayer = window.dataLayer || [];

    function round2(n) { return Math.round((parseFloat(n) || 0) * 100) / 100; }
    function qtyOf(x) { return Math.max(1, parseInt(x && x.qty, 10) || 1); }

    function pushEvent(name, params) {
        try {
            var o = { event: name };
            for (var k in (params || {})) if (Object.prototype.hasOwnProperty.call(params, k)) o[k] = params[k];
            window.dataLayer.push(o);
        } catch (e) {}
    }
    function pushEcommerce(name, items, extra) {
        try {
            if (!items || !items.length) return;
            var value = 0;
            items.forEach(function (i) { value += (i.price || 0) * (i.quantity || 1); });
            var ecommerce = { currency: currency, value: round2(value), items: items };
            for (var k in (extra || {})) if (Object.prototype.hasOwnProperty.call(extra, k)) ecommerce[k] = extra[k];
            window.dataLayer.push({ ecommerce: null }); // clear the previous ecommerce object
            window.dataLayer.push({ event: name, ecommerce: ecommerce });
        } catch (e) {}
    }

    // Cart line -> GA4 item. item_id = product id (same id the server uses for view_item / purchase).
    function cartItem(it, qty) {
        var o = { item_id: String(it.productId), item_name: it.nameBn || it.name || '', price: round2(it.price), quantity: qty };
        if (it.label) o.item_variant = String(it.label);
        return o;
    }

    // ── 1) add_to_cart / remove_from_cart ───────────────────────────────────
    // add: diff inside msCart.replace (new line, or more packs on an existing line) — page loads and
    // re-renders with an unchanged cart fire nothing. remove: only the explicit remove actions, so the
    // bulk clear after an order is placed never looks like a removal.
    function hookCart() {
        var cart = window.msCart;
        if (!cart || typeof cart.replace !== 'function' || cart.__moslaGtm) return;
        cart.__moslaGtm = true;

        var originalReplace = cart.replace;
        cart.replace = function (items) {
            var before = null;
            try { before = {}; (this.get() || []).forEach(function (x) { before[String(x.uid)] = qtyOf(x); }); } catch (e) { before = null; }
            var result = originalReplace.apply(this, arguments); // the cart always runs first
            try {
                if (before) (items || []).forEach(function (x) {
                    if (!x || x.uid == null || !x.productId) return;
                    var prev = before[String(x.uid)];
                    if (prev === undefined) pushEcommerce('add_to_cart', [cartItem(x, qtyOf(x))]);
                    else if (qtyOf(x) > prev) pushEcommerce('add_to_cart', [cartItem(x, qtyOf(x) - prev)]);
                });
            } catch (e) {}
            return result;
        };

        var originalRemove = cart.remove;
        if (typeof originalRemove === 'function') cart.remove = function (uid) {
            var line = null;
            try { line = (this.get() || []).filter(function (x) { return String(x.uid) === String(uid); })[0] || null; } catch (e) {}
            var result = originalRemove.apply(this, arguments);
            try {
                // Only when the line is really gone (a no-op remove must not look like one).
                var still = (this.get() || []).some(function (x) { return String(x.uid) === String(uid); });
                if (line && line.productId && !still) pushEcommerce('remove_from_cart', [cartItem(line, qtyOf(line))]);
            } catch (e) {}
            return result;
        };

        var originalRemoveGroup = cart.removeGroup;
        if (typeof originalRemoveGroup === 'function') cart.removeGroup = function (gid) {
            var lines = [];
            try { lines = (this.get() || []).filter(function (x) { return String(x.groupId || '') === String(gid); }); } catch (e) {}
            var result = originalRemoveGroup.apply(this, arguments);
            try {
                var left = {};
                (this.get() || []).forEach(function (x) { left[String(x.uid)] = true; });
                var items = lines.filter(function (x) { return x.productId && !left[String(x.uid)]; })
                    .map(function (x) { return cartItem(x, qtyOf(x)); });
                pushEcommerce('remove_from_cart', items);
            } catch (e) {}
            return result;
        };

        var originalSetQty = cart.setQty;
        if (typeof originalSetQty === 'function') cart.setQty = function (uid, q) {
            var line = null, prev = 0;
            try { line = (this.get() || []).filter(function (x) { return String(x.uid) === String(uid); })[0] || null; prev = line ? qtyOf(line) : 0; } catch (e) {}
            var result = originalSetQty.apply(this, arguments);
            try {
                var now = (this.get() || []).filter(function (x) { return String(x.uid) === String(uid); })[0];
                if (line && line.productId && now && qtyOf(now) < prev) pushEcommerce('remove_from_cart', [cartItem(line, prev - qtyOf(now))]);
            } catch (e) {}
            return result;
        };
    }

    // ── 2) view_cart: the retail cart drawer was opened with items inside ────
    var lastViewCart = 0;
    function hookDrawer() {
        var open = window.msCartOpen;
        if (typeof open !== 'function' || open.__moslaGtm) return;
        var wrapped = function (tab) {
            var result = open.apply(this, arguments);
            try {
                var now = Date.now();
                if (tab !== 'paykari' && now - lastViewCart > 1000 && window.msCart) {
                    var items = (window.msCart.get() || []).filter(function (x) { return x && x.productId; })
                        .map(function (x) { return cartItem(x, qtyOf(x)); });
                    if (items.length) { lastViewCart = now; pushEcommerce('view_cart', items); }
                }
            } catch (e) {}
            return result;
        };
        wrapped.__moslaGtm = true;
        window.msCartOpen = wrapped;
    }

    // ── 3) search: only a settled, non-empty query. Never per keystroke. ────
    function hookSearch() {
        var box = document.getElementById('hm-product-search');
        if (!box || box.__moslaGtm) return;
        box.__moslaGtm = true;
        var timer = null, last = '';
        function send() {
            clearTimeout(timer);
            var q = (box.value || '').replace(/\s+/g, ' ').trim().slice(0, 100);
            if (q.length < 2 || q === last) return;
            last = q;
            pushEvent('search', { search_term: q });
        }
        box.addEventListener('input', function () {
            clearTimeout(timer);
            if (!(box.value || '').trim()) { last = ''; return; }
            timer = setTimeout(send, 1500);
        });
        box.addEventListener('keydown', function (e) { if (e.key === 'Enter') send(); });
    }

    function init() { hookCart(); hookDrawer(); hookSearch(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();

    // ── 4) clicks: select_item, whatsapp_click, phone_click (one capturing listener) ──
    var lastContact = { method: '', at: 0 };
    document.addEventListener('click', function (ev) {
        try {
            var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
            if (!a) return;
            var href = a.getAttribute('href') || '';

            var method = /^tel:/i.test(href) ? 'phone'
                : (/^https?:\/\/(wa\.me|api\.whatsapp\.com|wa\.link)\//i.test(href) ? 'whatsapp'
                : (/^https?:\/\/(m\.me|((www|m)\.)?messenger\.com|((www|m)\.)?facebook\.com\/(messages|m\.me))\//i.test(href) ? 'messenger' : ''));
            if (method) {
                var now = Date.now();
                if (lastContact.method === method && now - lastContact.at < 2000) return; // double click / bubbling
                lastContact = { method: method, at: now };
                var place = a.closest('[data-ga-id]') ? 'product_card'
                    : (a.closest('footer') ? 'footer' : (a.closest('header, nav') ? 'header' : 'page'));
                // Never send the link itself: it carries a phone number / pre-filled message text.
                pushEvent(method + '_click', { contact_method: method, link_location: place });
                return;
            }

            var card = a.closest('[data-ga-id]');
            if (card) {
                var list = card.getAttribute('data-ga-list') || 'products';
                var item = { item_id: String(card.getAttribute('data-ga-id')), item_name: card.getAttribute('data-ga-name') || '', item_list_name: list, quantity: 1 };
                window.dataLayer.push({ ecommerce: null });
                window.dataLayer.push({ event: 'select_item', ecommerce: { item_list_name: list, items: [item] } });
            }
        } catch (e) {}
    }, true);
})();
