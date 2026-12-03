<?php
/**
 * Supprime, dépublie (avec ou sans motif envoyé à l'auteur), accepte ou change de catégorie
 * un événement, à la demande des liens « Supprimer », « Dépublier » et « Accepter », du menu
 * des motifs de dépublication et du menu « Catégorie » (Events dans web/js/global.js).
 *
 * POST seulement, avec le jeton CSRF de la session, que ces liens portent dans data-token.
 * En GET, un simple lien ou une redirection depuis un site tiers suffirait à déclencher
 * l'action au nom de la personne connectée : le cookie de session, SameSite=Lax, accompagne
 * les navigations de premier niveau. Le jeton ferme la voie que Lax laisse ouverte aux
 * requêtes venues du site lui-même.
 */

require_once("../../app/bootstrap.php");

use Ladecadanse\Evenement;
use Ladecadanse\EvenementRenderer;
use Ladecadanse\EventCategory;
use Ladecadanse\HtmlShrink;
use Ladecadanse\Lieu;
use Ladecadanse\Personne;
use Ladecadanse\Security\SecurityToken;
use Ladecadanse\UserLevel;
use Ladecadanse\Utils\AuteurNotifier;
use Ladecadanse\Utils\DateHelper;
use Ladecadanse\Utils\Mailing;
use Ladecadanse\Utils\QueryParamValidator;
use Ladecadanse\Utils\Text;
use Ladecadanse\Utils\WebLink;

header('X-Robots-Tag: noindex');

// Lu par event/edit.php (LieuInfo dans web/js/global.js) pour afficher le popover d'un
// lieu sélectionné : accessible sans connexion, comme ce formulaire lui-même l'est pour
// « Proposer un événement ». GET, et non POST, car sans effet de bord — pas de jeton CSRF à
// exiger ; l'en-tête X-Requested-With écarte au moins la navigation directe.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'lieu-for-event')
{
    if (empty($_SERVER['HTTP_X_REQUESTED_WITH']))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
        die();
    }

    try
    {
        $idLieu = (int) QueryParamValidator::validateUrlQueryValue($_GET['idL'] ?? '', "int", 1);
    }
    catch (Exception)
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 400 Bad Request");
        die();
    }

    $lieu = Lieu::getLieu($idLieu);

    if (empty($lieu))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 404 Not Found");
        die();
    }

    // Même règle que lieu/lieu.php : un lieu dépublié ne reste visible qu'à ses éditeurs,
    // même si le <select> de ce formulaire ne propose que des lieux publiés.
    if ($lieu['statut'] === 'inactif' && !(isset($_SESSION['Sgroupe']) && $_SESSION['Sgroupe'] <= UserLevel::AUTHOR))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
        die();
    }

    $adresse = HtmlShrink::adresseCompacteSelonContexte($lieu['loc_canton'], $lieu['loc_localite'], $lieu['quartier'], $lieu['adresse']);
    $horaire = trim((string) ($lieu['horaire_general'] ?? ''));

    echo '<p class="lieu-info-popover__nom"><a href="/lieu/lieu.php?idL=' . $idLieu . '" target="_blank" rel="noopener">' . sanitizeForHtml($lieu['nom']) . '</a></p>';
    echo '<p class="lieu-info-popover__adresse">' . sanitizeForHtml($adresse) . '</p>';

    if (!empty($lieu['URL']))
    {
        echo '<p class="lieu-info-popover__url">' . WebLink::html($lieu['URL'], iconeParDefaut: 'fa-globe') . '</p>';
    }

    if ($horaire !== '')
    {
        echo '<p class="lieu-info-popover__horaire">' . Text::lnAndUrlToHtml($horaire) . '</p>';
    }

    die();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
{
    header('Allow: POST');
    header($_SERVER["SERVER_PROTOCOL"] . " 405 Method Not Allowed");
    die();
}

if (!$authorization->checkGroup(UserLevel::ACTOR)) {
	header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
    die();
}

// 400 et non 403, réservé au manque de droits : ce refus-là vient le plus souvent d'une page
// rendue dans une session qui n'a plus cours, et le script propose de la recharger
if (!SecurityToken::check($_POST['token'] ?? '', $_SESSION['token'] ?? ''))
{
    header($_SERVER["SERVER_PROTOCOL"] . " 400 Bad Request");
    die();
}

