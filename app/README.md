# Recipe Box

A small, modern recipe manager built with **PHP 8** (Composer, PSR-4 classes, inheritance, readonly classes),
**Bootstrap 5** and **jQuery**. Server-rendered pages, each with its own bookmarkable URL; jQuery adds live search,
the editor and the JSON API calls. Visitors can browse recipes as guests; adding, editing, importing and the
administration need an account with the right permissions (see *Sign-in and access control*).

## Run it

```bash
composer install
composer start          # php -S localhost:8000 -t public
```

Open <http://localhost:8000>. A fresh installation opens the setup (see *First start*); afterwards sign in with
**`admin` / `admin`**. You are taken to the password page right away:
**change this default password before the application is reachable by anybody else.** Run the tests with `composer test`.

Requirements: PHP 8.2+ with `json`, `fileinfo`, `zip`, `mbstring` and `curl` (plus `pdo_sqlite` for SQLite storage, `intl` is used for slugs when present), Composer. Bootstrap, Bootstrap Icons, jQuery and the web fonts
are bundled under `public/assets/vendor/`, so the browser needs no internet access.

On Apache, point the document root at `public/` (`.htaccess` is included) and allow `.htaccess` overrides
(`AllowOverride FileInfo AuthConfig Options`). Under nginx, route unknown paths to `public/index.php`.
`config/`, `var/lib/`, `var/state/`, `var/sessions/`, `public/images/` and `public/uploads/` must be writable by the web server, and nothing
outside `public/` may be served (see *Server locations*).

### First start

A missing `config/config.php` marks a fresh installation. The first request then opens the setup instead of the
recipe list:

1. **Server checks** – PHP version, required and optional extensions, writable directories and the shipped
   application files. Everything that is required must be green; optional items (for example `pdo_sqlite` or
   `intl`) are only hints. Fix a red item, make the directory writable (see `bin/dev-permissions`) and reload.
2. **Initial configuration** – once all required checks pass, confirm the storage backend, the URL prefix, access
   control and (optionally) the LLM import. Saving writes `config/config.php`; from then on the application runs
   normally and seeds the sample recipes on the first request.

The setup page is public while the application is not configured yet, so do not leave a fresh installation
reachable on the internet. Sign in with **`admin` / `admin`** afterwards; you are taken to the password page
right away.


### Configuration

The complete default configuration lives in `defaults/config.php`, including the comments for every setting. That
file is read first and is replaced on upgrades, so do not edit it. Local changes live in `config/config.php`; the
application merges that file over the defaults. Overrides passed directly to the application are applied last.

The easiest way to change a setting is **Administration → Configuration** (`/admin/config`). The page is generated
from `defaults/config.php`: every setting appears automatically, with a control chosen from its type (on/off, text,
number, textarea, or a list of allowed values). Values that differ from the shipped default are highlighted. Saving
writes **only those differences** to `config/config.php` and marks that file as managed by the application, so
resetting a setting to its default removes it from the local file again. Opening the page needs the `/admin/config`
permission; saving needs `config_edit`.

You can still edit `config/config.php` by hand. The administration reads the file, and the next save rewrites it in
the managed, difference-only form. `APP_DEBUG=1` is the only environment variable the application reads; it shows
exception messages on internal errors instead of the generic error page.

All settings are flat. Nested sections use a prefix instead of a nested array: `llm_endpoint`, `auth_enabled`,
`auth_cookie_secure`, and so on. A new setting added to `defaults/config.php` appears on the configuration page
without code changes; add an entry to `App\Config\ConfigSchema` only when it needs a special control or description.

The site title is the first setting on that page (`app_title`). It defaults to `Recipe Box` and is used in the
navigation bar, page titles and browser tabs; clearing it falls back to the default.

### Languages and translation

The application language is the `language` setting on **Administration → Configuration**. Every language
available in the translator appears there automatically. A language's local values override its shipped
file; missing strings then fall back directly to English.

Shipped languages live in `lang/<code>/lang.php` and are replaced on upgrades. The translator never edits
those files: it stores only local differences in `var/state/lang/<code>.php`. A local-only language exists
only in `var/state/lang/` until its file is downloaded and shipped in a release.

