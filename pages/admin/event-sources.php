<?php

require_once("../../app/bootstrap.php");

use Ladecadanse\EventSourceOwner;
use Ladecadanse\EventSourceRepository;
use Ladecadanse\HtmlShrink;
use Ladecadanse\Lieu;
use Ladecadanse\Organisateur;
use Ladecadanse\Security\SecurityToken;
use Ladecadanse\UserLevel;
use Ladecadanse\Utils\DateHelper;

/**
 * Sources des événements à consulter (#313) : où chaque lieu ou organisateur publie son agenda,
 * les jamais consultées d'abord, puis de la plus anciennement consultée à la plus récente.
 *
 * La date du dernier événement paru de l'entité signale celles qui ne publient plus rien chez
 * nous. Un bouton par ligne date la consultation ; les sources se saisissent dans le
 * formulaire de la fiche, bloc « Sources des événements ».
 *
 * Ouverte à l'équipe éditoriale (AUTHOR et au-dessus) : ce sont les auteurs qui saisissent
 * les événements repris de ces sources.
 */

if (!$authorization->checkGroup(UserLevel::AUTHOR))
{
    header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
    header("Location: /user/login.php");
    die();
}

/** Au-delà, l'entité est signalée : plus rien de paru chez nous depuis ce délai. */
const EVENT_SOURCES_QUIET_MONTHS = 6;

$repository = new EventSourceRepository($connectorPdo->getPDO());
$erreur = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST')
{
    if (!SecurityToken::check($_POST['token'] ?? '', $_SESSION['token'] ?? ''))
    {
        $erreur = "Le formulaire a expiré, veuillez recharger la page.";
    }
    elseif (!$repository->markChecked((int) ($_POST['source_id'] ?? 0)))
    {
        $erreur = "Cette source n'existe pas ou plus.";
    }
    else
    {
        // Redirection : un rechargement de la page ne renvoie pas le POST
        $_SESSION['event_sources_flash_msg'] = "Source marquée comme consultée aujourd'hui.";
        header("Location: /admin/event-sources.php");
        exit;
    }
}

$flash_msg = (string) ($_SESSION['event_sources_flash_msg'] ?? '');
unset($_SESSION['event_sources_flash_msg']);

$sources = $repository->findToCheck();
$quiet_before = date('Y-m-d', strtotime('-' . EVENT_SOURCES_QUIET_MONTHS . ' months'));

/** Un lien seulement vers ce que le formulaire accepte : une page web ou un flux iCal. */
$is_linkable = static fn (string $url): bool => preg_match('#^(https?|webcals?)://#i', $url) === 1;

$page_titre = "Sources des événements";
$extra_css = ["admin/tables", "admin/event-sources"];
require_once '../_header.inc.php';
?>

<main id="contenu" class="colonne">

    <header id="entete_contenu">
        <h1>Sources des événements</h1>
        <div class="spacer"></div>
    </header>

    <section id="default">

        <?php
        // littéraux du script, sans donnée utilisateur : msgOk et msgErreur n'échappent pas
        if ($flash_msg !== '')
        {
            HtmlShrink::msgOk($flash_msg);
        }
        if ($erreur !== null)
        {
            HtmlShrink::msgErreur($erreur);
        }
        ?>

        <p>Où chaque lieu ou organisateur publie son agenda, pour saisir ses événements à sa place. Les sources jamais consultées viennent en premier, puis de la plus anciennement consultée à la plus récente. Elles s’ajoutent dans le formulaire de la fiche, bloc «&nbsp;Sources des événements&nbsp;».</p>

        <p>Un dernier événement en <span class="event-source-quiet">rouge</span> est vieux de plus de <?= EVENT_SOURCES_QUIET_MONTHS ?>&nbsp;mois, ou absent&nbsp;: l’entité ne publie peut-être plus rien.</p>

        <?php if ($sources === []) : ?>
            <p>Aucune source n’est encore enregistrée.</p>
        <?php else : ?>
            <div class="event-sources-wrapper">
                <table id="ajouts" class="event-sources-table">
                    <tr>
                        <th>Entité</th>
                        <th>Source</th>
                        <th>Note</th>
                        <th>Dernier événement</th>
                        <th>Consultée le</th>
                        <th></th>
                    </tr>
                    <?php foreach ($sources as $source) :
                        $is_lieu = $source['owner'] === EventSourceOwner::Lieu;
                        $fiche = $is_lieu ? "/lieu/lieu.php?idL={$source['owner_id']}" : "/organisateur/organisateur.php?idO={$source['owner_id']}";
                        $edit = $is_lieu ? "/lieu/edit.php?action=editer&amp;idL={$source['owner_id']}" : "/organisateur/edit.php?action=editer&amp;idO={$source['owner_id']}";
                        $statuts = $is_lieu ? Lieu::STATUTS : Organisateur::STATUTS;
                        $last_event = $source['last_event_date'];
                        $last_event_label = $last_event === null ? 'aucun' : DateHelper::isoToApp(mb_substr($last_event, 0, 10));
                        $is_quiet = $last_event === null || $last_event < $quiet_before;
                    ?>
                        <tr id="source-<?= $source['id'] ?>">
                            <td class="tdleft">
                                <a href="<?= $fiche ?>"><?= sanitizeForHtml($source['owner_name']) ?></a>
                                <span class="event-source-detail">
                                    <?= $is_lieu ? 'lieu' : 'organisateur' ?><?php if ($source['owner_status'] !== 'actif') : ?>, <?= sanitizeForHtml($statuts[$source['owner_status']] ?? $source['owner_status']) ?><?php endif; ?>
                                    · <a href="<?= $edit ?>">modifier</a>
                                </span>
                            </td>
                            <td class="tdleft event-source-url">
                                <?php if ($is_linkable($source['url'])) : ?>
                                    <a href="<?= sanitizeForHtml($source['url']) ?>" target="_blank" rel="noopener noreferrer"><?= sanitizeForHtml($source['url']) ?></a>
                                <?php else : ?>
                                    <?= sanitizeForHtml($source['url']) ?>
                                <?php endif; ?>
                                <span class="event-source-detail"><?= sanitizeForHtml($source['platform']->label()) ?><?= $source['priority'] === 1 ? ' · principale' : '' ?></span>
                            </td>
                            <td class="tdleft"><?= sanitizeForHtml((string) $source['note']) ?></td>
                            <td<?= $is_quiet ? ' class="event-source-quiet"' : '' ?>>
                                <?= $last_event_label ?>
                            </td>
                            <td><?= $source['last_checked_at'] === null ? 'jamais' : DateHelper::isoToApp(mb_substr($source['last_checked_at'], 0, 10)) ?></td>
                            <td>
                                <form method="post" action="/admin/event-sources.php">
                                    <input type="hidden" name="token" value="<?= SecurityToken::getToken() ?>" />
                                    <input type="hidden" name="source_id" value="<?= $source['id'] ?>" />
                                    <button type="submit" class="submit" title="Dater la consultation d'aujourd'hui">Consultée</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>

    </section>

</main>

<div id="colonne_gauche" class="colonne">
</div>

<?php
include("../_footer.inc.php");
