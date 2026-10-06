<?php

/*
 * @package ladecadanse
 * @copyright  Copyright (c) 2007 - 2025 Michel Gaudry <michel@ladecadanse.ch>
 * @license    AGPL License; see LICENSE file for details.
 */

namespace Ladecadanse;

use Ladecadanse\Evenement;
use Ladecadanse\EvenementCalendarRenderer;
use Ladecadanse\HtmlShrink;
use Ladecadanse\Lieu;
use Ladecadanse\Organisateur;
use Ladecadanse\Security\Authorization;
use Ladecadanse\Security\SecurityToken;
use Ladecadanse\Utils\DateHelper;
use Ladecadanse\Utils\RefList;
use Ladecadanse\Utils\Text;
use Ladecadanse\Utils\WebLink;

/**
 * Description of EvenementRenderer
 *
 * @author Michel Gaudry <michel@ladecadanse.ch>
 */
class EvenementRenderer
{
    /** Largeur des vignettes des listes compactes : derniers ajoutés, tableaux de lieu et d'organisateur. */
    public const int SMALL_FIGURE_WIDTH = 60;

    /**
     * Plafond de charge utile de la description d'une carte d'événement.
     * La hauteur du bloc, elle, est plafonnée par le line-clamp de global.css.
     */
    public const DESCRIPTION_MAX_CHARS = 60 * 6;

    /**
     * Longueur au-delà de laquelle le prix d'une carte est coupé : rangé sous l'adresse, il doit
     * y tenir sur une ligne.
     */
    public const PRICE_MAX_CHARS = 40;

    /**
     * Largeur d'une heure d'événement sur la barre de progression (#51), en pixels : la barre dit
     * la durée par sa longueur avant de dire la part écoulée par son remplissage.
     */
    public const PROGRESS_PX_PER_HOUR = 20;

    /**
     * Horizon du compte à rebours (#51), en minutes.
     *
     * Au-delà, la carte ne montre aucun repère : sur une liste du soir, savoir qu'un concert est
     * « dans 7h » n'aide personne à décider, et la colonne s'encombre d'autant de repères qu'il y
     * a d'événements. L'horaire, lui, reste affiché.
     */
    public const COUNTDOWN_VISIBLE_WITHIN_MINUTES = 60;

    /** En deçà, le compte à rebours passe en gras : il est temps de partir. */
    public const COUNTDOWN_URGENT_UNDER_MINUTES = 30;

    /** Barre dimensionnée par la durée de l'événement, à PROGRESS_PX_PER_HOUR près (#51). */
    public const BAR_BY_DURATION = 'duration';

    /**
     * Barre occupant la largeur disponible : dans la colonne étroite d'un tableau, une largeur
     * proportionnelle serait tantôt minuscule, tantôt plafonnée — autant la remplir.
     */
    public const BAR_FULL_WIDTH = 'full';

    /** Pas de barre : « Terminé » ou « En cours » en toutes lettres, là où la place manque. */
    public const BAR_NONE = 'none';

    /** La coche qui précède « Terminé », dans la barre comme en toutes lettres. */
    private const string TERMINE_ICONE = '<i class="fa fa-check-square" aria-hidden="true"></i>';

    /**
     * Nombre de vignettes servies en chargement immédiat avant de basculer en `loading="lazy"`.
     *
     * L'agenda d'une journée chargée rend jusqu'à 140 vignettes, toutes téléchargées d'emblée
     * jusqu'ici. Les premières doivent le rester : `lazy` sur une image déjà visible retarde
     * son affichage au lieu de l'avancer, le navigateur ne la demandant qu'une fois la mise en
     * page calculée.
     */
    public const EAGER_FIGURES_PER_REQUEST = 6;

    /**
     * Vignettes déjà rendues dans cette requête, pour distinguer celles du premier écran.
     *
     * L'agenda groupe ses événements par genre, en deux boucles imbriquées : aucun indice de
     * rang ne remonte jusqu'ici, d'où ce compteur plutôt qu'un paramètre à faire traverser
     * index.php, lieu.php et organisateur.php.
     */
    private static int $figuresRendered = 0;

    /** Comportement du lien de dépublication après succès : masque la ligne de l'événement */
    public const UNPUBLISH_THEN_HIDE = 'hide';
    /** Comportement du lien de dépublication après succès : met à jour la pastille de statut de la ligne */
    public const UNPUBLISH_THEN_STATUS = 'status';
    /** Comportement du lien de dépublication après succès : recharge la page */
    public const UNPUBLISH_THEN_RELOAD = 'reload';

    public static $iconStatus = [
        "actif" => "<div class='even-icon-status-round statut-actif' title='Publié'>&nbsp;</div>",
        "inactif" => "<div class='even-icon-status-round statut-inactif' title='Dépublié'>&nbsp;</div>",
        "annule" => "<div class='even-icon-status-round statut-annule' title='Annulé'>&nbsp;</div>",
        "complet" => "<div class='even-icon-status-round statut-complet' title='Complet'>&nbsp;</div>",
        "ancien" => "<div class='even-icon-status-round statut-ancien' title='Ancien'>&nbsp;</div>",
        "propose" => "<div class='even-icon-status-round statut-propose' title='Proposé'>&nbsp;</div>",
        "demande" => "demande"
    ];


    public static function titreSelonStatutHtml(string $titre, string $statut, bool $isPersonneAllowedToEdit = false): string
    {
        // Le titre est du texte brut : on l'échappe ici, au plus près du rendu, plutôt que chez
        // chaque appelant (l'un d'eux l'avait oublié, d'où une XSS stockée sur les titres proposés
        // par le formulaire public, lus par les éditeurs). Les balises de statut ajoutées ensuite
        // sont les nôtres et restent intactes.
        $titreHtml = sanitizeForHtml($titre);
        $result = $titreHtml;

        $badge = '';
        if (isset(Evenement::$statuts_evenement[$statut]))
        {
            $badge = ' <span class="even-statut-label statut-' . $statut . '">' . mb_strtoupper(Evenement::$statuts_evenement[$statut]) . '</span>';
        }

        if ($statut == 'actif' || (in_array($statut, ['inactif', 'propose']) && !$isPersonneAllowedToEdit))
        {
            $badge = '';
        }

        if ($statut == "annule")
        {
            $result = '<strike>' . $titreHtml . '</strike>';
        }

        if ($statut == "complet")
        {
            $result = '<em>' . $titreHtml . '</em>';
        }

        return $result . $badge;
    }

