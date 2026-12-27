<?php
/**
 *  included at the beginning of each page
 */

require_once __DIR__ . '/env.php';

require __DIR__ . '/../vendor/autoload.php';

use Ladecadanse\Evenement;
use Ladecadanse\Lieu;
use Ladecadanse\Organisateur;
use Ladecadanse\Security\Authenticator;
use Ladecadanse\Security\Authorization;
use Ladecadanse\Security\AuthorizationRepository;
use Ladecadanse\Security\RememberTokens;
use Ladecadanse\UserRepository;
use Ladecadanse\Utils\DbConnector;
use Ladecadanse\Utils\DbConnectorPdo;
use Monolog\Logger;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Formatter\LineFormatter;
use Ladecadanse\RegionConfig;
use Ladecadanse\TemplateEngine;
use Ladecadanse\Translator;
use Whoops\Handler\PrettyPageHandler;
use Ladecadanse\Utils\AssetManager;

require_once __DIR__ . '/config.php';

date_default_timezone_set(DATE_DEFAULT_TIMEZONE);

if (ENV === 'dev') {
    $whoops = new \Whoops\Run;
    $whoopsHandler = new PrettyPageHandler();
    $whoopsHandler->setEditor('netbeans');
    $whoops->pushHandler($whoopsHandler);
    $whoops->register();
}

//define("bOf", 42, true);
//$bof = (real) 45;
//$a = mktime();
// FIXME: seems to not work on current depl server (darksite.ch)
// session_save_path(__ROOT__ . "/var/sessions");
// ini_set('session.gc_probability', 1); // to enable auto clean of old session in Debian https://www.php.net/manual/en/function.session-save-path.php#98106