Language codes are lowercase and hyphenated: `en`, `de`, `de-ch`, `zh-hant`, `pirate`. Underscores and
uppercase input are normalised (`de_CH` becomes `de-ch`). Variants are independent: `de-ch` does not
inherit from `de`, so missing strings fall back straight to English.

**Quick testing switch:** add `?language=de-ch` to any URL. It overrides the configured language for that
session and is remembered until another `?language=` value is used or the user signs out. Removing the
parameter keeps the chosen language.

**Administration → Translator** (`/admin/translator`) lists every language with its native name, author,
direction, translation progress and local-edit status. **Create a new language** stores a local-only file and
redirects to the editor. The editor shows the key, the English original and a textarea; empty fields fall
back to English.

Local changes can be **downloaded** as a complete `lang-<code>.php` file (to send to the developer for the
next release) and **discarded** to return to the shipped file. A right-to-left language sets
`<html dir="rtl">` and loads `public/assets/css/rtl.css`.

Language files are PHP arrays. `_meta` carries the native name, translator and direction; every other key
is a readable translation key such as `home.hero.title` or `recipe.steps.one`. `{placeholders}` are replaced
by the application:

```php
return [
    '_meta' => ['name' => 'Deutsch', 'author' => 'Anna', 'direction' => 'ltr'],
    'home.title' => 'Was kochen wir heute?',
    'recipe.steps.one' => '{count} Schritt',
];
```

The translator needs `/admin/translator` to read, `translator_edit` to create/save/discard and
`translator_delete` to delete a local-only language.

### Server location: base_url

The application's filesystem root is fixed by `BASEDIR` in `src/constants.php`. Only the public URL prefix is configurable:

| Setting | Meaning |
|---|---|
| `base_url` | URL prefix under which `public/` is served: `''` for a document root, `/~user/recipebox/public` for the example below. `null` (default) detects it from every request (`SCRIPT_NAME`), which covers the built-in server as well as Apache/nginx at the root or in a subdirectory. Set it explicitly behind a reverse proxy that strips the prefix. |

With the default `null` nothing has to be configured for any of these:

```text
http://localhost:8000/                          composer start (PHP built-in server, public/ as root)
http://localhost/recipebox/                     Apache virtual host with DocumentRoot …/public
http://localhost/~user/recipebox/public/        Apache user directory (see below)
```

All links, form targets, redirects, cookie paths and API calls derive from that prefix; nothing is hard-coded to `/`.

### Apache user directory example

For `http://localhost/~user/recipebox/public/` (Homebrew Apache with `UserDir Sites`):

1. **Only `public/` may be reached.** The project has a `.htaccess` in its root that denies everything; `public/.htaccess`
   grants access again for that folder and sends unknown paths to `index.php`. So
   `…/recipebox/composer.json`, `…/var/lib/recipes.json` or `…/.git/` answer `403`, while `…/public/` works.
   This needs `AllowOverride FileInfo AuthConfig Options` (the Homebrew `extra/httpd-userdir.conf` allows it).
2. **The web server must be able to write.** Apache usually runs as `_www` while the files belong to you, so sessions,
   accounts/roles, uploads and imported pictures cannot be saved. Run once:

   ```bash
   bin/dev-permissions            # macOS: ACLs for _www and you; Linux: shared group, web user as argument
   ```

   It makes `config/`, `var/`, `var/lib/`, `var/state/`, `var/sessions/`, `public/uploads/` and `public/images/` writable for both accounts;
   new files inherit this, so `bin/account` and the CLI keep working next to Apache.
3. Open `http://localhost/~user/recipebox/public/`.

The URL prefix is detected automatically. If you serve it behind a proxy under yet another path, set `base_url` to
`/that/prefix` in `config/config.php` or **Administration → Configuration**.

### Why the web interface uses POST

Many Apache installations (`Require method GET POST OPTIONS`) block `PUT` and `DELETE`. The pages therefore create,
change and delete recipes with `POST /api/recipes`, `POST /api/recipes/{id}` and `POST /api/recipes/{id}/delete`.
The REST-style `PUT` and `DELETE` routes remain for API clients that can send them.

