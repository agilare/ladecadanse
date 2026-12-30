# Changelog

## [Unreleased]

### Added
- bots : addresses caught in the scraper trap can be refused for a few days, behind `HONEYPOT_BLOCKING_ENABLED` — see [UPGRADE.md](UPGRADE.md)
- bots : an anonymous address that requests too many pages in a few minutes gets a 429 until it slows down, verified Google and Bing crawlers excepted, behind `RATE_LIMIT_ENABLED` — see [UPGRADE.md](UPGRADE.md)
- bots : the dashboard lists the refused addresses
- lieux, organisateurs : the editorial team records where each entity publishes its events, ranked, shown in the lists, with a list of sources to check #313 — see [UPGRADE.md](UPGRADE.md)

### Changed
- bots : addresses with an ordinary behaviour are purged after 14 days without a visit instead of 90, as they made up most of the table

## [3.14.0] - 2026-12-13

Upgrade steps (migrations, side effects) : [UPGRADE.md](UPGRADE.md).

### Added
- bots : the dashboard explains itself — a one-line summary with folded details on each tab, an `i` button on the column headers, and a "Type" column (scraper, search engine, AI bot, SEO tool, script, suspect or plain browser) ; a User-Agent without a browser signature now counts as a bot, not as a suspect human
- bots : a "Cumuls" tab lists the clients that combine several behaviours (trap, volume, burst, errors), by IP address or by User-Agent
- mailing : people who asked to stop receiving mailings (`personne.mailing_opted_out_at`) are left out, even when present in the CSV
- agenda : the progress bar of a started event can show the remaining time (`-1h30`) instead of the share elapsed, in preview behind `EVENT_TIME_REMAINING_ENABLED` — see [docs/fonctionnalites/agenda.md](docs/fonctionnalites/agenda.md#repères-de-temporalité)
- admin users : a status filter, compact columns and contributor statistics
- event page : admins change the category in one click, the author notified #131, and unpublish with a reason sent to the author, also from the agenda, lieu and organisateur lists ; editors accept a proposed event in one click

### Changed
- preview : features behind a `'preview'` flag are shown to editors (level 6), no longer to administrators only
- editors : the agenda's "Terminés" filter, the event page's link back to the agenda and the mouseless mode are open to them too
- agenda : the time markers #51 are shown to everyone — a countdown within one hour, a progress bar once started, a grey full bar reading `Terminé` once it is over ; what is out of reach fades on its schedule only. The address and the price sit on the left under their own icon, on every event card and every date. The markers also reach the lieu, organisateur and event pages and the search results, on today's events only — see [docs/fonctionnalites/agenda.md](docs/fonctionnalites/agenda.md#repères-de-temporalité)
- agenda : the schedule complement goes on its own line, under the start and end times
- home : "Derniers événements ajoutés" lists 8 events per page, up to 96, loaded without reloading the page, with shortened titles and months, the category in the title tooltip, and favorite, edit and author icons
- home : `region` and `auj`, which change nothing on the agenda, are dropped by a 301 and no longer added to the links to the home page
- errors : the 403, 429, 500, 502, 503 and 504 pages are static files served by Apache without PHP — an address refused by the firewall or a User-Agent block no longer costs a bootstrap and a database connection per request, and no longer counts in the bots dashboard ; `misc/error.php` keeps the 404 only, with a title and description that follow the status
- pages : page files move under `pages/` #247, served at unchanged URLs by an internal rewrite, except `evenement-edit.php`, which becomes `event/edit.php` with a 301 ; `bin/router.php` serves them under `php -S` — see [UPGRADE.md](UPGRADE.md) and [docs/exploitation/config-serveur.md](docs/exploitation/config-serveur.md)
- accounts : the password is changed on its own page `user/pwd-edit.php`, under the same rules as registration, and the profile shows when it was last changed #249 — see [UPGRADE.md](UPGRADE.md)
- event page : the link to the agenda sits next to the next-event button
- accounts : `user-edit.php` becomes `user/edit.php` with a 301, reorganized, and no longer creates accounts #120 ; affiliations, signature and event defaults move to `user/contributor-edit.php`, shown disabled to those who cannot change the affiliations #288
- accounts : the inactive account retention now leaves out the team (level 6 or below), not only the administrators ; its notice names the pseudo and the deletion date
- accounts : the affiliation becomes optional on registration
- accounts : the profile reads the user level in plain words, its panels side by side
- database : the Doctrine Migrations config moves to `resources/database/` — see [UPGRADE.md](UPGRADE.md)
- database : the twelve MyISAM tables move to InnoDB #228 — row locking, crash recovery, and the ground for transactions and foreign keys ; the search ranking changes with the engine, and the boolean operators typed in the search field (`+`, `-`, `(`…), which InnoDB rejects, are stripped — see [UPGRADE.md](UPGRADE.md)

### Fixed
- agenda : an event whose end time is missing is no longer « en cours » indefinitely — its end is estimated from the median duration of its category and start hour #65, and marks it as over like an announced one #51 ; a cancelled event shows no time marker
- event edit : a save without a valid status is refused, where an ACTOR editing a proposed event stored an empty status
- bots : a User-Agent declaring `(compatible; Name/x.y` counts as a bot
- lieu, organisateur : a portrait photo is no longer cropped in its thumbnail
- search : the title prefix match received the exact terms — the twelve placeholders were filled with five exact strings and seven prefix strings instead of four and eight, so a title matched on its prefix weighed nothing
- search : `years` is validated against the agenda's range, and the links of the results page url-encode their query string
- home, lieu, organisateur : a very tall flyer is cut at 140px on the home and 80px in the event lists, instead of stretching its row

### Security
- event edit : importing an image by URL fetches the address that was checked, where a second DNS resolution could point the request elsewhere ; a PDF by URL is reserved to the team (level 6 or below)
- accounts : an ACTOR could attach their account to any lieu or organisateur by posting `affiliations[]` ; the field is ignored below AUTHOR
- server config : `vendor/` is denied over HTTP — its scripts ran on request, and `composer/installed.json` gave the exact version of every library
- sql : the `ORDER BY` of the home, the lieux and the users listing only takes listed values, and the flyer and image file names are escaped in `event/edit.php`
- sessions : strict mode is on, so an unknown session id is refused and replaced, which closes session fixation #291
- deps : bump symfony/yaml and symfony/filesystem to 8.1.11 and symfony/html-sanitizer to 8.2.0 to fix 6 known security advisories (sanitizer bypasses, YAML parse-time DoS, path escape), and phpmailer to 7.5.0 to fix 8 more (header and address injection, STARTTLS, ReDoS) ; monolog, phpdotenv, pdfjs-dist and zebra_datepicker follow
- deps-dev : bump the analysis and test tools within their current major ; cross-spawn, ajv and guzzlehttp/guzzle 8.7.0 fix 7 advisories, reachable only through the dev tree

## [3.13.0] - 2026-10-15

Upgrade steps (redirects, side effects) : [UPGRADE.md](UPGRADE.md).
Feature documentation : [docs/](docs/).

### Added
- favorites : an event can be bookmarked and found again on a new "Favoris" page #98 (PR #143) (thanks to @lambeletjp) — without an account they live in the browser, logging in moves them to the account — see [docs/fonctionnalites/favoris.md](docs/fonctionnalites/favoris.md) and [UPGRADE.md](UPGRADE.md)
- agenda : the day's listing can be filtered by category #107 (PR #144), the choice kept in the session ; shown to every visitor, where 3.12.0 reserved it to admins — see [docs/fonctionnalites/agenda.md](docs/fonctionnalites/agenda.md#filtre-par-catégorie)
- events : two categories — `concerts`, open to everyone, and `cours`, in preview behind `EVENT_NEW_CATEGORIES_ENABLED` ; the list moves to `Ladecadanse\EventCategory` — see [docs/fonctionnalites/evenements.md](docs/fonctionnalites/evenements.md#catégories)
- lieu : seven categories, from buvette to école/conservatoire, without re-typing any existing lieu — see [UPGRADE.md](UPGRADE.md)
- lieu, organisateur : an admin note, read and written by admins only, on the edit forms, the listings and the fiche — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md#note-dadministration)
- accounts : "Se déconnecter des autres appareils" on the profile, which an admin can also trigger on an account they manage — see [docs/fonctionnalites/comptes.md](docs/fonctionnalites/comptes.md#se-déconnecter-des-autres-appareils)
- privacy : the email and note of an anonymous event proposal are erased two years after the event ; an account left without a login for three years is warned, then anonymized a month later, behind `ACCOUNT_RETENTION_ENABLED` — see [docs/fonctionnalites/vie-privee.md](docs/fonctionnalites/vie-privee.md) and [UPGRADE.md](UPGRADE.md)
- bots : two tabs in the internal monitoring, "Rafales" for who overloads the site and "Sondeurs" for who probes it — see [docs/exploitation/bots.md](docs/exploitation/bots.md) and [UPGRADE.md](UPGRADE.md)

### Changed
- agenda : the time markers of 3.12.0 #51 are reworked, still behind `EVENT_TIME_STATUS_ENABLED` — a countdown within four hours, an estimated duration when the end time is missing (#65), a fade on what is out of reach — see [docs/fonctionnalites/agenda.md](docs/fonctionnalites/agenda.md#repères-de-temporalité)
- lieu edit : `lieu-edit.php` becomes `lieu/edit.php` #117 and `lieu-text-edit.php` `lieu/text-edit.php`, each with a 301 ; the form is rewritten on the organisateur one, its permissions are asked once in `Authorization`, and the gallery is dropped — see [UPGRADE.md](UPGRADE.md) and [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md)
- lieu : `determinant` becomes `preposition_nom`, `categorie` `categories`, `photo2` and `actif` are dropped ; statuts, categories and field lengths move to `Lieu`, coordinates to `Coordinates` — see [UPGRADE.md](UPGRADE.md)
- edition : the fiche forms share `FicheEdition`, `CurrentUserEditing` and `_erreur_http.inc.php`, `Edition` becomes abstract, and their code is named in English — `category` replacing `genre` wherever nothing in circulation depends on the word — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md#ce-que-les-deux-formulaires-partagent)
- home : the announcements above the agenda become a list, `HOME_BANNERS` in `app/env.php`, with a type and an audience each — see [docs/fonctionnalites/interface.md](docs/fonctionnalites/interface.md#annonces-de-laccueil) and [UPGRADE.md](UPGRADE.md)
- database : migrations go through Doctrine Migrations #231, each database recording what it has received ; the first `composer db:migrate` adopts a database at any version — see [UPGRADE.md](UPGRADE.md) and [resources/database/README.md](resources/database/README.md)
- front-end libraries : npm is their single source of truth #233, jQuery and Leaflet included rather than loaded from a CDN #234 ; Node becomes a prerequisite to run the site locally — see [docs/developpement/bibliotheques-front-end.md](docs/developpement/bibliotheques-front-end.md)
- statistics : Matomo no longer receives a user id #93 — see [docs/fonctionnalites/vie-privee.md](docs/fonctionnalites/vie-privee.md#mesure-daudience)
- tests : unit coverage for `Coordinates`, the lieu categories and `QueryParamValidator::enumFromQuery()` ; the Selenium lieu scenario needs re-recording

### Fixed
- accounts : "Rester connecté-e" holds on every device, where logging in anywhere logged the previous device out, and coming back through it updates `last_login` — see [docs/fonctionnalites/comptes.md](docs/fonctionnalites/comptes.md#rester-connecté-e) and [UPGRADE.md](UPGRADE.md)
- events : a username that is an email address no longer signs an announcement — see [docs/fonctionnalites/vie-privee.md](docs/fonctionnalites/vie-privee.md#signature-des-annonces)
- docker : the dev environment answers again on localhost:7777, and a one-shot `npm` service fills `web/libs/` — see [docs/developpement/docker.md](docs/developpement/docker.md)
- home : closing an announcement no longer hides the next ones
- event edit : "Cette catégorie n'est pas valable" is finally shown, where a rejected category blocked the save without saying why
- lieu edit : a lieu in Oulens-sur-Lucens is no longer filed under the Geneva region, modifying a fiche no longer makes the editor its author, an unknown `idL` answers 404 — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md#localité-quartier-et-région)
- lieu edit, organisateur edit : replacing a logo or a photo by an image of the same format no longer empties it, and an unknown `?action=` answers 400 instead of 500 — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md#logo-et-photo)
- salle edit : refusals answer 400, 403 or 404 like the fiche forms, and the lieu of a salle, which saving never wrote, is read-only on edit — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md#salles-dun-lieu)
- lieu text edit : a refused INSERT no longer announces a success, and an unknown lieu or text answers 404 — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md#un-texte-par-personne-et-par-lieu)

### Security
- users : a password derived from a word of the site or its region is refused — `Servette1890!`, `p@quis2024` — see [docs/fonctionnalites/comptes.md](docs/fonctionnalites/comptes.md#mot-de-passe)
- password reset : the token comes from `random_bytes(32)`, where a thousand guesses were enough to take over an account whose address was known — see [docs/fonctionnalites/comptes.md](docs/fonctionnalites/comptes.md#réinitialisation)
- forms : a submission carrying no CSRF token is refused even when the session holds none yet
- events : deleting and unpublishing an event require POST and the CSRF token — see [docs/fonctionnalites/evenements.md](docs/fonctionnalites/evenements.md#supprimer-dépublier)
- lieu edit, lieu text edit : the lieu written is the one the url names, whose permission was checked, and no longer one named by a form field #117 ; the fields reserved to editors are read back from the database — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md#qui-peut-modifier-1)
- lieu, organisateur : the people attached to a fiche, with their email, are listed to admins only
- event page, lieu edit, user edit : a proposed event's title and the posted values quoted in an error message are escaped
- admin events : the redirect after a bulk action names `/admin/events.php` instead of echoing `$_SERVER['PHP_SELF']`, reported by Snyk
- headers : `Referrer-Policy` becomes `strict-origin-when-cross-origin`, and the CSP opens the Known Agents and GlitchTip hosts only when their flag is on — see [docs/fonctionnalites/vie-privee.md](docs/fonctionnalites/vie-privee.md#tiers)

## [3.12.0] - 2026-09-05

Upgrade steps (redirects, side effects) : [UPGRADE.md](UPGRADE.md).
Feature documentation : [docs/](docs/).

### Added
- events : the calendar export leaves the home and the event page for every listing — search results, lieu and organisateur pages #150 (PR #173) ; shown to every visitor, on future events only
- agenda : on the day's own listing, each event card says where it stands against the moment the page was loaded #51 — a countdown, the share elapsed, `terminé` ; off by default behind `EVENT_TIME_STATUS_ENABLED` — see [docs/fonctionnalites/agenda.md](docs/fonctionnalites/agenda.md)
- event edit, admin events : the flyer and image fields accept a PDF, first page only, converted to WebP ; off by default behind `PDF_CONVERSION_ENABLED` — see the [README](README.md#accepter-les-pdf-dans-les-champs-image)
- config : feature flags gain a third state through `Ladecadanse\FeatureFlag` — `false`, `'preview'` (administrators only), `true` — to try a substantial feature on the live site before opening it to everyone
- lieux, organisateurs : both listings get twelve columns counting the events added month by month, visible from AUTHOR up #178 — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md)
- admin events, user profile : an "Image" column opens the event tables, just before the title — see [docs/fonctionnalites/admin-evenements.md](docs/fonctionnalites/admin-evenements.md)
- events, home : the wide layout of the event page is served to every visitor, and below 800px the partners and the latest added events line up with the gutter `<main>` already keeps — see [docs/fonctionnalites/interface.md](docs/fonctionnalites/interface.md)
- local development : `composer prod-copy` builds an anonymised local copy of the production database — the last N events added and their whole referential closure, images included, fetched over SSH — see [docs/exploitation/prod-copy.md](docs/exploitation/prod-copy.md)
- tests : new unit suites for `PasswordPolicy`, for the lieu and organisateur options and for the 301 of every moved page ; the `site` suite covers the register form, the logout, the monthly counters, the admin events screen and the three edit forms

### Changed
- pages moved, each with a 301 : register, password reset and logout join `user/` (#121, #123), `organisateur-edit.php` becomes `organisateur/edit.php` #115 and `admin/gererEvenements.php` becomes `admin/events.php` #125 — each request is processed before the first byte of HTML, `OrganisateurEdition` moves to PDO and the admin listing to `EvenementCollection` — see [UPGRADE.md](UPGRADE.md)
- organisateur edit : who may edit a fiche is asked once, in `Authorization::isPersonneAllowedToEditOrganisateur()`, and field lengths live in `Organisateur::FIELDS` ; a refusal answers 403, a request naming no organisateur 400, an unknown fiche 404 — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md)
- users : the password rules move to the shared `PasswordPolicy`, which the three forms setting a password each copied, and the rejected list goes from 22 to 19 999 entries — see [docs/fonctionnalites/comptes.md](docs/fonctionnalites/comptes.md)
- admin events : filters, sort and rows-per-page are remembered in the session as in `admin/users.php`, two filters are added — lieu name, author — and the bulk form folds into three `<details>` what bulk editing does not use — see [docs/fonctionnalites/admin-evenements.md](docs/fonctionnalites/admin-evenements.md)
- events, lieux, organisateurs : the image-field lifecycle — naming, replacement, deletion, thumbnail — is shared through `HandlesImageUploads`, the four flyer/image blocks become one partial, and the selects, the lieu resolution and the hh:mm conversion move to the domain classes
- edition : TinyMCE speaks French and strips from pasted content the styles, classes and wrapper tags the server discards anyway ; the sanitizer applied to texts written outside the site becomes `UserHtmlSanitizer`, where two pages each carried the same configuration
- events : on the event page and the ics export, `idE` is validated before bootstrap — answering 400 no longer opens two MySQL connections, starts the session and mounts the log handlers, and bots produce these urls in bulk
- librairies : the dead `Collection` hierarchy is removed #216 — a proto-repository never adopted, whose public API had no caller ; `Evenement` no longer extends `Element`
- ui : the legacy 2000's PNG icons (famfamfam Silk) give way to Font Awesome, `web/interface/icons/` dropping from 1469 files to 4 #151 ; under 450px the event description wraps around the illustrations column, the event form takes the full width and the day navigation shows text rather than the date — see [docs/fonctionnalites/interface.md](docs/fonctionnalites/interface.md)
- resources : the mail bodies move to `resources/templates/`, the sql scripts to `resources/database/`, where a README inventories every one of them ; `ladecadanse.sql` is the current schema again, having fallen four versions behind — see [resources/database/README.md](resources/database/README.md)
- contact : drop the "nom" and "affiliation" fields, which served nothing
- deployment : `.htaccess` and `.user.ini` are composed from fragments by `composer config:build` and sent with the code, where they used to be edited by hand on the server — see [docs/exploitation/config-serveur.md](docs/exploitation/config-serveur.md)
- analyzers, docker : the Rector configuration pointed at a test file moved long ago, so `composer rector:dry-run` runs in ~25 s instead of exceeding the 300 s timeout ; the dev web image ships Composer, 2.8 instead of 2.7 — see the [README](README.md#composer)

### Fixed
- users : clicking "Sortir" had no effect for anyone who had ticked "Rester connecté-e" — the cookie was cleared by a `setcookie()` whose `path` was omitted, so the deletion aimed at `/user` once the page moved there ; a reset request for a deactivated account led to a form that could not be submitted #123, and a link cut by a mail client threw a 500 — see [docs/fonctionnalites/comptes.md](docs/fonctionnalites/comptes.md)
- lieux, organisateurs, search, admin : a malformed `page` url parameter threw an uncaught exception — bots follow urls where the `&region` of `?page=3&region=vd` has been read as the `&reg` html entity ; the 8 paginating pages go through `QueryParamValidator::pageFromQuery()`
- events, lieux, organisateurs : a flyer, logo or photo is named after the identifier the database actually assigned, not after `MAX(id) + 1` read before the INSERT, its extension follows the file's real format, and each copy of an event takes its flyer from the original — see [docs/fonctionnalites/evenements.md](docs/fonctionnalites/evenements.md)
- organisateur edit : modifying a fiche no longer makes the editor its author, nor republishes a dépubliée one behind an actor's back ; the duplicate-name check finally runs, and the status radios are the organisateur's own and not the *lieu*'s — see [docs/fonctionnalites/lieux-organisateurs.md](docs/fonctionnalites/lieux-organisateurs.md)
- lieux : the localité filter no longer takes the whole listing down when the `localite` table holds a canton the configuration does not name — `lieu/lieux.php` answered a fatal `Undefined array key ""`
- admin events : a bulk replace no longer wipes the organisateurs of the selected events #125 — the DELETE ran after every successful UPDATE, against the page's own promise that only non-empty fields overwrite — see [docs/fonctionnalites/admin-evenements.md](docs/fonctionnalites/admin-evenements.md)
- admin events : an event without a localité is listed again, the `JOIN localite` being an inner join ; the bulk form carries a CSRF token although it deletes, validates its number of rows against a list, no longer re-reads the schedules from `$_POST` inside the loop, and no longer confuses the image to delete with the flyer
- admin, admin events : the "par" column reads `anonyme` for an event submitted without an account, where both listings rendered a link to `/user/dashboard.php?idP=0` with neither label nor tooltip
- event edit : a PDF pasted into "ou coller une URL" is converted like one uploaded through the file field — this path renders server-side with Imagick — see the [README](README.md#accepter-les-pdf-dans-les-champs-image)
- server config : the yearly redirect of event images covers `.webp`, never listed alongside jpg, png and gif — a webp flyer moved by the January archiving answered 404 — see [docs/fonctionnalites/evenements.md](docs/fonctionnalites/evenements.md)
- forms : a form redisplayed after a validation error keeps what was posted — deselecting an organisateur sticks and the "Supprimer" checkbox of the image gets re-checked, the hidden `formulaire=ok` witness now deciding alone ; the clear button of a search field empties that field alone, and the × of a Select2 field deselects without unrolling the dropdown
- ui : the footer menu lit more than the current link, `$ici` arriving already filled from the header ; on mobile the action bar of an event scattered its labels across lines, the actions menu of a lieu was hidden, and the icons of the message banners were misplaced — see [docs/fonctionnalites/interface.md](docs/fonctionnalites/interface.md)
- assets : the stylesheet of the page was loaded before the extra ones, which it could therefore not override ; `Sentry.init()` threw a `ReferenceError` for visitors running an ad blocker, uBlock Origin returning the CDN bundle empty
- events send, lieux edit : sharing an event whose lieu was deleted logged a warning, the fallback of `Evenement::getLieu()` missing its `determinant` key ; saving a lieu as ACTOR or MEMBER logged another, `image_galerie` being declared a file field though its input starts at AUTHOR
- search : the actions column no longer reserves its 80px for a visitor who is not logged in, where it holds the calendar export alone

### Security
- organisateur edit : an organiser may no longer modify another organiser's fiche #115 — the check let through any account of level ACTOR, so every one of them could edit all 500 fiches ; the file already on the fiche and the accepted statuts are read from the database, not from the form — see [UPGRADE.md](UPGRADE.md)
- users : logging out was a GET, so any link prefetch (browser, antivirus, mail scanner) or any third-party site could close a member's session ; `user/logout.php` accepts POST only, protected by a token valid for the whole session — see [docs/fonctionnalites/comptes.md](docs/fonctionnalites/comptes.md)
- events edit, admin : six queries concatenated values coming from `$_POST` without cast nor quotes, four of them written `WHERE id=" . $connector->sanitize(...)` where the escaping is inert — outside quotes, only the `(int)` cast protects in a numeric context
- db : the password of the `DbConnector` constructor is marked `#[\SensitiveParameter]`, which keeps it out of the stack traces

## [3.11.0] - 2026-08-18

Upgrade steps (database, `app/env.php`, side effects) : [UPGRADE.md](UPGRADE.md).
Feature documentation : [docs/](docs/).

### Added
- events : a past event becomes a read-only archive — no edit form and no deletion, so it can no longer be recycled into a new one ; Copier and Dépublier stay available and editors keep full access — see [docs/fonctionnalites/evenements.md](docs/fonctionnalites/evenements.md)
- users, events edit : personal default values for adding an event (category, start and end time, lieu, organisateur(s), price), set in the profile and applied at creation only ; stored in the new `personne.settings` column — see [docs/fonctionnalites/evenements.md](docs/fonctionnalites/evenements.md)
- events : admins can notify the event author by email of the changes made, picking pre-written motifs and/or writing a free-text message #149
- events : the ajax "Dépublier" button, so far limited to the home, lieu and organisateur listings, is now also on the event page, the user profile, gererEvenements and the search results (SUPERADMIN only)
- events edit : the flyer and the photo can be added by pasting an image URL, now open to every logged-in user (was admins only), not on the public "Proposer un événement" form
- events edit : confirm before leaving the form with unsaved changes
- lieux edit : optional latitude/longitude fields, so the map coordinates can be set from the site instead of directly in the database (a map picker will come later) ; stored as `DECIMAL(10,7)` instead of `FLOAT(10,6)`
- search : the results page keeps the query in the header field and offers a "Copier" button on each result ; on mobile the search field stays open on that page
- home : time-based separators in the events list #105 (PR #133) (thanks to @lambeletjp)
- ui : keyboard shortcuts for the most common actions #112 — pages, edition, flyer, copy, day navigation, pagination, `/` to focus a filter field, `j`/`k` to walk listings and events one by one — see [README](README.md#raccourcis-clavier)
- ui : "mouseless" mode to learn those shortcuts, for ADMIN and SUPERADMIN only — `?mouseless=1` neutralises the mouse on the elements a shortcut can reach and badges each one with its key — see [README](README.md#raccourcis-clavier)
- mailing : optional copy to the admin of the messages sent to users, for short monitoring periods, off by default (see `app/env_model.php`)
- bots : internal monitoring of automated traffic, with an admin dashboard, off by default — see [docs/exploitation/bots.md](docs/exploitation/bots.md)
- don : add Postfinance and Twint payment methods, add Bernex to "Soutiens"
- tests : new Codeception `site` suite (PhpBrowser) covering the author notification, permissions, statuses, the bots dashboard, the rss feeds and the collapsible texts ; set `LADECADANSE_SITE_URL` in `tests/.env`
- tests : Vitest setup and first JS unit tests (`npm test`)

### Changed
- rss : feeds are cached 900 s and answer `304` through `ETag`/`Last-Modified`, the `400`/`410` status contract is settled before bootstrap without session nor database, and the `<style>` block is dropped from item descriptions — see [docs/fonctionnalites/rss.md](docs/fonctionnalites/rss.md)
- lieux, organisateurs : long descriptions and presentations are rendered already folded by the server instead of being collapsed by read-smore after the render, so they no longer flash at full length and stay readable without JS ; the read-smore CDN script is dropped, whose failure used to break `main.js`
- assets : a missing file is now reported as a warning in `var/logs/activity.log` instead of the PHP error log, which it was filling one line per page view
- admin : in gererEvenements, the events list gets a fixed height (70vh) with its own scrollbar and sticky column headers ; checkboxes column moved first
- events edit : the "E-mail à l'auteur" fieldset previews the message that will be sent, built by `AuteurNotifier` so it cannot drift from the actual mail
- don : disable the wemakeit widget (unavailable from July 31) and replace the "Autres moyens possibles" line with an intro paragraph
- monitoring : for GlitchTip upgrade the Sentry browser SDK from 9.14 to 10.69, pin the CDN bundle with an SRI `integrity` hash and drop `tracesSampleRate`, inert on the errors-only bundle
- analyzers : finalise the Psalm configuration and fix the PHPStan config gaps, both baselines regenerated ; add the `composer psalm:taint` script
- build : declare the required Node version via `engines`, name the npm package, document `npm install` and `npm test`
- deps-dev : update phpmailer, phpstan, rector, rector/jack, select2, vlucas/phpdotenv, phan, psalm, spaze/phpstan-disallowed-calls
- docs : add AGENTS.md as the single source of project guidance for coding agents, CLAUDE.md now points to it
- docs : move the upgrade steps to UPGRADE.md and the feature details to `docs/`, so this changelog stays scannable

### Fixed
- rss : wrong channel `pubDate`, illustrations leaking from one item to the next, missing lieu autodiscovery tag, relative feed URLs — now absolute through the new `SITE_CANONICAL_URL` — and a warning on a call without `type` — see [docs/fonctionnalites/rss.md](docs/fonctionnalites/rss.md)
- lieux, organisateurs, events : an unknown id returned an empty 200 or a fatal error instead of the 404 the pages already had ready ; `evenement-edit.php` without `idE` now answers 400
- search, lieux, organisateurs, admin, events : an unexpected value in an optional url parameter threw an uncaught exception or logged a warning instead of falling back on the default ; guards now use the new non-throwing `QueryParamValidator::isAcceptedUrlQueryValue()`
- edition : in TinyMCE texts, links to the site itself lost their `href` (relative URLs rejected by the sanitizer) ; texts saved before this fix must be edited again — see [UPGRADE.md](UPGRADE.md)
- events : a `genre` absent from the configuration crashed the home page and logged warnings in the listings ; it now displays as "divers" through the new `Evenement::genreLabel()`
- events : an event referencing a deleted lieu crashed the pages listing it ; its location now falls back on the free text fields stored in the event
- lieux, organisateurs : "Passés" tab now opens on the most recent past events instead of the oldest ones
- csp : unblock the bots tracker (darkvisitors.com now redirects to knownagents.com), the AssetManager import map (an inline tag missing its nonce) and the GlitchTip DSN host, missing from `connect-src`
- forms : the date field is usable with the keyboard again

### Security
- events edit : stored XSS in the "Organisateur(s)" select2 list, whose renderer interpolated decoded values into an HTML string ; the template is now built as DOM nodes
- deps : bump guzzlehttp/guzzle, guzzlehttp/psr7, symfony/dom-crawler, symfony/html-sanitizer, symfony/yaml to fix 20 known security advisories (cookie handling, CRLF/host-confusion injection, XSS bypass, XXE, ReDoS/DoS)
- deps-dev : bump guzzlehttp/guzzle, squizlabs/php_codesniffer, js-yaml and brace-expansion to fix 3 advisories (CVE-2026-69246, CVE-2026-69245, CVE-2026-67434), all reachable only through the dev tree


## [3.10.0] - 2026-04-26

### Fixed
- users : in register form, wrong field was used to hash password
- auth : restore broken "Remember me" feature #83
- events : in edit form, warn to avoid resubmit without preselected file
- edition : restore Google fonts URL in CSP for TinyMCE
- tests : in Selenium add missing "pause" commands to avoid fails

### Added
- events calendar : when changing month, instead of loading all the page, update only the calendar #104 (thanks to @lambeletjp)
- events : add export to more calendars #57 (thanks to @lambeletjp)
- events edit : move email contact field before event details fieldset #147
- events edit : add handle of flyer/image from url
- images : add handling upload of images format webp #32
- ui : add back-to-top button on long pages #99
- agenda : for small screens, add anchor link to latest events in menu
- auth : allow login with email address #103
- assets : use AssetManager for entity image cache busting (events, lieux, orgas) #109
- tests : Selenium cases for this release

### Changed
- PHP 8.4 compatibility #94
- PHP : update phpunit, rector, phpstan...
- update Symfony, Codeception, phpunit...
- logger : replace custom Logger with Monolog #64
- refactor Utils

### Security
- deps-dev : bump flatted from 3.2.9 to 3.4.2


## [3.9.4] - 2026-03-08

### Security
- authentication : bcrypt password hash handling, auto-migration when user sign in #46
- various html outpouts sanitized
- add Symfony Html Sanitizer to clean rich texts inputs of lieux and organizers
- add sanitizing against sql injections in events, lieux, orgas, users
- prevent path traversal from http or DB input when processing flyers, images, logo... of event, lieux, orgas
- add headers & attachments sanitizations in Mailing
- removed obsolete X-Frame-Options header
- deps-dev : bump minimatch from 3.1.2 to 3.1.5

## [3.9.3] - 2026-02-22

### Fixed
- events : in renderer titreSelonStatutHtml add status check
- events : rss included unpublished events
- footer : add missing link to Participer
- users : in register form don't show error if email is already used

### Added
- faire un don : section "Soutiens" showing logos of supporting orgas
- seo : set Open Graph default url and image, add to lieu & orga

### Changed
- lieux : salle edition form modernized and cleaned #132 (thanks to @lambeletjp)
- lieux : replace Google Maps by Leaflet and Open Street Map #134 (thanks to @Biboba)
- à propos : add TDG article link, update Participer section
- contribuer : add "bénévole", small texts improvements
- faire un don : describe better my work
- edition : upgrade TinyMCE 6 to 7, fix title button (h4 -> h3)
- deps-dev: bump js-yaml from 4.1.0 to 4.1.1
- analyzers : update Phan 5.4 to 6.0
- build : MariaDB requirement from 10.6 to 10.11
- build : update PHPMailer 6 to 7

### Security
- small fixes concerning database, headers, cookies, emails


## [3.9.2] - 2025-11-09

### Fixed
- admin : current page highlight in menu pratique
- texts : for textarea with TinyMCE adjust config to avoid relative paths
- header : less overflows in menu pratique

### Added
- organisateurs : table with navigation, filters
- events : in home publish daily events counter
- admin : dashboard completed with more pertinent data, better layout, refactoring
- lieu : add affiliates users to editors profiles
- mise à jour : new page (for logged in users), a simplified changelog
- participer : new page with start of CONTRIBUTING
- lieux, organisateurs : show month of latest event also when < 6 month away
- in 2 db connection setups add set of sql mode for session
- readme : db config requirement for full text search
- updates : add for this version

### Changed
- organisateurs : pages organisateurs and organisateur moved under organisateur/
- mobile : top menu with 2 links outside
- admin : users page with more useful columns, refactored, store most of browsing params in session
- admin : evenements pages with more useful columns (orgas, events reporting...); refactoring
- semantic : implement widely rel=exernal in replacement of lien_ext class
- tests : adapt Selenium tests to new Organisateurs and admin pages
- users : rm left col in login; add autofocus in 1st fields
- error, contacteznous, error, maintenance pages moved under misc/
- Docker configuration updated

### Removed
- organisateurs right menu
- readme : in db config rm requirement of ALLOW_INVALID_DATES
- nG_log.php

### Security
- add missing auth and 403 response to some pages


## [3.9.1] - 2025-10-11

### Fixed
- pagination : lieu and search pages had wrong items per page because of an error in sql
- organisateurs : in Organisateur page restore link to preselected orga in event form
- admin : restore jquery-checkboxes in gererEvenements
- tests (Selenium) : some regressions after lieux and admin menu redesign

### Added
- organisateur : passed/incoming events menu, with pagination
- organisateur : in event edit form link to Contactez-nous prefills contact form
- events : method to display an event in a html table
- lieux : in index highlight when there is an event today, show to editors latest event date of inactive lieux

### Changed
- organisateur : page refactored, cleaned, modernized
- lieux : in index catégories mv from col to below lieu name
- lieu : in events table, date links to agenda
- home : update Radio Vostok partner logo
- events : mv global to a static var in class
- users : mv global to a static var in class
- tests (Selenium) : update to new Organisateur page; replace some CSS selectors (slow) by xpath

### Removed
- organisateur : heavy db query for events count in menu (that will be replaced in a next version), reduce pages load from 3s to less than 1s


## [3.9.0] - 2025-09-21

### Fixed
- events : resource sql file name (adding index) for v3.8.0
- events : in copy form limit paste to 100 dates to avoid user errors and then overload of ressources
- events : fade out of event after action unpublish was broken
- layout : menu link highlighted when in lieu or organisateur page
- links : add missing class="lien_ext", including Text::linkify
- add php commented short_open_tag = Off in .htaccess.example
- admin : in events form, replacing of images was broken

### Added
- lieux : table with navigation, filters
- lieu : passed/incoming events menu, with pagination
- lieu : texts truncated and Readmore link with read-smore JS lib
- admin : direct pages links in header menu
- home : nb events per day for authors only
- more semantic html
- assets management versioning for custom css and js files
- tests : in search event edit link

### Changed
- events : search refactored with fulltext index (replacing LIKEs & php postprocess), PDO, cleaning, layout, html5...
- events : to ICS format refactored and moved under event/
- events : rss feeds refactored and moved under event/
- events : report and email refactored, merged into send and moved under event/
- events : copy refactored and moved under event/
- events : actions moved under event/
- events : in edit form, field Remarque label more accurate
- events : api with enabled flag and file moved under event/
- lieu : page refactored, cleaned
- lieux : pages lieux and lieu moved under lieu/
- admin : rm obsolete left col, improve admin menu in head
- css : refactor (remove obsolete, useless files)
- build : php lib upgrade

### Removed
- SEO: some "disallows" in robots.txt no longer useful
- useless multi-suppr script
- lieux right menu


## [3.8.0] - 2025-07-20

### Fixed
- users : password reset form

### Added
- home : takeover of agenda features (prev/next navig, sort menu)
- PDO config & connector
- database : composite index on evenement table for perf
- SEO : meta tag noindex, nofollow for some irrelevant events pages
- event : add width for img tags of thumbnail flyer when possible
- search : in mobile focus in input search after click search button
- styles : anti browser cache for some important css files

### Changed
- home : refactoring with n+1 removing, PDO, mv to methods, rm duplications, extended usage of html5
- event : refactoring evenement page with PDO, factorization, extended usage of html5
- donate : move description under the payment methods
- SEO : in robots.txt exclude Scrapy, increase delay for SemrushBot and meta-externalagent, restore exclusion of some annoying URL parameters
- SEO : rm some rules in robots.txt partly in favor of noindex
- refresh .htaccess.example
- security : mv bad pwd list to a file, list refreshed

### Removed
- SEO : useless vars in query string in agenda, menus lieux & orgas
- event : agenda page (replaced by home)


## [3.7.4] - 2025-05-25

### Added
- agenda, SEO : add 404 header if day has no results, nofollow to prev/next links
- calendar, SEO : disable browsing to next months if there is no events in the future
- SEO : in robots.txt exclude some pages, agenda faceted navigation params, thumbnails images and increase Crawl-delay of some bots
- À propos : link to article on GBNews.ch

### Changed
- home: refactoring; categories navigation : rm prev, add label to next
- calendar : refactoring with use of DateTime and remove useless query string parameters

### Security
- admin: sanitize some html display in admin pages

### Removed
- partners : Noctambus (discontinued)


## [3.7.3] - 2025-05-11

### Added
- opengraph: add basic tags in `<head>` + url & flyer for event page
- statistics : add users sessions to Matomo tracking
- bots : tracking for Darkvisitors service
- donation : Wemakeit donate widget

### changed
- build : upgrade Symfony yaml, var-dumper, Codeception, Whoops, phpstan, rector, phpmailer...


## [3.7.2] - 2025-04-27

### Fixed
- errors : 404.php to error.php with try to handle more cases, rm wrong "inclusions"
- users : harmonize password fields size and validation
- tests : on evenement page click Maps link and back navigation button only if presents

### Added
- statistics : Matomo site id constant and tools.ladecadanse.ch in CSP
- tests : Selenium basic for Faire un don page
- forms : options of selects with Select2 can display an additional text

### Changed
- monitoring : for GlitchTip upgrade Sentry version to 9.14

### Security
- secure lieu sql queries in affiliation table

### Removed
- statistics : Google Analytics tracking (#92)


## [3.7.1] - 2025-04-21

### Fixed
- forms : replace Chosen (not working on mobile) by Select2 (#17)
- home : events list display the missing horaire_complement
- home : Debout les braves banner link from darksite to olivedks.ch
- events : disapeared status in event page, more status bkg colors
- events : in lieu page restore "Ajouter un événement à ce lieu"
- lieux : don't display lieu map if lat & lng are empty (0.000000)
- donate : Paypal btn was disabled because of a missing URL in CSP
- forms : disabled text buttons color in Safari Mobile

### Added
- events : in edit form help text for Catégorie, clearer warn if 2 lieux filled
- donate : Liberapay button and link in FUNDING.yml
- contributing : links to "Les prochains développements suggérés"

### Changed
- PHPMailer `smtpauth` option configurable
- monitoring : for GlitchTip add Sentry URL in CSP & upgrade version

### Removed
- events : in edit form menu with copy and delete, radios for price type


## [3.7.0] - 2025-03-23

### Fixed
- donate : Paypal btn was disabled because of a missing URL in CSP

### Added
- region_covered in localite table to soften cantons strict separation (goal : Nyon district in Geneva agenda) to user
- record last_login in personne table
- home : in mobile view, donate button aside Github link
- home : closable info alert for connected users
- FUNDING.yml with paypal.me link
- analyzers baselines

### Changed
- PHP 8.3 compatibility
- donate : text completed with more explanations
- donate : Paypal btn modernized and following new & improved config; extract hosted_button_id
- footer : highlight donate button, remove search form
- Charte éditoriale, À propos : actualisation
- Docker configuration updated

### Removed
- Recaptcha
- donate : (commented) Flattr code

### Security
- add 8G firewall and logger script to record rejected requests
- add some int casts in sqls


## [3.6.2] - 2025-03-07

### Fixed
- Selenium tests : unpublish event (actor), add venue texte (admin), check Profil page (admin)
- events : event page when localite not found; castings for security
- events : in Evenement::getFilePath handle date not in filename

### Changed
- PHP 8.2 compatibility
- var_dump 6 to 7
- Analyzers : Phan config stricter
- dev: browser-sync config clearer


## [3.6.1] - 2025-03-04

### Fixed
- events: in evenement, creation date displayed was missing month
- events: when generating image URL avoid Warning if file doesn't exists

### Changed
- PHP 8.1 compatibility
- refactoring : usage of html converters, Rector's NullToStrictStringFuncCallArgRector application
- replace deprecated usage of FILTER_SANITIZE_STRING
- Codeception phpbrowser and asserts modules 2 to 3
- Analyzers : Psalm 5 to 6
- Analyzers : configurations for php 8.1


## [3.6.0] - 2025-02-28

### Fixed
- features restored (remove from partial edit mode, i.e. blocking edition of entities added before 22.10.2024) : edit events, users, salles, organisateurs, lieux texts
- legacy code cleaned up according to phpstan, rector, psalm and phan analyzes
- add .htaccess.example to .gitignore

### Added
- Selenium tests : forms values auto-generated, edit event test
- Analyzers : Phan, Psalm
- Composer : funding, scripts
- README : analyzers usage

### Changed
- events : in agenda add for robots noindex, nofollow in pages above 1 year in the future and with no events
- PHP 8.0 compatibility
- upgrade docker files for latest version
- Codeception 4 to 5
- Analyzers : Rector 0.* to 2, phpstan 1 to 2
- Analyzers : Rector, phpstan configurations for php 8.0

### Security
- headers: add Permissions-Policy


## [3.5.5] - 2025-02-14

### Fixed
- features restored (remove from partial edit mode) and more detailed logging : password reset, user edit
- deployment : git-ftp exclusion list
- HTML errors in home, contact, header
- SEO: complete robots.txt to ignore irrelevant pages
- docs : replace old home URL by ladecadanse.ch in README, CONTRIBUTING
- docs : homepage example image URL in README

### Added
- Selenium tests : some forms values auto-generated, unpublish event action test
- Apache configuration example for local env

### Security
- CSP completed (more precise and restrictive) and inline scripts in html adapted accordingly (externalizations, *nonce* implementation)
- add Referrer policy
- all cookies sent with "samesite"
- completed missing sanitization of values displayed in HTML
- removed bad usage of PHP_SELF
- add token verif to public forms to avoid multi-submits
- add session id regeneration on login and logout
- various vulnerabilities fixed in login, agenda, search


## [3.5.4] - 2025-01-22

### Fixed
- events : increase "horaire_complement", "ref", "prelocations" fields lengths which were a little too tight based on usage

### Added
- events : split images in "evenements" dir by year to ease the load of the huge amount of files
- events : in edit form, title field, warn if user pastes text too large; it happens often and results in odd titles

### Changed
- events : remove the "new" icon in the 2 infos about Noctambus which were put 1 year ago
- upgrades : PHPMailer, PHP dotenv, Whoops 2.16, PHPStan 1.12, PHP_Codesniffer 3.10, Magnific-Popup 1.1 to 1.2, Zebra Datepicker 2.2

### Security
- Utils::urlQueryArrayToString() now sanitize its output; revealed by https://www.openbugbounty.org/reports/955861/
- headers: replace outdated configs, add CSP
- admin : add sanitize of new user affiliation
- add secure, httponly and mostly samesite to cookies sent
- security guidelines in SECURITY.md


## [3.5.3] - 2024-11-10

### Fixed

- deploy : exclusions and inclusions in git-ftp-ignore
- js : main.js freshness, obsolete function calls
- mailing : in toAdmin() replace "from" by a "replyto" in order to allow sending with SMTP auth

### Added

- edition : add partial edit mode a limited edition on current db version to avoid conflicts with an other DB version
- docs : CONTRIBUTING.md
- GitHub issue templates (bug report, feat request)
- dev : Browsersync config file

### Changed

- docs : mention modernization project in README.md
- docs : clearer app/config.php
- remove obsolete attribute 'version' in docker-compose.yml
- build : mention licence in composer.json


## [3.5.2] - 2024-02-25

### Fixed

- menus : pratique links 404
- session : back to default config
- library : order of parameters in 2 functions
- forms : rectify some calls to css files
- style : avoid page's css broken link
- forms : rm calls to nonexistent validerEmail()

### Added

- maintenance page
- Glitchtip error tracker

### Changed

- contact : replace old email obfuscation method
- refactor js : reorganize by scope, use modules
- upgrade TinyMCE from 5 to 6

### Removed

- liens page : obsolete links


## [3.5.1] - 2023-11-26

### Fixed

- events : queries to fix horaires val of copied rows and some other
- events : a typo was breaking the sending process in send by email

### Added

- Noctambus : add banner in home and explanation of partnership (and also for EPIC magazine) in user registration and add event
- api : nb of items returned in logging of each request
- license (AGPL) file

### Changed

- timezone definition moved to config.php to improve portability
- update PHPMailer, whoops, phpdotenv, phpstan, var-dumper...
- update jQuery from 3.7.0 to 3.7.1
- update Zebra datepicker to v2.0
- php analyzers configs, plugins

### Removed

- jQuery Migrate

### Security

- replace apparently [unsafe shiftcheckbox jQuery plugin](https://github.com/agilare/ladecadanse/security/code-scanning/1) by [checkboxes.js](http://rmariuzzo.github.io/checkboxes.js)


## [3.5.0] - 2023-06-26

### Fixed

- users - edit : "avec affiliation" value must be sent in submit, rm conditions
- events
  - in edit and copy form config of datepicker to allow adding event for today event after 0h
  - copy of an event had horaire_fin *before* horaire_deb if original horaire_fin was after midnight; horaires of event copied were in the wrong day (the same day as dateEvenement) if horaires of original were after midnight

### Added

- events : API to get night events "fêtes" of a day
- tests : setup Codeception and basic tests of API
- Symfony VarDumper component

### Changed

- events form presentation improvements
    - increase width of some fields
    - put back horaire under date
    - complete link for tooltip by a more visible help button
    - clearer lieu manual fields
- forms : increase container width for lieu, organisateur, contact...
- tests : documentation revised, completed (readme, strategy, map)
- update jQuery from 3.6.4 to 3.7.0


## [3.4.5] - 2023-05-18

### Fixed

- users - password reset : in db table rm unique of idPersonne to avoid crash
- users - edit : affiliation text wasn't saved, display "avec affiliation" field only if pertinent
- add ini_set session.gc_probability to enable auto clean of old session in Debian
- UX : added missing icon ext links
- in small screens events lists right overflow

### Added

- tests : added assertions, for most important cases in Selenium suites
- Doc link in menu 1 for admin users

### Changed

- php libraries : whoops 2.15, phpmailer 6.8, phpstan


## [3.4.4] - 2023-04-16

### Fixed

- evenement : crash if lieu not found
- lieu : galerie image upload
- tests : some fixes in Selenium suites

### Added

- tests : in documentation, readme and strategy revised, completed

### Removed

- à propos : inactive in staff

### Security

- update [jquery link "latest"](https://cdn.jsdelivr.net/jquery/latest/jquery.min.js) (actually frozen at 3.2.1) to latest 3.6.4


## [3.4.3] - 2023-03-22

### Fixed

- home : mobile left col was unusable
- evenement : unpublish auth, in edit ref and prelocations length validation, calendar past days color
- lieux : header; in home, latest added only actives, logo size in mobile
- readme : create admin sql

### Added

- basic end-to-end tests suites for Selenium IDE

### Changed

- TESTS.md v1.1
- in home, agenda links iCal, report more visible


## [3.4.2] - 2023-03-12

### Fixed

- evenement
    - in calendar, event's date (instead of today)
    - handle if img not found

### Added

- TESTS.md v1

### Changed

- events : in edit form, larger width and inputs, more help texts for better data entered
- darken `a:visited`


## [3.4.1] - 2023-03-03

### Fixed

- agenda : event categories title weren't displayed in the list
- user levels usage
- date functions to avoid notices

### Added

- in calendar, past days half transparent
- evenement : `<time>` on event date

### Security

- restored honeypot in evenement-report


## [3.4.0] - 2023-02-27

### Fixed

- events : copy

### Added

- `UserLevel` class introduced (replaces useless table `groupes`)
- [Whoops](https://github.com/filp/whoops) error handler

### Changed

- users : level 12 (member) disabled
- sessions saved in `var/sessions`
- config for events files from images/ to web/uploads/evenements (and gitignore)
- refactor
    - data files to new dir `resources`
    - classes in `libraries` : cleaning, typehints
    - `dates.php` more generic as `utils_functions.php` and moved in `sanitizeForHtml()`
    - agenda.php to evenement-agenda.php, event to evenement-actions
    - _footer.php externalize js
    - _header.php mv script jquery to footer

### Removed

- useless fields of user (ip, session, nom, prenom, adresse, telephone, URL, notification_commentaires, remarque), personne_organisateur (role), evenement (URL1, URL2), lieu (horaire_evenement, entree, telephone, email, acces_tpg, plan, actif), organisateur (telephone)
- users : level 10
- comments (completely)
- favorites (completely)
- enlightn/security-checker

## [3.3.0] - 2023-02-19

### Fixed

- search : mots-vides.txt in utf-8

### Changed

- lieux home like organizers
- Matomo tracking code modernized and for tools.ladecadanse.ch/matomo
- refactor
    -  bootstrap, config
        - purge, rename global url, rep vars
        - class to manage region user choice
        - env : replace remaining env var by const, document
    - table temp -> user_reset_requests
    - url queries for calendar simplified
    - misc

### Removed

- cache
- breves
- favorites
- adding comments
- lieux : document upload
- app : index.html, utf8-to-utf8mb4
- events : tiny flyers, document upload
- header files (home latest's, lieu, organisateur)
- rss : even comments, lieux descriptions

### Security
- rm display of mysql errors

## [3.2.6] - 2023-02-05

### Fixed

- misc in agenda, users, contact
- gitignore

### Added

- setup [PHPMailer](https://github.com/PHPMailer/PHPMailer) (replaces PEAR Mail)
- Docker compose recipe
- analyzers setup : PHPCompatibility, phpstan, security checker
- git-ftp setup
- home : Debout les braves banner
- propose event : intro clarifications
- event form : clarifications for ask organisation registration
- changelog
- TESTS.md
- editorconfig

### Changed

- composer : complete needed PHP extensions
- php errors and timezone config externalized
- readme - partially rewritten, completed
- Zebra datepicker 1.9.19
- logs dir

### Removed

- PEAR Mail
- php obsolete functions

### Security
- rm master key

## [3.2.5] - 2023-01-12

### Fixed

- mailing with Message-ID in header (problem with Gmail rejection #58 )
- organisateurs : access to "lz" menu #55
- password reset avoid URL token rejected

### Changed

- better names of files
- better organisation
- moved most of the functions into classes
- namespaces and autolading
- `env_model.php` (ex `params_model.php`) completed
- cleaning of useless code
- clearer README
- php 7.4

## [3.2.4] - 2021-12-27

### Fixed

- remove event text styling feature to avoid layout break
-  query parameters handling
- better naming of dirs to ignore by git

### Changed

- remove old unused jquery, chosen dependencies js files


## [3.2.3] - 2021-11-21

### Fixed

- propose event : clarifications
- event form : clarifications for ask organisation registration

## [3.2.2] - 2021-11-21

### Added

- js alert in forms if user selects a file to upload > 2 Mb
- "prochains événements" in home page title

## [3.2.1] - 2019-12-21

### Added

- compat with db utf8mb4 encoding

### Fixed

- misc

### Changed

- updates of libs

## [3.2] - 2019-06-23

### Added

- better experience for visitors, contributors and admins

### Fixed

- fixes and improvements of old v3 issues

Details in issues of Milestone for v3.2 : https://github.com/agilare/ladecadanse/milestone/1?closed=1