$post['id'] = filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
$post['action'] = strip_tags((string) ($_POST['action'] ?? ''));

if ($post['action'] == 'delete' && !empty($post['id']))
{
    $req_im = $connector->query("SELECT titre, flyer, image, idLieu, genre, dateEvenement, horaire_fin, dateAjout
    FROM evenement WHERE idEvenement=" . (int) $post['id']);

    $val_even = $connector->fetchArray($req_im);

    // Un événement passé est une archive : le supprimer détruit l'historique encore plus
    // sûrement que le recycler. Même règle et même seuil que le verrou d'édition.
    $is_even_editable = !empty($val_even)
        && ($authorization->isPersonneEditor($_SESSION)
            || !DateHelper::isEvenementPast($val_even['dateEvenement'], $val_even['horaire_fin']));

    if ($is_even_editable && (($authorization->isAuthor('evenement', $_SESSION['SidPersonne'], $post['id']) && $_SESSION['Sgroupe'] <= 8) || $_SESSION['Sgroupe'] < 2))
    {
        if (!empty($val_even['flyer']))
        {
            Evenement::rmImageAndItsMiniature($val_even['flyer']);
        }

        if (!empty($val_even['image']))
        {
            Evenement::rmImageAndItsMiniature($val_even['image']);
        }

        if ($connector->query("DELETE FROM evenement WHERE idEvenement=" . (int) $post['id']))
        {
            header('HTTP/1.1 200 OK');
            echo 1;
        }
        else
        {
            header('HTTP/1.1 304 Not Modified');
            echo 0;
        }
    }
    else
    {
        header('HTTP/1.1 403 Forbidden');
        echo 0;
    }
}

// Menu « Catégorie » (EvenementRenderer::recategorizeMenuHtml()) : déplace l'événement et,
// sur demande, en avertit l'auteur — le raccourci du passage par le formulaire d'édition,
// réservé comme son fieldset « E-mail à l'auteur » aux administrateurs.
if ($post['action'] == 'recategorize' && !empty($post['id']))
{
    if ($_SESSION['Sgroupe'] > UserLevel::ADMIN)
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
        die();
    }

    $stmt = $connectorPdo->prepare("SELECT titre, genre, dateEvenement, dateAjout, idPersonne, user_email FROM evenement WHERE idEvenement = ?");
    $stmt->execute([(int) $post['id']]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (empty($event))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 404 Not Found");
        die();
    }

    // La liste du formulaire d'édition, pas EventCategory::ALL : une catégorie en préversion
    // ne se poste pas plus ici que là-bas. 422 et non 400, que le script lit comme un jeton refusé.
    $category = (string) ($_POST['category'] ?? '');
    if (!array_key_exists($category, EventCategory::selectableForEdit($event['genre'], EventCategory::isEnabled())))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 422 Unprocessable Entity");
        die();
    }

    $label = EvenementRenderer::categoryDisplayLabel($category);
    $notified = false;

    // même catégorie (page périmée) : ni écriture ni mail
    if ($category !== (string) $event['genre'])
    {
        $stmt = $connectorPdo->prepare("UPDATE evenement SET genre = ? WHERE idEvenement = ?");
        $stmt->execute([$category, (int) $post['id']]);

        // les messages flash sont rendus sans échappement : le libellé est échappé ici
        $flash_msg = "L'événement a été déplacé dans la catégorie « " . sanitizeForHtml($label) . " ».";

        if (!empty($_POST['notify']))
        {
            $recipient = Personne::resolveNotifiableAuthor((int) $event['idPersonne'], $event['user_email']);

            if ($recipient === null)
            {
                $message .= " L'auteur n'a pas été notifié : pas d'adresse connue, ou compte de l'équipe.";
            }
            else
            {
                $motif = 'categorie_deplacee';
                $notified = (new AuteurNotifier($tplEngine, new Mailing()))->notify(
                    $recipient['email'],
                    $recipient['name'],
                    $event['titre'],
                    $event['dateEvenement'],
                    $event['dateAjout'] ?? '',
                    $site_full_url . "event/evenement.php?idE=" . (int) $post['id'],
                    $_SESSION['Semail'] ?? EMAIL_ADMIN,
                    $_SESSION['user'] ?? '',
                    [$motif],
                    '',
                    // le motif du catalogue, complété de la catégorie d'arrivée
                    [$motif => $glo_motifs_notification_auteur[$motif] . ' : ' . $label]
                );

                $flash_msg .= $notified ? " Un message a été envoyé à l'auteur." : " L'envoi du message à l'auteur a échoué.";
            }
        }

        $_SESSION['evenement-edit_flash_msg'] = $flash_msg;

        $logger->info('[evenement-recategorize]', ['idE' => (int) $post['id'], 'de' => $event['genre'], 'vers' => $category, 'notified' => (int) $notified, 'idP' => (int) ($_SESSION['SidPersonne'] ?? 0)]);
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['category' => $category, 'label' => $label, 'notified' => $notified]);
    die();
}