## Pages

| URL | |
|---|---|
| `/` | recipe list with search; `/?q=tomato` and `/?category=Soup` are bookmarkable |
| `/recipes/{name}` | recipe: ingredients, cooking time, numbered steps, e.g. `/recipes/spaghetti-carbonara` |
| `/recipes/{name}/edit` | edit a recipe |
| `/recipes/new` | create a recipe |
| `/import` | import recipes from JSON or from a web page (AI) |
| `/login`, `/logout` | sign in and out |
| `/account/password` | change the own password |
| `/account/passkeys` | add and remove passkeys |
| `/account/passkey-setup` | one-time offer to set up a passkey after signing in |
| `/admin` | administration overview |
| `/admin/accounts` | all accounts with their roles |
| `/admin/account?id=…` | one account with all details and its effective permissions |
| `/admin/account/edit[?id=…]` | edit an account and its roles, or create a new one (no `id`) |
| `/admin/account/password?id=…` | set the password of an account |
| `/admin/roles` | all roles with their permissions (views and actions) and members |
| `/admin/role/edit[?id=…]` | edit a role and its permissions, or create a new one (no `id`) |
| `/admin/config` | edit the application configuration; only differences from the defaults are saved |
| `/admin/translator` | languages, translators and translation progress |
| `/admin/translator/edit?lang=de` | edit the translations and metadata of one language |

Recipe URLs use a readable name (slug) generated from the title: umlauts become `ae`/`oe`/`ue`, duplicates get `-2`, `-3`, …
The slug stays the same when you rename a recipe, so bookmarks keep working. Old links that contain the internal id
(`/recipes/a1c0de000001`) redirect to the readable URL. Existing recipes get their slug automatically (JSON and SQLite).

## Sign-in and access control

The model follows the *authentication and authorization* specification: accounts, roles and permissions, handled by
three layers in `src/Auth/`:

| Class | Job |
|---|---|
| `SecurityController` | the facade the application talks to: one account provider, several authenticators, one authorizer; answers `hasPermission()` and combines an account with its roles and effective permissions |
| `AccountProvider` (`AccountProviderInterface`) | the single account store: IDs, names, emails and password hashes |
| `PasswordAuthenticator` | login form, HTTP Basic, password hashing and password-management helpers |
| `RememberMeAuthenticator` | the persistent “keep me signed in” token |
| `GuestAuthenticator` | the fallback guest account |
| `PasskeyAuthenticator` | passkey assertions plus passkey registration and credential management |
| `AuthorizerDefault` (`AuthorizerInterface`) | roles, the access table (account → roles), effective permissions |

The namespace is `App\Auth` (the specification suggests `IAddressBook\Auth`; only the vendor part differs).

**Accounts** have an ID, a password hash, and an optional full name and email. The password `!` means "can never sign in"
(the shipped `guest` account). Passwords are only stored as hashes (`password_hash`, checked with `password_verify`, at most 72 bytes).

**Permissions** are plain strings that exist as soon as a role mentions them. *Views* start with a slash (`/admin/roles`) and
allow opening a page; *actions* are words (`recipe_delete`) and allow doing something. Every route declares what it needs
(see `Application::buildRouter()`). Anybody identified may always `show` (read) recipes, and sign out. `ALL` grants everything.
**Roles** are lists of permissions; an account may do what any of its roles allows. The shipped roles:

| Role | Allows |
|---|---|
| `all` | every permission, enumerated; maintained automatically (contains everything any role mentions), cannot be edited or deleted |
| `admin` | the whole administration (accounts, roles, passwords, configuration) |
| `editor` | create, edit, delete, import and export recipes, upload pictures, change the own password |
| `reader` | open the recipe list and recipes |

Shipped accounts: `admin` (role `all`, password `admin`) and `guest` (role `reader`, cannot sign in).

**Not allowed?** A signed-in account that opens something it has no permission for sees an error and lands on the recipe
list (the implicit `show`). Visitors who are not signed in are sent to the login and come back to where they wanted to go.
The API answers `401` (sign in) or `403`.

