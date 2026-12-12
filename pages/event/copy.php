<?php

require_once("../../app/bootstrap.php");

use Ladecadanse\Evenement;
use Ladecadanse\EvenementRenderer;
use Ladecadanse\Security\SecurityToken;
use Ladecadanse\Utils\DateHelper;
use Ladecadanse\Utils\Validateur;
use Ladecadanse\Utils\QueryParamValidator;

if (!$authorization->checkGroup(8))
{
    header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
    header("Location: /user/login.php"); die();
}


$get['action'] = "";
if (isset($_GET['action']))
{
	$get['action'] = QueryParamValidator::validateUrlQueryValue($_GET['action'], "enum", 0, ["coller"]);
}

if (empty($_GET['idE']) || !is_numeric($_GET['idE']))
{
    header($_SERVER["SERVER_PROTOCOL"] . " 400 Bad Request");
    exit;
}
$get['idE'] = (int) $_GET['idE'];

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
    header($_SERVER["SERVER_PROTOCOL"] . " 404 Not Found");
    exit;
}

if (!$authorization->isPersonneAllowedToEditEvenement($_SESSION, $tab_even))
{
    header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
    exit;
}

$verif = new Validateur();

// plafond de dates traitées par soumission, afin de ménager les ressources du système
$copy_max_dates = 100;

// valeurs réaffichées dans le formulaire après une erreur
$form_from = '';
$form_to = '';