// Lien « Accepter » (EvenementRenderer::acceptLinkHtml()), à la suite du label PROPOSÉ de la
// fiche : publie l'événement proposé et le confirme à la personne qui l'a proposé, comme le
// fait event/edit.php quand le statut y passe de « proposé » à « publié ». Réservé aux
// éditeurs, seuls à qui ce formulaire offre le statut « proposé ».
if ($post['action'] == 'accept' && !empty($post['id']))
{
    if (!$authorization->isPersonneEditor($_SESSION))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
        die();
    }

    $stmt = $connectorPdo->prepare("SELECT titre, statut, user_email FROM evenement WHERE idEvenement = ?");
    $stmt->execute([(int) $post['id']]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (empty($event))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 404 Not Found");
        die();
    }

    // La condition sur le statut rend l'acceptation atomique : de deux clics concurrents, ou
    // d'un clic sur une page périmée, un seul écrit — et un seul envoie le mail.
    $stmt = $connectorPdo->prepare("UPDATE evenement SET statut = 'actif' WHERE idEvenement = ? AND statut = 'propose'");
    $stmt->execute([(int) $post['id']]);
    $accepted = $stmt->rowCount() === 1;
    $notified = false;

    if ($accepted)
    {
        $flash_msg = "L'événement a été publié.";

        if (!empty($event['user_email']))
        {
            $subject = "Votre événement \"" . $event['titre'] . "\" sur La décadanse a été publié";
            $contenu_message = "Bonjour,\n\n";
            $contenu_message .= "Merci de nous avoir proposé un événement, nous venons de le publier : ";
            $contenu_message .= $site_full_url . "event/evenement.php?idE=" . (int) $post['id'];
            $contenu_message .= "\n\n";
            $contenu_message .= "La décadanse";

            $notified = (new Mailing())->toUser($event['user_email'], $subject, $contenu_message);

            // les messages flash sont rendus sans échappement : l'adresse est échappée ici
            $flash_msg .= $notified
                ? " Un email de confirmation a été envoyé à " . sanitizeForHtml($event['user_email']) . "."
                : " L'envoi de l'email de confirmation a échoué.";
        }

        $_SESSION['evenement-edit_flash_msg'] = $flash_msg;

        $logger->info('[evenement-accept]', ['idE' => (int) $post['id'], 'notified' => (int) $notified, 'idP' => (int) ($_SESSION['SidPersonne'] ?? 0)]);
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['accepted' => $accepted, 'notified' => $notified]);
    die();
}

