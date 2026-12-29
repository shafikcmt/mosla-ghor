# MoslaMart — প্রজেক্ট হিস্টোরি (হ্যান্ডঅফ)

লেখা হয়েছে: ২২ ডিসেম্বর ২০২৬। তখন `master` ছিল `75517f0` (৩ ডিসেম্বরের deploy সফল)।

## এই ফাইল কী থেকে বানানো

- git-এর পুরো commit ইতিহাস (`master`-এ ২৭২টি commit)
- আগের ক্লাউড সেশনগুলোর **শেষ অংশের** মেসেজ ও রিপোর্ট

এটা সারসংক্ষেপ, চ্যাটের হুবহু কপি নয়। পুরো চ্যাট পুরোনো অ্যাকাউন্টেই থাকবে। কোনো commit-এর বিস্তারিত দেখতে `git log` ও `git show <hash>` ব্যবহার করুন।

## কাজের ধারাবাহিকতা

### মে ২০২৬ — ভিত্তি
পণ্যের গ্যালারি ও কম্বো, অ্যাডমিন অর্ডার, ম্যানুয়াল পেমেন্ট (screenshot যাচাই), জোনভিত্তিক ডেলিভারি চার্জ, বাংলাদেশের ঠিকানা cascading dropdown, FAQ/রিভিউ, অ্যাডমিন লগইন ও ড্যাশবোর্ড, কুরিয়ার, স্টক, ইনভয়েস, CRM, পণ্যের variant (খুচরা/পাইকারি দাম), মাল্টিভেন্ডর, কাস্টমার অ্যাকাউন্ট ও অর্ডার ট্র্যাকিং।

### জুন – জুলাই
Steadfast ও multi-courier driver, ভেন্ডর pickup point ও parcel, মোবাইল OTP লগইন, ভেন্ডর POS/স্টক, ক্যাটাগরি, পণ্যের SEO পেজ, পাইকারি enquiry → quote → order, guest checkout, খুচরা/পাইকারি মোড, PWA install, মোবাইল UI, SMTP সেটিং।

### সেপ্টেম্বর
- পাইকারি quote-এর পাবলিক ইনভয়েস ও বাংলা PDF, guest অ্যাকাউন্ট
- প্রোডাক্ট এডিটর পুনর্গঠন (`PRODUCT_EDITOR_RECOVERY.md`), হোম পেজ redesign, hero slider
- Docker, GitHub Actions auto-deploy (self-hosted runner), Cloudflare-এর পেছনে proxy trust
- ছবির auto compression ও upload সমস্যার সমাধান, পণ্যভিত্তিক SEO, maintenance mode, guest checkout/enquiry/review toggle
- Meta Pixel + Conversions API, সোশ্যাল automation-এর জন্য Bot API (`BOT_API.md`)

### অক্টোবর
- পাইকারি cover ছবি, প্রাইস বোর্ড, unit conversion, checkout থেকে উপজেলা বাধ্যতা তুলে দেওয়া
- Google/Facebook লগইন, পাইকারি quick enquiry, অ্যাডমিন থেকে ফোন/WhatsApp অর্ডার ও voucher
- **দোকানের খাতা** (inventory-only ভেন্ডরের stock ও ledger): আলাদা desktop layout, staff permission, voucher ছবি/PDF
- Storefront SEO, sitemap/robots, privacy/terms/data-deletion পেজ, লোগো
- Meta tracking শক্ত করা (`META_TRACKING.md`)
- হোম পেজের কার্ড ডিজাইন, ছবি-শুধু hero banner

### নভেম্বর
- Custom weight (গ্রাম) অর্ডার যোগ করা হয়েছিল, পরে UI থেকে সরিয়ে অ্যাডমিনে পণ্যভিত্তিক pack size রাখা হয়
- Meta catalog feed (`/feeds/meta.xml`), Tailwind CDN বাদ, gzip/cache
- Pathao Merchant API driver
- অর্ডার/voucher edit, refund/delivery/about পেজ
- UTM source capture ও মার্কেটিং রিপোর্ট, cart-এ pack dropdown
- হোমে ক্যাটাগরিভিত্তিক সেকশন, কম্বো বিল্ডার ফিল্টার, অ্যাডমিন sidebar পুরো বাংলা
- Deploy চলার সময়ের "আপডেট হচ্ছে" পেজ (`errors/503.blade.php`, `public/updating.html`)