if (isset($_POST['formulaire']) && $_POST['formulaire'] === 'ok')
{
    $date_auj = date('Y-m-d');

    /*
     * Second passage : l'utilisateur a vu que l'événement existait déjà à ces dates, à une
     * autre heure, et demande de l'y ajouter quand même. Les dates arrivent en liste (ISO),
     * et non plus en plage.
     */
    $is_confirming_similar = !empty($_POST['confirm_similar']);

    /** @var list<string> $target_dates dates ISO de destination, dans l'ordre */
    $target_dates = [];
    $is_truncated = false;

    if ($is_confirming_similar)
    {
        $posted_dates = is_array($_POST['dates'] ?? null) ? $_POST['dates'] : [];
        foreach ($posted_dates as $posted_date)
        {
            if (!is_string($posted_date))
            {
                continue;
            }
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $posted_date);
            if ($dt === false || $dt->format('Y-m-d') !== $posted_date || $posted_date < $date_auj)
            {
                continue;
            }
            $target_dates[$posted_date] = $posted_date;
        }
        $target_dates = array_values($target_dates);
        sort($target_dates);

        if ($target_dates === [])
        {
            $verif->setErreur("dateEvenement", "Aucune date valide à ajouter");
        }
    }
    else
    {
        $form_from = trim(strip_tags((string) ($_POST['from'] ?? '')));
        $form_to = trim(strip_tags((string) ($_POST['to'] ?? '')));

        // jj.mm.aaaa, zéros initiaux facultatifs ; null si la date n'existe pas (31.02)
        $parseAppDate = static function (string $value): ?DateTimeImmutable
        {
            $dt = DateTimeImmutable::createFromFormat('!j.n.Y', $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($dt === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)))
            {
                return null;
            }
            return $dt;
        };

        $date_from = $parseAppDate($form_from);
        // 2e date vide : collage vers un seul jour
        $date_to = $form_to === '' ? $date_from : $parseAppDate($form_to);

        if ($date_from === null)
        {
            $verif->setErreur("dateEvenement", "Cette date n'existe pas");
        }
        elseif ($date_to === null)
        {
            $verif->setErreur("dateEvenement", "La date de fin n'existe pas");
        }
        elseif ($date_auj > $date_from->format('Y-m-d'))
        {
            $verif->setErreur("dateEvenement", "L'événement doit être dans le futur");
        }
        elseif ($date_from > $date_to)
        {
            $verif->setErreur("dateEvenement", "La première date doit être avant la deuxième");
        }
        else
        {
            // jours calendaires : aucune arithmétique en secondes, donc rien à rattraper
            // au changement d'heure
            for ($day = $date_from; $day <= $date_to; $day = $day->modify('+1 day'))
            {
                $target_dates[] = $day->format('Y-m-d');
            }
        }
    }

    if (count($target_dates) > $copy_max_dates)
    {
        $target_dates = array_slice($target_dates, 0, $copy_max_dates);
        $is_truncated = true;
    }

    if (!SecurityToken::check($_POST['token'] ?? '', $_SESSION['token'] ?? ''))
    {
        $verif->setErreur("dateEvenement", "Le système de sécurité du site n'a pu authentifier votre action. Veuillez réafficher ce formulaire et réessayer");
    }

	if ($verif->nbErreurs() === 0)
	{
		$tab_event_source = $connector->fetchAssoc(($connector->query("SELECT idLieu, idSalle, genre, flyer, dateEvenement, image, titre, nomLieu, adresse, quartier, localite_id, region, urlLieu, description, ref, prix, horaire_debut, horaire_fin, horaire_complement, prelocations FROM evenement WHERE idEvenement=".(int)$get['idE'])));

		$tab_event_source['idPersonne'] = $_SESSION['SidPersonne'];

		// Les fichiers de l'événement d'origine : chaque copie part d'eux, jamais d'une autre copie
		$flyer_original = (string) ($tab_event_source['flyer'] ?? '');
		$image_originale = (string) ($tab_event_source['image'] ?? '');
		$extension_flyer = $flyer_original !== '' ? (string) mb_strrchr($flyer_original, '.') : '';
		$extension_image = $image_originale !== '' ? (string) mb_strrchr($image_originale, '.') : '';

        /*
         * Horaire de l'événement d'origine transposé à la date de la copie : même heure,
         * au lendemain si l'original débordait après minuit ; la sentinelle « sans horaire »
         * suit la date.
         */
        $date_source = (string) $tab_event_source['dateEvenement'];
        $shiftSchedule = static function (string $schedule, string $target_date) use ($date_source): string
        {
            $time = mb_substr($schedule, 11);
            if ($time === "06:00:01" || $schedule === "0000-00-00 00:00:00")
            {
                return Evenement::horaireAbsentDatetime($target_date);
            }
            $day = mb_substr($schedule, 0, 10) > $date_source ? DateHelper::isoToNextDay($target_date) : $target_date;
            return $day . " " . $time;
        };

        /*
         * Date d'une ligne du tableau de résultat, en trois morceaux de largeur fixe (jour de la
         * semaine, quantième, mois) pour que les dates se lisent en colonnes d'une ligne à
         * l'autre. L'année n'est précisée que si elle n'est pas l'année en cours.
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

        $titre_html = sanitizeForHtml($tab_event_source['titre']);
        $table_html = '';
        $created_nb = 0;
        $skipped_nb = 0;
        // dates sautées que l'utilisateur peut demander d'ajouter quand même (autre heure)
        $confirmable_dates = [];

		foreach ($target_dates as $target_date)
		{
			/*
			 * Le nom de la copie encode l'identifiant du nouvel événement, que seul
			 * l'AUTO_INCREMENT attribue : les colonnes partent donc vides et sont
			 * complétées après l'INSERT. Le « MAX(idEvenement) + 1 » lu ici donnait un
			 * nom décalé dès qu'un événement avait été supprimé, l'AUTO_INCREMENT ne
			 * redescendant jamais.
			 */
            $tab_event_copied = $tab_event_source;
			$tab_event_copied['flyer'] = '';
			$tab_event_copied['image'] = '';
			$tab_event_copied['dateEvenement'] = $target_date;
			$tab_event_copied['dateAjout'] = date("Y-m-d H:i:s");
			$tab_event_copied['date_derniere_modif'] = date("Y-m-d H:i:s");
            $tab_event_copied['horaire_debut'] = $shiftSchedule((string) $tab_event_source['horaire_debut'], $target_date);
            $tab_event_copied['horaire_fin'] = $shiftSchedule((string) $tab_event_source['horaire_fin'], $target_date);

            $schedule_html = '<span class="copy-result-hours">' . EvenementRenderer::schedulesToHhMm($tab_event_copied['horaire_debut'], $tab_event_copied['horaire_fin'], $target_date) . '</span>';
            if (!empty($tab_event_copied['horaire_complement']))
            {
                $schedule_html .= "<br>" . sanitizeForHtml($tab_event_copied['horaire_complement']);
            }
            // titre cliquable, dans un nouvel onglet : vers la copie créée, ou vers l'événement
            // déjà présent à cette date quand elle est sautée
            $titleCellHtml = static fn (int $eventId): string => '<td class="copy-result-title"><a href="/event/evenement.php?idE=' . $eventId . '" target="_blank" title="Voir l\'événement (nouvel onglet)">' . $titre_html . '</a></td>';
            $row_rest_html = '<td class="copy-result-date">' . $copyResultDateHtml($target_date) . '</td>'
                . '<td>' . $schedule_html . '</td>';

            /*
             * Le même événement (titre et lieu) est-il déjà à l'agenda ce jour-là ?
             *  - l'événement d'origine lui-même, ou un autre à la même heure : doublon certain,
             *    la date est sautée sans recours ;
             *  - à une autre heure : sautée aussi, mais l'utilisateur peut confirmer (plusieurs
             *    événements du même titre le même jour sont légitimes).
             */
            $similar_events = Evenement::findSimilarEvenements((string) $tab_event_source['titre'], (int) $tab_event_source['idLieu'], (string) $tab_event_source['nomLieu'], $target_date);
            $similar_source = null;
            $similar_same_time = null;
            foreach ($similar_events as $similar_event)
            {
                if ((int) $similar_event['idEvenement'] === $get['idE'])
                {
                    $similar_source = $similar_event;
                }
                elseif ($similar_event['horaire_debut'] === $tab_event_copied['horaire_debut'])
                {
                    $similar_same_time ??= $similar_event;
                }
            }

            $skip_reason_html = '';
            // l'événement déjà présent à cette date, vers lequel pointe le titre de la ligne
            $skip_event_id = 0;
            if ($similar_source !== null)
            {
                $skip_reason_html = "c'est la date de l'événement d'origine";
                $skip_event_id = (int) $similar_source['idEvenement'];
            }
            elseif ($similar_same_time !== null)
            {
                $skip_reason_html = 'déjà à l\'agenda à la même heure';
                $skip_event_id = (int) $similar_same_time['idEvenement'];
            }
            elseif ($similar_events !== [] && !$is_confirming_similar)
            {
                $similar_event = $similar_events[0];
                $similar_schedule_html = EvenementRenderer::schedulesToHhMm((string) $similar_event['horaire_debut'], (string) $similar_event['horaire_fin'], $target_date);
                $skip_reason_html = 'déjà à l\'agenda' . ($similar_schedule_html !== '' ? ' (' . $similar_schedule_html . ')' : '');
                $skip_event_id = (int) $similar_event['idEvenement'];
                $confirmable_dates[] = $target_date;
            }

            if ($skip_reason_html !== '')
            {
                $skipped_nb++;
                $table_html .= '<tr class="copy-result-skipped">' . $titleCellHtml($skip_event_id) . $row_rest_html . '<td><strong>Non copié</strong> : ' . $skip_reason_html . '</td></tr>';
                continue;
            }

			$sql_insert_attributs = "";
			$sql_insert_valeurs  = "";

			foreach ($tab_event_copied as $c => $v)
			{
				$sql_insert_attributs .= $connector->sanitize($c).", ";
				$sql_insert_valeurs .= "'".$connector->sanitize($v)."', ";
			}

			$sql_insert_attributs = mb_substr($sql_insert_attributs, 0, -2);
            $sql_insert_valeurs = mb_substr($sql_insert_valeurs, 0, -2);

            $sql_insert = "INSERT INTO evenement (" . $sql_insert_attributs . ") VALUES (" . $sql_insert_valeurs . ")";

			if ($connector->query($sql_insert))
			{
				$nouv_id = $connector->getInsertId();
                $created_nb++;

				// Nom des copies, maintenant que la base a attribué l'identifiant
				$sql_fichiers = [];

				if ($flyer_original !== '')
				{
					$tab_event_copied['flyer'] = $nouv_id . "_" . $target_date . $extension_flyer;
					$sql_fichiers[] = "flyer='" . $connector->sanitize($tab_event_copied['flyer']) . "'";
				}

				if ($image_originale !== '')
				{
					$tab_event_copied['image'] = $nouv_id . "_" . $target_date . "_img" . $extension_image;
					$sql_fichiers[] = "image='" . $connector->sanitize($tab_event_copied['image']) . "'";
				}

				if ($sql_fichiers !== [])
				{
					$connector->query("UPDATE evenement SET " . implode(', ', $sql_fichiers) . " WHERE idEvenement=" . (int) $nouv_id);
				}

				// actions sur la copie, en icônes : modifier, supprimer
                $table_html .= '<tr>' . $titleCellHtml((int) $nouv_id) . $row_rest_html
                    . '<td class="copy-result-actions">'
                    . '<a href="/event/edit.php?action=editer&idE=' . (int) $nouv_id . '" title="Modifier l\'événement" aria-label="Modifier l\'événement">' . $iconeEditer . '</a>'
                    . '<a href="#" id="btn_event_del_' . (int) $nouv_id . '" class="btn_event_del action_supprimer" data-id=' . (int) $nouv_id . ' data-token="' . SecurityToken::getToken() . '" title="Supprimer l\'événement" aria-label="Supprimer l\'événement"></a>'
                    . '</td>'
                    . '</tr>';

                if (!empty($tab_event_copied['flyer']))
				{
                    Evenement::safeCopyWithMiniature($flyer_original, $tab_event_copied['flyer']);
		        }

				if (!empty($tab_event_copied['image']))
				{
                    Evenement::safeCopyWithMiniature($image_originale, $tab_event_copied['image']);
                }

                $req_orga = $connector->query("SELECT idOrganisateur FROM evenement_organisateur WHERE idEvenement=".(int)$get['idE']);
				while ($tab = $connector->fetchArray($req_orga))
				{
					$sql =  "INSERT INTO evenement_organisateur (idEvenement, idOrganisateur) VALUES (".(int)$nouv_id.", ".(int)$tab['idOrganisateur'].")";
					$connector->query($sql);
				}
			}
		} // foreach date

        $source_link_html = '<a href="/event/evenement.php?idE=' . (int) $get['idE'] . '"><strong>' . $titre_html . '</strong> du ' . DateHelper::isoToFr($tab_even['e_dateEvenement']) . '</a>';

        $msg_html = $created_nb > 0
            ? '<p class="copy-result-lead">L\'événement ' . $source_link_html . ' a été copié vers ' . ($created_nb > 1 ? 'les ' . $created_nb . ' dates suivantes' : 'la date suivante') . ' :</p>'
            : '<p class="copy-result-lead">Aucune copie créée : l\'événement ' . $source_link_html . ' se trouve déjà ' . (count($target_dates) > 1 ? 'aux dates demandées' : 'à la date demandée') . '.</p>';

        if ($created_nb > 0 && $skipped_nb > 0)
        {
            $msg_html .= '<p>' . ($skipped_nb > 1 ? $skipped_nb . ' dates n\'ont pas été copiées' : '1 date n\'a pas été copiée') . ', car l\'événement s\'y trouve déjà.</p>';
        }

        if ($is_truncated)
        {
            $msg_html .= "<p><strong>La copie a été stoppée à " . (int) $copy_max_dates . " dates (afin de ménager les ressources du système), veuillez répéter l'opération pour les dates suivantes</strong></p>";
        }

        $_SESSION['copierEvenement_flash_msg'] = [
            'msg' => $msg_html,
            'table' => $table_html,
            'created_nb' => $created_nb,
            'skipped_nb' => $skipped_nb,
            'confirmable_dates' => $confirmable_dates,
            // le formulaire réaffiché sous le résultat reprend là où la saisie s'est arrêtée
            'next_date' => (new DateTimeImmutable($target_dates[count($target_dates) - 1]))->modify('+1 day')->format('d.m.Y'),
        ];

        $logger->info('[copierEvenement]', ['idE' => (int) $get['idE'], 'titre' => $tab_event_source['titre'], 'from' => $date_source, 'to' => $target_dates[0] . " - " . $target_dates[count($target_dates) - 1], 'created' => $created_nb, 'skipped' => $skipped_nb, 'confirm_similar' => (int) $is_confirming_similar, 'idP' => (int) ($_SESSION['SidPersonne'] ?? 0)]);

        header("Location: ?idE=".(int)$get['idE']); die();
	} //if nberreur = 0
} // if POST != ""


