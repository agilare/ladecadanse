<?php

require_once("../../app/bootstrap.php");

use Ladecadanse\BotMonitor;
use Ladecadanse\UserLevel;
use Ladecadanse\Utils\DateHelper;
use Ladecadanse\Utils\QueryParamValidator;
use Ladecadanse\HtmlShrink;

if (!$authorization->checkGroup(UserLevel::ADMIN))
{
    header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
	header("Location: /user/login.php"); die();
}

// vues du dashboard : onglet courant via ?view=
$views = [
    'scrapers' => "Scrapers avérés (honeypot)",
    'suspects' => "Humains suspects",
    'rafales' => "Rafales",
    'sondeurs' => "Sondeurs",
    'cumuls' => "Cumuls",
    'refus' => "Refus",
    'officiels' => "Statistiques des bots"
];
$view = isset($_GET['view']) && isset($views[$_GET['view']]) ? $_GET['view'] : 'scrapers';

$window = BotMonitor::WINDOW_MINUTES;
$suspect_default = defined('BOT_MONITORING_SUSPECT_THRESHOLD') ? BOT_MONITORING_SUSPECT_THRESHOLD : 150;

// vues filtrées par un seuil, modifiable par filtre : libellé du champ et valeur par défaut
$threshold_views = [
    'suspects' => ["Seuil de pages vues", $suspect_default],
    'rafales' => ["Pic minimal (pages vues en $window min)", BotMonitor::BURST_THRESHOLD],
    'sondeurs' => ["Erreurs minimales", BotMonitor::ERROR_THRESHOLD],
    'cumuls' => ["Comportements minimaux", 2],
];
[$threshold_label, $threshold] = $threshold_views[$view] ?? ['', 0];

// regroupements de la vue « cumuls » : une campagne change d'adresse en gardant son User-Agent
$groupings = [
    'ip' => "Adresse IP",
    'ua' => "User-Agent",
];
$grouping = isset($_GET['par']) && isset($groupings[$_GET['par']]) ? $_GET['par'] : 'ip';

// le seuil choisi suit la pagination, sans quoi la page 2 retombait sur le seuil par défaut
$pagination_url = "?view=" . $view;
if (isset($threshold_views[$view]) && !empty($_GET['seuil']) && QueryParamValidator::isAcceptedUrlQueryValue($_GET['seuil'], "int"))
{
    $threshold = (int) $_GET['seuil'];
    $pagination_url .= "&seuil=" . $threshold;
}
if ($view == 'cumuls')
{
    $pagination_url .= "&par=" . $grouping;
}
$pagination_url .= "&page=";

// pagination
$get = [];
$get['page'] = QueryParamValidator::pageFromQuery($_GET['page'] ?? '');

$_SESSION['user_prefs_bots_nblignes'] ??= $tab_nblignes[0];
if (!empty($_GET['nblignes']) && in_array($_GET['nblignes'], $tab_nblignes))
{
   $_SESSION['user_prefs_bots_nblignes'] = $_GET['nblignes'];
}
$nblignes = (int) $_SESSION['user_prefs_bots_nblignes'];
$offset = ($get['page'] - 1) * $nblignes;

