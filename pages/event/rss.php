<?php

use Ladecadanse\Evenement;
use Ladecadanse\EvenementRenderer;
use Ladecadanse\EventCategory;
use Ladecadanse\Utils\DateHelper;
use Ladecadanse\Utils\HttpFileCache;
use Ladecadanse\Utils\Text;
use Ladecadanse\Lieu;

/*
 * Validation du paramètre `type` AVANT le chargement de l'application : les scans et les flux
 * retirés représentent la moitié du trafic de ce script, et bootstrap.php ouvre deux connexions
 * à la base, démarre la session et monte les gestionnaires de log. Rien de tout cela n'est
 * nécessaire pour répondre 400 ou 410.
 */

// Flux retirés du site. Le 410 (et non 404) signale une suppression définitive : les lecteurs
// marquent l'abonnement en erreur, les crawlers retirent l'URL de leur index.
// Ajouter un type retiré ne demande qu'une ligne.
const RSS_TYPES_RETIRES = [
    'evenement_commentaires' => "Ce flux a été supprimé en même temps que les commentaires du site.",
];

const RSS_TYPES_VALIDES = ['evenements_auj', 'lieu_evenements', 'organisateur_evenements', 'evenements_ajoutes'];

// Flux portant sur une entité précise, qui attendent un identifiant.
const RSS_TYPES_AVEC_ID = ['lieu_evenements', 'organisateur_evenements'];

// Durée de vie du cache. Le conditional GET ne réduit pas la fréquence d'interrogation des
// lecteurs, il réduit le coût de chaque visite : un 304 sans corps, sans requête SQL, sans rendu.
const RSS_CACHE_TTL = 900;

/**
 * Réponse d'erreur minimale, émise avant tout chargement de l'application.
 *
 * Ne jamais réémettre la valeur reçue : le paramètre `type` est la cible d'un fuzzing constant
 * et un endpoint qui réagit aux sondes continue d'attirer les scanners.
 */
function rssStop(int $code, string $message, int $maxAge = 0): never
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: ' . ($maxAge > 0 ? "public, max-age=$maxAge" : 'no-store'));
    echo $message . "\n";
    exit;
}

/**
 * Chemin du fichier de cache. Un couple type + identifiant suffit comme clé : depuis que le flux
 * s'appuie sur SITE_CANONICAL_URL, sa sortie ne dépend plus de l'hôte par lequel on l'appelle.
 */
function rssCheminCache(string $type, int $id): string
{
    return __DIR__ . '/../../var/cache/rss/' . $type . '-' . $id . '.xml';
}

/**
 * Date du contenu, lue dans le pubDate du channel (le premier du document).
 *
 * Relue depuis le XML et non conservée de la génération : sur un service depuis le cache, il n'y
 * a pas eu de génération. Voir HttpFileCache pour la raison d'un validateur adossé au contenu.
 */
function rssDateContenu(string $xml): ?int
{
    if (!preg_match('#<pubDate>(.*?)</pubDate>#', $xml, $correspondances))
    {
        return null;
    }

    $date = strtotime(trim($correspondances[1]));

    return $date === false ? null : $date;
}

// `?type[]=x` fournirait un tableau, qui lèverait une erreur en clé de tableau plus bas
$type = is_string($_GET['type'] ?? null) ? $_GET['type'] : '';

if (isset(RSS_TYPES_RETIRES[$type]))
{
    // 30 jours : la réponse ne changera jamais
    rssStop(410, RSS_TYPES_RETIRES[$type], 2592000);
}

if (!in_array($type, RSS_TYPES_VALIDES, true))
{
    rssStop(400, "Paramètre type absent ou inconnu.");
}

$id = 0;
if (in_array($type, RSS_TYPES_AVEC_ID, true))
{
    // is_numeric() acceptait « 1e3 », « 1.9 » ou « 12 » avec une espace initiale
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id)
    {
        rssStop(400, "Paramètre id absent ou invalide.");
    }
}

$get = ['type' => $type, 'id' => $id];

// L'autoloader seul, et non bootstrap.php : un service depuis le cache ne doit ouvrir ni session
// ni connexion à la base. Il est requis ici, après la validation, pour que les requêtes refusées
// plus haut ne chargent, elles, rien du tout.
require_once __DIR__ . '/../../vendor/autoload.php';

// Cache encore valide : on répond sans charger l'application du tout.
$cache = new HttpFileCache(rssCheminCache($type, $id), RSS_CACHE_TTL, 'text/xml; charset=utf-8', rssDateContenu(...), $type . '.xml');
$cache->serveIfFresh();

global $glo_auj_6h, $connector, $auj, $glo_tab_genre;
require_once("../../app/bootstrap.php");


