# INAPRO registry

A Laravel rebuild of the Indonesian prostate cancer registry. It replaces the Django app in the folder above, which is unchanged.
It needs PHP 8.3 or newer and runs on ordinary shared hosting. There is no build step for the CSS or JavaScript.

> **Do not store real patients yet.** See [Before real patients](#before-real-patients).

## Put the demo on Hostinger

You need `inapro-demo.zip`. Build it with `./scripts/package-demo.sh`, which also prints the demo password. No database setup is needed.

1. In hPanel, add a website: an empty PHP/HTML site on a free temporary domain. Use a new site, not an existing one.
2. Set that site's PHP version to 8.3 or newer and check that SSL is active.
3. In File Manager, open the site's folder, the one that **contains** `public_html`. Upload the zip there and extract it there.
4. You should now see `public_html` and `inapro-app` side by side. If `inapro-app` is inside `public_html`, move it out: it holds the database and keys.
5. Delete Hostinger's placeholder page (`default.php` or `index.html`) from `public_html`.
6. Open the site and sign in as `admin@demo.test`, `clinician@demo.test` or `researcher@demo.test`.

Share the clinician and researcher accounts with visitors, and keep the admin one. To reset the demo, extract the zip again and overwrite.

If you see "Something went wrong", read the newest file in `inapro-app/storage/logs`. The usual cause is the PHP version.

## Who can do what

| | Admin | Clinician | Researcher |
|---|---|---|---|
| Patients | All hospitals | Own hospital only | All hospitals, only with consent or waiver |
| Names, contacts, exact dates, notes, files | Yes | Yes | No |
| Add, edit, import | Yes | Own hospital | No |
| Export with identities | Yes | Own hospital | No |
| Users, hospitals, audit log, delete, restore | Yes | No | No |

The rule for which patients a person can reach is in one place: `Patient::scopeVisibleTo()`.

## Clinical rules to confirm

A clinician should check these before anyone relies on them. They are in `app/Support/Clinical.php`, with tests.

- **ISUP grade** from the two Gleason patterns.
- **Risk group**, EAU style. M1 is metastatic; T3, T4 or N1 is locally advanced; PSA over 20, ISUP 4 to 5 or T2c is high; PSA 10 to 20, ISUP 2 to 3 or T2b is intermediate; the rest are low. NX and MX count as negative. If PSA, Gleason or T stage is missing, the patient is left unclassified.
- **Recurrence prompt.** Two PSA values in a row of 0.2 or more, from six weeks after prostatectomy; or nadir + 2 after radiotherapy. Not shown for patients who had both.
- **Survival** is a Kaplan-Meier estimate of overall survival, unadjusted, ending at the last recorded contact.

The answer lists (stages, treatments and so on) are in `config/registry.php`.

## Before real patients

- Written agreement on who owns the registry and is responsible for its data.
- Ethics approval and a consent form, and a legal view on UU PDP and on storing health data in Indonesia (Permenkes 24/2022). Then choose the hosting.
- A security review by someone other than the author.
- A fresh installation, never the demo converted: `DEMO_MODE=false`, `REQUIRE_2FA=true`, a new `APP_KEY`, and MySQL settings in `.env`. Then run `php artisan migrate --force` and `php artisan registry:admin you@example.com "Your Name"`.
- Daily backups of the database **and** of `storage/app/private`, stored elsewhere, with a restore you have tried. Keep `APP_KEY` separately: without it, NIK, phone, address and two-factor secrets cannot be read.

Names, record numbers, birth dates and notes are not encrypted inside the database, because the registry searches and sorts by some of them. Uploaded files are private but not encrypted either.

## Not included

- Moving data from the old Django database
- Password reset by email (an admin resets it)
- Bahasa Indonesia screens

## Development

```bash
composer install
cp .env.example .env   # then DB_CONNECTION=sqlite, DEMO_MODE=true, REQUIRE_2FA=false, APP_ENV=local, SESSION_SECURE_COOKIE=false
php artisan key:generate
php artisan migrate --seed
php artisan serve
php artisan test
```
