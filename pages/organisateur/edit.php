<?php

require_once("../../app/bootstrap.php");

use Ladecadanse\Edition;
use Ladecadanse\HtmlShrink;
use Ladecadanse\Organisateur;
use Ladecadanse\OrganisateurEdition;
use Ladecadanse\Security\CurrentUserEditing;
use Ladecadanse\Security\SecurityToken;
use Ladecadanse\UserLevel;
use Ladecadanse\Utils\QueryParamValidator;

if (!$authorization->checkGroup(UserLevel::ACTOR))
{
    header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
    header("Location: /user/login.php");
    die();
}

// null quand l'action n'existe pas : la page répond alors 400, là où l'exception levée
// par validateUrlQueryValue() faisait un 500 d'une url abîmée ou d'un passage de bot
$action_demandee = QueryParamValidator::enumFromQuery($_GET['action'] ?? null, Edition::ACTIONS, 'ajouter');

$get = [
    'action' => $action_demandee ?? 'ajouter',
    'idO' => (int) ($_GET['idO'] ?? 0),
];

$is_edit_mode = in_array($get['action'], ['editer', 'update'], true);

/*
 * Les deux refus se rendent dans la page du site, avec le statut HTTP qui va avec :
 * un message HTML nu au-dessus d'une page vide n'offrait ni retour à l'accueil, ni
 * au client le moyen de distinguer un refus d'une réponse normale.
 */
$http_error = null;

if ($action_demandee === null)
{
    $http_error = [400, 'Bad Request', "Cette action n'existe pas"];
}
elseif ($is_edit_mode && $get['idO'] <= 0)
{
    $http_error = [400, 'Bad Request', "Aucun organisateur n'est désigné"];
}
elseif ($is_edit_mode && !$authorization->isPersonneAllowedToEditOrganisateur($_SESSION, $get['idO']))
{
    $http_error = [403, 'Forbidden', "Vous ne pouvez pas modifier cet organisateur"];
}

if ($http_error !== null)
{
    include("../_erreur_http.inc.php");
    exit;
}

/*
 * Qui remplit le formulaire, et ce que son niveau l'autorise à y changer : publier ou
 * dépublier une fiche reste une décision de modération. La vue s'en sert pour ce qu'elle
 * propose, OrganisateurEdition pour ce qu'il accepte d'écrire.
 */
$current_user = CurrentUserEditing::fromSession($_SESSION, $authorization);

$organisateur_form = new OrganisateurEdition();
$organisateur_form->setAction($get['action']);
$organisateur_form->setCurrentUser($current_user);

$is_form_submitted = isset($_POST['form_submitted']);

if ($is_edit_mode)
{
    $organisateur_form->setIdOrganisateur($get['idO']);

    /*
     * Au premier affichage la fiche remplit le formulaire ; à la soumission on ne relit
     * que l'état de référence, la recharger écraserait la saisie en cours. Sans ce
     * contrôle, un identifiant inconnu rendait un formulaire vide sous un titre sans nom,
     * et l'UPDATE qui suivait ne touchait aucune ligne en annonçant une réussite.
     */
    $organisateur_exists = $is_form_submitted
        ? $organisateur_form->refreshStoredValues()
        : $organisateur_form->loadValues($get['idO']);

    if (!$organisateur_exists)
    {
        $http_error = [404, 'Not Found', "Cet organisateur n'existe pas ou plus"];
        include("../_erreur_http.inc.php");
        exit;
    }
}

$security_token_mismatch = false;
if ($is_form_submitted)
{
    if (!SecurityToken::check($_POST['token'] ?? '', $_SESSION['token'] ?? ''))
    {
        $security_token_mismatch = true;
    }
    elseif ($organisateur_form->processSubmission($_POST, $_FILES))
    {
        $_SESSION['organisateur_flash_msg'] = $organisateur_form->getResultMessage();
        header("Location: /organisateur/organisateur.php?idO=" . $organisateur_form->getIdOrganisateur());
        die();
    }
    elseif (!$organisateur_form->hasErrors())
    {
        // La saisie est valide et l'enregistrement a pourtant échoué : la base est
        // hors d'état, ce dont l'auteur du formulaire ne peut rien faire.
        throw new RuntimeException("L'enregistrement de l'organisateur a échoué sans erreur de validation");
    }
}

$page_titre = $is_edit_mode ? "modifier un organisateur" : "ajouter un organisateur";
$extra_css = ["formulaires"];
include("../_header.inc.php");
?>

