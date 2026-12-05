<?php
/**
 * AJAX endpoint returning one page of the home "Derniers événements ajoutés" list, as the
 * HTML fragment that goes inside #derniers_evenements. Used by the LatestAdded JS module;
 * without JS the pagination links reload the home page with ?latest_page=N.
 */

require_once("../../app/bootstrap.php");

use Ladecadanse\Evenement;
use Ladecadanse\EvenementRenderer;

if (empty($_SERVER['HTTP_X_REQUESTED_WITH']))
{
    http_response_code(403);
    exit;
}

header('X-Robots-Tag: noindex');

$latest_page = Evenement::latestAddedPageFromQuery($_GET['page'] ?? null);
$latest_added = Evenement::fetchLatestAdded($latest_page);

echo EvenementRenderer::latestAddedListHtml($latest_added['events'], $latest_page, $latest_added['hasNext'], $authorization);