    /**
     * Lien ajax de dépublication, traité par Events.init() dans web/js/global.js
     *
     * L'appelant est responsable du contrôle des droits d'édition ;
     * event/actions.php les revérifie de son côté.
     *
     * Le lien porte le jeton CSRF de la session, sans lequel event/actions.php refuse la
     * dépublication. getToken() le crée au besoin : une page qui rend ce lien n'a rien
     * d'autre à faire pour que le jeton existe en session.
     *
     * @param int $idEvenement
     * @param string $labelHtml contenu du lien : icône et/ou texte
     * @param string $onSuccess une des constantes self::UNPUBLISH_THEN_*
     */
    public static function unpublishLinkHtml(int $idEvenement, string $labelHtml, string $onSuccess = self::UNPUBLISH_THEN_HIDE): string
    {
        return '<a href="#" id="btn_event_unpublish_' . $idEvenement . '" class="btn_event_unpublish"'
            . ' data-id="' . $idEvenement . '" data-token="' . SecurityToken::getToken() . '"'
            . ' data-on-success="' . sanitizeForHtml($onSuccess) . '"'
            . ' title="Dépublier cet événement">' . $labelHtml . '</a>';
    }

    /**
     * Lien ajax d'acceptation d'un événement proposé (statut propose -> actif), à poser à la
     * suite du label PROPOSÉ. Traité par Events.init() dans web/js/global.js, qui recharge la
     * page, puis par l'action `accept` de event/actions.php, qui revérifie les droits.
     *
     * L'appelant ne le rend qu'aux éditeurs, et pour un événement au statut `propose`.
     */
    public static function acceptLinkHtml(int $idEvenement): string
    {
        return '<a href="#" class="btn_event_accept" role="button"'
            . ' data-id="' . $idEvenement . '" data-token="' . SecurityToken::getToken() . '"'
            . ' title="Publier cet événement proposé">'
            . '<i class="fa fa-check" aria-hidden="true"></i>&nbsp;Accepter</a>';
    }

    /**
     * Libellé d'une catégorie tel que la fiche événement l'affiche, replis de préversion compris.
     */
    public static function categoryDisplayLabel(string $category): string
    {
        global $translator;

        return $translator->get('event-category-' . EventCategory::visible($category, EventCategory::isEnabled()));
    }

    /**
     * Menu « Catégorie » : un clic sur une catégorie y déplace l'événement et, si la case
     * est cochée, en avertit l'auteur. Traité par Events.init() dans web/js/global.js, puis
     * par l'action `recategorize` de event/actions.php, qui revérifie les droits.
     *
     * Réutilise le popover du menu « Ajouter à un agenda » (positionnement et repli sans
     * Popover API compris), d'où les classes calendar-export-*.
     *
     * @param string|null $storedCategory la valeur lue en base : elle décide de la liste proposée
     */
    public static function recategorizeMenuHtml(int $idEvenement, ?string $storedCategory): string
    {
        $menuId = 'event-recategorize-menu-' . $idEvenement;

        $items = '';
        foreach (array_keys(EventCategory::selectableForEdit($storedCategory, EventCategory::isEnabled())) as $category)
        {
            $category = (string) $category;
            $current = $category === (string) $storedCategory ? ' disabled aria-current="true"' : '';

            $items .= '<li><button type="button" class="btn_event_recategorize" data-category="' . sanitizeForHtml($category) . '"' . $current . '>'
                . sanitizeForHtml(self::categoryDisplayLabel($category)) . '</button></li>';
        }

        return '<li class="calendar-export-wrapper">'
            . '<button type="button" class="calendar-export-trigger" popovertarget="' . $menuId . '" title="Changer la catégorie de cet événement">'
            . '<i class="fa fa-tag fa-lg" aria-hidden="true"></i>&nbsp;Catégorie&nbsp;<i class="fa fa-caret-down" aria-hidden="true"></i></button>'
            . '<ul id="' . $menuId . '" class="calendar-export-menu event-recategorize-menu" popover'
            . ' data-id="' . $idEvenement . '" data-token="' . SecurityToken::getToken() . '">'
            . $items
            . '<li class="event-recategorize-menu__notify"><label><input type="checkbox" class="js-event-recategorize-notify" checked> Notifier l\'auteur par e-mail</label></li>'
            . '</ul></li>';
    }

    /**
     * Motifs du menu attenant à « Dépublier » (unpublishWithReasonMenuHtml()) : clé du
     * catalogue $glo_motifs_notification_auteur, qui donne le texte du mail => libellé du menu.
     * L'action `unpublish-notify` d'event/actions.php n'accepte que ces clés.
     */
    public const UNPUBLISH_REASONS = [
        'depublie_charte'  => 'Infraction à la charte',
        'depublie_doublon' => "Déjà dans l'agenda",
    ];

    /**
     * Flèche à droite du lien « Dépublier », qui ouvre la liste des motifs : un clic sur un
     * motif, confirmé, dépublie l'événement et envoie à l'auteur le mail de event/edit.php
     * réduit à ce motif. Traité par Events.init() dans web/js/global.js, puis par l'action
     * `unpublish-notify` de event/actions.php, qui revérifie les droits.
     *
     * Même popover et mêmes styles que le menu « Catégorie » (recategorizeMenuHtml()), d'où
     * la classe event-recategorize-menu.
     *
     * Ne rend rien sous le niveau administrateur, que l'action exige : les listes montrent
     * « Dépublier » à bien plus de monde (auteurs, organisateurs, lieu affilié).
     *
     * @param string $onSuccess UNPUBLISH_THEN_RELOAD (fiche, qui affiche le compte rendu en
     *                          message flash) ou UNPUBLISH_THEN_HIDE (listes)
     */
    public static function unpublishWithReasonMenuHtml(int $idEvenement, string $onSuccess = self::UNPUBLISH_THEN_RELOAD): string
    {
        if (!isset($_SESSION['Sgroupe']) || $_SESSION['Sgroupe'] > UserLevel::ADMIN)
        {
            return '';
        }

        $menuId = 'event-unpublish-reason-menu-' . $idEvenement;

        // en-tête qui prolonge le lien « Dépublier », comme la case « Notifier l'auteur » clôt
        // le menu « Catégorie »
        $items = '<li class="event-unpublish-reason-menu__header">et notifier l\'auteur :</li>';
        foreach (self::UNPUBLISH_REASONS as $motif => $label)
        {
            $items .= '<li><button type="button" class="btn_event_unpublish_notify" data-motif="' . sanitizeForHtml($motif) . '">'
                . sanitizeForHtml($label) . '</button></li>';
        }

        // un <span> : la flèche se pose dans le <li> du lien « Dépublier », pour lui rester collée
        return '<span class="calendar-export-wrapper">'
            . '<button type="button" class="calendar-export-trigger event-unpublish-reason-trigger" popovertarget="' . $menuId . '"'
            . ' title="Dépublier avec un motif envoyé à l\'auteur" aria-label="Dépublier avec un motif envoyé à l\'auteur">'
            . '<i class="fa fa-caret-down fa-lg" aria-hidden="true"></i></button>'
            . '<ul id="' . $menuId . '" class="calendar-export-menu event-recategorize-menu event-unpublish-reason-menu" popover'
            . ' data-id="' . $idEvenement . '" data-token="' . SecurityToken::getToken() . '"'
            . ' data-on-success="' . sanitizeForHtml($onSuccess) . '">'
            . $items
            . '</ul></span>';
    }