<main id="contenu" class="colonne">

    <header id="entete_contenu">
        <h1>
            <?php if ($is_edit_mode) : ?>
                Modifier l'organisateur
                <a href="/organisateur/organisateur.php?idO=<?= $get['idO'] ?>"><?= sanitizeForHtml($organisateur_form->getStoredName()) ?></a>
            <?php else : ?>
                Ajouter un organisateur
            <?php endif; ?>
        </h1>
        <div class="spacer"></div>
    </header>

    <?php if ($security_token_mismatch) : ?>
        <?php HtmlShrink::msgErreur("Le système de sécurité du site n'a pu authentifier votre action. Veuillez réafficher ce formulaire et réessayer"); ?>
    <?php elseif ($organisateur_form->hasErrors()) : ?>
        <?php HtmlShrink::msgErreur("Il y a " . $organisateur_form->getErrorCount() . " erreur(s)"); ?>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" id="ajouter_editer" class="js-submit-freeze-wait" action="<?= basename(__FILE__) ?>?action=<?= $is_edit_mode ? "update&amp;idO=" . (int) $get['idO'] : "insert" ?>">

    <p>* indique un champ obligatoire</p>

    <fieldset>
        <legend>Identité</legend>

        <input type="hidden" name="MAX_FILE_SIZE" value="<?= UPLOAD_MAX_FILESIZE ?>" />

        <p>
            <label for="nom">Nom*</label>
            <input type="text" name="nom" id="nom" size="50" maxlength="<?= Organisateur::FIELDS['nom']['max'] ?>" value="<?= sanitizeForHtml($organisateur_form->getValeur('nom')) ?>" required />
            <?= $organisateur_form->getHtmlErreur("nom") ?>
        </p>

        <?php
        $image_form = $organisateur_form;
        $image_entity = Organisateur::class;
        $image_field = 'logo';
        $image_label = 'Logo';
        $image_title = "Logo qui s'affichera à droite du titre";
        include("../_champ_image.inc.php");
        ?>
    </fieldset>

    <fieldset>
        <legend>Infos pratiques</legend>

        <p>
            <label for="adresse">Adresse</label>
            <input type="text" name="adresse" id="adresse" size="50" maxlength="<?= Organisateur::FIELDS['adresse']['max'] ?>" value="<?= sanitizeForHtml($organisateur_form->getValeur('adresse')) ?>" />
            <?= $organisateur_form->getHtmlErreur("adresse") ?>
        </p>

        <p>
            <label for="URL">Site web</label>
            <input type="url" name="URL" id="URL" size="50" maxlength="<?= Organisateur::FIELDS['URL']['max'] ?>" value="<?= sanitizeForHtml($organisateur_form->getValeur('URL')) ?>" />
            <?= $organisateur_form->getHtmlErreur("URL") ?>
        </p>

        <p>
            <label for="email">Email</label>
            <input type="email" name="email" id="email" size="40" maxlength="<?= Organisateur::FIELDS['email']['max'] ?>" value="<?= sanitizeForHtml($organisateur_form->getValeur('email')) ?>" />
            <?= $organisateur_form->getHtmlErreur("email") ?>
        </p>
    </fieldset>

    <fieldset>
        <legend>Présentation</legend>

        <p>
            <label for="presentation">Texte</label>
            <?php /* TinyMCE remplace le textarea par un bloc à lui, dont la police revient à 16px :
                     une marge en em posée dessus ne vaudrait pas celle des autres champs. D'où ce
                     conteneur, qui garde la taille de police du formulaire — voir edit.css */ ?>
            <?php /* pas de maxlength ici : TinyMCE remplace le textarea, l'attribut ne
                     s'appliquerait donc à rien, et le HTML qu'il produit n'a pas la longueur
                     du texte saisi. Seule Organisateur::FIELDS['presentation'] tranche. */ ?>
            <span class="champ-riche">
                <textarea name="presentation" id="presentation" class="tinymce" rows="10" cols="50"><?= sanitizeForHtml($organisateur_form->getValeur('presentation')) ?></textarea>
            </span>
            <?= $organisateur_form->getHtmlErreur("presentation") ?>
        </p>
    </fieldset>

    <fieldset>
        <legend>Photo</legend>

        <?php
        $image_form = $organisateur_form;
        $image_entity = Organisateur::class;
        $image_field = 'photo';
        $image_label = 'Photo';
        $image_title = "Photo qui s'affichera en haut à droite";
        include("../_champ_image.inc.php");
        ?>
    </fieldset>

    <?php if ($current_user->canEditAdminFields) : ?>
    <fieldset>
        <legend>Admin</legend>

        <?php /* Un groupe de radios a besoin de son propre libellé : la légende du fieldset
                 le lui donnait tant qu'elle disait « Statut ». */ ?>
        <fieldset class="groupe-radios">
            <legend>Statut</legend>

            <ul class="radio mobile-vertical">
                <?php foreach (Organisateur::STATUTS as $status_value => $status_label) : ?>
                    <li class="listehoriz">
                        <input type="radio" name="statut" value="<?= $status_value ?>" id="statut_<?= $status_value ?>" class="radio_horiz"
                            <?= $organisateur_form->getValeur('statut') === $status_value ? 'checked="checked"' : '' ?> />
                        <label class="continu" for="statut_<?= $status_value ?>"><?= $status_label ?></label>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?= $organisateur_form->getHtmlErreur("statut") ?>
        </fieldset>

        <p>
            <label for="admin_note">Note</label>
            <?php /* Pas de maxlength : le navigateur compte un saut de ligne pour un caractère,
                     le serveur pour deux (CRLF), et laisserait saisir ce que
                     Organisateur::FIELDS['admin_note'] refuse ensuite. */ ?>
            <textarea name="admin_note" id="admin_note" cols="50" rows="4"><?= sanitizeForHtml($organisateur_form->getValeur('admin_note')) ?></textarea>
            <?= $organisateur_form->getHtmlErreur("admin_note") ?>
        </p>
        <div class="guideChamp">Texte brut, que seuls les administrateurs voient : dans la liste des organisateurs et sur la fiche</div>
    </fieldset>
    <?php endif; ?>

    <?php if ($current_user->canEditEditorFields) : ?>
        <?php
        $event_sources_form = $organisateur_form;
        include("../_event_sources_fields.inc.php");
        ?>
    <?php endif; ?>

    <p class="piedForm">
        <?php /* Témoin de soumission : le bouton est désactivé par js-submit-freeze-wait, son
                 nom ne part donc pas. Les autres formulaires du site le nomment « formulaire ». */ ?>
        <input type="hidden" name="form_submitted" value="1" />
        <input type="hidden" name="token" value="<?= SecurityToken::getToken() ?>" />
        <input type="submit" value="Enregistrer" class="submit submit-big" />
    </p>

    </form>

</main>

<div id="colonne_gauche" class="colonne">
</div>

<div id="colonne_droite" class="colonne">
</div>

<?php
include("../_footer.inc.php");