**Guests.** Visitors who are not signed in act as the built-in `guest` account (read only) when `auth_guest_enabled` is
`true`. It is `false` by default, so everybody has to sign in. The `guest` and `admin` accounts cannot be deleted.
**Authentication off:** `auth_enabled = false` lets everybody
do everything, including the administration; use this only on a trusted machine.

**Credentials.** Login form, HTTP Basic (for API clients; `curl -u editor:secret …/api/recipes`), a *keep me signed in*
cookie, and passkeys (WebAuthn). Several sources are accepted only if they name the same account; anything malformed or contradicting fails closed (`401`).

**Passkeys.** An account can register one or more passkeys under `/account/passkeys`; the current password is required to add
one, and removing one only needs a confirmation. Signing in uses the browser's passkey dialog (Touch ID, Windows Hello, a
security key or a synced passkey). Passkeys only work in a secure context: **HTTPS, or plain HTTP on `localhost`**.
The relying party ID and origin are taken from the request; behind a TLS-terminating reverse proxy set `auth_passkey_rp_id`
and `auth_passkey_origin` explicitly. The optional settings are `auth_passkeys_enabled`, `auth_passkey_rp_id` and
`auth_passkey_origin`. Resetting a password in the administration or with `bin/account set-password` invalidates all passkeys
of that account; a user changing their own password keeps them. Accounts that are disabled with the password `!` cannot sign in
with a passkey either.

New passkeys are named automatically after the device and browser that registered them (`Mac · Chrome`, `iPhone · Safari`, …);
the browser cannot choose the name. On browsers with WebAuthn conditional UI, stored passkeys are offered in the username
autofill next to saved passwords; if no passkey exists, the password manager behaves as before. After a password sign-in, an account with no passkeys is offered a one-time setup page on
devices that support passkeys. Dismissing it stores a per-account flag in the browser's `localStorage` forever; creating a
passkey later clears that flag. “Keep me signed in”, passkey sign-ins, and devices without passkey support skip this offer.

### Security measures

- **Sessions** are server-side (PHP sessions in `var/sessions/`); the session ID is renewed at sign-in, sign-out clears it, and a session ends
  when the account is deleted, disabled or its password changes.
- **Persistent login** uses a random token (only its SHA-256 is stored in `var/state/auth_tokens.json`), expires after 30 days, is replaced at every
  use, and is revoked at sign-out and password change. It never contains a password.
- **Cookies** are `HttpOnly`, `SameSite=Lax` and `Secure` when the request came over HTTPS (all configurable with the `auth_*` settings in **Administration → Configuration**).
  Behind a reverse proxy that terminates TLS, set `auth_cookie_secure` to `true`.
- **CSRF**: every change made with cookies (forms and scripts) needs the session's token (`_csrf` field or `X-CSRF-Token` header). HTTP Basic requests
  carry their credentials each time and need no token.
- **Guessing**: 5 failed sign-ins per account and address lock that combination for 15 minutes (and 20 per address). Resetting an account's
  password lifts its lockout. Unknown accounts take as long to refuse as known ones, and the error message is the same. Failed passkey
  ceremonies are throttled the same way.
- **Passkeys** are public-key credentials: `var/state/passkeys.json` contains public keys, credential IDs and signature counters only.
  The challenge is kept in the session, expires after five minutes and can only be used once. The origin and RP ID are checked exactly.
- **Safe changes**: nobody can delete themselves, and no change is saved that would leave no account able to manage accounts and roles.
- Failures are written to the PHP error log without passwords or tokens.

### Where the data lives

Like the recipes, accounts, roles and the access table ship as **defaults** (`defaults/accounts.json`, `roles.json`, `access.json`) with
**local changes** on top, stored in `config/` as *differences only* (changed records, and `null` for built-in records you removed).
The defaults are never written, so an upgrade can ship new built-in roles without touching your changes. Write errors are reported, not ignored.
Role and access lists are comma separated in the files, as in the specification.
Passkeys are stored separately in `var/state/passkeys.json`, with a random user handle per account and the public key,
label and signature counter of each credential.