    /**
     * Colonne « par » des listes d'administration : le lien vers la fiche de l'auteur.
     *
     * Un événement peut n'avoir aucun auteur — le formulaire public accepte les propositions
     * sans compte, et `idPersonne` vaut alors 0. Les deux listes rendaient quand même un lien,
     * vers `/user/dashboard.php?idP=0` et sans libellé : rien à lire, rien à cliquer, et une
     * infobulle vide.
     *
     * Un compte sans nom d'utilisateur, lui, reste un compte : le nom est facultatif depuis
     * l'inscription simplifiée, et le lien mène à sa fiche, où l'administrateur lit son
     * adresse. D'où la distinction entre `null` — la jointure n'a trouvé aucune personne,
     * l'auteur a disparu — et la chaîne vide, qui est un compte sans nom.
     *
     * @param int $maxCaracteres Coupe le texte visible au-delà, le texte entier restant dans
     *                           l'infobulle ; 0 pour ne pas couper
     */
    public static function authorLinkHtml(int $idPersonne, ?string $pseudo, int $maxCaracteres = 0): string
    {
        if ($idPersonne <= 0 || $pseudo === null)
        {
            return 'anonyme';
        }

        // « #42 » plutôt que le numéro en toutes lettres : la colonne est étroite, et le
        // texte visible y est coupé au-delà de dix caractères
        $libelle = trim($pseudo) !== '' ? $pseudo : '#' . $idPersonne;

        $texte = $maxCaracteres > 0 ? Text::truncateCharsToHtml($libelle, $maxCaracteres) : sanitizeForHtml($libelle);

        return '<a href="/user/dashboard.php?idP=' . $idPersonne . '" title="' . sanitizeForHtml($libelle) . '">' . $texte . '</a>';
    }

    /**
     * @param string $horaire_debut datetime
     * @param string $horaire_fin datetime
     * @param string $date_evenement date
     * @return string 21:00 or 21:00 - 01:00 or fin : 01:00
     */
    public static function schedulesToHhMm(string $horaire_debut, string $horaire_fin, string $date_evenement): string
    {
        $result = self::datetimeToHhMm($horaire_debut, $date_evenement);
        // both times exists : add separator
        if ($horaire_fin != DateHelper::isoToNextDay($date_evenement) . " 06:00:01" && $horaire_fin != "0000-00-00 00:00:00"
            && $horaire_debut != DateHelper::isoToNextDay($date_evenement) . " 06:00:01" && $horaire_debut != "0000-00-00 00:00:00")
        {
            $result .= " – ";
        }
        // (rare)
        if ($horaire_fin != DateHelper::isoToNextDay($date_evenement) . " 06:00:01" && $horaire_fin != "0000-00-00 00:00:00"
            && $horaire_debut == DateHelper::isoToNextDay($date_evenement) . " 06:00:01")
        {
            $result .= "fin : ";
        }

        $result .= self::datetimeToHhMm($horaire_fin, $date_evenement);

        return $result;
    }

    /**
     * @param string $datetime 2026-04-28 09:30:00
     * @param string $date_evenement 2026-04-28
     * @return string 09:30 or empty if $datetime is beyond event day time
     */
    public static function datetimeToHhMm(string $datetime, string $date_evenement): string
    {
        if ($datetime > DateHelper::isoToNextDay($date_evenement) . " 06:00:00" || $datetime == "0000-00-00 00:00:00"
            || empty($datetime)
            )
        {
            return "";
        }

        return mb_substr($datetime, 11, -3);
    }

    /**
     * Valeur ISO 8601 de la propriété hCalendar dtstart.
     *
     * Date seule quand l'événement n'a pas d'horaire (sentinelle 06:00:01), date et heure sinon.
     * La date vient de horaire_debut et non de dateEvenement : un événement qui commence après
     * minuit appartient à la journée d'agenda de la veille (borne des 6h, cf. datetimeToHhMm),
     * son dtstart réel est donc le lendemain de dateEvenement. Cette lecture d'un horaire, y
     * compris la tolérance aux dates aberrantes, appartient à DateHelper::horaireInstant().
     *
     * @param string $date_evenement 2026-04-28
     * @param string|null $horaire_debut 2026-04-28 21:30:00
     * @return string 2026-04-28T21:30:00 ou 2026-04-28
     */
    public static function dtstartIso(string $date_evenement, ?string $horaire_debut): string
    {
        $instant = DateHelper::horaireInstant($date_evenement, $horaire_debut);

        if ($instant === null)
        {
            return mb_substr($date_evenement, 0, 10);
        }

        return str_replace(' ', 'T', $instant);
    }

    /**
     * La liste des références web d'un événement.
     *
     * Chaque URL est rendue par WebLink : libellé raccourci sur la partie
     * lisible de l'adresse, et icône de la plateforme quand elle est reconnue.
     * Les autres gardent la puce d'origine.
     */
    public static function getRefListHtml(string $refCsv): string
    {
        ob_start();
        $tab_ref = RefList::split(strip_tags($refCsv));
        foreach ($tab_ref as $r)
        {
            $r = trim($r);
            ?>
            <li>
                <?php
                if (preg_match('#^(https?://|www\d?\.)[a-z0-9_-]+\.[a-z0-9_.-]*[a-z]{2,}#i', $r))
                {
                    echo WebLink::html($r, iconeParDefaut: 'fa-hand-o-right');
                }
                else
                {
                    echo sanitizeForHtml($r);
                }
                ?>
            </li>
            <?php
        }
        return ob_get_clean();
    }