// Enable cookie_secure only when using HTTPS to allow docker config without SSL enable
$isHttps =
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
    (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on');

// use_strict_mode : un identifiant de session inconnu du serveur est refusé et
// remplacé, ce qui ferme la fixation de session. Posé ici plutôt que dans
// .user.ini pour valoir aussi sous mod_php, en développement.
session_start([
    'use_strict_mode' => true,
    'cookie_secure'   => $isHttps,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
]);



$regionConfig = new RegionConfig($glo_regions);
$regionConfig->setPersistentRegion($_COOKIE, $_GET);
[$url_query_region, $url_query_region_et, $url_query_region_1er] = $regionConfig->getAppVars();

$_SESSION['user_prefs_agenda_order'] = $_SESSION['user_prefs_agenda_order'] ?? 'dateAjout';
if (!empty($_COOKIE['ladecadanse_tri_agenda']) && in_array($_COOKIE['ladecadanse_tri_agenda'], $tab_tri_agenda, true))
{
    $_SESSION['user_prefs_agenda_order'] = $_COOKIE['ladecadanse_tri_agenda'];
}
// filtre de genre de l'agenda, 'tous' = aucun filtre
$_SESSION['user_prefs_agenda_genre'] ??= 'tous';
// tri des événements passés sur les fiches lieu et organisateur, partagé par les deux pages
$_SESSION['user_prefs_past_events_order'] ??= 'asc';

$logFormatter = new LineFormatter(null, 'Y-m-d H:i:sP');

/*
 * Rotation mensuelle, 14 fichiers conservés — quatorze mois, contre trente-six
 * auparavant. Ces journaux portent des noms d'utilisateur (les adresses, elles, n'y
 * entrent plus qu'en domaine, voir Utils\LogSafe), et rien ne les efface quand un compte
 * est anonymisé : leur durée est la fenêtre pendant laquelle un effacement reste
 * incomplet. Quatorze mois laissent une année pleine de diagnostic et referment cette
 * fenêtre dans l'année.
 */
$activityHandler = new RotatingFileHandler(
    __DIR__ . '/../var/logs/activity.log',
    14,
    \Monolog\Level::Debug,
    true,
    null,
    false,
    'Y-m'
);
$activityHandler->setFormatter($logFormatter);
$logger = new Logger('activity');
$logger->pushHandler($activityHandler);

$apiHandler = new RotatingFileHandler(
    __DIR__ . '/../var/logs/api.log',
    14,
    \Monolog\Level::Debug,
    true,
    null,
    false,
    'Y-m'
);
$apiHandler->setFormatter($logFormatter);
$loggerApi = new Logger('api');
$loggerApi->pushHandler($apiHandler);

// Base injoignable → 503 + Retry-After au lieu d'un 500. Les cinq familles
// relevées dans le journal PHP du 15.08 au 12.09.2026 (2 709 échecs, dont deux
// pannes de 65 et 95 minutes chez l'hébergeur). Se limiter à « Too many
// connections » laisserait passer en 500 les 479 échecs DNS du 04.09 et les
// 73 « Connection refused » du 11.09. Un 500 dit « le code est cassé », un 503
// dit « reviens dans un instant » — ce que Google comprend sans désindexer.
const DB_UNAVAILABLE_MESSAGES = [
    'Too many connections',        // 1040 — serveur saturé
    'max_user_connections',        // 1203 (quota global) ou 1226 (quota du compte) — notre quota
    'Connection refused',          // serveur MySQL arrêté
    'getaddrinfo',                 // panne DNS sur le nom de l'hôte MySQL
    'MySQL server has gone away',  // 2006
];

// Gestionnaire global plutôt qu'un try/catch autour des deux connexions : les
// deux connecteurs se connectent ici, mais une coupure peut aussi survenir à la
// première requête, n'importe où dans le code. Toute autre exception est
// rendue au gestionnaire précédent (Whoops en dev) ou relancée telle quelle,
// donc rien ne change pour elle. La page est servie par readfile, sans
// ErrorDocument ni aucun code applicatif : si la base est à terre, tout appel
// PHP supplémentaire risque de relancer l'exception (boucle constatée le 12.09.2026
// avec misc/error.php, cf. htaccess/00-core.conf).
$previousExceptionHandler = null;
$previousExceptionHandler = set_exception_handler(function (Throwable $e) use ($logger, &$previousExceptionHandler): void {
    $message = $e->getMessage();
    $dbUnavailable = array_any(DB_UNAVAILABLE_MESSAGES, fn (string $needle): bool => str_contains($message, $needle));

    // headers_sent() : la coupure a eu lieu en cours de page, le 503 ne peut plus
    // partir ; on garde alors le comportement actuel plutôt qu'un 200 mensonger
    if (!$dbUnavailable || headers_sent()) {
        if ($previousExceptionHandler !== null) {
            ($previousExceptionHandler)($e);
            return;
        }
        throw $e;
    }

    $logger->error('Database unavailable: ' . $message, ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
    http_response_code(503);
    header('Retry-After: 120');
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/../pages/misc/unavailable.html');
    exit;
});

$connector = new DbConnector(DB_HOST, DB_NAME, DB_USERNAME, DB_PASSWORD);
$connectorPdo = DbConnectorPdo::getInstance();

$authorization = new Authorization(new AuthorizationRepository($connectorPdo->getPDO()));

$authenticator = new Authenticator(
    new UserRepository($connectorPdo->getPDO()),
    new RememberTokens($connectorPdo->getPDO()),
    $logger
);
$authenticator->restoreUserContext();

// Refus d'un visiteur anonyme, par une page statique, avant tout rendu et avant l'enregistrement
// des tâches de fin de requête (track() compris) : 403 pour une IP passée par le piège à scrapers
// il y a moins de BotMonitor::BLOCK_DAYS jours, 429 pour une IP qui a déjà eu
// RATE_LIMIT_PAGES pages dans la fenêtre de comptage. Après restoreUserContext() : une
// session vérifiée n'est jamais refusée (adresses partagées). L'API, authentifiée, et le piège,
// qui doit pouvoir être pris, échappent au débit.
$refusalTrapped = defined('HONEYPOT_BLOCKING_ENABLED') && HONEYPOT_BLOCKING_ENABLED;
$refusalRate = defined('RATE_LIMIT_ENABLED') && RATE_LIMIT_ENABLED
    && !in_array($page_url, ['event/api.php', 'annuaire-membres.php'], true);
if (($refusalTrapped || $refusalRate) && empty($_SESSION['logged'])) {
    [$verdict, $retryAfter] = (new \Ladecadanse\BotMonitor($connectorPdo->getPDO(), $logger))->verdict(
        $refusalTrapped,
        $refusalRate,
        defined('RATE_LIMIT_PAGES') ? (int) RATE_LIMIT_PAGES : \Ladecadanse\BotMonitor::RATE_LIMIT
    );
    if ($verdict !== \Ladecadanse\BotMonitor::VERDICT_SERVE) {
        if ($verdict === \Ladecadanse\BotMonitor::VERDICT_THROTTLED) {
            http_response_code(429);
            header('Retry-After: ' . $retryAfter);
            $refusalPage = 'too-many-requests.html';
        } else {
            http_response_code(403);
            $refusalPage = 'forbidden.html';
        }
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        readfile(__DIR__ . '/../pages/misc/' . $refusalPage);
        exit;
    }
}
unset($refusalTrapped, $refusalRate, $verdict, $retryAfter);

$tplEngine = new TemplateEngine(__DIR__ . "/../resources/templates/");

$translator = new Translator(__DIR__ . '/../resources/messages.yml');

$site_scheme = (isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] === "on") ? "https://" : "http://";
$site_full_url = $site_scheme . $_SERVER["SERVER_NAME"] . "/";

Evenement::$systemDirPath = $rep_images_even;
Evenement::$urlDirPath = $url_uploads_events;
Lieu::$systemDirPath = $rep_uploads_lieux;
Lieu::$urlDirPath = $url_uploads_lieux;
Organisateur::$systemDirPath = $rep_uploads_organisateurs;
Organisateur::$urlDirPath = $url_uploads_organisateurs;

//$nom_page = basename((string) $_SERVER["SCRIPT_FILENAME"], '.php');
$pathinfo = pathinfo($_SERVER['SCRIPT_NAME']);
//dump($pathinfo);
//( strlen($pathinfo['dirname']) > 1 ? $pathinfo['dirname'] . '/' : "/")
// Les pages vivent sous pages/ mais sont servies sans ce préfixe (htaccess/50-routage.conf) :
// $nom_page reste « dossier/fichier » tel que l'URL le montre, ce qu'attendent web/css/,
// body[data-page] et les listes de scripts de _footer.inc.php.
$nom_page = (string) preg_replace('#^pages/#', '', ltrim($pathinfo['dirname'] . '/' . $pathinfo['filename'], '\\/'));
//echo $_SERVER["SCRIPT_FILENAME"]."<br>";
//echo $nom_page;

$assets = new AssetManager(__ROOT__ . ASSETS_DIR, ASSETS_DIR, $logger);

if (DARKVISITORS_ENABLED)
{
    if (!function_exists('getallheaders')) {
        /**
         * Polyfill : getallheaders() n'existe nativement que sur les SAPI apache2handler
         * et fpm — absente en CLI et sous le serveur intégré (`php -S`) des tests locaux.
         * Composer ne la fournit pas non plus en production : ralouphie/getallheaders
         * n'arrive que par l'arbre require-dev (guzzlehttp/psr7 2.x, sous Codeception),
         * et psr7 3.0 abandonne cette dépendance. Le suivi DarkVisitors ci-dessous est
         * le seul appelant du projet.
         *
         * @return array<string, string> en-têtes de la requête, noms en Camel-Case
         */
        function getallheaders(): array
        {
            $headers = [];

            foreach ($_SERVER as $name => $value) {
                if (!is_string($value) || !str_starts_with((string) $name, 'HTTP_')) {
                    continue;
                }

                $name = str_replace('_', ' ', strtolower(substr((string) $name, 5)));
                $headers[str_replace(' ', '-', ucwords($name))] = $value;
            }

            return $headers;
        }
    }

    function trackVisitAsync(array $data, string $accessToken): void
    {
        $ch = curl_init('https://api.darkvisitors.com/visits');

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json'
            ],
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT_MS => 200, // timeout très court pour libérer vite
            CURLOPT_CONNECTTIMEOUT_MS => 100,
        ]);

        curl_exec($ch); // on lance sans lire la réponse
        curl_close($ch);
    }

    // will only run at the end of the script, i.e. after your page has been generated. This will avoid slowing down the page rendering for the user, especially if you limit the timeout in cURL
    register_shutdown_function(function () {
        // jamais au tiers : Cookie porte PHPSESSID. Noms comparés en minuscules, car Apache
        // les rend tels que reçus (minuscules sous HTTP/2) et le polyfill en Camel-Case.
        $headers = array_filter(
            getallheaders(),
            fn ($name): bool => !in_array(strtolower((string) $name), ['cookie', 'authorization', 'proxy-authorization'], true),
            ARRAY_FILTER_USE_KEY
        );

        trackVisitAsync([
            'request_path' => $_SERVER['REQUEST_URI'],
            'request_method' => $_SERVER['REQUEST_METHOD'],
            'request_headers' => $headers,
        ], DARKVISITORS_ACCESS_TOKEN);
    });
}

