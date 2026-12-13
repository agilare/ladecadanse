<?php

require_once("../../app/bootstrap.php");

use Ladecadanse\EvenementRenderer;
use Ladecadanse\EventCopy;
use Ladecadanse\Security\SecurityToken;
use Ladecadanse\UserLevel;
use Ladecadanse\Utils\DateHelper;
use Ladecadanse\Utils\Validateur;

if (!$authorization->checkGroup(UserLevel::ACTOR))
{
    header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
    header("Location: /user/login.php"); die();
}

/*
 * Chaque refus est rendu dans la page du site par _erreur_http.inc.php, comme sur les
 * formulaires de fiche.
 */
$get = ['idE' => is_numeric($_GET['idE'] ?? null) ? (int) $_GET['idE'] : 0];

if ($get['idE'] <= 0)
{
    $http_error = [400, 'Bad Request', "Aucun événement n'est désigné"];
    include("../_erreur_http.inc.php");
    exit;
}

// EVENT AND APPENDIXES
$sql_event = "SELECT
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
  e.ref AS e_ref,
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
  l.preposition_nom AS l_preposition_nom,
  l.adresse AS l_adresse,
  l.quartier AS l_quartier,
  l.lat AS l_lat,
  l.lng AS l_lng,
  l.URL AS l_URL,
  lloc.localite AS lloc_localite,
  l.region AS l_region,

  s.nom AS s_nom

FROM evenement e
JOIN localite loc ON e.localite_id = loc.id
LEFT JOIN lieu l ON e.idLieu = l.idLieu
LEFT JOIN localite lloc ON l.localite_id = lloc.id
LEFT JOIN salle s ON e.idSalle = s.idSalle
WHERE e.idEvenement = :idE";

$stmt = $connectorPdo->prepare($sql_event);
$stmt->execute([':idE' => $get['idE']]);
$tab_even = $stmt->fetch(PDO::FETCH_ASSOC);

if (empty($tab_even))
{
    $http_error = [404, 'Not Found', "Cet événement n'existe pas ou plus"];
    include("../_erreur_http.inc.php");
    exit;
}

if (!$authorization->isPersonneAllowedToEditEvenement($_SESSION, $tab_even))
{
    $http_error = [403, 'Forbidden', "Vous ne pouvez pas copier cet événement"];
    include("../_erreur_http.inc.php");
    exit;
}

/*
 * TRAITEMENT DE LA SOUMISSION
 *
 * Deux entrées, une seule copie : le formulaire envoie une plage (`from`, `to`) ; le bouton
 * « Ajouter quand même » du résultat envoie la liste des dates sautées parce que l'événement
 * s'y trouvait déjà à une autre heure (`dates[]`, `confirm_similar`).
 */
$verif = new Validateur();

// valeurs réaffichées dans le formulaire après une erreur
$form_from = '';
$form_to = '';

// Témoin `formulaire` et non nom du bouton : js-submit-freeze-wait désactive le bouton,
// son nom ne part pas
$is_form_submitted = ($_POST['formulaire'] ?? '') === 'ok';