    /**
     * La vignette d'un événement : le flyer s'il existe, l'illustration à défaut, rien sinon.
     *
     * $smallHeight n'est utile qu'aux cadres de dimensions figées — les colonnes « Image » des
     * tableaux de gestion — où le CSS recadre ensuite l'image sur le cadre. Sans lui, la hauteur
     * reste au navigateur, comme partout ailleurs.
     *
     * $lazy laissé à null décide seul : chargement immédiat pour les EAGER_FIGURES_PER_REQUEST
     * premières vignettes de la requête, différé pour les suivantes. Le passer explicitement
     * n'a d'intérêt qu'à un appelant qui sait sa vignette hors du premier écran, ou dedans.
     */
    public static function mainFigureHtml(string $flyer, string $image, string $titre, ?int $smallWidth = null, ?int $smallHeight = null, ?bool $lazy = null): string
    {
        global $assets;

        // Au-delà de la largeur de la miniature, c'est l'image de 600 px qu'il faut servir :
        // étirée au-delà de sa taille, la miniature serait floue. Le seuil suit désormais
        // la constante d'écriture au lieu d'un 120 recopié ici.
        $useThumbnail = !empty($smallWidth) && $smallWidth <= Evenement::THUMBNAIL_MAX_WIDTH;

        if (empty($flyer) && empty($image))
        {
            return '';
        }

        // Compté ici et non à l'entrée : un événement sans flyer n'occupe pas le premier écran
        $isLazy = $lazy ?? (self::$figuresRendered >= self::EAGER_FIGURES_PER_REQUEST);
        self::$figuresRendered++;

        $imgHeight = $smallHeight ?? '';
        if (!empty($flyer))
        {
            $href = $assets->get(Evenement::getAssetPath(Evenement::getFilePath($flyer)));
            $imgSrc = $assets->get(Evenement::getAssetPath($useThumbnail ? Evenement::getThumbFilePath($flyer) : Evenement::getFilePath($flyer)));
            $imgAlt = "Flyer de ". sanitizeForHtml($titre);
        }
        elseif (!empty($image))
        {
            $href = $assets->get(Evenement::getAssetPath(Evenement::getFilePath($image)));
            $imgSrc = $assets->get(Evenement::getAssetPath($useThumbnail ? Evenement::getThumbFilePath($image) : Evenement::getFilePath($image)));
            $imgAlt = "Illustration de ". sanitizeForHtml($titre);
        }

        // ouvert après le retour anticipé : un tampon abandonné capterait la suite du gabarit
        // appelant, celui d'eventShortArticleHtml() par exemple
        ob_start();
        ?>

        <a href="<?= $href ?>" class="magnific-popup">
            <?php // chaque dimension est émise pour elle-même : la hauteur était jusqu'ici toujours
                  // vide, et height="" n'est pas une valeur valide ?>
            <img src="<?= $imgSrc ?>" alt="<?= $imgAlt ?>"<?php if (!empty($smallWidth)) : ?> width="<?= $smallWidth ?>"<?php endif; ?><?php if (!empty($imgHeight)) : ?> height="<?= $imgHeight ?>"<?php endif; ?><?php if ($isLazy) : ?> loading="lazy" decoding="async"<?php endif; ?>>
        </a>

        <?php
        return ob_get_clean();
    }

    /**
     * Remet à zéro le compteur de vignettes de la requête.
     *
     * Une requête HTTP rend une page puis s'arrête : en production le compteur n'a rien à
     * remettre à zéro. Les tests, eux, rendent plusieurs pages dans le même processus.
     */
    public static function resetFiguresRendered(): void
    {
        self::$figuresRendered = 0;
    }


    /**
     * @param bool $withTimeStatus Situer l'événement par rapport à maintenant (#51). L'agenda le
     *                             passe selon EVENT_TIME_STATUS_ENABLED ; les autres appelants ne
     *                             le passent pas et rendent l'article inchangé.
     */
    public static function eventShortArticleHtml(array $tab_even, array $tab_events_today_in_region_orgas = [], bool $withTimeStatus = false): string
    {
        $even_lieu = Evenement::getLieu($tab_even);

        $time_status = $withTimeStatus ? EvenementTimeStatus::fromEvent($tab_even) : null;

        ob_start();
        ?>

        <article id="event-<?= (int) $tab_even['e_idEvenement'] ?>" class="evenement-short" data-event-id="<?= (int) $tab_even['e_idEvenement'] ?>">

            <header class="titre">
                <h3 class="left"><a href="/event/evenement.php?idE=<?= (int) $tab_even['e_idEvenement'] ?>"><?= self::titreSelonStatutHtml($tab_even['e_titre'], $tab_even['e_statut']) ?></a></h3>
                <span class="right"><?= Lieu::getLinkNameHtml($even_lieu['nom'], $even_lieu['idLieu'], $even_lieu['salle']) ?></span>
                <div class="spacer"></div>
            </header>

            <?php // flyer et description forment une rangée flex : le fond gris du flyer
                  // s'étire ainsi jusqu'en bas de la description, organisateurs compris ?>
            <div class="event-media">

            <figure class="flyer"><?= self::mainFigureHtml($tab_even['e_flyer'], $tab_even['e_image'], $tab_even['e_titre'], 100) ?></figure>

            <div class="description">
                <?php // le lien reste hors du <p> : le line-clamp du CSS le rognerait avec le texte ?>
                <p class="js-description-clamp">
                <?= Text::shortenToHtml((string) $tab_even['e_description'], self::DESCRIPTION_MAX_CHARS); ?>
                </p>
                <a class="continuer js-lire-la-suite" href="/event/evenement.php?idE=<?= (int) $tab_even['e_idEvenement'] ?>"<?= Text::isCut((string) $tab_even['e_description'], self::DESCRIPTION_MAX_CHARS) ? '' : ' hidden' ?>>Lire la suite</a>
                <?php if (!empty($tab_events_today_in_region_orgas[$tab_even['e_idEvenement']])): ?>
                    <?= Organisateur::getListLinkedHtml($tab_events_today_in_region_orgas[$tab_even['e_idEvenement']]) ?>
                <?php endif; ?>
            </div>

            </div> <!-- event-media -->

            <div class="spacer"></div>

            <div class="pratique">
                <?php
                /*
                 * Le prix se range sous l'adresse plutôt qu'à la suite de l'horaire : la colonne de
                 * droite appartient au temps, celle de gauche au lieu et au tarif. Icônes et textes
                 * sont des cellules d'une grille à deux colonnes — les deux icônes s'alignent, les
                 * deux textes aussi, et une adresse qui passe à la ligne reste dans sa colonne.
                 */
                ?>
                <span class="left"><?php
                    $adresse = sanitizeForHtml(HtmlShrink::adresseCompacteSelonContexte($even_lieu['region'], $even_lieu['localite'], $even_lieu['quartier'], $even_lieu['adresse']));

                    if ($adresse !== '')
                    {
                        echo '<i class="fa fa-location-arrow fa-fw" aria-hidden="true"></i><span>' . $adresse . '</span>';
                    }
                    if (!empty($tab_even['e_prix']))
                    {
                        echo self::priceShortHtml((string) $tab_even['e_prix']);
                    }
                ?></span>
                <span class="right">
                    <?php
                    // le complément passe à la ligne sous l'horaire, ou le remplace s'il n'y en a pas
                    $horaire_complet = implode('<br>', array_filter([
                        sanitizeForHtml(EvenementRenderer::schedulesToHhMm($tab_even['e_horaire_debut'], $tab_even['e_horaire_fin'], $tab_even['e_dateEvenement'])),
                        sanitizeForHtml((string) ($tab_even['e_horaire_complement'] ?? '')),
                    ], static fn (string $part): bool => $part !== ''));

                    /*
                     * Avec les repères de temporalité (#51), la colonne se lit en lignes : l'horaire,
                     * puis le repère quand il en réclame un. L'horaire pâlit si l'événement est hors
                     * d'atteinte — le repère qui l'explique, lui, reste net.
                     */
                    if (!empty($horaire_complet))
                    {
                        echo self::scheduleHtml($horaire_complet, $time_status);
                    }
                    echo self::timeStatusHtml($time_status);
                    ?>
                </span>
                <div class="spacer"></div>
            </div> <!-- fin pratique -->


        <?php
        return ob_get_clean();
    }

