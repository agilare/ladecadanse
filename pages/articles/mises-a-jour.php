<?php
require_once("../../app/bootstrap.php");

use Ladecadanse\UserLevel;

if (!$authorization->checkGroup(UserLevel::ACTOR)) {
    header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden");
	header("Location: /user/login.php"); die();
}

$page_titre = "Mises à jour";
$page_description = "Mises à jour logicielles";
include("../_header.inc.php");
?>

<main id="contenu" class="colonne">

    <header id="entete_contenu">
        <h1>Mises à jour</h1>
        <div class="spacer"></div>
    </header>

    <article class="rubrique">

        <header>
            <h2>3.14.0</h2>
            <br>
            <p>13 décembre 2026</p>
        </header>

        <h3>Événements</h3>

        <ul>
            <li>agenda : <strong>repères de temps</strong> sur les événements du jour : un compte à rebours dans l'heure qui précède le début, une barre de progression une fois commencé, la mention "Terminé" ensuite (ces repères apparaissent aussi dans les pages lieu, organisateur, événement et dans les résultats de recherche)</li>
            <li>agenda : affichage de l'adresse, du prix et de l'horaire plus clairs</li>
            <li>page d'accueil : les <strong>derniers événements ajoutés</strong> se parcourent page par page, sans recharger</li>
            <li>correction : un flyer très haut n'étire plus sa ligne dans les listes</li>
            <li>correction - recherche : un mot trouvé au début d'un titre compte à nouveau dans le classement des résultats</li>
        </ul>

        <h3>Comptes</h3>

        <ul>
            <li><a href="/user/register.php">inscription</a> : le lieu ou l'organisateur devient facultatif</li>
            <li><strong>édition du compte réorganisée</strong>, au lieu d'un seul formulaire (qui était trop long), 3 formulaires simples : données utilisateur, modification du mot de passe et données d'organisateur</li>
            <li>page personnelle : mise en page plus claire</li>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>pages d'erreur plus légères, pour que le site résiste mieux aux robots</li>
            <li>base de données modernisée, plus fiable en cas de panne</li>
            <li>corrections de vulnérabilités, mises à jour des librairies et améliorations techniques (réorganisation des fichiers, nettoyage du code)</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.14.0" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.13.0</h2>
            <br>
            <p>15 octobre 2026</p>
        </header>

        <h3>Événements</h3>

        <ul>
            <li><strong>favoris</strong> : chaque utilisateur peut enregistrer ses événements et les retrouver dans la <a href="/favoris.php">page idoine</a> (merci <a href="https://github.com/lambeletjp" rel="external" target="_blank">lambeletjp</a>)</li>
            <li>agenda : les événements peuvent être <strong>filtrés par catégorie</strong> (merci&nbsp;<a href="https://github.com/lambeletjp" rel="external" target="_blank">lambeletjp</a>)</li>
            <li>sixième catégorie <strong>Concerts</strong></li>
        </ul>

        <h3>Lieux</h3>

        <ul>
            <li>sept nouvelles <strong>catégories</strong> : buvette, club, bibliothèque, maison/espace de quartier...</li>
        </ul>

        <h3>Comptes</h3>

        <ul>
            <li>la <a href="/user/register.php">création d'un compte</a> est devenue plus simple et est ouverte aux personnes qui n'organisent pas d'événements</li>
            <li><a href="/user/login.php">connexion</a>, option "Rester connecté-e" : fonctionne maintenant sur plusieurs appareils et nouveau bouton "Se déconnecter des autres appareils"</li>
        </ul>

        <h3>Interface</h3>

        <ul>
            <li>diverses améliorations de l'ergonomie</li>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>application de la <abbr title="Loi sur la protection des données">LPD</abbr> et du <abbr title="Règlement général sur la protection des données">RGPD</abbr>, page <a href="/articles/confidentialite.php">Protection des données</a></li>
            <li>corrections de bugs, de vulnérabilités et améliorations techniques (nettoyage du code, gestion, fiabilité, SEO, Docker...)</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.13.0" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.12.0</h2>
            <br>
            <p>5 septembre 2026</p>
        </header>

        <h3>Événements</h3>

        <ul>
            <li><strong>export vers un calendrier</strong> depuis toutes les listes : résultats de recherche, pages lieu et organisateur (merci <a href="https://github.com/lambeletjp" rel="external" target="_blank">lambeletjp</a>)</li>
            <li>page d'un événement : <strong>mise en page élargie</strong></li>
             <li>formulaire d'édition : meilleure mise en page</li>
            <li>correction - formulaire d'édition : la case "Supprimer" de l'image et l'aperçu du fichier déjà enregistré sont conservés en cas d'erreur de saisie</li>
        </ul>
        <h3>Organisateurs</h3>

        <ul>
            <li>formulaire d'édition : meilleure mise en page</li>
        </ul>

        <h3>Comptes</h3>

        <ul>
            <li>page personnelle : affichage des images des événements</li>
            <li><strong>inscription, mot de passe oublié et déconnexion</strong> rénovés</li>
            <li>correction : une demande de mot de passe oublié pour un compte désactivé menait à un formulaire impossible à valider</li>
            <li>meilleure détection des mots de passe trop communs</li>
        </ul>

        <h3>Interface</h3>

        <ul>
            <li>page d'un événement : sur petit écran le texte passe sous l'affiche et occupe toute la largeur, la page est nettement plus courte</li>
            <li>quelques <strong>icônes</strong> des années 2000 laissent place à un jeu moderne</li>
            <li>mobile : formulaire d'événement, barre d'actions, navigation par jour et bas de la page d'accueil revus</li>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>améliorations de l'ergonomie</li>
            <li><a href="/misc/contacteznous.php">Contact</a> : simplification, avec moins de champs</li>
            <li>sécurité : la déconnexion n'est plus déclenchable par un simple lien, et plusieurs requêtes à la base de données ont été sécurisées</li>
            <li>corrections de bugs et améliorations techniques (nettoyage du code, configuration du serveur versionnée, Docker, analyseurs)</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.12.0" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.11.0</h2>
            <br>
            <p>18 août 2026</p>
        </header>

        <h3>Événements</h3>

        <ul>
            <li>agenda : en ordre chronologique <a href="https://github.com/agilare/ladecadanse/issues/105" rel="external" target="_blank">sépararateurs avec l'heure</a> "dès 19h, dès 20h..." (merci <a href="https://github.com/lambeletjp" rel="external" target="_blank">lambeletjp</a>)
            <li>les événements passés deviennent des <strong>archives</strong> : ils ne peuvent plus être modifiés ni supprimés, afin qu'un ancien événement ne soit plus transformé par mégarde en un nouveau</li>
            <li>formulaire d'édition : le <strong>flyer et la photo</strong> peuvent être ajoutés <a href="https://github.com/agilare/ladecadanse/issues/26" rel="external" target="_blank">en collant l'adresse d'une image trouvée sur le web</a>, sans passer par un téléchargement</li>
            <li>formulaire d'édition : champs permettant à l'admin de <a href="https://github.com/agilare/ladecadanse/issues/149" rel="external" target="_blank">notifier par email l'auteur de l'événement</a> d'infos, changements...</li>
        </ul>

        <h3>Lieux et organisateurs</h3>

        <ul>
            <li>les <strong>textes longs</strong> de présentation s'affichent d'emblée repliés, avec un lien pour les déplier : ils ne s'affichent plus en entier avant de se replier sous les yeux</li>
            <li>les <strong>coordonnées de la carte</strong> d'un lieu peuvent être saisies depuis le site</li>
        </ul>

        <h3>Interface</h3>

        <ul>
            <li><a href="https://github.com/agilare/ladecadanse/issues/112" rel="external" target="_blank"><strong>raccourcis clavier</strong></a> pour les actions courantes : <kbd>h</kbd> accueil, <kbd>s</kbd> recherche, <kbd>a</kbd> ajouter un événement, <kbd>l</kbd> lieux, <kbd>o</kbd> organisateurs, <kbd>e</kbd> éditer une fiche; mode <a href="index.php?mouseless=1">mouseless</a></li>
            <li>diverses améliorations</li>
        </ul>

        <h3>Flux RSS</h3>

        <ul>
            <li>corrections et optimisations</li>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li><a href="/articles/faireUnDon.php">Faire un don</a> : ajout de <strong>Postfinance et Twint</strong> comme moyens de paiement, et de Bernex dans les Soutiens</li>
            <li>diverses corrections (sécurité, fonctionnalités, affichage)</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.11.0" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.10.0</h2>
            <br>
            <p>26 avril 2026</p>
        </header>

        <h3>Calendrier</h3>

        <ul>
            <li><a href="https://github.com/agilare/ladecadanse/issues/104" rel="external" target="_blank">navigation entre les mois sans rechargement de la page</a> (merci <a href="https://github.com/lambeletjp" rel="external" target="_blank">lambeletjp</a>)</li>
        </ul>

        <h3>Événements</h3>

        <ul>
           <li><a href="https://github.com/agilare/ladecadanse/issues/142" rel="external" target="_blank">export vers Google Calendar, Outlook, Microsoft 365, Yahoo Calendar</a> (merci <a href="https://github.com/lambeletjp" rel="external" target="_blank">lambeletjp</a>)</li>