// suivi léger des bots et IP suspectes (voir librairies/BotMonitor.php) ;
// exécuté au shutdown pour ne pas ralentir le rendu ; utilisateurs connectés exclus ;
// le garde defined() protège si le env.php de prod n'a pas encore la constante
if (defined('BOT_MONITORING_ENABLED') && BOT_MONITORING_ENABLED && empty($_SESSION['logged'])) {
    register_shutdown_function(function () use ($connectorPdo, $logger) {
        (new \Ladecadanse\BotMonitor($connectorPdo->getPDO(), $logger))->track();
    });
}

// durée de conservation des coordonnées des propositions anonymes (voir librairies/EventContactRetention.php) ;
// sans drapeau : une durée de conservation ne se désactive pas
register_shutdown_function(function () use ($connectorPdo, $logger) {
    (new \Ladecadanse\EventContactRetention($connectorPdo->getPDO(), $logger))->maybePurge();
});

// durée de conservation des comptes sans connexion (voir librairies/InactiveAccountRetention.php).
//
// Un drapeau ici, contrairement à la purge ci-dessus, et pour une raison de mise en route et
// non de principe : l'arriéré des comptes déjà au-dessus du seuil s'avertit à la main, et le
// canal automatique ne doit pas partir avant (voir UPGRADE.md). Constante absente = à l'arrêt,
// ce que l'écran admin/inactive-accounts.php affiche.
//
// Le Mailing passe par une fabrique : il n'est construit que la fois sur mille où le tirage
// réussit et où un avertissement part.
if (defined('ACCOUNT_RETENTION_ENABLED') && ACCOUNT_RETENTION_ENABLED) {
    register_shutdown_function(function () use ($connectorPdo, $logger, $tplEngine) {
        (new \Ladecadanse\InactiveAccountRetention($connectorPdo->getPDO(), $logger))
            ->maybeRun(static fn (): \Ladecadanse\Utils\Mailing => new \Ladecadanse\Utils\Mailing(), $tplEngine);
    });
}