    public static function favoriteButtonHtml(int $idEvenement, bool $isFavorite = false, string $label = ''): string
    {
        $icon =$isFavorite ? 'fa-bookmark' : 'fa-bookmark-o';
        $title = $isFavorite ? 'Retirer des favoris' : 'Favori';
        $labelHtml = $label !== '' ? '&nbsp;' . $label : '';
        return '<a href="#" class="js-favorite-toggle favorite-btn' . ($isFavorite ? ' is-favorite' : '') . '" data-event-id="' . $idEvenement . '" title="' . $title . '"><i class="fa ' . $icon . ' fa-lg"></i>' . $labelHtml . '</a>';
    }

    /** Longueur au-delà de laquelle un titre de cette liste est coupé, au mot. */
    public const LATEST_ADDED_TITLE_MAX_CHARS = 40;

    /**
     * Contenu de la liste « Derniers événements ajoutés » : les cartes et la pagination.
     *
     * Rendue d'un bloc, sans le conteneur #derniers_evenements, pour qu'un futur appel AJAX
     * puisse renvoyer une page entière et la substituer au contenu du conteneur. Les liens de
     * pagination portent data-page à cette fin ; sans JS ils rechargent l'accueil.
     *
     * @param array<array<string, mixed>> $events événements de la page, PER_PAGE au plus
     */
    public static function latestAddedListHtml(array $events, int $page, bool $hasNext, Authorization $authorization): string
    {
        global $iconeEditer, $icone;

        ob_start();

        foreach ($events as $tab_even)
        {
            $idE = (int) $tab_even['e_idEvenement'];
            $even_lieu = Evenement::getLieu($tab_even);
            $titre = (string) $tab_even['e_titre'];
            $titreCourt = Text::truncateWords($titre, self::LATEST_ADDED_TITLE_MAX_CHARS);
            if ($titreCourt !== $titre)
            {
                // les titres listent souvent des artistes séparés par « • », « · » ou « // » :
                // la coupe au mot laisse le séparateur seul devant les points de suspension
                $titreCourt = (string) preg_replace('/[\s•·\/|\-–—:,;+&]+$/u', '', $titreCourt);
            }
            ?>
            <div class="dernier_evenement">

                <figure class="flyer"><?= self::mainFigureHtml($tab_even['e_flyer'], $tab_even['e_image'], $titre, self::SMALL_FIGURE_WIDTH) ?></figure>

                <div class="texte">
                    <h3><a href="/event/evenement.php?idE=<?= $idE ?>" title="<?= sanitizeForHtml($titre . ' (' . Evenement::categoryLabel($tab_even['e_genre'] ?? null) . ')') ?>"><?= self::titreSelonStatutHtml($titreCourt, $tab_even['e_statut']) ?><?= $titreCourt !== $titre ? '…' : '' ?></a></h3>
                    <span><?= Lieu::getLinkNameHtml($even_lieu['nom'], $even_lieu['idLieu'], $even_lieu['salle']) ?></span>

                    <div class="dernier_evenement_date">
                        <p>le&nbsp;<a href="/index.php?courant=<?= urlencode((string) $tab_even['e_dateEvenement']) ?>"><?= DateHelper::isoToFr($tab_even['e_dateEvenement'], shortMonth: true) ?></a></p>
                        <ul class="menu_action">
                            <li><?= self::favoriteButtonHtml($idE) ?></li>
                            <?php if ($authorization->isPersonneAllowedToEditEvenementNow($_SESSION, $tab_even)) : ?>
                                <li><a href="/event/edit.php?action=editer&amp;idE=<?= $idE ?>" title="Modifier l'événement"><?= $iconeEditer ?></a></li>
                            <?php endif; ?>
                            <?php if ($authorization->isPersonneAllowedToManageEvenement($_SESSION, $tab_even)) : ?>
                                <li><a href="/user/dashboard.php?idP=<?= (int) $tab_even['e_idPersonne'] ?>" title="Fiche de l'auteur" aria-label="Fiche de l'auteur"><?= $icone['personne'] ?></a></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div> <!-- dernier_evenement -->
            <?php
        }

        if ($page > 1 || $hasNext) : ?>
            <nav class="latest-pagination" aria-label="Pages des derniers événements ajoutés">
                <?php if ($page > 1) : ?>
                    <a href="/index.php?latest_page=<?= $page - 1 ?>#latests_events" data-page="<?= $page - 1 ?>" rel="prev nofollow" title="Plus récents" aria-label="Plus récents"><i class="fa fa-arrow-left" aria-hidden="true"></i></a>
                <?php endif; ?>
                <?php if ($hasNext) : ?>
                    <a href="/index.php?latest_page=<?= $page + 1 ?>#latests_events" data-page="<?= $page + 1 ?>" rel="next nofollow" title="Plus anciens" aria-label="Plus anciens"><i class="fa fa-arrow-right" aria-hidden="true"></i></a>
                <?php else : ?>
                    <?php // tient la place du suivant en dernière page : le précédent ne glisse pas sous le doigt ?>
                    <span class="latest-pagination-placeholder" aria-hidden="true"><i class="fa fa-arrow-right"></i></span>
                <?php endif; ?>
            </nav>
        <?php endif;

        return (string) ob_get_clean();
    }