$page_titre = "copier un événement vers d'autres dates";
$extra_css = ["formulaires"];

// résultat de la copie qui vient d'avoir lieu : affiché une fois, au-dessus du formulaire
$copy_result = $_SESSION['copierEvenement_flash_msg'] ?? [];
unset($_SESSION['copierEvenement_flash_msg']);

// horaire de l'événement d'origine, rappelé dans le titre ; vide s'il n'en a pas
$source_schedule_html = EvenementRenderer::schedulesToHhMm((string) $tab_even['e_horaire_debut'], (string) $tab_even['e_horaire_fin'], (string) $tab_even['e_dateEvenement']);

$copy_form_action = basename(__FILE__) . "?action=coller&amp;idE=" . (int) $get['idE'];

include("../_header.inc.php");
?>

<main id="contenu" class="colonne">

    <header id="entete_contenu">
        <h1 class="copy-title">Copier l’événement du <?= DateHelper::isoToFr((string) $tab_even['e_dateEvenement'], 'annee', showDayOfWeek: false) ?><?php if ($source_schedule_html !== '') : ?> (<?= $source_schedule_html ?>)<?php endif; ?> vers d’autres dates</h1>
        <div class="spacer"></div>
    </header>

    <?php if (!empty($copy_result)) :
        $confirmable_dates = $copy_result['confirmable_dates'] ?? [];
        $confirmable_nb = count($confirmable_dates);
        ?>

        <div class="msg_ok_copy<?php if (empty($copy_result['created_nb'])) : ?> msg_ok_copy--nothing<?php endif; ?>">
            <?= $copy_result['msg']; ?>
            <table class="table" style="width:100%">
                <thead><tr><th>Événement</th><th>Date</th><th>Horaire</th><th></th></tr></thead>
                <tbody><?= $copy_result['table'] ?></tbody>
            </table>

            <?php if (!empty($copy_result['skipped_nb'])) : ?>
                <p class="copy-result-note">Chaque copie est un événement indépendant : une nouvelle copie ne remplace pas et ne met pas à jour les précédentes. Pour changer un horaire ou un texte, modifiez l’événement concerné.</p>
            <?php endif; ?>

            <?php if ($confirmable_nb > 0) : ?>
                <?php /* Témoin `formulaire` et non nom du bouton : js-submit-freeze-wait désactive
                         le bouton, son nom ne part pas */ ?>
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
                <a href="/event/evenement.php?idE=<?= (int) $get['idE'] ?>">Retour à l’événement d’origine</a>
            </p>
        </div>

    <?php endif; ?>

    <div style="width:94%;margin:0 auto">
        <?php
        // après une erreur : la saisie ; après une copie : lendemain de la dernière date
        // traitée ; 1er affichage : lendemain de l'événement d'origine
        $date_du = match (true) {
            isset($_POST['formulaire']) => $form_from,
            !empty($copy_result['next_date']) => (string) $copy_result['next_date'],
            default => (new DateTimeImmutable((string) $tab_even['e_dateEvenement']))->modify('+1 day')->format('d.m.Y'),
        };
        ?>
        <?php /* après une copie, le bandeau de résultat nomme déjà l'événement */ ?>
        <?php if (empty($copy_result)) : ?>
        <?= Ladecadanse\EvenementRenderer::eventShortArticleHtml($tab_even); ?>
        </article>
        <?php endif; ?>

        <form method="post" id="ajouter_editer" class="js-submit-freeze-wait" style="margin:0;background:#efefef;border-radius: 4px;" enctype="multipart/form-data" action="<?= $copy_form_action ?>">

            <fieldset>
                <ul class="copy-form-help">
                    <li>l’événement <?= empty($copy_result) ? 'ci-dessus' : 'd’origine' ?> reste à sa date : indiquez uniquement les <strong>nouvelles</strong> dates</li>
                    <li>chaque copie est un événement <strong>indépendant</strong> : une modification faite plus tard ne se répercute pas sur les autres, et une nouvelle copie ne remplace pas une précédente</li>
                    <li>dans la page suivante vous pourrez si besoin modifier ou supprimer chaque copie une par une</li>
                </ul>

                <?php /* grille : les deux champs et le bouton sur une ligne, l'aide du 2e champ sous
                         celui-ci, l'annonce (remplie par web/js/forms.js) alignée sur « du » */ ?>
                <div class="copy-dates">
                    <span class="copy-dates-field">
                        <label for="date-from" style="float:none">du </label><input type="text" name="from" size="9" id="date-from" class="datepicker_from" placeholder="jj.mm.aaaa" required value="<?= sanitizeForHtml($date_du); ?>">
                    </span>
                    <span class="copy-dates-field" style="position:relative">
                        <label for="date-to" style="float:none">au </label><input type="text" name="to" size="9" id="date-to" class="datepicker_to" placeholder="jj.mm.aaaa" aria-describedby="copy-to-hint" value="<?= sanitizeForHtml($form_to); ?>">
                    </span>
                    <input id="coller" name="submit" type="submit" class="submit" value="Coller">
                    <?php /* le jour est écrit par forms.js d'après le 1er champ */ ?>
                    <div id="copy-to-hint" class="copy-to-hint">Laisser vide si vous ne collez l’événement que vers <span id="copy-to-hint-date">un seul jour</span></div>
                    <p id="copy-range-preview" class="copy-range-preview" aria-live="polite" data-source-date="<?= sanitizeForHtml((string) $tab_even['e_dateEvenement']) ?>" data-max-dates="<?= (int) $copy_max_dates ?>"></p>
                </div>
            </fieldset>

            <?= $verif->getHtmlErreur('dateEvenement') ?>
            <input type="hidden" name="formulaire" value="ok" />
            <input type="hidden" name="token" value="<?=  SecurityToken::getToken(); ?>" />
        </form>
    </div>
</main> <!-- fin contenu -->

<div id="colonne_gauche" class="colonne">
    <?php include("_navigation_calendrier.inc.php"); ?>
</div>

<?php
include("../_footer.inc.php");
?>