header('X-Content-Type-Options: nosniff');
define("CSP_NONCE", bin2hex(openssl_random_pseudo_bytes(32)));

/*
 * Known Agents et GlitchTip sont à l'arrêt, mais leur code dort dans _header.inc.php :
 * leurs domaines suivent le drapeau plutôt que d'être retirés en dur. Une CSP nettoyée
 * à la main ferait que rallumer la fonctionnalité ne suffirait plus — le script serait
 * bloqué, et rien dans l'administration ne le dirait.
 *
 * Le domaine de GlitchTip se lit dans son DSN plutôt qu'en dur : il doit passer sur
 * l'instance européenne avant toute réactivation (voir app/env_model.php), et une CSP
 * restée sur l'ancien hôte avalerait les envois en silence.
 */
$cspKnownAgents = DARKVISITORS_ENABLED ? ' https://knownagents.com' : '';
$cspGlitchtipScript = GLITCHTIP_ENABLED ? ' https://browser.sentry-cdn.com' : '';
$cspGlitchtipIngest = '';

if (GLITCHTIP_ENABLED)
{
    $glitchtipHost = parse_url(GLITCHTIP_DSN, PHP_URL_HOST);
    $cspGlitchtipIngest = is_string($glitchtipHost) && $glitchtipHost !== '' ? ' https://' . $glitchtipHost : '';
}