    /**
     * @param array<array<string, string>> $events
     * @return array{html: string, months: array<array{key: string, label: string}>}
     */
    public static function favoritesListHtml(array $events): array
    {
        global $site_full_url;

        $html = '';
        $months = [];
        $lastDate = null;
        $lastMonth = null;

        foreach ($events as $tab_even)
        {
            $date = $tab_even['e_dateEvenement'];
            $monthKey = substr($date, 0, 7);
            if ($monthKey !== $lastMonth)
            {
                $lastMonth = $monthKey;
                $label = ucfirst(DateHelper::monthName((int) substr($date, 5, 2))) . ' ' . substr($date, 0, 4);
                $months[] = ['key' => $monthKey, 'label' => $label];
                $html .= '<header class="genre-titre" id="favoris-mois-' . $monthKey . '"><h2>' . $label . '</h2><div class="spacer"></div></header>';
            }
            if ($date !== $lastDate)
            {
                $lastDate = $date;
                $html .= '<div><p class="rappel_date">' . ucfirst(DateHelper::isoToFr($date)) . '</p></div>';
            }

            $html .= self::eventShortArticleHtml($tab_even);
            $html .= '<footer class="edition"><ul class="menu_action">'
                . '<li><a href="/event/send.php?action=report&idE=' . (int) $tab_even['e_idEvenement'] . '" class="signaler" title="Signaler une erreur"><i class="fa fa-flag-o fa-lg"></i></a></li>'
                // le même menu que dans l'agenda : un simple lien vers le .ics ne faisait rien de
                // visible sur un téléphone
                . EvenementCalendarRenderer::renderMenuHtml($tab_even, $site_full_url, compact: true)
                . '<li>' . self::favoriteButtonHtml((int) $tab_even['e_idEvenement'], true) . '</li>'
                . '</ul><div class="spacer"></div></footer></article>';
        }

        return ['html' => $html, 'months' => $months];
    }

    /**
     * Le badge qui situe un événement par rapport à maintenant (#51), à poser après ses horaires.
     *
     * Rien à afficher quand les horaires ne permettent pas de le situer : le statut est alors null.
     * L'icône est décorative — le libellé qui la suit porte l'information.
     *
     * Deux repères, jamais les deux à la fois :
     *   - avant le début, le compte à rebours seul. Une barre vide n'apprendrait rien de plus,
     *     et l'événement commence dans moins de COUNTDOWN_VISIBLE_WITHIN_MINUTES, sans quoi la
     *     carte ne montre rien du tout : son horaire suffit, et la liste reste lisible ;
     *   - une fois commencé, la barre, qui porte la part écoulée ou « Terminé ».
     *
     * @param string $bar     BAR_BY_DURATION, BAR_FULL_WIDTH ou BAR_NONE, selon la place dont
     *                        dispose la page ; sans barre, l'état s'écrit en toutes lettres
     * @param bool $onItsOwnLine Le repère passe à la ligne, sous l'horaire ou sous la date. À false,
     *                           il suit sur la même ligne, séparé par une espace.
     */
    public static function timeStatusHtml(
        ?EvenementTimeStatus $status,
        string $bar = self::BAR_BY_DURATION,
        bool $onItsOwnLine = true
    ): string {
        if ($status === null)
        {
            return '';
        }

        $prefixe = $onItsOwnLine ? '<br>' : ' ';

        if ($status->state === EvenementTimeStatus::COMING)
        {
            $minutesUntilStart = (int) $status->minutesUntilStart;

            if ($minutesUntilStart > self::COUNTDOWN_VISIBLE_WITHIN_MINUTES)
            {
                return '';
            }

            $urgent = $minutesUntilStart < self::COUNTDOWN_URGENT_UNDER_MINUTES ? ' even-time-urgent' : '';

            // sablier plein plutôt que l'horloge de FontAwesome, qui préfixe déjà les horaires
            // sur la fiche d'un événement : deux fois la même icône sur une ligne ne dit rien
            return $prefixe . '<span class="even-time-status even-time-status-coming' . $urgent . '">'
                . '<i class="fa fa-hourglass-start" aria-hidden="true"></i>&nbsp;' . sanitizeForHtml($status->label) . '</span>';
        }

        return $prefixe . ($bar === self::BAR_NONE
            ? self::timeStateLabelHtml($status)
            : self::timeProgressHtml($status, $bar));
    }


    /**
     * Le repère de temporalité d'un événement, s'il en mérite un.
     *
     * La journée du jour seulement : ailleurs, la date dit déjà tout — une liste d'événements
     * passés répéterait « Terminé » sur chaque ligne, et un événement de la semaine prochaine
     * n'aurait de toute façon pas de compte à rebours. Le drapeau est consulté ici plutôt que par
     * chaque page, pour que rétrograder le ferme partout à la fois.
     *
     * @param array<string, mixed> $tab_even ligne d'événement préfixée e_
     */
    public static function timeStatusOfTheDay(array $tab_even): ?EvenementTimeStatus
    {
        global $glo_auj_6h;

        if (($tab_even['e_dateEvenement'] ?? '') !== $glo_auj_6h
            || !FeatureFlag::estActive('EVENT_TIME_STATUS_ENABLED'))
        {
            return null;
        }

        return EvenementTimeStatus::fromEvent($tab_even);
    }


    /**
     * L'horaire d'un événement, pâli quand celui-ci est hors d'atteinte — terminé, ou séance de
     * ciné ou de théâtre commencée depuis trop longtemps : le temps qu'il annonce n'a plus cours.
     *
     * Le même rendu partout, de la carte d'agenda à la colonne de date d'une fiche lieu : sans
     * cela, une séance qu'on ne peut plus rejoindre ressemblerait à une séance en cours.
     *
     * @param string $horaireHtml l'horaire, déjà échappé
     */
    public static function scheduleHtml(string $horaireHtml, ?EvenementTimeStatus $status): string
    {
        $horsAtteinte = $status !== null
            && ($status->state === EvenementTimeStatus::PAST || $status->tooLate);

        return $horsAtteinte ? '<span class="even-time-line-over">' . $horaireHtml . '</span>' : $horaireHtml;
    }


    /**
     * L'état d'un événement commencé, en toutes lettres, pour les listes où la barre n'a pas sa
     * place — les résultats de recherche, dont la colonne de date est étroite.
     */
    private static function timeStateLabelHtml(EvenementTimeStatus $status): string
    {
        $termine = $status->state === EvenementTimeStatus::PAST;
        $title = $termine ? 'Terminé' : 'En cours, ' . $status->label . ' écoulés';

        return '<span class="even-time-status even-time-status-' . $status->state . '" title="' . sanitizeForHtml($title) . '">'
            . ($termine ? self::TERMINE_ICONE : '<i class="fa fa-hourglass-half" aria-hidden="true"></i>')
            . '&nbsp;' . ($termine ? 'Terminé' : 'En cours') . '</span>';
    }