### ডিসেম্বর
- SEO: canonical host redirect, sitemap পরিষ্কার, পুরোনো slug-এর 301, noindex header, product JSON-LD
- Google Tag Manager `GTM-KTWJ5BLD` ও GA4 dataLayer event (`GTM_TRACKING.md`)
- **স্টক ও টাকার হিসাব ঠিক করা** (branch `claude/vigilant-babbage-rgc6mn`, নতুন migration আছে):
  - `products.stock` এখন কেজিতে, গ্রাম পর্যন্ত (আগে পূর্ণ কেজি)। ওয়েব, ফোন, POS ও পাইকারি quote-এর অর্ডার আসল ওজনে স্টক কাটে।
  - অর্ডারের স্টক কাটা ও ফেরত শুধু `StockService::takeForOrder()` / `returnForOrder()` দিয়ে করবেন। একই অর্ডারে দুবার ডাকলেও দুবার কাটে না। ফেরত হয় লেজারে যতটা কাটা আছে ততটাই। লেজার ছাড়া পুরোনো ওয়েব অর্ডার আগের নিয়মে পূর্ণ কেজি ফেরত দেয়।
  - কাস্টমারের বাতিল ও Trash-এ স্টক ফেরত আসে (মাল বেরিয়ে গেলে নয়)। বাতিল অর্ডার আবার চালু বা Trash থেকে Restore করলে স্টক আবার কাটে।
  - Quote confirm-এ স্টক কম থাকলে অর্ডার আটকায় না; কুরিয়ারে পাঠানোর সময় অ্যাডমিনকে স্টক ঠিক করতে বলে।
  - মোট টাকা `Order::refreshTotals()` (ছাড়সহ), কুরিয়ারের COD `Order::codAmount()` (অগ্রিম বাদে)।
- **বিজ্ঞাপনের ক্লিক থেকে অর্ডার** (branch `claude/vigilant-babbage-rgc6mn`, ২টি নতুন migration):
  - লগইন ছাড়া অর্ডার: নাম, মোবাইল, ঠিকানা, জোন, নোট। বিভাগ/জেলা ও এলাকা চাওয়া হবে কিনা অ্যাডমিনে সুইচ। হোমের পুরোনো order modal বাদ, সব অর্ডার `/checkout` দিয়ে যায়।
  - সেটিং: `App\Support\StoreSettings` (Admin → চেকআউট ও স্টোর তথ্য)। খালি ব্যবসার তথ্য কাস্টমার দেখে না, শুধু লগইন করা অ্যাডমিন "পূরণ করুন" দেখে।
  - ডেলিভারি চার্জ, দিন ও ফ্রি ডেলিভারি Admin → ডেলিভারি সেটিং-এ; হিসাব শুধু `DeliveryZone::chargeFor()` / `freeDeliveryFrom()`। ফ্রি ডেলিভারি ডিফল্ট বন্ধ।
  - আগে পেমেন্টের ছাড় শুধু `PaymentSetting::instantDiscountFor()`: পণ্যের দামের ওপর (ডেলিভারি বাদে), পূর্ণ টাকায়; শতাংশ হলে অ্যাডমিনে সর্বোচ্চ সীমা (`instant_discount_max`) দেওয়া যায়।
  - ন্যূনতম অর্ডার `CheckoutService::minimumShortfall()` (ডেলিভারিসহ মোট); কম হলে ফর্মের আগেই জানায়।
  - শুধু মোবাইল নম্বরে ট্র্যাক করলে পুরো অর্ডার নম্বর দেখানো যাবে না, কারণ রসিদ পেজ অর্ডার নম্বর দিয়েই খোলে।
  - বিবরণ Markdown হিসেবে দেখায় (`App\Support\ProductText`); পুরোনো "Nafi Halal Food" নাম migration দিয়ে বাদ, আগের লেখা `storage/app/private/backups/`-এ।
  - Messenger ক্লিকেও Meta `Contact`; CAPI token `.env`-এর `META_CAPI_ACCESS_TOKEN`-এ রাখা যায়।
  - Meta: InitiateCheckout প্রতি লোডে (একই কার্টে একই event id), গেস্টের হ্যাশ করা ফোন/নাম ম্যাচিং, প্রথম ভিজিটেই `_fbp`/`_fbc`। লগইন করা অ্যাডমিনের ইভেন্ট যায় না, চেকআউটে সেটা এখন লেখা দেখায় (`META_TRACKING.md`)।
  - ছোট ছবি (`App\Support\Thumb`, GD-তে WebP লাগে), কার্ডের পরের ছবি পরে লোড, ফন্ট আর পেজ আটকায় না।