$csp = implode('; ', [
    "default-src 'self'",
    "script-src 'self' 'nonce-" . CSP_NONCE . "' https://tools.ladecadanse.ch/" . $cspKnownAgents . $cspGlitchtipScript . " https://www.paypalobjects.com https://liberapay.com https://wemakeit.com https://assets.wemakeit.com https://cdn.tiny.cloud",
    "img-src 'self' https://tile.openstreetmap.org https://tools.ladecadanse.ch/ https://www.paypalobjects.com https://sp.tinymce.com data:",
    "style-src 'self' 'unsafe-inline' https://cdn.tiny.cloud https://www.tiny.cloud https://wemakeit.com https://assets.wemakeit.com/ https://fonts.googleapis.com",
    "font-src 'self' https://www.tiny.cloud https://assets.wemakeit.com https://fonts.gstatic.com",
    "connect-src 'self' https://tools.ladecadanse.ch/ https://cdn.tiny.cloud https://wemakeit.com" . $cspKnownAgents . $cspGlitchtipIngest,
    "frame-ancestors 'self' https://epic-magazine.ch",
    "frame-src 'none'",
    "object-src 'none'",
    "media-src 'none'",
    "form-action 'self' https://www.paypal.com",
    "base-uri 'self'",
    // pdf.js décode les PDF déposés dans les formulaires d'édition, et le fait
    // dans un worker. 'self' revient à la valeur qu'aurait donnée default-src :
    // aucun domaine tiers n'est ouvert, le worker vient de nos propres fichiers.
    "worker-src 'self'",
]);
if (ENV !== 'dev') {
    header("Content-Security-Policy: $csp");
}

$permissions = implode(', ', [
    'accelerometer=()',
    'ambient-light-sensor=()',
    'autoplay=()',
    'battery=()',
    'camera=()',
    'cross-origin-isolated=()',
    'display-capture=()',
    'document-domain=()',
    'encrypted-media=()',
    'execution-while-not-rendered=()',
    'execution-while-out-of-viewport=()',
    'fullscreen=(self)',
    'geolocation=()',
    'gyroscope=()',
    'keyboard-map=(self)',
    'magnetometer=()',
    'microphone=()',
    'midi=()',
    'navigation-override=()',
    'payment=()',
    'picture-in-picture=()',
    'publickey-credentials-get=(self)',
    'screen-wake-lock=()',
    'sync-xhr=(self)',
    'usb=()',
    'web-share=(self)',
    'xr-spatial-tracking=()',
]);
header("Permissions-Policy: $permissions");

//header("Access-Control-Allow-Origin: *");
//header('X-Frame-Options:    SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin'); // with `strict-origin-when-cross-origin` third-party resources and outbound links no longer receive the full URL, which included the password reset token on `user/reset2.php`

header("Cache-Control: no-store, no-cache, must-revalidate");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