    /**
     * La barre de progression d'un événement commencé : sa durée par la longueur, sa part écoulée
     * par le remplissage, et au milieu le pourcentage — ou « Terminé ».
     *
     * <progress> porte le rôle ARIA progressbar et sa valeur ; le texte inscrit par-dessus est un
     * calque décoratif, masqué aux technologies d'assistance, que le nom accessible de la barre
     * répète.
     *
     * Un événement terminé remplit sa barre d'un gris terne : le temps qui lui était alloué est
     * consommé, et « Terminé » s'y lit à la place de la part écoulée. Une séance commencée depuis
     * trop longtemps, elle, garde sa part écoulée : la projection dure encore, c'est seulement
     * trop tard pour y entrer — ce que dit son horaire pâli.
     *
     * Sans horaire de fin, la durée est estimée (cf. EvenementTimeStatus) : un bouton « ? » suit
     * la barre et ouvre une bulle disant à quelle heure la fin a été fixée. Une infobulle native
     * (title) ne s'ouvre pas au doigt, et l'agenda se lit beaucoup sur téléphone.
     *
     * @param string $bar BAR_BY_DURATION ou BAR_FULL_WIDTH
     */
    private static function timeProgressHtml(EvenementTimeStatus $status, string $bar = self::BAR_BY_DURATION): string
    {
        $termine = $status->state === EvenementTimeStatus::PAST;
        $percent = $termine ? 100 : (int) $status->percent;

        // en préversion : le temps restant, signé comme un décompte, plutôt que la part écoulée
        $restant = !$termine && $status->remainingLabel !== null && FeatureFlag::estActive('EVENT_TIME_REMAINING_ENABLED')
            ? $status->remainingLabel
            : null;

        // le texte nu est le repli du <progress> ; l'inscription par-dessus porte la coche
        $texte = $termine ? 'Terminé' : ($restant !== null ? '−' . sanitizeForHtml($restant) : $percent . '&nbsp;%');
        $label = $termine ? self::TERMINE_ICONE . '&nbsp;Terminé' : $texte;

        // la durée manque quand seul l'horaire de fin est renseigné : la largeur minimale du CSS
        // laisse alors à « Terminé » la place de s'inscrire
        $width = (int) round((int) $status->durationMinutes * self::PROGRESS_PX_PER_HOUR / 60);
        $style = $bar === self::BAR_FULL_WIDTH || $width === 0 ? '' : ' style="width:' . $width . 'px"';
        $classeLargeur = $bar === self::BAR_FULL_WIDTH ? ' even-time-bar-full' : '';
        if ($restant !== null)
        {
            $classeLargeur .= ' even-time-bar-remaining';
        }

        $estimation = $status->endEstimated
            ? 'fin inconnue, estimée vers ' . mb_substr((string) $status->end, 11, 5)
            : null;

        $title = ($termine ? 'Terminé' : ($restant !== null ? 'En cours, fin dans ' . $restant : 'En cours, ' . $status->label . ' écoulés'))
            . ($estimation !== null ? ' — ' . $estimation : '');

        $html = '<span class="even-time-status even-time-status-' . $status->state . '">'
            . '<span class="even-time-bar' . ($termine ? ' even-time-bar-over' : '') . $classeLargeur . '"' . $style . ' title="' . sanitizeForHtml($title) . '">'
            . '<progress class="even-time-progress" max="100" value="' . $percent . '" aria-label="' . sanitizeForHtml($title) . '">' . $texte . '</progress>'
            . '<span class="even-time-bar-label" aria-hidden="true">' . $label . '</span>'
            . '</span>';

        if ($estimation !== null)
        {
            $html .= self::estimateButtonHtml(ucfirst($estimation));
        }

        return $html . '</span>';
    }


    /**
     * Le bouton « ? » qui explique une durée estimée (#51).
     *
     * Le texte voyage dans data-estimate : une seule bulle sert toute la page, que global.js
     * remplit et place au survol, au focus ou à la touche du bouton. Le même texte est le nom
     * accessible du bouton, si bien que rien ne dépend de l'ouverture de la bulle.
     */
    private static function estimateButtonHtml(string $texte): string
    {
        return '<button type="button" class="even-time-estimated js-even-time-estimate"'
            . ' data-estimate="' . sanitizeForHtml($texte) . '" aria-label="' . sanitizeForHtml($texte) . '">'
            . '<i class="fa fa-question-circle" aria-hidden="true"></i></button>';
    }


    /**
     * Le prix d'une carte, rangé sous l'adresse.
     *
     * L'icône précède le texte sans l'envelopper : les deux sont des cellules de la grille de
     * `.pratique .left`, ce qui aligne le prix sur l'adresse.
     *
     * Au-delà de PRICE_MAX_CHARS, le prix est coupé au mot près et suivi de « (...) » ; l'infobulle
     * le rend entier, et la fiche de l'événement le donne de toute façon en entier.
     */
    public static function priceShortHtml(string $prix): string
    {
        $prix = trim($prix);
        $icone = '<i class="fa fa-money fa-fw" aria-hidden="true"></i>';

        if (!Text::isCut($prix, self::PRICE_MAX_CHARS))
        {
            return $icone . '<span class="pratique-price">' . sanitizeForHtml($prix) . '</span>';
        }

        return $icone . '<span class="pratique-price" title="' . sanitizeForHtml($prix) . '">'
            . sanitizeForHtml(Text::truncateWords($prix, self::PRICE_MAX_CHARS)) . ' (...)</span>';
    }