// ce que chaque onglet montre : une phrase toujours visible, puis le détail replié
$help = [
    'scrapers' => [
        "Adresses qui ont suivi le lien invisible du pied de page, interdit par robots.txt : seuls des robots qui aspirent le site sans en respecter les règles le font.",
        "<p>Le piège est un lien hors écran, présent dans le pied de chaque page, ignoré des lecteurs d'écran et interdit dans <code>robots.txt</code>. Aucun visiteur ne le voit, un robot honnête ne le suit pas.</p>
        <p><strong>Type</strong> : « navigateur », le robot se fait passer pour Firefox ou Chrome ; « script », il ne s'en cache pas ; une famille (Google…), un robot qui se déclare mais ignore <code>robots.txt</code>, ou un usurpateur.</p>
        <p><strong>Que faire</strong> : bloquer l'adresse ou sa plage. Une même campagne change souvent d'adresse en gardant son User-Agent et ses horaires : chercher ses sœurs dans les autres onglets. Ces lignes sont conservées un an.</p>"
    ],
    'suspects' => [
        "Adresses qui se présentent comme un navigateur, sans marque de robot ni passage par le piège, mais avec plus de $threshold pages sur la période : un volume que peu de visiteurs atteignent.",
        "<p><strong>Faux positifs</strong> : une adresse partagée (réseau mobile, école, entreprise, VPN) additionne ses utilisateurs, et les appels en arrière-plan du site (calendrier, recherche) comptent comme des pages.</p>
        <p><strong>Pour trancher</strong> : l'étalement entre première et dernière visite (un habitué s'étale, un robot se concentre), le User-Agent complet en survolant la cellule (une version de navigateur vieille d'un an trahit un script), et le rythme dans l'onglet Rafales.</p>
        <p>Les programmes qui ne se cachent pas — <code>node</code>, <code>curl</code>, outils d'automatisation, agrégateurs — ne sont pas ici : classés « Script », ils comptent dans Statistiques des bots.</p>"
    ],
    'rafales' => [
        "Qui charge le site le plus vite : pages vues par fenêtre de $window minutes, tous visiteurs confondus, robots déclarés compris.",
        "<p><strong>En ce moment</strong> : les fenêtres ouvertes dans les $window dernières minutes, sans seuil. Pendant un incident, c'est ici que cela se voit.</p>
        <p><strong>Plus forts pics</strong> : la plus forte fenêtre de chaque adresse sur la période, et sa date.</p>
        <p><strong>Ordres de grandeur</strong> : un visiteur lit quelques pages par minute ; 100 pages en $window minutes est déjà un robot ou un réseau partagé ; 600, une requête par seconde.</p>
        <p><strong>Limites</strong> : fenêtres fixes, donc une rafale à cheval sur deux fenêtres est sous-estimée jusqu'à moitié ; un seul pic gardé par adresse ; un opérateur à plusieurs adresses est divisé d'autant ; une adresse partagée additionne.</p>"
    ],
    'sondeurs' => [
        "Adresses dont les requêtes finissent en erreur 4xx — page inexistante, accès refusé, identifiant inconnu : sondeurs de failles, ou scrapers qui itèrent sur des identifiants.",
        "<p><strong>Comptées</strong> : les erreurs 4xx hors fichiers statiques — une image manquante dit quelque chose du site, pas du visiteur.</p>
        <p><strong>Lire le dernier chemin</strong> : <code>/wp-login.php</code>, <code>/.env</code>, <code>/xmlrpc.php</code>, quelqu'un cherche un WordPress ou des secrets, sans objet ici ; <code>/event/evenement.php</code>, une itération sur des identifiants.</p>
        <p>Les refus du serveur — pare-feu, blocages de User-Agent — ne sont pas comptés : leur page 403 est servie sans PHP. Une part proche de 100 % vient donc de l'application, identifiants inconnus ou accès refusés à répétition.</p>
        <p>Un visiteur égaré en produit quelques-unes : c'est le volume et le chemin qui font le sondeur.</p>"
    ],
    'cumuls' => [
        "Clients qui cumulent au moins $threshold des comportements relevés par les autres onglets : piège, volume, rafale, erreurs.",
        "<p><strong>Comportements</strong>, aux seuils par défaut des autres onglets : <em>Piège</em>, le lien du pied de page suivi ; <em>Volume</em>, plus de $suspect_default pages pour un client qui ne se déclare pas robot ; <em>Rafale</em>, au moins " . BotMonitor::BURST_THRESHOLD . " pages en $window minutes ; <em>Erreurs</em>, au moins " . BotMonitor::ERROR_THRESHOLD . " erreurs 4xx.</p>
        <p><strong>Par User-Agent</strong> : les adresses qui partagent une même signature sont réunies, et chaque comportement indique combien d'entre elles le portent. Une campagne répartie sur plusieurs adresses apparaît d'un bloc. Un User-Agent de navigateur courant réunit aussi de vrais visiteurs : c'est le nombre d'adresses porteuses, pas le total des pages, qui le distingue.</p>
        <p><strong>Périodes</strong> : la table ne garde par adresse que la première et la dernière visite, et la date du pic. Deux comportements d'une même ligne se sont produits entre ces deux dates, pas forcément au même moment.</p>"
    ],
    'refus' => [
        "Adresses anonymes que le site refuse : passées par le piège (403), ou trop rapides (429).",
        "<p><strong>Piège</strong> : refus de toutes les pages pendant " . BotMonitor::BLOCK_DAYS . " jours après le dernier passage.</p>
        <p><strong>Débit</strong> : refus au-delà de " . BotMonitor::configuredRateLimit() . " pages en $window minutes, jusqu'à la fin de la fenêtre. La liste montre les adresses vues ces " . BotMonitor::BLOCK_DAYS . " derniers jours qui sont arrivées un jour à ce seuil, celles refusées en ce moment d'abord. Une adresse arrivée juste au seuil n'a peut-être rien demandé de plus.</p>
        <p><strong>Nombre de refus</strong> : absent d'ici, un refus n'écrit rien en base. Il se lit dans les journaux du serveur, statuts 403 et 429.</p>
        <p><strong>À surveiller</strong> : un moteur de recherche dans le piège, <code>robots.txt</code> est peut-être mal réglé pour lui ; plusieurs navigateurs plausibles au seuil de débit, il est sans doute trop bas. Il se règle par <code>RATE_LIMIT_PAGES</code> dans <code>app/env.php</code>.</p>"
    ],
    'officiels' => [
        "Les robots qui se déclarent dans leur User-Agent, regroupés par famille : moteurs de recherche, IA, outils SEO, scripts et autres.",
        "<p>La famille vient du User-Agent, qui s'usurpe : un « Googlebot » se vérifie par résolution inverse de son adresse.</p>
        <p><strong>Leviers</strong> : <code>robots.txt</code> pour ceux qui le respectent — les moteurs, la plupart des IA déclarées — et le blocage par User-Agent dans la configuration du serveur pour les autres.</p>
        <p><strong>Pic</strong> : la plus forte fenêtre de $window minutes d'une adresse de la famille.</p>"
    ],
];