// Motifs attenants à « Dépublier » (EvenementRenderer::unpublishWithReasonMenuHtml()) :
// dépublie l'événement et envoie à l'auteur le mail de event/edit.php réduit au motif
// choisi. Réservé, comme le fieldset « E-mail à l'auteur » de ce formulaire, aux
// administrateurs.
if ($post['action'] == 'unpublish-notify' && !empty($post['id']))
{
    if ($_SESSION['Sgroupe'] > UserLevel::ADMIN)
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
        die();
    }

    // 422 et non 400, que le script lit comme un jeton refusé
    $motif = (string) ($_POST['motif'] ?? '');
    if (!array_key_exists($motif, EvenementRenderer::UNPUBLISH_REASONS))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 422 Unprocessable Entity");
        die();
    }

    $stmt = $connectorPdo->prepare("SELECT titre, dateEvenement, dateAjout, idPersonne, user_email FROM evenement WHERE idEvenement = ?");
    $stmt->execute([(int) $post['id']]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (empty($event))
    {
        header($_SERVER["SERVER_PROTOCOL"] . " 404 Not Found");
        die();
    }

    // La condition sur le statut rend l'action atomique : de deux clics concurrents, ou d'un
    // clic sur une page périmée, un seul dépublie — et un seul envoie le mail.
    $stmt = $connectorPdo->prepare("UPDATE evenement SET statut = 'inactif' WHERE idEvenement = ? AND statut != 'inactif'");
    $stmt->execute([(int) $post['id']]);
    $unpublished = $stmt->rowCount() === 1;
    $notified = false;

    if (!$unpublished)
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['unpublished' => false, 'notified' => false]);
        die();
    }

    $message = "L'événement a été dépublié.";
    $recipient = Personne::resolveNotifiableAuthor((int) $event['idPersonne'], $event['user_email']);

    if ($recipient === null)
    {
        $message .= " L'auteur n'a pas été notifié : pas d'adresse connue, ou compte de l'équipe.";
    }
    else
    {
        $notified = (new AuteurNotifier($tplEngine, new Mailing()))->notify(
            $recipient['email'],
            $recipient['name'],
            $event['titre'],
            $event['dateEvenement'],
            $event['dateAjout'] ?? '',
            $site_full_url . "event/evenement.php?idE=" . (int) $post['id'],
            $_SESSION['Semail'] ?? EMAIL_ADMIN,
            $_SESSION['user'] ?? '',
            [$motif],
            '',
            $glo_motifs_notification_auteur
        );

        $message .= $notified
            ? " Le motif « " . EvenementRenderer::UNPUBLISH_REASONS[$motif] . " » a été envoyé à l'auteur."
            : " L'envoi du message à l'auteur a échoué.";
    }

    // La fiche, rechargée, affiche le compte rendu en message flash ; une liste, qui ne se
    // recharge pas, le reçoit dans la réponse. Le flash est rendu sans échappement.
    if (!empty($_POST['flash']))
    {
        $_SESSION['evenement-edit_flash_msg'] = sanitizeForHtml($message);
    }

    $logger->info('[evenement-unpublish-notify]', ['idE' => (int) $post['id'], 'motif' => $motif, 'notified' => (int) $notified, 'idP' => (int) ($_SESSION['SidPersonne'] ?? 0)]);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['unpublished' => true, 'notified' => $notified, 'message' => $message]);
    die();
}

if ($post['action'] == 'unpublish' && !empty($post['id']))
{
    $req_im = $connector->query("SELECT titre, flyer, image, idLieu, genre, dateEvenement, idPersonne, dateAjout FROM evenement WHERE idEvenement=" . (int) $post['id']);

    $val_even = $connector->fetchArray($req_im);

    if (!empty($val_even) &&
            (
        (isset($_SESSION['Sgroupe']) && ($_SESSION['Sgroupe'] <= UserLevel::AUTHOR || (isset($_SESSION['SidPersonne']) && $_SESSION['SidPersonne'] == $val_even['idPersonne']))
            )
        ||  (isset($_SESSION['Saffiliation_lieu']) && !empty($val_even['idLieu']) && $val_even['idLieu'] == $_SESSION['Saffiliation_lieu'])
         || isset($_SESSION['SidPersonne']) && $authorization->isPersonneInEvenementByOrganisateur($_SESSION['SidPersonne'], $post['id'])
         || isset($_SESSION['SidPersonne']) && $authorization->isPersonneInLieuByOrganisateur($_SESSION['SidPersonne'], $val_even['idLieu'])	))
    {

        if ($connector->query("UPDATE evenement SET statut='inactif' WHERE idEvenement=" . (int) $post['id']))
        {
            header('HTTP/1.1 200 OK');
            echo 1;
        }
        else
        {
            header('HTTP/1.1 304 Not Modified');
            echo 0;
        }
    }
    else
    {
        header('HTTP/1.1 403 Forbidden');
        echo 0;
    }
}