    /**
     * @param string|null $lieuName Nom du lieu quand la page en tient déjà lieu de contexte
     *                              ($isWithLieu à false) : la colonne reste vide à l'écran mais
     *                              la propriété hCalendar location doit avoir une valeur.
     */
    public static function eventTableRowHtml(array $tab_even, Authorization $authorization, bool $isWithLieu, ?string $lieuName = null): string
    {
        // TODO: mv $icone... to... ?
        global $glo_auj_6h, $iconeCopier, $iconeEditer, $icone, $site_full_url;

        $isFutureEvent = $tab_even['e_dateEvenement'] >= $glo_auj_6h;
        $isAllowedToEdit = $authorization->isPersonneAllowedToEditEvenement($_SESSION, $tab_even);

        $dtstart_iso = self::dtstartIso($tab_even['e_dateEvenement'], $tab_even['e_horaire_debut']);

        // depending on rendering in lieu or organisateur page
        $location = sanitizeForHtml($tab_even['s_nom']);
        $location_masquee = '';
        if ($isWithLieu)
        {
            $even_lieu = Evenement::getLieu($tab_even);
            $location = Lieu::getLinkNameHtml($even_lieu['nom'], $even_lieu['idLieu'], $even_lieu['salle']);
        }
        elseif (!empty($lieuName))
        {
            // sur une fiche lieu la colonne resterait vide : hCalendar n'a alors aucune valeur
            // pour location (1760 erreurs « Champ location manquant » dans Search Console)
            $location_masquee = $lieuName;
        }

        ob_start();
        ?>

        <tr class="<?php if ($glo_auj_6h == $tab_even['e_dateEvenement']) { echo "ici"; } ?> vevent evenement" data-event-id="<?= (int) $tab_even['e_idEvenement'] ?>">

            <?php
            // hCalendar : la date lisible ne peut pas porter dtstart elle-même, d'où le abbr.
            // Le motif <span class="value-title" title="..."> utilisé auparavant n'est pas compris
            // par le parseur de Google, qui lit le texte de l'élément et signalait alors 1961 erreurs
            // « dtstart non conforme à la norme ISO 8601 » dans Search Console.
            ?>
            <td class="date">
                <a href="/index.php?courant=<?= sanitizeForHtml($tab_even['e_dateEvenement']) ?>"><abbr class="dtstart" title="<?= sanitizeForHtml($dtstart_iso) ?>"><?= DateHelper::isoToDayName($tab_even['e_dateEvenement']); ?>&nbsp;<?= (new \DateTime($tab_even['e_dateEvenement']))->format('j') ?></abbr></a><br>
                <span class="pratique"><?php
                    // le repère sous l'horaire ; la barre prend la largeur de la colonne plutôt
                    // que celle de la durée, qui n'y tiendrait pas
                    $time_status = self::timeStatusOfTheDay($tab_even);
                    echo self::scheduleHtml(self::schedulesToHhMm($tab_even['e_horaire_debut'], $tab_even['e_horaire_fin'], $tab_even['e_dateEvenement']), $time_status);
                    echo self::timeStatusHtml($time_status, self::BAR_FULL_WIDTH);
                ?></span>
            </td>
            <td class="flyer photo">
                <?= self::mainFigureHtml($tab_even['e_flyer'], $tab_even['e_image'], $tab_even['e_titre'], self::SMALL_FIGURE_WIDTH) ?>
            </td>
            <td>
                <a class="url" href="/event/evenement.php?idE=<?= (int)$tab_even['e_idEvenement']?>">
                    <strong class="summary"><?= self::titreSelonStatutHtml($tab_even['e_titre'], $tab_even['e_statut']) ?></strong>
                </a><br>
                <span class="category"><?= Evenement::categoryLabel($tab_even['e_genre']); ?></span>
            </td>
            <td class="location">
                <?= $location ?>
                <?php if ($location_masquee !== '') : ?><span class="visually-hidden"><?= sanitizeForHtml($location_masquee) ?></span><?php endif; ?>
            </td>
            <td class="lieu_actions_evenement">
                <ul>
                    <?php if ($isFutureEvent) : ?>
                        <?= EvenementCalendarRenderer::renderMenuHtml($tab_even, $site_full_url, compact: true) ?>
                    <?php endif; ?>
                    <li><?= self::favoriteButtonHtml((int) $tab_even['e_idEvenement']) ?></li>
                    <?php if ($isAllowedToEdit) : ?>
                        <li><a href="/event/copy.php?idE=<?= (int) $tab_even['e_idEvenement'] ?>" title="Copier cet événement"><?= $iconeCopier ?></a></li>
                        <?php if ($authorization->isPersonneAllowedToEditEvenementNow($_SESSION, $tab_even)) : ?>
                        <li><a href="/event/edit.php?action=editer&amp;idE=<?= (int) $tab_even['e_idEvenement'] ?>" title="Modifier cet événement"><?= $iconeEditer ?></a></li>
                        <?php endif; ?>
                        <li class=""><?= self::unpublishLinkHtml((int) $tab_even['e_idEvenement'], $icone['depublier']) ?><?= self::unpublishWithReasonMenuHtml((int) $tab_even['e_idEvenement'], self::UNPUBLISH_THEN_HIDE) ?></li>
                    <?php endif; ?>
                </ul>

            </td>
        </tr>

        <?php
        return ob_get_clean();
    }

    /**
     * id
     * horaire_debut, horaire_fin
     * region, localite, quartier, adresse
     * url
     * titre
     * description
     *
     * @param array<string, string> $event
     * @param string $site_full_url Domaine complet du site (constante globale)
     */
    public static function getIcsValues(array $event, string $site_full_url): array
    {
        $even_lieu = Evenement::getLieu($event);
        return [
            'UID' => (int) $event['e_idEvenement'],
            'URI' => $site_full_url . "event/evenement.php?idE=" . (int) $event['e_idEvenement'],
            'DTSTAMP' => date('Ymd\THis', time()),
            'DTSTART' => date('Ymd\THis', date("U", strtotime((($event['e_horaire_debut'] != "0000-00-00 00:00:00") ? $event['e_horaire_debut'] : $event['e_dateEvenement'])))),
            'DTEND' => ($event['e_horaire_fin'] != "0000-00-00 00:00:00") ? date('Ymd\THis', date("U", strtotime($event['e_horaire_fin']))) : "",
            'LOCATION' => self::escapeAndFoldString($even_lieu['nom'] . " - " . HtmlShrink::adresseCompacteSelonContexte($even_lieu['region'], $even_lieu['localite'], $even_lieu['quartier'], $even_lieu['adresse'])),
            'SUMMARY' => self::escapeAndFoldString($event['e_titre']),
            'DESCRIPTION' => self::escapeAndFoldString($event['e_description']),
        ];
    }

    /** Escape and fold an iCalendar property value per RFC 5545 §3.1 and §3.3.11. */
    private static function escapeAndFoldString(string $string): string
    {
        $escaped = strtr($string, [
            '\\' => '\\\\',
            "\r" => '',
            "\n" => '\\n',
            ','  => '\,',
            ';'  => '\;',
        ]);

        $lines = [];
        $line  = '';
        $bytes = 0;

        foreach (mb_str_split($escaped) as $char) {
            $charBytes = strlen($char);

            if ($bytes + $charBytes > 75) {
                $lines[] = $line;
                $line    = ' ' . $char;
                $bytes   = 1 + $charBytes;
            } else {
                $line  .= $char;
                $bytes += $charBytes;
            }
        }

        $lines[] = $line;

        return implode("\r\n", $lines);
    }
}