### Forgot the admin password?

```bash
php bin/account list
php bin/account set-password admin        # asks for the new password
php bin/account create anna editor,reader
```

(Deleting `config/accounts.json`, `access.json` and `roles.json` resets everything to the shipped defaults, including `admin` / `admin`. Also delete `var/state/passkeys.json` when resetting accounts, so a re-created account cannot inherit old passkeys.)

### Authentication providers

The providers are built in: one `AccountProvider`, one `AuthorizerDefault`, and the password, remember-me, guest
and (optionally) passkey authenticators. They are not configurable as plugins.

## Features

- Search (title, category, tags, ingredients, description, steps, creator and editor) with ranking and highlighting; category filter chips
- Every recipe has its own page and URL that can be bookmarked or shared
- Every recipe shows ingredients for **4 people**, the cooking time and numbered steps; tap ingredients and steps to tick them off while cooking
- Create / edit recipes in a form, with picture upload or image URL (downloaded and saved with the recipe), an optional origin URL and reorderable steps. The recipe page shows who created and last edited it, with the dates, and links to the origin URL
- **Import JSON or a Recipe Box ZIP** (file, drag & drop or paste JSON) – a single recipe, a list, or `{"recipes": [...]}`; all-or-nothing validation. A ZIP exported by the application contains `recipes.json` plus its pictures and can be imported on another installation; optionally it can replace all existing recipes and pictures first. A ZIP import restores the creator, editor and their timestamps; a JSON import attributes the recipes to the importing account. Pictures that are links to other servers are downloaded into `public/images/`, so imported recipes are self-contained (see below). Imports keep the first 12 tags of a recipe and warn about the rest (see the import limits below)
- **Import from a URL (AI)** – paste a recipe page; a configurable OpenAI-compatible LLM extracts it and shows a preview, with the running steps and a timer, and nothing is saved until you confirm it
- Export one recipe as JSON, or all recipes as a ZIP with `recipes.json` and their pictures (the ZIP can be imported again)
- Print view, dark mode, responsive layout

### Import from a URL (AI)

The import page can ask an external LLM to read a recipe from a web page. Set the endpoint in
**Administration → Configuration** (or in `config/config.php`) to enable it (an empty endpoint hides the feature entirely):

```php
'llm_endpoint' => 'https://api.openai.com/v1/chat/completions',
'llm_api_key' => 'sk-…',
'llm_model' => 'gpt-4o-mini',
'llm_prompt' => '…',       // {html} is where the page HTML goes; without it the HTML is appended
'llm_timeout' => 60,
```

| Setting | Meaning |
|---|---|
| `llm_endpoint` | OpenAI-compatible chat completions URL. Empty = feature disabled. |
| `llm_api_key` | Sent as `Authorization: Bearer …`; may be empty for local services. It never reaches the browser. |
| `llm_model` | Model name, default `gpt-4o-mini`. |
| `llm_prompt` | Instruction for the model. `{html}` is replaced with the page source, `{url}` with the address; a prompt without `{html}` gets the HTML appended. When the page cannot be downloaded, the URL is inserted instead. |
| `llm_timeout` | Request timeout in seconds, default 60. |

The application downloads the page itself and sends its HTML inside the prompt, so any chat-completions model can be
used — the model does not have to be able to open URLs. The download follows the same safety rules as image import
(http(s) only on ports 80/443, no credentials in the URL, no private/loopback addresses unless
`import_allow_private_hosts` is enabled, at most 4 MB, redirects followed manually).

When the download fails (a site may answer `403` to automated requests, for example), the import does not stop: the
page shows a warning and the model is asked with the URL embedded instead, so a model with web access can open the
page itself. Models without web access will normally answer that the page is not a recipe.

The endpoint answers with one recipe as JSON. The answer is validated with the same rules as a JSON import, then shown
as a preview. The preview carries the page URL as the recipe's origin URL, so the saved recipe links back to its
source. **Nothing is stored during the preview:** after confirming, the browser sends the preview to
`POST /api/recipes/import`, so pictures are downloaded and saved exactly like a normal import. Discarding simply hides
the preview. The feature needs the `recipe_import` permission.