/**
 * Cellule « Type » d'une ligne : son genre, et en dessous ce que l'adresse annonce quand cela
 * le précise — la famille d'un robot, ou pour un scraper le déguisement qu'il porte.
 *
 * @param array<string, mixed> $r
 */
function botKindCell(array $r, int $suspectThreshold): string
{
    $kind = BotMonitor::classify($r, $suspectThreshold);
    [$label, $hint] = BotMonitor::KIND_LABELS[$kind];

    $family = $r['bot_family'] ?? null;
    $detail = '';
    if ($kind === BotMonitor::KIND_SCRAPER)
    {
        $detail = BotMonitor::declaredIdentity($family, (string) ($r['user_agent'] ?? ''));
    }
    elseif ($family !== null && !in_array($family, [BotMonitor::FAMILY_SCRIPT, BotMonitor::FAMILY_OTHER_BOT], true))
    {
        $detail = $family;
    }

    return '<td class="bots-kind">'
        . '<span class="bots-kind-badge bots-kind-badge--' . $kind . '" title="' . sanitizeForHtml($hint) . '">' . sanitizeForHtml($label) . '</span>'
        . ($detail !== '' ? '<span class="bots-kind-detail">' . sanitizeForHtml($detail) . '</span>' : '')
        . '</td>';
}

/** en-tête de colonne avec son bouton d'explication ; $id doit être unique dans la page */
function botTh(string $label, string $id, string $help): string
{
    return '<th>' . sanitizeForHtml($label) . ' ' . HtmlShrink::helpPopover($id, $label, $help) . '</th>';
}

// textes des bulles communs à plusieurs tableaux
$help_ua = "Signature envoyée par le client, coupée à 90 caractères : survoler la cellule pour la lire en entier. Elle se choisit librement, un robot peut copier celle d'un navigateur.";
$help_kind = "Ce que l'adresse annonce (User-Agent) combiné à ce qu'elle a fait (piège, volume). Survoler le libellé pour sa définition ; la légende complète est sous « Comment lire ce tableau de bord ».";
$help_hits = "Requêtes servies par PHP sur la période de conservation, pages d'erreur comprises. Les refus du piège, du débit et du serveur (403, 429) n'en font pas partie.";
$help_peak = "Plus forte fenêtre de $window minutes de cette adresse sur la période.";

// compteurs globaux (une seule requête agrégée)
$totals = $connectorPdo->query(
    "SELECT COUNT(*) AS nb_ips,
        COALESCE(SUM(hit_count), 0) AS nb_hits,
        COALESCE(SUM(honeypot_triggered), 0) AS nb_honeypot,
        COALESCE(SUM(is_crawler_detect), 0) AS nb_crawlers
    FROM bot_monitor"
)->fetch(PDO::FETCH_ASSOC);

$all_results_nb = 0;
$rows = [];
$rows_now = [];

// colonnes que le type d'une ligne demande, en plus de celles que la vue affiche
$kind_columns = "honeypot_triggered, is_crawler_detect, bot_family, hit_count, peak_hits";