// Tout ce qui est émis dans le flux s'appuie sur SITE_CANONICAL_URL et non sur $site_full_url :
// un lecteur enregistre ces URL durablement, elles ne doivent pas dépendre de l'hôte par lequel
// la requête est arrivée.
$channel = ['link' => SITE_CANONICAL_URL . '/', 'description' => ''];

$join = "";
$where = " WHERE e.statut NOT IN ('inactif', 'propose') ";
$params = [];

switch($get['type'])
{
    case "evenements_auj":

        $channel['title'] = "La décadanse : événements aujourd'hui";
        $channel['description'] = "Les événements culturels de la journée à Genève et alentours.";

        $where .= " AND dateEvenement=?";
        $params = [$glo_auj_6h];
        // isOpenToAll() et non isEnabled() : le flux est mis en cache dans un fichier servi
        // à tout le monde (rssCheminCache()), si bien qu'une sortie qui dépendrait de la
        // session de l'administrateur qui l'a régénéré serait ensuite servie au public.
        $order_by = " ORDER BY " . EventCategory::sqlOrderByCategory('e.genre', EventCategory::isOpenToAll())
            . ", e.dateAjout DESC";

        break;

    case "lieu_evenements":

        $channel['title'] = 'La décadanse : prochains événements';
        $channel['description'] = "Les prochains événements annoncés dans ce lieu.";
        $channel['link'] .= 'lieu/lieu.php?idL='.$get['id'];

        $where .= " AND e.idLieu = ? AND dateEvenement >= ?";
        $params = [$get['id'], $glo_auj_6h];
        $order_by = " ORDER BY e.dateAjout DESC";

        break;

    case "organisateur_evenements":

        $channel['title'] = 'La décadanse : prochains événements organisateur';
        $channel['description'] = "Les prochains événements annoncés par cet organisateur.";
        $channel['link'] .= 'organisateur/organisateur.php?idO='.$get['id'];

        $join = ' LEFT JOIN evenement_organisateur eo ON e.idEvenement = eo.idEvenement ';
        $where .= " AND eo.idOrganisateur = ? AND dateEvenement >= ?";
        $params = [$get['id'], $glo_auj_6h];
        $order_by = " ORDER BY e.dateAjout DESC";

        break;

    case "evenements_ajoutes":

        $channel['title'] = "La décadanse : derniers événements ajoutés";
        $channel['description'] = "Les derniers événements ajoutés à l'agenda de La décadanse.";

        $order_by = " ORDER BY e.dateAjout DESC LIMIT 0, 20";

        break;

    default:
        header($_SERVER["SERVER_PROTOCOL"] . " 400 Bad Request");
        exit;
}

$sql_events = "SELECT

  e.genre AS e_genre,
  e.idEvenement AS e_idEvenement,
  e.titre AS e_titre,
  e.statut AS e_statut,
  e.idPersonne AS e_idPersonne,
  e.dateEvenement AS e_dateEvenement,
  e.ref AS e_ref,
  e.flyer AS e_flyer,
  e.image AS e_image,
  e.description AS e_description,
  e.horaire_debut AS e_horaire_debut,
  e.horaire_fin AS e_horaire_fin,
  e.horaire_complement AS e_horaire_complement,
  e.prix AS e_prix,
  e.prelocations AS e_prelocations,
  e.idLieu AS e_idLieu,
  e.idSalle AS e_idSalle,
  e.nomLieu AS e_nomLieu,
  e.adresse AS e_adresse,
  e.quartier AS e_quartier,
  loc.localite AS e_localite,
  e.region AS e_region,
  e.urlLieu AS e_urlLieu,
  e.dateAjout AS e_dateAjout,

  l.nom AS l_nom,
  l.adresse AS l_adresse,
  l.quartier AS l_quartier,
  l.URL AS l_URL,
  lloc.localite AS lloc_localite,
  l.region AS l_region,
  s.nom AS s_nom

FROM evenement e
JOIN localite loc ON e.localite_id = loc.id
LEFT JOIN lieu l ON e.idLieu = l.idLieu
LEFT JOIN localite lloc ON l.localite_id = lloc.id
LEFT JOIN salle s ON e.idSalle = s.idSalle

$join

$where $order_by";

//echo $sql_events;

$stmt = $connectorPdo->prepare($sql_events);
$stmt->execute($params);
$tab_events = $stmt->fetchAll(PDO::FETCH_ASSOC);


