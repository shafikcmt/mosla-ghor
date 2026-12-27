# Google Tag Manager + GA4 (MoslaMart)

GTM container: `GTM-KTWJ5BLD` (`config('services.gtm.container_id')`, env `GTM_CONTAINER_ID`; empty value = GTM off).
**GA4 is configured only inside GTM** — no Measurement ID (`G-…`) and no `gtag()` anywhere in the code.

## Where it is loaded
Official snippet right after `<head>` and noscript right after `<body>` via `partials/analytics/gtm-head|gtm-body`:
storefront layout (home, product, wholesale product, FAQ/legal, track-order, enquiry-bag, checkout), order success,
customer account, customer login/register/OTP pages, 404. **Not** loaded on admin, vendor, invoices, maintenance notices.
Events: `partials/analytics/gtm-events` (server) + `public/js/mosla-datalayer.js` (browser).

## page_view (no duplicates)
Our code never pushes `page_view`. The first push on every page is a context object **without** an `event` key:
`{page_type, site_language}`. Let the GA4 Google tag send `page_view` on **All Pages** (Initialization). Pages are normal
full page loads (no SPA), so no history-change trigger is needed — do NOT add one.

## dataLayer events (GA4 shapes, currency BDT, `item_id` = product id)
| Event | When it fires | Source |
|---|---|---|
| `view_item` | product page opened (price only for retail) | server |
| `select_item` | click on a product card link (`item_list_name`) | browser |
| `add_to_cart` | a pack is added / pack count increased in the retail cart | browser |
| `remove_from_cart` | line removed or pack count decreased by the customer (never on the post-order clear) | browser |
| `view_cart` | retail cart drawer opened with items | browser |
| `begin_checkout` | order-review step (not repeated on refresh within 30 min) | server |
| `purchase` | order success page, **once**, only in the browser that placed the order; `transaction_id` = order number, `value` = items total (grand total − delivery), `shipping` = delivery | server |
| `search` | product search text settled (`search_term`) | browser |
| `whatsapp_click` / `phone_click` / `messenger_click` | click on a wa.me / tel: / m.me link (`contact_method`, `link_location`; the link itself is never sent) | browser |
| `login` / `sign_up` | after a real login / account registration (`method`: password, otp, google, facebook) | server (next page) |
| `contact_form_submit` | a wholesale / combo enquiry was saved (`form_type`) | server (next page) |

`newsletter_subscribe`: the site has no newsletter feature, so nothing is fired (do not create a trigger for it yet).
No customer name, phone, e-mail, address, payment or user id is ever pushed.

## GTM setup checklist
1. Google tag (GA4 Configuration) with your Measurement ID, trigger **All Pages** (sends `page_view`).
2. One **GA4 Event** tag per event above, trigger type **Custom Event** with the same name; tick *Send Ecommerce data →
   Data Layer* for `view_item, select_item, add_to_cart, remove_from_cart, view_cart, begin_checkout, purchase`.
3. For `search`, `login`, `sign_up`, `whatsapp_click`, `phone_click`, `messenger_click`, `contact_form_submit` create Data Layer Variables
   (`search_term`, `method`, `contact_method`, `link_location`, `form_type`) and pass them as event parameters.
4. Mark `purchase` (and optionally `contact_form_submit`) as key events in GA4.
5. Test in GTM **Preview** (Tag Assistant): on one order success page `purchase` must appear once; reloading it must not repeat it.
