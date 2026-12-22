# MoslaMart (মসলা ঘর) — Claude-এর জন্য প্রজেক্ট নির্দেশনা

কাজ শুরুর আগে **[PROJECT_HISTORY.md](PROJECT_HISTORY.md)** পড়ুন। সেখানে আগের কাজের ইতিহাস, বাকি কাজ আর মালিকের পছন্দ লেখা আছে।

## প্রজেক্ট

- মসলা ও ড্রাই ফ্রুটসের ই-কমার্স, লাইভ: https://moslamart.com
- খুচরা (প্যাক ধরে অর্ডার) ও পাইকারি (enquiry → quote → order), মাল্টিভেন্ডর, কুরিয়ার, দোকানের খাতা
- Laravel 12, PHP 8.2+, Blade, Tailwind 4 (Vite), SQLite/MySQL, mPDF, PHPUnit
- UI-এর ভাষা বাংলা

## মালিকের সাথে কাজের নিয়ম

- উত্তর দিন বাংলায় (মালিক বাংলা ও Banglish-এ লেখেন)।
- ড্যাশবোর্ডের কাজ (Meta, Google, সার্ভার) বোঝাতে সহজ step-by-step গাইড দিন।
- **`master`-এ push মানেই লাইভ deploy।** মালিক "merge and push" না বলা পর্যন্ত `master`-এ কিছু push করবেন না। আগে নিজের branch-এ push করুন।
- কী পরীক্ষা করা হয়েছে আর কী হয়নি, আলাদা করে পরিষ্কার বলুন।
- এই রিপোজিটরি **public**। পাসওয়ার্ড, token, API key, কাস্টমারের তথ্য বা সার্ভারের গোপন তথ্য commit করবেন না।

## চালানো ও পরীক্ষা

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

```bash
php artisan test
```

CSS/JS বদলাতে হলে `npm install && npm run build`। **`public/build` git-এ commit করা থাকে**, কারণ সার্ভারে build হয় না। নতুন Tailwind class ব্যবহার করলে rebuild করে commit করুন।

## Deploy

- `.github/workflows/deploy.yml`: `master`-এ push হলে সার্ভারের self-hosted runner `deploy-docker.sh` চালায়। শুধু ডকুমেন্ট বদলালে commit message-এ `[skip ci]` দিন।
- `deploy-docker.sh`, `Dockerfile`, `docker-compose.yml`, `nginx.conf` শুধু সার্ভারে আছে, git-এ নেই।
- `.cpanel.yml` পুরোনো cPanel deploy-এর ফাইল।
- নতুন migration থাকলে মালিককে জানান।

## সাবধানতা

- `.gitignore`-এ `/docs` আছে। `docs/` ফোল্ডারে রাখা ফাইল git-এ যায় না।
- CSS/JS asset-এর cache-bust রাখুন (file mtime দিয়ে)। আগে এটা না থাকায় হোম পেজের কার্ড ভেঙে গিয়েছিল।
- ক্লাউড সেশনে clone shallow হতে পারে। পুরো ইতিহাস দেখতে `git fetch --unshallow`।

## অন্য ডকুমেন্ট

`DEPLOYMENT_CHECKLIST.md`, `BOT_API.md`, `META_TRACKING.md`, `GTM_TRACKING.md`, `SERVER_IMAGE_SETUP.md`, `HOMEPAGE_COMMERCE.md`, `HERO_SLIDER_SEO_REPORT.md`, `PRODUCT_EDITOR_RECOVERY.md`

## কাজ শেষে

বড় কোনো কাজ শেষ হলে `PROJECT_HISTORY.md` আপডেট করুন, যাতে পরের সেশন বা অন্য অ্যাকাউন্ট থেকে চালিয়ে নেওয়া যায়।