The import page splits the work into two requests: `POST /api/recipes/import/url/page` downloads the page and
keeps it in the session, then `POST /api/recipes/import/url/extract` asks the model. That way the page can tick off
the download before the slow model call starts — a web host that buffers responses (so nothing arrives until the
request has finished) would otherwise hide every progress event. The page times the four steps itself (`check`,
`download`, `ask`, `parse`) and shows a running total. While the import runs, the button turns into **Cancel**:
cancelling closes the connection, and the server notices it (a `ping` event is written while the model works) and
aborts the request to the model. The extract endpoint sends NDJSON so those pings can be written; only its final
event matters to the page.

The API key stays on the server, and redirects from the LLM endpoint are not followed so the key cannot be forwarded
to another host.

The LLM call can take tens of seconds. The application raises PHP's execution limit for that request to the configured
`timeout` (plus a margin), so the built-in server and normal PHP setups do not abort it after 30 seconds. If the
application sits behind a proxy, its timeout (e.g. nginx `fastcgi_read_timeout`) must be longer than `timeout` as well.

### Image import

When a recipe is imported, its `image` is handled like this:

| `image` value | Result |
|---|---|
| `images/carbonara.jpg` (a file of this installation) | kept as is |
| `https://…` (any other server) | downloaded into `public/images/<recipe-slug>.<ext>` (e.g. `images/spaghetti-carbonara.jpg`), the recipe then points to the local copy |
| missing file, failed download, not a JPEG/PNG/WebP/GIF | the recipe is imported without a picture and a warning is shown |

Every recipe gets its own file, even if two recipes use the same link (it is downloaded once). A file is never
overwritten: if `images/pasta.jpg` already exists, the new one becomes `images/pasta-2.jpg`.

When a recipe is deleted (or its picture is replaced), its picture is deleted too, as long as it is not used by another
recipe and is one this installation manages: an `uploads/` file, an image named after that recipe's slug
(`<slug>.<ext>` or `<slug>-2.<ext>`), or a default image copied from `defaults/seed/images/`. Other files you placed in
the images folder yourself are never touched. Removing a recipe and its default picture is permanent, but a fresh
installation is seeded again from `defaults/`.

The same applies in the editor: a web address pasted into the *Picture* field is downloaded when you save, and the
recipe keeps the local copy. If the download fails (or the file is not an image) the form shows the error at the field
and nothing is saved, so the previous picture stays. A value that has not been changed is never downloaded again, so
an old recipe that still contains a link can be edited even if that site is gone.

Because anonymous users can trigger downloads, the server only fetches from the public internet: http(s) on ports
80/443, no credentials in the URL, private/loopback/link-local addresses (e.g. `localhost`, `192.168.x.x`,
`169.254.169.254`) are refused for the first request and every redirect, files are limited to 8 MB / 15 s, and the content
must really be an image. To import from a server in your own network, set `import_allow_private_hosts` to `true` in
**Administration → Configuration**. Requires the `curl` PHP extension.

### Import and input limits

Recipe fields are bounded on the server as well as in the form:

| Field | Limit |
|---|---|
| title | 150 characters |
| description | 5,000 characters |
| category | 50 characters |
| original URL | 2,000 characters |
| image address | 2,048 characters |
| cooking time | 1–10,080 minutes |
| ingredients | 100, with amounts up to 40 and names up to 150 characters |
| steps | 100, each up to 2,000 characters |
| tags | 12, each up to 50 characters |

Creating or editing a recipe rejects more than 12 tags. **Imports are lenient about the tag count:** JSON and ZIP imports
keep the first 12 tags and return a warning for the rest, so an old export still imports. Other oversized fields reject
the recipe/import with a validation error.

One import is limited to 200 recipes and by these settings:

| Setting | Default | Meaning |
|---|---:|---|
| `import_max_json_bytes` | 10 MiB | JSON request body, or `recipes.json` inside a ZIP |
| `import_max_archive_bytes` | 128 MiB | uploaded ZIP file |
| `import_max_total_image_bytes` | 64 MiB | picture bytes one import may download or write |