if ($is_form_submitted)
{
    $today = date('Y-m-d');
    $is_confirming_similar = !empty($_POST['confirm_similar']);

    if ($is_confirming_similar)
    {
        $target_dates = EventCopy::datesFromList($_POST['dates'] ?? null, $today);
        if ($target_dates === [])
        {
            $verif->setErreur("dateEvenement", "Aucune date valide à ajouter");
        }
    }
    else
    {
        $form_from = is_string($_POST['from'] ?? null) ? trim(strip_tags($_POST['from'])) : '';
        $form_to = is_string($_POST['to'] ?? null) ? trim(strip_tags($_POST['to'])) : '';

        $range = EventCopy::datesFromRange($form_from, $form_to, $today);
        $target_dates = $range['dates'];
        if ($range['error'] !== '')
        {
            $verif->setErreur("dateEvenement", $range['error']);
        }
    }

    [$target_dates, $is_truncated] = EventCopy::capDates($target_dates);

    if (!SecurityToken::check($_POST['token'] ?? '', $_SESSION['token'] ?? ''))
    {
        $verif->setErreur("dateEvenement", "Le système de sécurité du site n'a pu authentifier votre action. Veuillez réafficher ce formulaire et réessayer");
    }

    if ($verif->nbErreurs() === 0)
    {
        try
        {
            $copy_rows = (new EventCopy())->copy($get['idE'], (int) $_SESSION['SidPersonne'], $target_dates, $is_confirming_similar);
        }
        catch (PDOException $e)
        {
            // la transaction est annulée : aucune des dates n'a été écrite
            $copy_rows = null;
            $logger->error('[copierEvenement] copy failed', ['idE' => $get['idE'], 'exception' => $e->getMessage()]);
            $verif->setErreur("dateEvenement", "La copie n'a pas pu être enregistrée, aucune date n'a été ajoutée. Veuillez réessayer");
        }

        if ($copy_rows !== null)
        {
            $created_nb = count(array_filter($copy_rows, static fn (array $row): bool => $row['created']));

            // des données, pas du HTML : la vue ci-dessous les met en forme
            $_SESSION['copierEvenement_flash_msg'] = [
                'rows' => $copy_rows,
                'is_truncated' => $is_truncated,
                // le formulaire réaffiché sous le résultat reprend là où la saisie s'est arrêtée
                'next_date' => (new DateTimeImmutable($target_dates[count($target_dates) - 1]))->modify('+1 day')->format('d.m.Y'),
            ];

            $logger->info('[copierEvenement]', ['idE' => $get['idE'], 'titre' => $tab_even['e_titre'], 'from' => $tab_even['e_dateEvenement'], 'to' => $target_dates[0] . " - " . $target_dates[count($target_dates) - 1], 'created' => $created_nb, 'skipped' => count($copy_rows) - $created_nb, 'confirm_similar' => (int) $is_confirming_similar, 'idP' => (int) $_SESSION['SidPersonne']]);

            header("Location: ?idE=" . $get['idE']); die();
        }
    }
}

/*
 * PRÉPARATION DE L'AFFICHAGE
 */
$page_titre = "copier un événement vers d'autres dates";
$extra_css = ["formulaires"];

// résultat de la copie qui vient d'avoir lieu : affiché une fois, au-dessus du formulaire
$copy_result = $_SESSION['copierEvenement_flash_msg'] ?? [];
unset($_SESSION['copierEvenement_flash_msg']);

/** @var list<array{date: string, created: bool, event_id: int, skip_reason: string, horaire_debut: string, horaire_fin: string, existing_debut: string, existing_fin: string}> $result_rows */
$result_rows = is_array($copy_result['rows'] ?? null) ? $copy_result['rows'] : [];
$has_result = $result_rows !== [];
$result_created_nb = count(array_filter($result_rows, static fn (array $row): bool => $row['created']));
$result_skipped_nb = count($result_rows) - $result_created_nb;
// dates sautées que l'utilisateur peut demander d'ajouter quand même (autre heure)
$confirmable_dates = array_column(array_filter($result_rows, static fn (array $row): bool => $row['skip_reason'] === EventCopy::SKIP_OTHER_TIME), 'date');
$confirmable_nb = count($confirmable_dates);

$titre_html = sanitizeForHtml($tab_even['e_titre']);
$source_date = (string) $tab_even['e_dateEvenement'];

// horaire de l'événement d'origine, rappelé dans le titre ; vide s'il n'en a pas
$source_schedule_html = EvenementRenderer::schedulesToHhMm((string) $tab_even['e_horaire_debut'], (string) $tab_even['e_horaire_fin'], $source_date);

/*
 * Date d'une ligne du tableau de résultat, en trois morceaux de largeur fixe (jour de la
 * semaine, quantième, mois) pour que les dates se lisent en colonnes d'une ligne à l'autre.
 * L'année n'est précisée que si elle n'est pas l'année en cours.
 */
$copyResultDateHtml = static function (string $date): string
{
    $dt = new DateTimeImmutable($date);
    $day = (int) $dt->format('j');
    $year = $dt->format('Y') !== date('Y') ? ' ' . $dt->format('Y') : '';

    return '<span class="copy-result-date-weekday">' . DateHelper::isoToDayName($date) . '</span>'
        . '<span class="copy-result-date-day">' . $day . ($day === 1 ? '<sup>er</sup>' : '') . '</span>'
        . '<span class="copy-result-date-month">' . DateHelper::monthName((int) $dt->format('n')) . $year . '</span>';
};

// pourquoi une date a été sautée ; « autre heure » précise l'horaire de l'événement présent
$copySkipReasonHtml = static function (array $row): string
{
    if ($row['skip_reason'] === EventCopy::SKIP_SOURCE)
    {
        return "c’est la date de l’événement d’origine";
    }
    if ($row['skip_reason'] === EventCopy::SKIP_SAME_TIME)
    {
        return "déjà à l’agenda à la même heure";
    }

    $existing_schedule_html = EvenementRenderer::schedulesToHhMm($row['existing_debut'], $row['existing_fin'], $row['date']);

    return "déjà à l’agenda" . ($existing_schedule_html !== '' ? ' (' . $existing_schedule_html . ')' : '');
};

