# Recipe Box

**Your recipes. Your server. Your rules.**

Recipe Box is a self-hosted recipe manager for people who actually cook. Keep every recipe in one calm, quick place — search by ingredient, tick off steps as you go, and pull a recipe off the web in seconds. It runs on your own server, so the collection stays yours: no subscription, no cloud account, and nobody else deciding what happens to your grandmother's soup.

![Recipe Box home screen with search, category chips and recipe cards](doc/title.png)

## Why you'll like it

- **Fast enough for a hungry kitchen.** One search box finds a dish by title, ingredient, tag, category — even by who added it. Results rank and highlight as you type.
- **Built for cooking, not cataloguing.** Big readable pages, ingredients for four, numbered steps, and a tap-to-tick-off list that stops you losing your place with floury fingers.
- **Adding recipes is the easy part.** Write one, upload a photo, import a JSON file or a whole Recipe Box ZIP — or paste a link and let AI do the reading.
- **Nothing is locked in.** Your recipes live in a single JSON file or a SQLite database, and export back out as JSON or a ZIP with all the photos.

## Features

### Find what you feel like eating

Search across titles, categories, tags, ingredients, descriptions and steps, with ranked results and highlighted matches. Category chips narrow things down in one click, and every search is a real URL — `/?q=tomato` or `/?category=Soup` can be bookmarked or sent to someone else.

### Cook from the page

Every recipe has its own clean, bookmarkable page with a photo, cooking time, ingredients for **4 people**, and numbered steps. Tap ingredients and steps to tick them off while you cook. Print view, dark mode, and a responsive layout that works on the phone propped up next to the stove.

### Add recipes your way

- Create or edit recipes in a simple form — with a photo upload or an image URL that is downloaded and stored locally.
- Import JSON, a list of recipes, or a Recipe Box ZIP (with its pictures) by file, drag & drop or paste.
- ZIP exports can be imported on another installation, optionally replacing everything first. Validation is all-or-nothing, so half a recipe never lands in your collection.
- Pasted image links are downloaded, so imported recipes stay complete even if the original site disappears.

### Import from a web page with AI

Paste the address of a recipe page and Recipe Box asks an OpenAI-compatible model to extract it. You see the title, time, category and steps as a preview first — **nothing is saved until you confirm**. The importer shows each step and how long it took, can be cancelled mid-run, and keeps the source URL on the recipe.

![Importing a recipe from a web page, with a step-by-step progress and a preview](doc/import.png)

The feature is optional and off until you configure an endpoint; the API key stays on the server.

### Take your recipes with you

Export a single recipe as JSON, or the whole collection as a ZIP containing `recipes.json` plus every picture. Choose JSON file storage for a human-readable backup, or SQLite for a database — and migrate between them with one command whenever you like. No proprietary format, no export paywall.

### Share it without giving it away

Guest browsing can be enabled for visitors, while adding, editing and importing need an account with the right permission.

- Accounts, roles and fine-grained permissions: a **reader** can look, an **editor** can cook up changes, an **admin** runs the place.
- Sign in with a password, "keep me signed in", or a **passkey** (Touch ID, Windows Hello, a security key).
- HTTP Basic authentication and a REST API for scripts and integrations.
- Sensible security defaults: hashed passwords, server-side sessions, CSRF protection, login throttling, and no way to lock yourself out of the administration.

![Administration overview with accounts, roles and languages](doc/admin.png)

### Make it yours

Rename the site, switch the language, pick a storage backend and set up the AI import — all from **Administration → Configuration**, no file editing required. Only your changes from the defaults are saved, so upgrades stay painless.

![Roles and permissions](doc/roles.png)

The built-in translator covers every string, supports right-to-left languages, and lets you add a language without touching code.

### Small, tidy and complete

- **PHP 8.2+, Bootstrap 5 and jQuery.** No framework, no build step, no npm install.
- **No CDNs.** Bootstrap, icons, jQuery and fonts are bundled, so the interface loads on an isolated network.
- **Two storage backends**, one search implementation: JSON or SQLite.
- **Three languages included** (English, German, Pirate), with a translator for the rest.
- **A REST API** for everything the web interface can do.

## Quick start

From the project folder (the one containing `composer.json`):

```bash
composer install
composer start
```

Then open <http://localhost:8000>. A fresh installation walks you through a short server check and initial setup. Afterwards, sign in with **`admin` / `admin`** — you are taken straight to the password page. **Change that password before anyone else can reach the installation.**

On Apache, point the document root at `public/`; on nginx, route unknown paths to `public/index.php`. Make `config/`, `var/lib/`, `var/state/`, `var/sessions/`, `public/images/` and `public/uploads/` writable by the web server (`bin/dev-permissions` helps).

**Requirements:** PHP 8.2+ with `json`, `fileinfo`, `zip`, `mbstring`, `curl` and `openssl`, plus Composer. `pdo_sqlite` is optional (for SQLite storage) and `intl` improves URL slugs.

Run the test suite with `composer test`.

## Learn more

The full manual lives in **[app/README.md](app/README.md)**: installation details, configuration, languages, accounts and permissions, passkeys, security measures, the JSON format, storage and the complete REST API.

---

Recipe Box is open source under the MIT license. Fork it, translate it, host it for your family — and enjoy dinner.