Remote pictures beyond the total budget are skipped with a warning and do not abort the import; a ZIP whose stored
pictures exceed it is rejected. A single image is limited to 8 MiB. A remote picture entered in the editor fails the
save instead, so the previous picture stays. Raising or lowering these values changes the hard limits; `0` disables
that particular byte limit. JSON request bodies are additionally hard-capped at 32 MiB in memory, so
`import_max_json_bytes` cannot be raised above that.

PHP's `upload_max_filesize` and `post_max_size` must be at least as large as the ZIP limit, otherwise PHP rejects the
upload before the application sees it. Imports and uploads do not use time-based quotas or rate limits; each request
is bounded by the limits above.

### JSON format

```json
{
  "title": "Tomato Bruschetta",
  "description": "Crisp toasted bread with marinated tomatoes.",
  "category": "Starter",
  "image": "https://example.com/bruschetta.jpg",
  "cooking_time": 15,
  "ingredients": [
    {"quantity": "8 slices", "name": "ciabatta"},
    {"quantity": "500 g", "name": "ripe tomatoes, diced"}
  ],
  "steps": ["Toast the bread.", "Mix the tomatoes with oil and salt.", "Top the toast."],
  "tags": ["italian", "vegetarian"]
}
```

Required: `title`, `cooking_time` (minutes), `ingredients`, `steps`. Ingredients may also be plain strings.

## Architecture

```
public/            web root: index.php (front controller), assets (app.js shared, one script per page),
                   images (recipe photos), uploads (user uploads)
                   assets/vendor/: Bootstrap, Bootstrap Icons, jQuery and the web fonts (no CDN needed)
var/lib/           recipe persistence: recipes.json or recipes.sqlite (not versioned)
var/state/         runtime state: tokens, passkeys, login attempts (not versioned)
var/state/lang/    local translation changes and local-only languages (not versioned)
var/sessions/      PHP sessions (not versioned)
lang/              shipped languages, one folder per code (lang/en/lang.php, lang/de/lang.php)
defaults/          application defaults used throughout the lifecycle: config.php, accounts.json, roles.json, access.json
defaults/seed/     example data for a fresh install: recipes.json and images/
config/            local configuration differences (config.php, managed by /admin/config) and local account/role/access changes
bin/migrate        copies recipes between storage backends
bin/account        list accounts, set a password, create an account (recovery)
bin/dev-permissions  lets the web server write config/, var/, var/lib/, var/sessions/, uploads and images
src/
  Application.php  wiring, routes, permission per route, base_url
  Config.php       loads defaults/config.php, config/config.php and caller overrides
  Config/          ConfigSchema (controls per setting), ConfigForm (validation), ConfigStore (difference-only writer)
  constants.php    global filesystem constants (BASEDIR, CONFDIR, DEFAULTSDIR, STATEDIR, LIBDIR, SESSIONSDIR, ...)
  Auth/            SecurityController, AccountProvider, PasswordAuthenticator, RememberMeAuthenticator, GuestAuthenticator, PasskeyAuthenticator, AuthorizerDefault (+ Contract/), WebAuth, Csrf, LayeredStore, Passkey/
  Http/            Request, Response, JsonResponse, RedirectResponse, Router, Session, Cookie
  I18n/            Translator, LanguageRepository, LanguageCode, Language (shipped + local translations)
  Controller/      AbstractController -> RecipeController, UploadController, PageController, AuthController, PasskeyController, AdminController, TranslatorController
  Install/         Requirements (checks before the first configuration), StateMigration (old var/state layout)
  Model/           Recipe, Ingredient (readonly value classes)
  Repository/      RecipeRepositoryInterface -> AbstractRecipeRepository (search, ranking)
                   -> JsonFileRecipeRepository   (var/lib/recipes.json)
                   -> SqliteRecipeRepository     (var/lib/recipes.sqlite)
                   RepositoryFactory (picks the backend from config/config.php)
  View/            View (renders templates inside the layout, escaping helpers)
  Validation/      RecipeValidator
  Service/         ImageStorage, ImageLocalizer, RemoteFetcher + CurlImageFetcher / CurlPageFetcher (downloads), LlmRecipeExtractor + CurlLlmClient (URL import), SlugGenerator, Seeder
templates/         layout, home, recipe, recipe_edit, import, error, install/ (first-run setup)
tests/             PHPUnit
```