// après une erreur : la saisie ; après une copie : lendemain de la dernière date traitée ;
// 1er affichage : lendemain de l'événement d'origine
$date_du = match (true) {
    $is_form_submitted => $form_from,
    !empty($copy_result['next_date']) => (string) $copy_result['next_date'],
    default => (new DateTimeImmutable($source_date))->modify('+1 day')->format('d.m.Y'),
};

$copy_form_action = basename(__FILE__) . "?idE=" . $get['idE'];

include("../_header.inc.php");
?>

<main id="contenu" class="colonne">

    <header id="entete_contenu">
        <h1 class="copy-title">Copier l’événement du <?= DateHelper::isoToFr($source_date, 'annee', showDayOfWeek: false) ?><?php if ($source_schedule_html !== '') : ?> (<?= $source_schedule_html ?>)<?php endif; ?> vers d’autres dates</h1>
        <div class="spacer"></div>
    </header>

    <?php if ($has_result) : ?>

        <div class="msg_ok_copy<?php if ($result_created_nb === 0) : ?> msg_ok_copy--nothing<?php endif; ?>">

            <p class="copy-result-lead">
                <?php if ($result_created_nb > 0) : ?>
                    L’événement <a href="/event/evenement.php?idE=<?= $get['idE'] ?>"><strong><?= $titre_html ?></strong> du <?= DateHelper::isoToFr($source_date) ?></a> a été copié vers <?= $result_created_nb > 1 ? 'les ' . $result_created_nb . ' dates suivantes' : 'la date suivante' ?> :
                <?php else : ?>
                    Aucune copie créée : l’événement <a href="/event/evenement.php?idE=<?= $get['idE'] ?>"><strong><?= $titre_html ?></strong> du <?= DateHelper::isoToFr($source_date) ?></a> se trouve déjà <?= count($result_rows) > 1 ? 'aux dates demandées' : 'à la date demandée' ?>.
                <?php endif; ?>
            </p>

            <?php if ($result_created_nb > 0 && $result_skipped_nb > 0) : ?>
                <p><?= $result_skipped_nb > 1 ? $result_skipped_nb . ' dates n’ont pas été copiées' : '1 date n’a pas été copiée' ?>, car l’événement s’y trouve déjà.</p>
            <?php endif; ?>

            <?php if (!empty($copy_result['is_truncated'])) : ?>
                <p><strong>La copie a été stoppée à <?= EventCopy::MAX_DATES ?> dates (afin de ménager les ressources du système), veuillez répéter l’opération pour les dates suivantes</strong></p>
            <?php endif; ?>

            <table class="table">
                <thead><tr><th>Événement</th><th>Date</th><th>Horaire</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($result_rows as $row) : ?>
                    <tr<?php if (!$row['created']) : ?> class="copy-result-skipped"<?php endif; ?>>
                        <?php /* titre cliquable, dans un nouvel onglet : vers la copie créée, ou vers
                                 l'événement déjà présent à cette date quand elle est sautée */ ?>
                        <td class="copy-result-title"><a href="/event/evenement.php?idE=<?= (int) $row['event_id'] ?>" target="_blank" title="Voir l’événement (nouvel onglet)"><?= $titre_html ?></a></td>
                        <td class="copy-result-date"><?= $copyResultDateHtml($row['date']) ?></td>
                        <td>
                            <span class="copy-result-hours"><?= EvenementRenderer::schedulesToHhMm($row['horaire_debut'], $row['horaire_fin'], $row['date']) ?></span>
                            <?php if (!empty($tab_even['e_horaire_complement'])) : ?>
                                <br><?= sanitizeForHtml($tab_even['e_horaire_complement']) ?>
                            <?php endif; ?>
                        </td>
                        <?php if ($row['created']) : ?>
                            <td class="copy-result-actions">
                                <a href="/event/edit.php?action=editer&amp;idE=<?= (int) $row['event_id'] ?>" title="Modifier l’événement" aria-label="Modifier l’événement"><?= $iconeEditer ?></a>
                                <a href="#" id="btn_event_del_<?= (int) $row['event_id'] ?>" class="btn_event_del action_supprimer" data-id="<?= (int) $row['event_id'] ?>" data-token="<?= SecurityToken::getToken() ?>" title="Supprimer l’événement" aria-label="Supprimer l’événement"></a>
                            </td>
                        <?php else : ?>
                            <td><strong>Non copié</strong> : <?= $copySkipReasonHtml($row) ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($result_skipped_nb > 0) : ?>
                <p class="copy-result-note">Chaque copie est un événement indépendant : une nouvelle copie ne remplace pas et ne met pas à jour les précédentes. Pour changer un horaire ou un texte, modifiez l’événement concerné.</p>
            <?php endif; ?>

            <?php if ($confirmable_nb > 0) : ?>
                <form method="post" class="js-submit-freeze-wait copy-confirm-form" action="<?= $copy_form_action ?>">
                    <?php foreach ($confirmable_dates as $confirmable_date) : ?>
                        <input type="hidden" name="dates[]" value="<?= sanitizeForHtml($confirmable_date) ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="confirm_similar" value="1">
                    <input type="hidden" name="formulaire" value="ok">
                    <input type="hidden" name="token" value="<?= SecurityToken::getToken(); ?>">
                    <input type="submit" class="submit" value="<?= $confirmable_nb > 1 ? "Ajouter quand même ces " . (int) $confirmable_nb . " dates (autres événements le même jour)" : "Ajouter quand même cette date (autre événement le même jour)" ?>">
                </form>
            <?php endif; ?>

            <p class="copy-result-links">
                <a href="/event/evenement.php?idE=<?= $get['idE'] ?>">Retour à l’événement d’origine</a>
            </p>
        </div>

    <?php endif; ?>

    <div class="copy-form-wrap">
        <?php /* après une copie, le bandeau de résultat nomme déjà l'événement */ ?>
        <?php if (!$has_result) : ?>
        <?= EvenementRenderer::eventShortArticleHtml($tab_even); ?>
        </article>
        <?php endif; ?>

        <form method="post" id="ajouter_editer" class="js-submit-freeze-wait copy-form" action="<?= $copy_form_action ?>">

            <fieldset>
                <ul class="copy-form-help">
                    <li>l’événement <?= $has_result ? 'd’origine' : 'ci-dessus' ?> reste à sa date : indiquez uniquement les <strong>nouvelles</strong> dates</li>
                    <li>chaque copie est un événement <strong>indépendant</strong> : une modification faite plus tard ne se répercute pas sur les autres, et une nouvelle copie ne remplace pas une précédente</li>
                    <li>dans la page suivante vous pourrez si besoin modifier ou supprimer chaque copie une par une</li>
                </ul>

                <?php /* grille : les deux champs et le bouton sur une ligne, l'aide du 2e champ sous
                         celui-ci, l'annonce (remplie par web/js/forms.js) alignée sur « du » */ ?>
                <div class="copy-dates">
                    <span class="copy-dates-field">
                        <label for="date-from">du </label><input type="text" name="from" size="9" id="date-from" class="datepicker_from" placeholder="jj.mm.aaaa" required value="<?= sanitizeForHtml($date_du); ?>">
                    </span>
                    <span class="copy-dates-field">
                        <label for="date-to">au </label><input type="text" name="to" size="9" id="date-to" class="datepicker_to" placeholder="jj.mm.aaaa" aria-describedby="copy-to-hint" value="<?= sanitizeForHtml($form_to); ?>">
                    </span>
                    <input id="coller" name="submit" type="submit" class="submit" value="Coller">
                    <?php /* le jour est écrit par forms.js d'après le 1er champ */ ?>
                    <div id="copy-to-hint" class="copy-to-hint">Laisser vide si vous ne collez l’événement que vers <span id="copy-to-hint-date">un seul jour</span></div>
                    <p id="copy-range-preview" class="copy-range-preview" aria-live="polite" data-source-date="<?= sanitizeForHtml($source_date) ?>" data-max-dates="<?= EventCopy::MAX_DATES ?>"></p>
                </div>
            </fieldset>

            <?= $verif->getHtmlErreur('dateEvenement') ?>
            <input type="hidden" name="formulaire" value="ok">
            <input type="hidden" name="token" value="<?= SecurityToken::getToken(); ?>">
        </form>
    </div>
</main> <!-- fin contenu -->

<div id="colonne_gauche" class="colonne">
    <?php include("_navigation_calendrier.inc.php"); ?>
</div>

<?php
include("../_footer.inc.php");
?>
