<?php
/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Scripting/PHPClass.php to edit this template
 */

namespace Ladecadanse;

use Ladecadanse\Stats\MonthlyAddedEvents;
use Ladecadanse\Utils\DateHelper;
use Ladecadanse\Utils\Text;
use Ladecadanse\Utils\WebLink;

class HtmlShrink
{
    /**
     * Longueur de la note d'administration affichée d'emblée dans les listes : au-delà, la
     * suite se replie dans un <details>, pour qu'une note longue n'étire pas sa ligne sur
     * toute la hauteur de l'écran.
     */
    public const int ADMIN_NOTE_EXCERPT_LENGTH = 200;

    /**
     * Reconstruit une query string à partir de $_GET, en excluant un ou
     * plusieurs paramètres. Utilisée pour les liens de pagination et de tri,
     * qui doivent conserver les autres critères de la page courante.
     *
     * Les valeurs sont encodées pour l'url (une valeur contenant "&" ou "=" ne
     * peut pas injecter de paramètre), puis le tout est échappé pour le HTML :
     * le résultat est destiné à un attribut href, paramètres séparés par "&amp;".
     * Les valeurs doivent donc être passées brutes, pas déjà urlencodées.
     *
     * Les valeurs non scalaires (tableaux, null) sont ignorées.
     *
     * @param array<string, mixed> $get
     * @param array<string>|string $sauf Nom(s) de paramètre(s) à exclure
     */
    public static function urlQueryArrayToString(array $get, array|string $sauf = ""): string
    {
        $sauf = (array) $sauf;

        $params = array_filter(
            $get,
            fn ($valeur, $nom) => is_scalar($valeur) && !in_array($nom, $sauf, true),
            ARRAY_FILTER_USE_BOTH
        );

        return sanitizeForHtml(http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    /**
     * @param array<string, string|int|null> $params les paramètres à null sont omis
     */
    public static function urlCanonique(string $script, array $params = []): string
    {
        $params = array_filter($params, fn ($valeur) => $valeur !== null);

        return $params === [] ? $script : $script . '?' . http_build_query($params);
    }

    /**
     * TODO: mv to a LieuRenderer
     */
    public static function adresseCompacteSelonContexte(?string $region, string $localite, string $quartier, string $adresse): string
    {
        $result = $adresse;

        // (Plainpalais) "autre" is unecessary
        if (!empty($quartier) && $quartier != 'autre')
        {
            $result .= " (" . $quartier . ")";
        }

        // Une localité fourre-tout (« Ailleurs en France », « Hors Genève, Vaud et France »)
        // n'a de sens que dans le <select> qui la propose : elle n'apprendrait rien de plus que
        // la région ajoutée juste après. Le quartier « Genève » et la localité « Genève » ne se
        // répètent pas non plus.
        if (!empty($localite) && !Localite::estFourreTout($localite) && $quartier != $localite)
        {
            $result .= " - " . $localite;
        }

        if ($region == 'ge' && $localite != 'Genève')
        {
            $result .= " - Genève";
        }
        elseif ($region == 'vd')
        {
            $result .= " - Vaud";
        }
        elseif ($region == 'rf')
        {
            $result .= " - France";
        }

        return $result;
    }

    public static function getMenuRegions(array $glo_regions, $get, $event_nb = []): string
    {
        ob_start();
        //
        ?>
        <ul class="menu_region">
        <?php
        $class_region = 'ge';
        foreach ($glo_regions as $n => $v)
        {
            if ($n == 'ge' || $n == 'vd') //|| $n == 'fr'
            {
                if ($n == 'vd')
                {
                    $v = 'Vaud';
                    $class_region = 'vd';
                }

                $ici = '';
                if ($n == $_SESSION['region'])
                    $ici = ' ici';

                $excludeFromQueryString = ['region'];

                if (!empty($get['page']) && $get['page'] == 1)
                {
                    $excludeFromQueryString[] = 'page';
                }

                if (!empty($get['nblignes']) && $get['nblignes'] == 50)
                {
                    $excludeFromQueryString[] = 'nblignes';
                }

                if (empty($get['idL']))
                {
                    $excludeFromQueryString[] = 'idL';
                }

                ?><li>
            <a href="?region=<?php echo $n; ?>&<?php echo self::urlQueryArrayToString($get, $excludeFromQueryString); ?>" class="<?php echo $class_region; ?><?php echo $ici; ?>"><?php echo $v; ?>&nbsp;<?php
                if (!empty($event_nb[$n]))
                {
                    ?><span class="events-nb"><?php echo $event_nb[$n]; ?></span><?php } ?></a></li><?php
                }
        }
        ?></ul>
        <?php
        return ob_get_clean();
    }

    /**
     * Filtre « Localité » de la liste des lieux.
     *
     * Les groupes viennent tous de la table `localite` : France et « Autre », greffées en dur
     * ici tant qu'elles n'étaient que des régions, y sont désormais des localités à part
     * entière (cantons 'rf' et 'hs').
     *
     * $localitesWithLieux ne retient que les localités où la région courante a effectivement un
     * lieu : un canton qui n'en garde aucun n'ouvre pas de groupe vide.
     */
    public static function getLocalitesSelect(array $regions_localites, array $glo_regions, array $localitesWithLieux = []): string
    {
        ob_start();
        ?>
        <select  name="localite" class="js-select2-options-with-style" data-placeholder="Localité" style="width:100px">
            <option value=""></option>
            <?php foreach ($regions_localites as $region => $localites) : ?>
                <?php
                if (!empty($localitesWithLieux))
                {
                    $localites = array_filter($localites, static fn (array $loc): bool => in_array($loc['id'], $localitesWithLieux));
                }
                ?>
                <?php if (empty($localites)) { continue; } ?>
                <?php
                /*
                 * Les cantons viennent de la table, les libellés de la configuration : rien ne
                 * garantit que les deux s'accordent. Un canton inconnu — le canton vide de la
                 * localité fourre-tout, tant que la migration de la 3.12.0 n'a pas tourné —
                 * faisait tomber toute la page sur « Undefined array key ». Il est montré tel
                 * quel, et échappé : ce libellé de repli sort de la base.
                 */
                $libelleRegion = $glo_regions[$region] ?? ($region === '' ? 'Sans région' : $region);
                ?>
                <optgroup label="<?= sanitizeForHtml($libelleRegion) ?>">
                    <?php foreach ($localites as $loc) : ?>
                        <option value="<?= $loc['id'] ?>" <?php if ($_SESSION['user_prefs_lieux_localite'] == $loc['id']) : ?>selected="selected"<?php endif; ?>><?= $loc['localite'] ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
        <?php
        return ob_get_clean();
    }

    /**
     * @psalm-taint-specialize
     *
     * Sans cette annotation, la valeur de retour est un nœud unique dans le graphe de teinte
     * de Psalm : l'appelant qui passe un $pagestring non fiable — admin/bots.php:206 concatène
     * $_GET['view'] — teinte tous les autres appels de la méthode. 36 des 344 signalements de
     * `composer psalm:taint` venaient de là. Voir .psalm/README.md.
     */
    public static function getPaginationString($totalitems, int $page = 1, int $limit = 15, int $adjacents = 1, $targetpage = "/", $pagestring = "?page="): string
    {
        //defaults
        if (!$adjacents)
            $adjacents = 1;
        if (!$limit)
            $limit = 15;
        if (!$page)
            $page = 1;

        //other vars
        $prev = $page - 1;         //previous page is page - 1
        $next = $page + 1;         //next page is page + 1
        $lastpage = ceil($totalitems / $limit);    //lastpage is = total items / items per page, rounded up.
        $lpm1 = $lastpage - 1;

        $margin = 2;
        $padding = 2;
        //last page minus 1

        /*
          Now we apply our rules and draw the pagination object.
          We're actually saving the code to a variable in case we want to draw it more than once.
         */
        $pagination = "";
        if ($lastpage > 1)
        {
            $pagination .= "<div class=\"pagination\"";
            if ($margin || $padding)
            {
                $pagination .= " style=\"";
                if ($margin)
                    $pagination .= "margin: $margin;";
                if ($padding)
                    $pagination .= "padding: $padding;";
                $pagination .= "\"";
            }

            $pagination .= ">";

            //previous button
            if ($page > 1)
                $pagination .= "<a id=\"prec\" href=\"$targetpage$pagestring$prev\" rel=\"prev\">préc</a>";
            else
                $pagination .= "<span class=\"disabled\">préc</span>";

            //pages
            if ($lastpage < 7 + ($adjacents * 2)) //not enough pages to bother breaking it up
            {
                for ($counter = 1; $counter <= $lastpage; $counter++)
                {
                    if ($counter == $page)
                        $pagination .= "<span class=\"current\">$counter</span>";
                    else
                        $pagination .= "<a href=\"$targetpage$pagestring$counter\">$counter</a>";
                }
            }
            elseif ($lastpage >= 7 + ($adjacents * 2)) //enough pages to hide some
            {
                //close to beginning; only hide later pages
                if ($page < 1 + ($adjacents * 3))
                {
                    for ($counter = 1; $counter < 4 + ($adjacents * 2); $counter++)
                    {
                        if ($counter == $page)
                            $pagination .= "<span class=\"current\">$counter</span>";
                        else
                            $pagination .= "<a href=\"$targetpage$pagestring$counter\">$counter</a>";
                    }
                    $pagination .= "...";
                    $pagination .= "<a href=\"$targetpage$pagestring$lpm1\">$lpm1</a>";
                    $pagination .= "<a href=\"$targetpage$pagestring$lastpage\">$lastpage</a>";
                }
                //in middle; hide some front and some back
                elseif ($lastpage - ($adjacents * 2) > $page && $page > ($adjacents * 2))
                {
                    $pagination .= "<a href=\"" . $targetpage . $pagestring . "1\">1</a>";
                    $pagination .= "<a href=\"" . $targetpage . $pagestring . "2\">2</a>";
                    $pagination .= "...";
                    for ($counter = $page - $adjacents; $counter <= $page + $adjacents; $counter++)
                    {
                        if ($counter == $page)
                            $pagination .= "<span class=\"current\">$counter</span>";
                        else
                            $pagination .= "<a href=\"$targetpage$pagestring$counter\">$counter</a>";
                    }
                    $pagination .= "...";
                    $pagination .= "<a href=\"$targetpage$pagestring$lpm1\">$lpm1</a>";
                    $pagination .= "<a href=\"$targetpage$pagestring$lastpage\">$lastpage</a>";
                }
                //close to end; only hide early pages
                else
                {
                    $pagination .= "<a href=\"" . $targetpage . $pagestring . "1\">1</a>";
                    $pagination .= "<a href=\"" . $targetpage . $pagestring . "2\">2</a>";
                    $pagination .= "...";
                    for ($counter = $lastpage - (1 + ($adjacents * 3)); $counter <= $lastpage; $counter++)
                    {
                        if ($counter == $page)
                            $pagination .= "<span class=\"current\">$counter</span>";
                        else
                            $pagination .= "<a href=\"$targetpage$pagestring$counter\">$counter</a>";
                    }
                }
            }

            //next button
            if ($page < $counter - 1)
                $pagination .= "<a id=\"suiv\"  href=\"$targetpage$pagestring$next\" rel=\"next\">suiv</a>";
            else
                $pagination .= "<span class=\"disabled\">suiv</span>";
            $pagination .= "</div>\n";
        }

        return $pagination;
    }


    public static function formLabel(array $tab_att, string $nom): string
    {
        $aff = "<label ";

        foreach ($tab_att as $att => $val)
        {
            if (!empty($val))
            {
                $aff .= $att . "=\"" . $val . "\" ";
            }
        }

        $aff .= ">" . $nom . "</label>";

        return $aff;
    }

    public static function formInput(array $tab_att): string
    {
        $aff = "<input ";

        foreach ($tab_att as $att => $val)
        {
            if (!empty($val))
            {
                $aff .= $att . "=\"" . $val . "\" ";
            }
        }

        $aff .= "/>";

        return $aff;
    }

    /**
     * En-têtes des colonnes mensuelles des listes d'administration : « jan », « fév »…
     *
     * L'année n'apparaît qu'en infobulle : la fenêtre de douze mois chevauche deux années, et
     * l'écrire dans chaque colonne mangerait la place que ces colonnes étroites n'ont pas.
     *
     * @param list<string> $monthKeys clés 'Y-m', voir Stats\MonthlyAddedEvents::monthKeys()
     */
    public static function getMonthlyCountsHeaderCells(array $monthKeys): string
    {
        $cells = "";
        $currentMonthKey = end($monthKeys);

        foreach ($monthKeys as $monthKey)
        {
            $month = (int) substr($monthKey, 5, 2);
            $title = DateHelper::monthName($month) . " " . substr($monthKey, 0, 4);
            $isCurrent = $monthKey === $currentMonthKey;
            $class = $isCurrent ? "mois" : "mois mois-passe";

            $cells .= '<th class="' . $class . '" title="' . sanitizeForHtml($title) . '">'
                . sanitizeForHtml(DateHelper::monthNameShort($month));

            // seul le mois en cours reste visible d'entrée : les onze précédents s'ouvrent
            // depuis ce lien, à la manière du retrait de filtre du menu de catégories
            if ($isCurrent)
            {
                $cells .= '<br><a href="#" class="js-toggle-mois-passes" aria-expanded="false" title="Afficher les mois précédents" aria-label="Afficher les onze mois précédents" rel="nofollow">Passés</a>';
            }

            $cells .= '</th>';
        }

        return $cells;
    }

    /**
     * Cellules mensuelles d'une ligne : le nombre d'événements ajoutés ce mois-là, et en dessous
     * celui du même mois un an plus tôt.
     *
     * Un mois sans ajout laisse sa place vide plutôt que d'afficher « 0 » : dans une bande de
     * douze colonnes, ce qu'on cherche est la silhouette de l'activité, que douze zéros brouillent.
     * Le saut de ligne, lui, est écrit dans tous les cas : sans lui, les cellules sans rappel
     * seraient plus courtes que les autres et la bande perdrait sa ligne de base.
     *
     * @param array<string, int> $countsByMonth clés 'Y-m' couvrant les mois affichés *et* les
     *                                          douze précédents, mois sans ajout absents
     * @param list<string>       $monthKeys     mois affichés, du plus ancien au plus récent
     */
    public static function getMonthlyCountsCells(array $countsByMonth, array $monthKeys): string
    {
        $cells = "";
        $currentMonthKey = end($monthKeys);

        foreach ($monthKeys as $monthKey)
        {
            // les mois révolus sont atténués, comme les événements passés du tableau de bord :
            // le mois en cours est le seul encore susceptible de bouger
            $class = $monthKey === $currentMonthKey ? "mois" : "mois mois-passe";

            $nb = $countsByMonth[$monthKey] ?? 0;
            $nbPreviousYear = $countsByMonth[MonthlyAddedEvents::previousYearKey($monthKey)] ?? 0;

            $rappel = $nbPreviousYear > 0
                ? '<span class="mois-an-passe">' . (int) $nbPreviousYear . '</span>'
                : '&nbsp;';

            $cells .= '<td class="' . $class . '">' . ($nb > 0 ? (int) $nb : '') . '<br>' . $rappel . '</td>';
        }

        return $cells;
    }

    /**
     * Cellule « Note » des listes d'administration : la note d'administration du lieu ou de
     * l'organisateur, et rien quand il n'y en a pas.
     *
     * Deux rendus, dont la feuille de chaque liste ne montre qu'un selon la largeur :
     *
     * - en desktop, le texte. Ses ADMIN_NOTE_EXCERPT_LENGTH premiers caractères s'affichent,
     *   la suite se replie dans un <details> ; la coupure recule jusqu'au dernier mot entier
     *   (Text::truncateWords()), la partie affichée ne dépasse donc jamais la longueur
     *   annoncée. Rendu comme sur la fiche : échappé, sauts de ligne et liens compris ;
     * - sur mobile, où une colonne de texte ne tient pas, une icône dont l'infobulle porte la
     *   note entière. Elle s'ouvre aussi au focus (tabindex) : au toucher, où le survol ne se
     *   déclenche pas toujours, et au clavier.
     */
    public static function getAdminNoteCell(?string $note): string
    {
        $note = trim((string) $note);

        if ($note === '')
        {
            return '<td class="admin-note"></td>';
        }

        $extrait = Text::truncateWords($note, self::ADMIN_NOTE_EXCERPT_LENGTH);

        // l'extrait est un début de la note, blancs finaux en moins : la suite reprend là
        $suite = ltrim(mb_substr($note, mb_strlen($extrait)));

        $texte = Text::lnAndUrlToHtml($extrait);

        if ($suite !== '')
        {
            $texte .= '<details><summary>Suite</summary>' . Text::lnAndUrlToHtml($suite) . '</details>';
        }

        return '<td class="admin-note">'
            . '<div class="admin-note-texte">' . $texte . '</div>'
            . '<span class="tooltip tooltip-texte" tabindex="0">'
            . '<i class="fa fa-info-circle" aria-hidden="true"></i>'
            . '<span class="tooltiptext">' . nl2br(sanitizeForHtml($note)) . '</span>'
            . '</span></td>';
    }

    /**
     * Cellule « Sources » des listes de lieux et d'organisateurs (#313), pour l'équipe
     * éditoriale : où l'entité publie son agenda, la source principale d'abord.
     *
     * Une page web se rend comme les liens de la description des événements (WebLink : icône
     * de la plateforme, libellé court, nouvel onglet). WebLink ne connaît que http et https, et
     * ferait d'un flux « webcal:// » un « https://webcal:// » : le flux garde son adresse, sous
     * le nom de son hôte. La note éventuelle s'ouvre dans une infobulle, au survol, au toucher
     * et au clavier (.tooltip-texte, comme la note d'administration).
     *
     * @param list<array{url: string, note: string|null}> $sources
     */
    public static function getEventSourcesCell(array $sources): string
    {
        $html = '';

        foreach ($sources as $source) {
            $url = $source['url'];

            if (preg_match('#^https?://#i', $url) === 1) {
                $link = WebLink::html($url, iconeParDefaut: 'fa-globe');
            } elseif (preg_match('#^webcals?://#i', $url) === 1) {
                $label = (string) parse_url($url, PHP_URL_HOST);
                $link = '<i class="fa fa-calendar" aria-hidden="true"></i>&nbsp;'
                    . '<a href="' . sanitizeForHtml($url) . '" title="' . sanitizeForHtml($url) . '" rel="external" target="_blank">'
                    . sanitizeForHtml($label !== '' ? $label : $url) . '</a>';
            } else {
                // le formulaire n'enregistre que les schémas ci-dessus : rien d'autre ne devient un lien
                $link = sanitizeForHtml($url);
            }

            $note = trim((string) $source['note']);
            if ($note !== '') {
                $link .= ' <span class="tooltip tooltip-texte" tabindex="0">'
                    . '<span aria-hidden="true">ℹ️</span>'
                    . '<span class="tooltiptext">' . sanitizeForHtml($note) . '</span>'
                    . '</span>';
            }

            $html .= '<div class="event-source-link">' . $link . '</div>';
        }

        return '<td class="event-sources">' . $html . '</td>';
    }

    /**
     * Bouton « i » qui ouvre une bulle d'explication au clic ou au clavier, pour un en-tête de
     * colonne ou un libellé. API Popover native : la bulle s'affiche au-dessus de tout, y compris
     * d'un tableau qui défile dans son conteneur, là où une infobulle CSS (.tooltip) serait
     * rognée. HelpPopover (global.js) la place sous son bouton et tient le repli des navigateurs
     * sans l'API ; sans JavaScript, le title du bouton porte le même texte.
     *
     * @param string $id    unique dans la page ; l'identifiant de la bulle est « help-$id »
     * @param string $label ce que la bulle explique, pour le lecteur d'écran
     * @param string $html  contenu de la bulle : du HTML de confiance, écrit dans le code
     */
    public static function helpPopover(string $id, string $label, string $html): string
    {
        $id = 'help-' . $id;

        return '<span class="help-wrapper">'
            . '<button type="button" class="help-trigger" popovertarget="' . $id . '"'
            . ' aria-label="Explication : ' . sanitizeForHtml($label) . '" title="' . sanitizeForHtml(strip_tags($html)) . '">'
            . '<i class="fa fa-info-circle" aria-hidden="true"></i></button>'
            . '<div id="' . $id . '" class="help-popover" popover>' . $html . '</div>'
            . '</span>';
    }

    public static function msgInfo(string $message): void
    {
        echo '<div class="msg_info">' . $message . '</div>';
    }

    public static function msgOk(string $message): void
    {
        echo '<div class="msg_ok">' . $message . '</div>';
    }

    public static function msgErreur(string $message): void
    {
        echo '<div class="msg_erreur">' . $message . '</div>';
    }

    public static function showLinkRss(string $nom_page): void
    {
        if ($nom_page == "index")
        {
        ?>
            <link rel="alternate" type="application/rss+xml" title="Événements du jour" href="<?= SITE_CANONICAL_URL ?>/event/rss.php?type=evenements_auj">
            <link rel="alternate" type="application/rss+xml" title="Derniers événements ajoutés" href="<?= SITE_CANONICAL_URL ?>/event/rss.php?type=evenements_ajoutes">
        <?php
        }

        // $nom_page vaut « dossier/fichier » (voir bootstrap.php) : la comparaison avec « lieu »
        // n'a jamais été vraie, la balise du flux de lieu n'était donc pas émise
        if ($nom_page == "lieu/lieu" && isset($_GET['idL']))
        {
        ?>
            <link rel="alternate" type="application/rss+xml" title="Prochains événements dans ce lieu" href="<?= SITE_CANONICAL_URL ?>/event/rss.php?type=lieu_evenements&amp;id=<?php echo intval($_GET['idL']) ?>">
        <?php
        }
    }
}