$items = [];
$title_lieu = '';
$derniere_maj = null;
foreach ($tab_events as $tab_even)
{
    // réinitialisation indispensable : sans elle, un événement sans flyer ni image héritait de
    // l'illustration de l'événement précédent
    $item = [];

    $even_lieu = Evenement::getLieu($tab_even);

    // La catégorie repliée, mais pas son libellé : passer par categoryLabel() ferait dire
    // « fêtes » là où les titres archivés par les lecteurs disent « fête » depuis toujours.
    $categorie_visible = EventCategory::visible($tab_even['e_genre'], EventCategory::isOpenToAll());

    $item['title'] = ucfirst((string) DateHelper::isoToFr($tab_even['e_dateEvenement'], html: false))." - ".$categorie_visible." : ".$tab_even['e_titre'];
    $item['link'] = SITE_CANONICAL_URL."/event/evenement.php?idE=".(int)$tab_even['e_idEvenement'];

     // item > description
    $item['nom_lieu'] = Lieu::getLinkNameHtml($even_lieu['nom'], $even_lieu['idLieu'], $even_lieu['salle'], SITE_CANONICAL_URL);
    // complete channel title for feed type "lieu_evenements"
    $title_lieu = $even_lieu['nom'];

    if (!empty($tab_even['e_flyer']))
    {
        $item['image'] = $assets->get(Evenement::getAssetPath(Evenement::getFilePath($tab_even['e_flyer'])));
    }
    elseif (!empty($tab_even['e_image']))
    {
        $item['image'] = $assets->get(Evenement::getAssetPath(Evenement::getFilePath($tab_even['e_image'])));
    }

    $item['description'] = Text::shortenToHtml($tab_even['e_description'], 60 * 5);
    $item['horaire'] = EvenementRenderer::schedulesToHhMm($tab_even['e_horaire_debut'], $tab_even['e_horaire_fin'], $tab_even['e_dateEvenement'])." ".$tab_even['e_horaire_complement'];
    $item['prix'] =  $tab_even['e_prix'];

    $item['guid'] = (int)$tab_even['e_idEvenement'];
    $date_ajout = new \DateTime($tab_even['e_dateAjout']);
    $item['pubDate'] = $date_ajout->format(\DateTime::RFC2822);

    // le plus récent des ajouts, et non le dernier parcouru : l'affectation avait lieu dans la
    // boucle, la date du channel valait donc celle de l'item le plus ancien
    if ($derniere_maj === null || $date_ajout > $derniere_maj)
    {
        $derniere_maj = $date_ajout;
    }

    $items[] = $item;
}

// un flux vide reste daté de l'instant : le champ est obligatoire et doit rester en RFC 822
$channel['pubDate'] = ($derniere_maj ?? new \DateTime())->format(\DateTime::RFC2822);

if ($get['type'] == 'lieu_evenements')
{
    $channel['title'] .= ' de '.$title_lieu;
}

// TODO: $channel['title'] .= ' de '.$organisateur;

// URL canonique du flux, reconstruite à partir des paramètres validés. $_SERVER['REQUEST_URI']
// reflétait tout paramètre parasite, donnant un rel="self" différent par variante d'URL.
$channel['self'] = SITE_CANONICAL_URL . '/event/rss.php?type=' . $get['type']
    . (in_array($get['type'], RSS_TYPES_AVEC_ID, true) ? '&amp;id=' . $get['id'] : '');

$cache->storeAndServe(rssGenerer($channel, $items));

/**
 * Rend le flux et le retourne, au lieu de l'émettre : le résultat doit pouvoir être mis en cache.
 */
function rssGenerer(array $channel, array $items): string
{
    ob_start();
    echo '<?xml version="1.0" encoding="utf-8" ?>';
    ?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
    <channel>
        <atom:link href="<?= $channel['self'] ?>" rel="self" type="application/rss+xml" />
        <title><?= sanitizeForHtml($channel['title']) ?></title>
        <link><?= sanitizeForHtml($channel['link']) ?></link>
        <description><?= sanitizeForHtml($channel['description']) ?></description>
        <ttl>1440</ttl>
        <pubDate><?= $channel['pubDate'] ?></pubDate>
        <lastBuildDate><?= $channel['pubDate'] ?></lastBuildDate>
        <language>fr</language>

        <?php foreach ($items as $item) : ?>
        <item>
            <title><?= sanitizeForHtml($item['title']) ?></title>
            <link><?= sanitizeForHtml($item['link']) ?></link>
            <description>
                <![CDATA[
                    <h2><?= $item['nom_lieu'] ?></h2>
                    <?php if (!empty($item['image'])) : ?>
                        <figure class="flyer" style="float:left">
                            <img src="<?= SITE_CANONICAL_URL.$item['image'] ?>" alt="Affiche ou illustration de <?= sanitizeForHtml($item['title']) ?>" width="300">
                        </figure>
                    <?php endif; ?>
                    <p><?= $item['description'] ?></p>
                    <p><?= sanitizeForHtml($item['horaire']) ?></p>
                    <p><?= sanitizeForHtml($item['prix']) ?></p>
                ]]>
            </description>
            <pubDate><?= $item['pubDate'] ?></pubDate>
            <guid isPermaLink="false"><?= $item['guid'] ?></guid>
        </item>
        <?php endforeach; ?>

    </channel>
</rss>
    <?php
    return (string) ob_get_clean();
}