## Storage

Persistence is hidden behind `RecipeRepositoryInterface`. Two backends are included and share the same search and
ranking logic (`AbstractRecipeRepository`); one test suite runs against both.

| Backend | File | Notes |
|---|---|---|
| `json` (default) | `var/lib/recipes.json` | single human-readable file, file locking and atomic writes |
| `sqlite` | `var/lib/recipes.sqlite` | needs `pdo_sqlite`; WAL mode, transactional writes, schema is created automatically |

Select the backend in **Administration → Configuration** (or `config/config.php`: `'storage' => 'sqlite'`). The file
names can be changed with the `json_file` and `sqlite_file` settings. Both are bare file names; they are always placed
inside `var/lib/`. This directory is separate from the security state in `config/` and `var/state/`, so a storage file
name can never overwrite an account, role, token or passkey file.

**Upgrading from the old layout** – on first use, Recipe Box moves `var/state/recipes.json` or `recipes.sqlite` (including
SQLite `-wal`/`-shm` files) to `var/lib/`, and `var/state/accounts.json`, `roles.json` and `access.json` to `config/`.
Existing files in the new locations always win; an old file is then left untouched.

**Switching an existing installation** – copy your recipes first, then change the setting:

```bash
php bin/migrate json sqlite     # or: php bin/migrate sqlite json
```

The copy is non-destructive: recipes with the same id in the target are overwritten, all others are kept, and the source
is left untouched. Without migrating, a new, empty storage is seeded with the defaults.

To add another backend, extend `AbstractRecipeRepository` (implement `all`, `saveMany`, `delete`; override `find` if
a lookup by id can be done faster), register it in `RepositoryFactory`, and add a subclass of
`tests/RecipeRepositoryContract.php`.

### Seeding

On the first request, if the configured storage file does not exist yet, the `Seeder` saves `defaults/seed/recipes.json` into it
(JSON or SQLite alike) and copies `defaults/seed/images/*` into `public/images/` (existing files are never overwritten).
To reset to the sample recipes, delete the storage file. Your own recipes and uploads are not part of the defaults.

### REST API

All calls need the permission of their action (`show` for reads, `recipe_create`, `recipe_edit`, `recipe_delete`, `recipe_import`, `recipe_export`, `recipe_export_all`, `image_upload`).
Use HTTP Basic, or a session with the `X-CSRF-Token` header.

| Method | Path | |
|---|---|---|
| GET | `/api/recipes?q=&category=` | list / search |
| POST | `/api/recipes` | create |
| GET / PUT / DELETE | `/api/recipes/{id}` | read / update / delete (the API uses the internal id) |
| POST | `/api/recipes/import` | bulk import; response includes `warnings` |
| POST | `/api/recipes/import/archive` | multipart ZIP import (`archive`) written by the export; `replace=1` clears all existing recipes first (needs `recipe_delete`); response includes `warnings` |
| POST | `/api/recipes/import/url` | LLM preview for `{"url": "https://…"}` in one request; nothing is saved; `warning` is set when the page could not be downloaded |
| POST | `/api/recipes/import/url/page` | downloads the page and keeps it for the next call; returns `{"token": "…", "url": "…", "bytes": 1234, "warning": null}` |
| POST | `/api/recipes/import/url/extract` | asks the model about the page of a token; NDJSON events (`ping`, `done`, `error`), nothing is saved |
| GET | `/api/recipes/export` | ZIP download with `recipes.json` and the pictures |
| GET | `/api/recipes/{idOrSlug}/export` | JSON download of one recipe (internal id or readable slug) |
| POST | `/api/uploads` | multipart image upload (`image`) → `{"path": "uploads/…"}` |

An import that exceeds a byte limit returns `413`; invalid recipe data returns `422`. Tag lists that had to be
truncated to 12 are reported in the response's `warnings` array.