- **অ্যাডমিন তালিকায় তারিখ** (লাইভ, master `56b6a23`, migration নেই): এনকোয়ারিতে তারিখের কলাম; এনকোয়ারি, অর্ডার ও কোটেশনে দিন/মাস/নিজের তারিখের ফিল্টার (`App\Support\DateFilter`, `admin/partials/date-filter`)। ডাটাবেসে সময় UTC, অ্যাডমিনের এই পেজগুলোয় বাংলাদেশ সময় দেখায়।
- পণ্যের JSON-LD-এ `@context` ভেঙে যাচ্ছিল, কারণ Blade-এর নিজের `@context` directive আছে। Blade-এর `{!! !!}`-এর ভেতরে `@@context` লিখতে হয়।
- **পণ্য এন্ট্রি/সম্পাদনা পেজের নতুন ডেস্কটপ ডিজাইন** (লাইভ, master `56b6a23`, migration নেই): দুই কলাম, উপরে আটকে থাকা সেভ বার, ডানে প্রকাশ/বিক্রয় মাধ্যম/ক্যাটাগরি ও লাইভ প্রিভিউ। ফর্মের ঘরের নাম ও সেভের নিয়ম আগের মতোই। ফাইল: `public/css/product-editor.css`, `public/js/product-editor.js`, `partials/products/*`। CSS/JS বদলালে `editor.blade.php`-এর `?v=` বাড়ান।
- **সব অ্যাডমিন পেজের এক ডিজাইন** (লাইভ, master `56b6a23`, migration নেই): `public/css/admin-ui.css` (`.adm`-এর ভেতরে কার্ড, বাটন, টেবিল, ফর্ম), নতুন ড্যাশবোর্ড। `/admin/vendor-wallet` ও `/admin/paykari-combo` আগে Error 500 দিত, ঠিক করা হয়েছে; কম্বো এনকোয়ারি এখন মেনুতে। `AdminPagesOpenTest` দেখে সব অ্যাডমিন পেজ খোলে কি না। ভেন্ডর প্যানেলের বাকি পেজে এই ডিজাইন দেওয়া হয়নি।
- **ড্যাশবোর্ডের বিক্রয়** (migration নেই): বাতিল অর্ডার বাদ, "আজকের" হিসাব বাংলাদেশের রাত ১২টা থেকে। কুরিয়ার থেকে ফেরত আসা অর্ডার এখনো বিক্রয়ে ধরা হয়।
- **অ্যাডমিনের ফন্ট ও চওড়া** (migration নেই): নিজেদের সার্ভার থেকে ফন্ট (`public/fonts/admin`, Hind Siliguri + Inter), পাতা সব জুমে পুরো চওড়া, টেবিল ১৩৬৬px স্ক্রিনে আঁটে।
- **একসাথে অনেক সারি** (migration নেই): নতুন তালিকায় চেক বক্স দিতে `<tr data-bulk-id>` ও `@include('admin.partials.bulk-bar', ['list' => '...'])`, আর কাজগুলো `BulkActionController`-এ। ক্রেতার এনকোয়ারি আছে এমন পণ্য অ্যাডমিন বা ভেন্ডর কেউ মুছতে পারে না (`Product::deleteBlockedReason`), কারণ পণ্য মুছলে এনকোয়ারিও মুছে যায়।

## বাকি ও যাচাই না হওয়া কাজ

চ্যাটে শেষ যে অবস্থা জানা গেছে। এর পর মালিক নিজে কিছু করে থাকতে পারেন, তাই কাজ ধরার আগে জিজ্ঞেস করুন।