<!--            <li>formulaire d'édition : flyer et image peuvent venir d'une URL</li>-->
            <li>formulaire d'édition : champ email de contact repositionné, plus visible</li>
            <li>formulaire d'édition : avertissement si on risque de soumettre le formulaire sans le fichier préalablement sélectionné</li>
        </ul>

        <h3>Connexion</h3>

        <ul>
            <li>connexion possible avec l'adresse email en plus du pseudo</li>
            <li>correction du bug de la fonctionnalité "Se souvenir de moi"</li>
        </ul>

        <h3>Interface</h3>

        <ul>
            <li>bouton retour en haut de page sur les pages longues</li>
            <li>mobile : lien direct vers les prochains événements dans le menu</li>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>images : support du format webp pour les événements, lieux et organisateurs</li>
            <li>mises à jour de l'infrastructure (PHP 8.4, librairies...)</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.10.0" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.9.4</h2>
            <br>
            <p>8 mars 2026</p>
        </header>

        <h3>Sécurité</h3>

        <ul>
            <li>Utilisateurs : renforcement du cryptage des mots de passe</li>
            <li>Protection étendue contre les tentatives malveillants de modifier l'affichage et le comportement du site</li>
            <li>Multiples sécurisations des accès au système et à la base de données</li>
            <li>Les emails envoyés depuis le site sont mieux protégés contre les hacks</li>
            <li>Diverses autres mesures</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.9.4" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.9.3</h2>
            <br>
            <p>15 février 2026</p>
        </header>

        <h3>Événements</h3>

        <ul>
            <li>RSS : correction d'un bug qui affichait les événements non publiés</li>
        </ul>

        <h3>Lieux</h3>

        <ul>
            <li>Cartes : <a href="https://github.com/agilare/ladecadanse/issues/95" rel="external" target="_blank"  >remplacement de l'outil Google Maps par Open Street Map</a> (merci <a href="https://github.com/Biboba" rel="external" target="_blank">Biboba</a>)</li>
            <li>Salles : <a href="https://github.com/agilare/ladecadanse/issues/116" rel="external" target="_blank">formulaire d'édition modernisé, structué</a> (merci <a href="https://github.com/Biboba" rel="external" target="_blank">lambeletjp</a>)</li>
        </ul>

        <h3>Articles</h3>

        <ul>
            <li><a href="/articles/faireUnDon.php">Faire un don</a> : section Soutiens avec les entités qui ont fait un don significatif</li>
            <li><a href="/articles/apropos.php">À propos</a> : mention de l'<a href="https://www.tdg.ch/la-decadanse-le-site-genevois-recense-les-sorties-depuis-vingt-trois-ans-925206183034" rel="external" target="_blank">article de la Tribune de Genève</a> sur La&nbsp;décadanse paru en décembre 2025</li>
            <li>Corrections de quelques textes</li>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>Corrections de bugs concernant la sécurité, l'affichage</li>
            <li>Mises à jour librairies, infrastructure</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.9.3" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.9.2</h2>
            <br>
            <p>9 novembre 2025</p>
        </header>

        <h3>Organisateurs</h3>

        <ul>
            <li><b>nouvelle <a href="/organisateur/organisateurs.php">page Organisateurs</a></b> : tableau des organisateurs avec filtres, tri et pagination</li>
        </ul>

        <h3>Événements</h3>

        <ul>
            <li>Agenda : chaque jour affiche dans le titre le nb de ses événements</li>
        </ul>

        <h3>Admin</h3>

        <ul>
            <li>Pages tableau de bord, utilisateurs et événements améliorées et rénovées</li>
            <li>Pages lieux, organisateurs : dates des derniers événements ajoutés</li>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>Cette page, un changelog simplifié</li>
            <li>Page <a href="/articles/contributing.php">Participer</a></li>
            <li>Menu du haut : ajout de Participer, À propos déplacé; corrections affichage
            <li>Connexion, mot de passe oublié, inscription : autofocus</li>
            <li>La configuration de base de données (<code>sql_mode</code>) est désormais intégrée à la session</li>
            <li>Liens externes plus sémantiques avec l'attribut <code>rel="external"</code></li>
            <li>Docker : modernisation de la configuration</li>
            <li>Diverses rénovations du code</li>
            <li>documentation : README, CONTRIBUTING</li>
            <li>Corrections de bugs</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.9.2" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.9.1</h2>
            <br>
            <p>12 octobre 2025</p>
        </header>

        <h3>Organisateurs</h3>

        <ul>
            <li>pages bien <b>plus rapides</b> à charger (dans le menu j'ai ôté le prochains événements des organisateurs ce qui réduit le temps de chargement de la page à moins d'1s)</li>
            <li>page Organisateur :
                <ul>
                    <li>possibilité de voir les <b>anciens événements</b></li>
                    <li>moins de temps à scroller grâce à la coupure des textes de présentation (accompagnés d'un lien "Lire la suite")</li>
                    <li>cliquer sur "Ajouter un événement de cet organisateur" pré-sélectionne l'organisateur dans le formulaire</li>
                    <li>code nettoyé</li>
                </ul>
        </ul>

        <h3>Lieux</h3>

        <ul>
            <li><a href="/lieu/lieux.php">page Lieux</a>
                <ul>
                    <li>lorsque le lieu a un événement aujourd'hui c'est <span style="background:yellow">mis en évidence</span></li>
                    <li>tableau plus clair avec les Catégories déplacées vers le nom</li>
                </ul>
            <li>lieu : dans la liste des événements chaque date mène maintenant à l'agenda</li>
            <li>le nb d'événements par page (100) est désormais correct</li>
        </ul>

        <h3>Événements</h3>

        <ul>
            <li>recherche : le nb d'événements par page (100) est désormais correct</li>
        </ul>

        <h3>Page d'accueil</h3>

        <ul>
            <li>partenaires : nouveau logo Radio Vostok</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.9.1" rel="external" target="_blank">Détails</a></p>

    </article>
    <hr>
    <article class="rubrique">

        <header>
            <h2>3.9.0</h2>
            <br>
            <p>21 septembre 2025</p>
        </header>

        <h3>Événements</h3>

        <ul>
            <li><b>recherche</b> : remaniement de la page avec de meilleurs résultats, un affichage plus rapide et une navigation plus pratique</li>
            <li>correction du lien dépublier un événement</li>
            <li>formulaire pour Signaler une erreur remanié et simplifié</li>
        </ul>

        <h3>Lieux</h3>

        <ul>
            <li><b>nouvelle <a href="/lieu/lieux.php">page Lieux</a></b> : tableau des lieux avec filtres, tri et pagination</li>
            <li>page Lieu :
                <ul>
                    <li>possibilité de voir les <b>anciens événements</b></li>
                    <li>moins de temps à scroller grâce à la coupure des textes de présentation (accompagnés d'un lien "Lire la suite")</li>
                    <li>cliquer sur "Ajouter un événement de cet organisateur" pré-sélectionne l'organisateur dans le formulaire</li>
                    <li>code nettoyé</li>
                </ul>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>affichage des page un peu plus rapide (en permettant la mise en cache par le navigateur des fichiers de style et de scripts)</li>
            <li>boutons Organisateurs et Lieu actifs lorsqu'on est dans ces rubriques</li>
            <li>tous les liens extérieurs ont une <span rel="external">icône explicite</span></li>
            <li>davantage d'HTML sémantique</li>
            <li>nombreuses améliorations techniques (nettoyage du code, mises à jour de l'infrastructure)</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.9.0" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.8.0</h2>
            <br>
            <p>20 juillet 2025</p>
        </header>

        <h3>Événements</h3>

        <h4>Page d'accueil</h4>

        <ul>
            <li>reprend les fonctionnalités de la page Agenda (cette dernière est supprimée)</li>
            <li>aller facilement vers le jour précédent ou vers le jour suivant</li>
            <li>on peut <b>trier par heure</b> de début des événements</li>
            <li>chargement <b>plus rapide</b> de la page</li>
        </ul>

        <h4>Page d'un événement</h4>

        <ul>
            <li>navigation vers l'événement précédent et vers le suivant plus complète</li>
            <li>partie horaires, prix, prélocations clarifiée</li>
        </ul>

        <h3>Divers</h3>

        <ul>

            <li>réparation de l'outil Mot de passe oublié</li>
            <li>mobile : cliquer sur le bouton de recherche focus autom. dans le champ</li>
            <li>nombreuses améliorations techniques (refactoring, mises à jour)</li>
            <li>amélioration du référencement</li>
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.8.0" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.7.4</h2>
            <br>
            <p>25 mai 2025</p>
        </header>

        <h3>Page d'accueil</h3>

        <ul>
            <li>partenaires : ôté <a href="https://fr.wikipedia.org/wiki/Noctambus_(Gen%C3%A8ve)" rel="external" target="_blank">Noctambus</a> (intégré au réseau nocturne TPG)
            <li>les liens permettant d'aller vers la catégorie suivante sont plus explicites
            <li>nettoyage du code
        </ul>

        <h3>Divers</h3>

        <ul>
            <li><a href="/articles/apropos.php">À propos</a> : lien vers l'<a href="https://www.gbnews.ch/ladecadanse-ch-un-bouche-a-oreille-en-ligne/" rel="external" target="_blank">article GBNews.ch au sujet de La&nbsp;décadanse</a>
            <li>améliorations du référencement
            <li>refactoring
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.7.4" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.7.3</h2>
            <br>
            <p>11 mai 2025</p>
        </header>

        <h3>Événements</h3>

        <ul>
            <li>meilleure intégration des événements dans les sites externes (Facebook, etc.) grâce aux balises Opengraph
        </ul>

        <h3>Page <a href="/articles/faireUnDon.php">Faire un don</a></h3>

        <ul>
            <li>Widget <a href="https://wemakeit.com/?locale=fr" rel="external" target="_blank">We make it</a>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>Mesures pour suivre les actions sur le site
            <li>Mise à jour de l'infrastructure
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.7.3" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.7.2</h2>
            <br>
            <p>27 avril 2025</p>
        </header>

        <h3>Divers</h3>

        <ul>
            <li>remplacement de Google Analytics par le plus éthique <a href="https://matomo.org" rel="external" target="_blank">Matomo</a>
            <li>amélioration de la sécurité
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.7.2" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.7.1</h2>
            <br>
            <p>21 avril 2025</p>
        </header>

        <h3>Page d'accueil</h3>

        <ul>
            <li>l'horaire de chaque événement est maintenant affiché entièrement
        </ul>

        <h3>Événements</h3>

        <ul>
            <li>les statuts des événements (complet, annulé...) sont mieux mis en évidence
        </ul>

        <h3>Lieux</h3>

        <ul>
            <li>la carte Google Maps n'est plus affichée si un lieu n'a pas de coordonnées (sinon il était localisé dans l'océan Atlantique...)
        </ul>

        <h3>Page <a href="/articles/faireUnDon.php">Faire un don</a></h3>

        <ul>
            <li>rétablissement du lien Paypal
            <li>ajout de <a href="https://liberapay.com/michelg/donate" rel="external" target="_blank">Liberapay</a>
        </ul>

        <h3>Divers</h3>

        <ul>
            <li>les champs de liste déroulantes fonctionnent mieux
            <li>Mailing : configuration SMTP plus flexible
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.7.1" rel="external" target="_blank">Détails</a></p>

    </article>

    <hr>

    <article class="rubrique">

        <header>
            <h2>3.7.0</h2>
            <br>
            <p>23 mars 2025</p>
        </header>

        <h3>Page d'accueil</h3>

<!--        <ul>
            <li>les horaires des événements sont maintenant affichés intégralement
        </ul>-->

        <h3>Agenda</h3>

        <ul>
            <li>les régions GE et VD ne sont plus hermétiques : les <b>événements du district de Nyon</b> apparaissent désormais dans la partie Genevoise
        </ul>

        <h3>Divers</h3>

        <ul>
            <li><a href="/articles/faireUnDon.php">Faire un don</a> : lifting de la page et ajout d'un texte explicatif
            <li>ajout d'une bannière à l'intention des utilisateurs connectés
            <li>ajout de FUNDING.yml indiquant les moyens de faire un don
            <li><a href="/articles/charte-editoriale.php">Charte éditoriale</a> : actualisation du texe (qui datait de 2015)
            <li>renforcement de la sécurité (ajout du firewall 8G)
            <li>mise à jour de l'infrastructure
        </ul>

        <p><a href="https://github.com/agilare/ladecadanse/releases/tag/v3.7.0" rel="external" target="_blank">Détails</a></p>

    </article>
    <hr>
    <br>

    <p><a href="https://github.com/agilare/ladecadanse/releases" rel="external" target="_blank">Mises à jour de 2019 à mars 2025 en détail</a></p>

</main>

<div id="colonne_gauche" class="colonne">
    <?php include("../event/_navigation_calendrier.inc.php"); ?>
</div>

<div id="colonne_droite" class="colonne">
</div>

<?php include("../_footer.inc.php"); ?>