if ($view == 'scrapers')
{
    $stmt = $connectorPdo->query("SELECT COUNT(*) FROM bot_monitor WHERE honeypot_triggered = 1");
    $all_results_nb = (int) $stmt->fetchColumn();

    $stmt = $connectorPdo->prepare(
        "SELECT ip, user_agent, first_seen, last_seen, $kind_columns
        FROM bot_monitor
        WHERE honeypot_triggered = 1
        ORDER BY hit_count DESC
        LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':limit', $nblignes, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
elseif ($view == 'suspects')
{
    $stmt = $connectorPdo->prepare(
        "SELECT COUNT(*) FROM bot_monitor
        WHERE is_crawler_detect = 0 AND honeypot_triggered = 0 AND hit_count > :threshold"
    );
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->execute();
    $all_results_nb = (int) $stmt->fetchColumn();

    $stmt = $connectorPdo->prepare(
        "SELECT ip, user_agent, first_seen, last_seen, $kind_columns
        FROM bot_monitor
        WHERE is_crawler_detect = 0 AND honeypot_triggered = 0 AND hit_count > :threshold
        ORDER BY hit_count DESC
        LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $nblignes, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
elseif ($view == 'rafales')
{
    // toutes les IP, bots déclarés compris : une surcharge ne dépend pas de qui la cause
    $stmt = $connectorPdo->prepare("SELECT COUNT(*) FROM bot_monitor WHERE peak_hits >= :threshold");
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->execute();
    $all_results_nb = (int) $stmt->fetchColumn();

    $stmt = $connectorPdo->prepare(
        "SELECT ip, user_agent, peak_start, last_seen, $kind_columns
        FROM bot_monitor
        WHERE peak_hits >= :threshold
        ORDER BY peak_hits DESC, last_seen DESC
        LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $nblignes, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // fenêtres encore ouvertes, sans seuil : pendant un incident, c'est la question posée.
    // La condition sur last_seen, impliquée par l'autre, est là pour idx_last_seen.
    $window_is_open = sprintf('> NOW() - INTERVAL %d MINUTE', $window);
    $rows_now = $connectorPdo->query(
        "SELECT ip, user_agent, window_hits, window_start, $kind_columns
        FROM bot_monitor
        WHERE last_seen $window_is_open AND window_start $window_is_open
        ORDER BY window_hits DESC
        LIMIT 10"
    )->fetchAll(PDO::FETCH_ASSOC);
}
elseif ($view == 'sondeurs')
{
    $stmt = $connectorPdo->prepare("SELECT COUNT(*) FROM bot_monitor WHERE error_hits >= :threshold");
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->execute();
    $all_results_nb = (int) $stmt->fetchColumn();

    $stmt = $connectorPdo->prepare(
        "SELECT ip, user_agent, error_hits, last_error_path, last_seen, $kind_columns
        FROM bot_monitor
        WHERE error_hits >= :threshold
        ORDER BY error_hits DESC, last_seen DESC
        LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $nblignes, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
elseif ($view == 'cumuls')
{
    // un client par adresse, ou par User-Agent (haché : pas de GROUP BY sur le TEXT).
    // Chaque comportement compte les adresses qui le portent ; les colonnes du type
    // reprennent leur nom pour que botKindCell() lise la ligne agrégée comme une autre
    $group_by = $grouping == 'ua' ? 'MD5(user_agent)' : 'ip';
    $marks = [
        'n_trap' => ["Piège", "A suivi le lien piège du pied de page."],
        'n_volume' => ["Volume", "Plus de $suspect_default pages vues sans se déclarer robot."],
        'n_burst' => ["Rafale", "Au moins " . BotMonitor::BURST_THRESHOLD . " pages en $window minutes."],
        'n_errors' => ["Erreurs", "Au moins " . BotMonitor::ERROR_THRESHOLD . " erreurs 4xx."],
    ];
    $cumuls_query = sprintf(
        "SELECT clients.*, (n_trap > 0) + (n_volume > 0) + (n_burst > 0) + (n_errors > 0) AS nb_marks
        FROM (
            SELECT MIN(ip) AS ip, MIN(user_agent) AS user_agent, COUNT(*) AS nb_ips,
                SUM(honeypot_triggered) AS n_trap,
                SUM(is_crawler_detect = 0 AND hit_count > %d) AS n_volume,
                SUM(peak_hits >= %d) AS n_burst,
                SUM(error_hits >= %d) AS n_errors,
                SUM(hit_count) AS total_hits, SUM(error_hits) AS total_errors,
                MAX(peak_start) AS peak_start, MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen,
                MAX(honeypot_triggered) AS honeypot_triggered, MAX(is_crawler_detect) AS is_crawler_detect,
                MIN(bot_family) AS bot_family, MAX(hit_count) AS hit_count, MAX(peak_hits) AS peak_hits
            FROM bot_monitor
            GROUP BY %s
        ) AS clients
        HAVING nb_marks >= :threshold",
        $suspect_default,
        BotMonitor::BURST_THRESHOLD,
        BotMonitor::ERROR_THRESHOLD,
        $group_by
    );

    $stmt = $connectorPdo->prepare("SELECT COUNT(*) FROM ($cumuls_query) AS cumuls");
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->execute();
    $all_results_nb = (int) $stmt->fetchColumn();

    $stmt = $connectorPdo->prepare(
        "$cumuls_query
        ORDER BY nb_marks DESC, nb_ips DESC, total_hits DESC
        LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $nblignes, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
elseif ($view == 'refus')
{
    $rate_limit = BotMonitor::configuredRateLimit();

    // les deux refus de app/bootstrap.php, chacun avec son drapeau, sa condition et l'échéance
    // du refus en cours ; un robot de moteur vérifié n'est jamais refusé pour son débit
    $refusals = [
        'trap' => [
            'title' => "Piège (403)",
            'flag' => 'HONEYPOT_BLOCKING_ENABLED',
            'enabled' => defined('HONEYPOT_BLOCKING_ENABLED') && HONEYPOT_BLOCKING_ENABLED,
            'empty' => "Aucune adresse passée par le piège ces " . BotMonitor::BLOCK_DAYS . " derniers jours.",
            'where' => sprintf('honeypot_at > NOW() - INTERVAL %d DAY', BotMonitor::BLOCK_DAYS),
            'until' => sprintf('honeypot_at + INTERVAL %d DAY', BotMonitor::BLOCK_DAYS),
        ],
        'rate' => [
            'title' => "Débit (429)",
            'flag' => 'RATE_LIMIT_ENABLED',
            'enabled' => defined('RATE_LIMIT_ENABLED') && RATE_LIMIT_ENABLED,
            'empty' => "Aucune adresse arrivée à $rate_limit pages en $window minutes parmi celles vues ces " . BotMonitor::BLOCK_DAYS . " derniers jours.",
            'where' => sprintf('peak_hits >= %d AND last_seen > NOW() - INTERVAL %d DAY AND COALESCE(crawler_verified, 0) = 0', $rate_limit, BotMonitor::BLOCK_DAYS),
            'until' => sprintf('IF(window_hits >= %1$d AND window_start > NOW() - INTERVAL %2$d MINUTE, window_start + INTERVAL %2$d MINUTE, NULL)', $rate_limit, $window),
        ],
    ];

    foreach ($refusals as $key => $refusal)
    {
        $refusals[$key]['count'] = (int) $connectorPdo->query("SELECT COUNT(*) FROM bot_monitor WHERE " . $refusal['where'])->fetchColumn();
        $refusals[$key]['rows'] = $connectorPdo->query(
            "SELECT ip, user_agent, honeypot_at, peak_start, last_seen, crawler_verified, $kind_columns, " . $refusal['until'] . " AS refused_until
            FROM bot_monitor
            WHERE " . $refusal['where'] . "
            ORDER BY refused_until DESC, last_seen DESC
            LIMIT 100"
        )->fetchAll(PDO::FETCH_ASSOC);
    }
}
else // officiels
{
    // agrégat par famille normalisée (couvert par idx_family), tient sur une page
    $stmt = $connectorPdo->query(
        "SELECT bot_family,
            COUNT(*) AS nb_ips,
            SUM(hit_count) AS total_hits,
            MAX(peak_hits) AS pic_max,
            MAX(last_seen) AS derniere_visite
        FROM bot_monitor
        WHERE is_crawler_detect = 1
        GROUP BY bot_family
        ORDER BY total_hits DESC"
    );
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $all_results_nb = count($rows);
}

$page_titre = "Monitoring des bots";
$extra_css = ["admin/tables", "admin/bots"];
require_once '../_header.inc.php';
?>

<main id="contenu" class="colonne">

	<header id="entete_contenu">
		<h1>Monitoring des bots</h1>
        <div class="spacer"></div>
	</header>

    <section id="default">

        <ul class="bots-totaux">
            <li><strong><?= (int) $totals['nb_ips'] ?></strong> IP suivies</li>
            <li><strong><?= (int) $totals['nb_hits'] ?></strong> pages vues</li>
            <li><strong><?= (int) $totals['nb_crawlers'] ?></strong> robots déclarés</li>
            <li><strong><?= (int) $totals['nb_honeypot'] ?></strong> scrapers piégés</li>
        </ul>

        <details class="bots-help bots-help--global">
            <summary>Comment lire ce tableau de bord</summary>
            <div class="bots-help-body">
                <p>Une ligne par adresse IP, pour les visites sans compte connecté. Chaque ligne combine ce que l'adresse
                    <strong>annonce</strong> — son User-Agent, qui se choisit librement — et ce qu'elle <strong>fait</strong> :
                    passage par le piège, volume, rythme, erreurs. Le type est recalculé à chaque visite.</p>
                <dl class="bots-legend">
                    <?php foreach (BotMonitor::KIND_LABELS as $kind => [$label, $hint]) : ?>
                        <dt><span class="bots-kind-badge bots-kind-badge--<?= $kind ?>"><?= sanitizeForHtml($label) ?></span></dt>
                        <dd><?= sanitizeForHtml($hint) ?></dd>
                    <?php endforeach; ?>
                </dl>
                <p>Les pages vues comptent les requêtes servies par PHP, pages d'erreur comprises ; les images, les feuilles de style
                    et les refus du piège, du débit et du serveur (403, 429) ne comptent pas. Une adresse sans visite est purgée après <?= BotMonitor::RETENTION_DAYS_ORDINARY ?> jours si elle n'a rien fait de notable (<?= BotMonitor::ORDINARY_MAX_HITS ?> pages au plus, moins de <?= BotMonitor::ERROR_THRESHOLD ?> erreurs, ni robot déclaré ni piège), <?= BotMonitor::RETENTION_DAYS ?> sinon,
                    <?= BotMonitor::RETENTION_DAYS_HONEYPOT ?> pour une adresse piégée.</p>
            </div>
        </details>

        <nav class="tabs">
            <?php foreach ($views as $view_key => $view_label) : ?>
                <a href="?view=<?= $view_key ?>" <?php if ($view_key == $view) : ?>class="ici"<?php endif; ?>><?= sanitizeForHtml($view_label) ?></a>
            <?php endforeach; ?>
        </nav>

        <details class="bots-help">
            <summary><?= sanitizeForHtml($help[$view][0]) ?></summary>
            <div class="bots-help-body"><?= $help[$view][1] ?></div>
        </details>

        <?php if (isset($threshold_views[$view])) : ?>
            <div id="filters">
                <form method="get" action="">
                    <input type="hidden" name="view" value="<?= $view ?>" />
                    <label for="seuil"><?= sanitizeForHtml($threshold_label) ?> :</label>
                    <input type="number" id="seuil" name="seuil" value="<?= (int) $threshold ?>" min="1" size="6" />
                    <?php if ($view == 'cumuls') : ?>
                        <label for="par">Regrouper par :</label>
                        <select id="par" name="par">
                            <?php foreach ($groupings as $grouping_key => $grouping_label) : ?>
                                <option value="<?= $grouping_key ?>" <?php if ($grouping_key == $grouping) : ?>selected<?php endif; ?>><?= sanitizeForHtml($grouping_label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <input type="submit" value="Filtrer" />
                </form>
            </div>
        <?php endif; ?>

        <?php if ($view == 'rafales') : ?>

            <h2 class="bots-titre">En ce moment</h2>

            <?php if (empty($rows_now)) : ?>
                <p>Aucune visite anonyme dans les <?= $window ?> dernières minutes.</p>
            <?php else : ?>
                <div class="bots-table-wrapper">
                <table class="bots-now">
                    <tr>
                        <th>IP</th>
                        <?= botTh("User-Agent", 'now-ua', $help_ua) ?>
                        <?= botTh("Type", 'now-kind', $help_kind) ?>
                        <?= botTh("Fenêtre en cours", 'now-window', "Pages vues depuis l'ouverture de la fenêtre de $window minutes en cours.") ?>
                        <?= botTh("Ouverte à", 'now-open', "Début de la fenêtre en cours ; elle se ferme $window minutes plus tard, à la requête suivante.") ?>
                        <?= botTh("Pages vues", 'now-hits', $help_hits) ?>
                    </tr>
                    <?php foreach ($rows_now as $r) : ?>
                        <tr>
                            <td class="bots-ip"><?= sanitizeForHtml($r['ip']) ?></td>
                            <td class="bots-ua" title="<?= sanitizeForHtml((string) $r['user_agent']) ?>"><?= sanitizeForHtml(mb_substr((string) $r['user_agent'], 0, 90)) ?></td>
                            <?= botKindCell($r, $suspect_default) ?>
                            <td><?= (int) $r['window_hits'] ?></td>
                            <td><?= DateHelper::isoToApp($r['window_start']) ?></td>
                            <td><?= (int) $r['hit_count'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                </div>
            <?php endif; ?>

            <h2 class="bots-titre">Plus forts pics</h2>

        <?php endif; ?>

        <?php if ($view == 'refus') : ?>

            <?php foreach ($refusals as $key => $refusal) : ?>

                <h2 class="bots-titre"><?= sanitizeForHtml($refusal['title']) ?> : <?= $refusal['count'] ?></h2>

                <?php if (!$refusal['enabled']) : ?>
                    <p>Ce refus est désactivé (<code><?= $refusal['flag'] ?></code>) : ces adresses sont servies.</p>
                <?php endif; ?>

                <?php if (empty($refusal['rows'])) : ?>
                    <p><?= sanitizeForHtml($refusal['empty']) ?></p>
                <?php else : ?>
                    <?php if ($refusal['count'] > count($refusal['rows'])) : ?>
                        <p>Les <?= count($refusal['rows']) ?> premières sont affichées.</p>
                    <?php endif; ?>
                    <div class="bots-table-wrapper">
                    <table class="bots-now" id="refus-<?= $key ?>">
                        <tr>
                            <th>IP</th>
                            <?= botTh("User-Agent", $key . '-ua', $help_ua) ?>
                            <?= botTh("Type", $key . '-kind', $help_kind) ?>
                            <?php if ($key == 'trap') : ?>
                                <?= botTh("Piégée le", 'trap-date', "Dernier passage par le lien piège.") ?>
                            <?php else : ?>
                                <?= botTh("Vérifiée", 'rate-verified', "« Non » : l'adresse s'annonce comme Google ou Bing sans leur appartenir. Vide : la question ne s'est pas posée. Les vrais robots de ces moteurs ne sont pas refusés, ni listés ici.") ?>
                                <?= botTh("Pic ($window min)", 'rate-peak', "Plus forte fenêtre de l'adresse. Un refus arrête le compte : un pic nettement au-dessus du seuil date d'avant l'activation, ou d'un seuil plus haut.") ?>
                                <?= botTh("Date du pic", 'rate-peak-date', "Début de cette fenêtre, la première à ce niveau : une adresse qui revient buter sur le même seuil garde la même date.") ?>
                            <?php endif; ?>
                            <?= botTh("Refusée jusqu'au", $key . '-until', $key == 'trap' ? "Fin du refus, " . BotMonitor::BLOCK_DAYS . " jours après le passage par le piège." : "Fin de la fenêtre en cours. Vide : l'adresse n'est pas refusée en ce moment.") ?>
                            <?= botTh("Pages vues", $key . '-hits', $help_hits) ?>
                            <?= botTh("Dernière visite", $key . '-last', "Dernière page servie : les demandes refusées depuis ne la font pas avancer.") ?>
                        </tr>
                        <?php foreach ($refusal['rows'] as $r) : ?>
                            <tr>
                                <td class="bots-ip"><?= sanitizeForHtml($r['ip']) ?></td>
                                <td class="bots-ua" title="<?= sanitizeForHtml((string) $r['user_agent']) ?>"><?= sanitizeForHtml(mb_substr((string) $r['user_agent'], 0, 90)) ?></td>
                                <?= botKindCell($r, $suspect_default) ?>
                                <?php if ($key == 'trap') : ?>
                                    <td><?= DateHelper::isoToApp($r['honeypot_at']) ?></td>
                                <?php else : ?>
                                    <td><?= $r['crawler_verified'] === null ? '' : 'Non' ?></td>
                                    <td><?= (int) $r['peak_hits'] ?></td>
                                    <td><?= $r['peak_start'] === null ? '' : DateHelper::isoToApp($r['peak_start']) ?></td>
                                <?php endif; ?>
                                <td><?= $r['refused_until'] === null || !$refusal['enabled'] ? '' : DateHelper::isoToApp($r['refused_until']) ?></td>
                                <td><?= (int) $r['hit_count'] ?></td>
                                <td><?= DateHelper::isoToApp($r['last_seen']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                    </div>
                <?php endif; ?>

            <?php endforeach; ?>

        <?php elseif (empty($rows)) : ?>

            <p>Aucun résultat pour cette vue.</p>

        <?php elseif ($view == 'officiels') : ?>

            <div class="bots-table-wrapper">
            <table id="ajouts">
                <tr>
                    <?= botTh("Type", 'fam-kind', "Ce que fait cette famille de robots : légende sous « Comment lire ce tableau de bord ».") ?>
                    <th>Famille</th>
                    <?= botTh("IP distinctes", 'fam-ips', "Adresses distinctes vues sous cette famille sur la période.") ?>
                    <?= botTh("Pages vues", 'fam-hits', $help_hits) ?>
                    <?= botTh("Pic ($window min)", 'fam-peak', "Plus forte fenêtre de $window minutes d'une adresse de la famille.") ?>
                    <th>Dernière visite</th>
                </tr>
                <?php foreach ($rows as $r) : ?>
                    <?php $kind = BotMonitor::familyKind($r['bot_family']); [$label, $hint] = BotMonitor::KIND_LABELS[$kind]; ?>
                    <tr>
                        <td class="bots-kind"><span class="bots-kind-badge bots-kind-badge--<?= $kind ?>" title="<?= sanitizeForHtml($hint) ?>"><?= sanitizeForHtml($label) ?></span></td>
                        <td><?= sanitizeForHtml($r['bot_family'] ?? 'Inconnu') ?></td>
                        <td><?= (int) $r['nb_ips'] ?></td>
                        <td><?= (int) $r['total_hits'] ?></td>
                        <td><?= (int) $r['pic_max'] ?></td>
                        <td><?= DateHelper::isoToApp($r['derniere_visite']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
            </div>

        <?php elseif ($view == 'cumuls') : ?>

            <?= HtmlShrink::getPaginationString($all_results_nb, $get['page'], $nblignes, 1, "", $pagination_url) ?>

            <div class="bots-table-wrapper">
            <table id="ajouts">
                <tr>
                    <?php if ($grouping == 'ua') : ?>
                        <?= botTh("Adresses", 'adresses', "Adresses IP qui partagent ce User-Agent ; une seule est affichée, la plus petite.") ?>
                    <?php else : ?>
                        <th>IP</th>
                    <?php endif; ?>
                    <?= botTh("User-Agent", 'ua', $help_ua) ?>
                    <?= botTh("Type", 'kind', $help_kind) ?>
                    <?= botTh("Comportements", 'marks', "Comportements à charge relevés, aux seuils par défaut des autres onglets. Par User-Agent, le nombre indique combien d'adresses portent chacun.") ?>
                    <?= botTh("Pages vues", 'hits', $help_hits) ?>
                    <?= botTh("Pic ($window min)", 'peak', $help_peak) ?>
                    <?php if ($grouping == 'ip') : ?>
                        <?= botTh("Date du pic", 'peak-date', "Début de la fenêtre du pic.") ?>
                    <?php endif; ?>
                    <?= botTh("Erreurs", 'errors', "Requêtes terminées en erreur 4xx, fichiers statiques exclus.") ?>
                    <th>Première visite</th>
                    <th>Dernière visite</th>
                </tr>
                <?php foreach ($rows as $r) : ?>
                    <tr>
                        <?php if ($grouping == 'ua') : ?>
                            <td class="bots-ip"><?= (int) $r['nb_ips'] ?><span class="bots-kind-detail"><?= sanitizeForHtml($r['ip']) ?></span></td>
                        <?php else : ?>
                            <td class="bots-ip"><?= sanitizeForHtml($r['ip']) ?></td>
                        <?php endif; ?>
                        <td class="bots-ua" title="<?= sanitizeForHtml((string) $r['user_agent']) ?>"><?= sanitizeForHtml(mb_substr((string) $r['user_agent'], 0, 90)) ?></td>
                        <?= botKindCell($r, $suspect_default) ?>
                        <td class="bots-marks">
                            <?php foreach ($marks as $mark_column => [$mark_label, $mark_hint]) : ?>
                                <?php if ((int) $r[$mark_column] > 0) : ?>
                                    <span class="bots-mark" title="<?= sanitizeForHtml($mark_hint) ?>"><?= sanitizeForHtml($mark_label) ?><?php if ($grouping == 'ua') : ?>&nbsp;×<?= (int) $r[$mark_column] ?><?php endif; ?></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </td>
                        <td><?= (int) $r['total_hits'] ?></td>
                        <td><?= (int) $r['peak_hits'] ?></td>
                        <?php if ($grouping == 'ip') : ?>
                            <td><?= DateHelper::isoToApp($r['peak_start']) ?></td>
                        <?php endif; ?>
                        <td><?= (int) $r['total_errors'] ?></td>
                        <td><?= DateHelper::isoToApp($r['first_seen']) ?></td>
                        <td><?= DateHelper::isoToApp($r['last_seen']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
            </div>

            <?= HtmlShrink::getPaginationString($all_results_nb, $get['page'], $nblignes, 1, "", $pagination_url) ?>

        <?php else : ?>

            <?= HtmlShrink::getPaginationString($all_results_nb, $get['page'], $nblignes, 1, "", $pagination_url) ?>

            <div class="bots-table-wrapper">
            <table id="ajouts">
                <tr>
                    <th>IP</th>
                    <?= botTh("User-Agent", 'ua', $help_ua) ?>
                    <?= botTh("Type", 'kind', $help_kind) ?>
                    <?php if ($view == 'rafales') : ?>
                        <?= botTh("Pic ($window min)", 'peak', $help_peak) ?>
                        <?= botTh("Date du pic", 'peak-date', "Début de cette fenêtre.") ?>
                    <?php elseif ($view == 'sondeurs') : ?>
                        <?= botTh("Erreurs", 'errors', "Requêtes terminées en erreur 4xx, fichiers statiques exclus.") ?>
                        <?= botTh("Part", 'share', "Erreurs rapportées aux pages vues. Proche de 100 % : l'adresse ne voit que des refus ou des pages inexistantes.") ?>
                        <?= botTh("Dernier chemin en erreur", 'path', "Chemin de la dernière requête en erreur, sans sa query string. Écrit par le visiteur : à lire, jamais à suivre.") ?>
                    <?php endif; ?>
                    <?= botTh("Pages vues", 'hits', $help_hits) ?>
                    <?php if ($view == 'scrapers' || $view == 'suspects') : ?>
                        <?= botTh("Première visite", 'first', "Première requête conservée. Une adresse purgée après une période sans visite repart de zéro si elle revient.") ?>
                    <?php endif; ?>
                    <th>Dernière visite</th>
                </tr>
                <?php foreach ($rows as $r) : ?>
                    <tr>
                        <td class="bots-ip"><?= sanitizeForHtml($r['ip']) ?></td>
                        <td class="bots-ua" title="<?= sanitizeForHtml((string) $r['user_agent']) ?>"><?= sanitizeForHtml(mb_substr((string) $r['user_agent'], 0, 90)) ?></td>
                        <?= botKindCell($r, $suspect_default) ?>
                        <?php if ($view == 'rafales') : ?>
                            <td><?= (int) $r['peak_hits'] ?></td>
                            <td><?= DateHelper::isoToApp($r['peak_start']) ?></td>
                        <?php elseif ($view == 'sondeurs') : ?>
                            <td><?= (int) $r['error_hits'] ?></td>
                            <td><?= (int) round(100 * (int) $r['error_hits'] / max(1, (int) $r['hit_count'])) ?>&nbsp;%</td>
                            <?php // chemin choisi par le visiteur : jamais affiché sans échappement ?>
                            <td class="bots-path"><?= sanitizeForHtml((string) $r['last_error_path']) ?></td>
                        <?php endif; ?>
                        <td><?= (int) $r['hit_count'] ?></td>
                        <?php if ($view == 'scrapers' || $view == 'suspects') : ?>
                            <td><?= DateHelper::isoToApp($r['first_seen']) ?></td>
                        <?php endif; ?>
                        <td><?= DateHelper::isoToApp($r['last_seen']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
            </div>

            <?= HtmlShrink::getPaginationString($all_results_nb, $get['page'], $nblignes, 1, "", $pagination_url) ?>

        <?php endif; ?>

    </section>

</main>

<div id="colonne_gauche" class="colonne">
</div>

<div class="spacer"><!-- --></div>
<?php
include("../_footer.inc.php");
?>