| বিষয় | অবস্থা |
|---|---|
| GTM/GA4 | GTM-এ Google tag ও event tag বানানো, Preview-তে test order দিয়ে `purchase` যাচাই |
| Pathao | আসল Pathao সার্ভারে পরীক্ষা হয়নি। লাইভে credential বসিয়ে Test Connection |
| আপডেট পেজ | সার্ভারের `deploy-docker.sh`-এ `php artisan down` যোগ, অথবা nginx `error_page 502 503 504 /updating.html` |
| Search Console | sitemap সাবমিট ও প্রধান পেজের indexing request |
| Google Business Profile / Ads | সেটআপের মাঝপথে থেমেছিল |
| Meta Business Suite | Away message চালু ও paykari/khochra auto-reply সাজানোর গাইড দেওয়া হয়েছে |
| Meta catalog | Commerce Manager-এ feed যোগ (`META_TRACKING.md`-র launch checklist) |
| Hero banner | Admin → Hero Slides → "শুধু ছবি" দিয়ে banner আপলোড (desktop 1920×600, mobile 1080×720) |
| Server PHP/nginx | upload limit ও WebP (`SERVER_IMAGE_SETUP.md`)। WebP থাকলে ফোনে ছোট ছবি যায়, সাইট দ্রুত হয় |
| ব্যবসার তথ্য | Admin → চেকআউট ও স্টোর তথ্য: ঠিকানা, ইমেইল, সময়, ট্রেড লাইসেন্স, ফেরতের খরচ; ডেলিভারি সেটিং-এ দিন |
| Meta Test Events | আসল Pixel-এ ইভেন্ট পৌঁছায় কিনা মালিক Events Manager-এ দেখবেন |
| অ্যাডমিন সাইডবার | বাংলা করা হয়েছে, পেজের ভেতরের কিছু শিরোনাম ইংরেজি থাকতে পারে |

## ফেসবুক পোস্ট ও রিল লেখার নিয়ম (মালিকের পছন্দ)

- **স্বাস্থ্যকর ও ন্যাচারাল খাবার যারা খোঁজেন, তাদের কথা মাথায় রেখে লিখুন।** শুধু পিঠা-পায়েস নয়। যেমন: খেজুর স্বাস্থ্যের জন্য উপকারী, ভাজাপোড়ার বদলে বাদাম।
- পুষ্টির সাধারণ তথ্য লেখা যাবে (ফাইবার, প্রোটিন, প্রাকৃতিক মিষ্টি)। "রোগ সারায়" বা "ওজন কমায়" জাতীয় দাবি নয়, এতে বিজ্ঞাপন বাতিল হতে পারে।
- পোস্টের দাম লাইভ সাইটের সাথে মিলিয়ে নিন। প্রিমিয়াম ছাপা প্যাকেট দেখাবেন না, এখন সাধারণ প্যাকেটে স্টিকার লাগিয়ে পাঠানো হয়।
- ২৯ ডিসেম্বর ২০২৬: ড্রাই ফ্রুটসের ১টা রিল ও ৮টা পোস্ট Buffer-এ শিডিউল (৩০ ডিসেম্বর – ৭ জানুয়ারি, সকাল ১১টা), ৭টা ছোট রিল ড্রাফটে।

## অ্যাডমিনের ডিজাইন (মালিকের নিয়ম)

- অ্যাডমিন প্যানেল শুধু ল্যাপটপ/ডেস্কটপের জন্য। মোবাইল রেসপন্সিভের কাজ করবেন না।
- অ্যাডমিনের যেকোনো কাজে পেজটার UI সুন্দর ও গোছানো রাখুন, সাইটের সবুজ রঙে (`#1a6b3a`)।

## GitHub-এ কী push হবে (মালিকের নিয়ম)

শুধু কোড ও ডেভেলপমেন্টের পরিবর্তন। চ্যাটে বানানো ব্যানার, স্টিকার, কভার ছবি, ভিডিও বা পোস্ট git-এ দেবেন না, এতে সার্ভার ভারী হয়।

## Branch

- `master`: লাইভ, সব কাজ এখানে।
- `claude/wizardly-feynman-6opwrh`: ২টি commit merge হয়নি (ফোন অর্ডার + stock-only ভেন্ডর)। পরে `master`-এ ফোন অর্ডার আলাদা করে বানানো হয়েছে।
- `wip/meta-capi-codex`: ১টি WIP commit। পরে `master`-এর Meta CAPI কাজ এর জায়গা নিয়েছে।
- বাকি পুরোনো branch-গুলোর সব commit `master`-এ আছে।

## সম্পর্কিত আলাদা প্রজেক্ট

[`shafikcmt/facebook-page-manager`](https://github.com/shafikcmt/facebook-page-manager): ফেসবুক পোস্ট ও Messenger auto-reply-র Node.js টুল। এই সাইটের `/api/bot/v1` API ব্যবহার করে (`BOT_API.md`)। এর কাজ ও হিস্টোরি সেই রিপোজিটরিতে, এই ফাইলে নয়।
