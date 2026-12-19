# Lieux et organisateurs

## Modifier une fiche d'organisateur

`organisateur/edit.php` ajoute et modifie les fiches. Le traitement vit dans
[`OrganisateurEdition`](../../librairies/OrganisateurEdition.php), la page ne fait que décider des
droits, appeler le traitement, puis afficher.

### Qui peut modifier

Une seule règle, dans `Authorization::isPersonneAllowedToEditOrganisateur()` — le formulaire et le
lien « Modifier cet organisateur » de la fiche publique l'interrogent tous deux :

- niveau `AUTHOR` (6) ou au-dessus, sur n'importe quelle fiche ;
- niveau `ACTOR` (8), sur les fiches dont la personne est membre (`personne_organisateur`) ;
- l'auteur de la fiche (`organisateur.idPersonne`), quel que soit son niveau.

`idPersonne` n'est écrit qu'à la création : il désigne l'auteur, dont dépend ce droit, et une
modification ne le déplace pas vers celui qui l'a faite.

Un refus répond **403**, et une modification sans organisateur désigné **400** ; les deux se
rendent dans la page du site, avec son en-tête et son pied.

### Longueurs des champs

`Organisateur::FIELDS` porte, pour chaque champ, son type, ses bornes et son caractère
obligatoire. Le formulaire en tire ses `maxlength` et son `required`, `OrganisateurEdition` sa
validation : ce que la page laisse saisir est ce que le serveur accepte.

### Statut

Les trois valeurs de la colonne `statut` sont montrées sous les noms qu'elles décident réellement,
listés une fois pour toutes dans `Organisateur::STATUTS` :

| base      | affiché    |
|-----------|------------|
| `actif`   | Publié     |
| `inactif` | Dépublié   |
| `ancien`  | Ancien     |

Le choix n'est proposé qu'à partir du niveau `ADMIN` (4). Pour les autres, la valeur postée est
ignorée au profit de celle déjà en base — le formulaire portait un `statut=actif` caché, qui
republiait une fiche dépubliée dès qu'un acteur la modifiait.

### Logo et photo

Le nom d'un fichier est `{idOrganisateur}_{champ}.{extension}` : `12_logo.png`, `12_photo.webp`.
L'identifiant vient de l'AUTO_INCREMENT, donc n'est connu qu'après l'INSERT ; l'extension vient du
type MIME réel du fichier, parce que c'est d'après son contenu qu'`ImageDriver2` l'écrit. Le cycle
complet — nommage, remplacement, suppression, miniature `s_` — est partagé avec les fiches de lieu
par le trait [`HandlesImageUploads`](../../librairies/HandlesImageUploads.php).

Le fichier déjà en place est relu en base, jamais repris d'un champ caché du formulaire.

Le nom étant déterministe, il ne dit pas si le fichier a changé : un PNG remplacé par un PNG garde le même. L'écriture se décide donc d'après le champ d'envoi lui-même (`$_FILES`), jamais d'après une comparaison avec le nom enregistré — qui supprimait l'ancien fichier sans écrire le nouveau.

## Modifier une fiche de lieu

`lieu/edit.php` ajoute et modifie les fiches. Le traitement vit dans
[`LieuEdition`](../../librairies/LieuEdition.php) ; comme pour l'organisateur, la page ne fait que
décider des droits, appeler le traitement, puis afficher.

### Ce que les deux formulaires partagent

[`FicheEdition`](../../librairies/FicheEdition.php) est le socle commun aux deux : relecture de l'état
enregistré, garde-fous sur les champs réservés, cycle de vie des images, délégation des erreurs au
`Validateur`. Ses classes filles déclarent leur table, leur colonne d'identifiant, leurs champs
image et leurs colonnes à relire, puis n'écrivent plus que ce qui leur est propre — leur validation
et leur SQL d'écriture.

Le champ image lui-même — l'envoi, l'aperçu, la case « Supprimer » — est un seul gabarit,
[`_champ_image.inc.php`](../../pages/_champ_image.inc.php), inclus quatre fois entre les deux formulaires.

Un refus applicatif passe de même par un seul gabarit,
[`_erreur_http.inc.php`](../../pages/_erreur_http.inc.php) : statut HTTP, puis le message dans la page du
site. À ne pas confondre avec `misc/error.php`, qui est l'`ErrorDocument` d'Apache et répond aux
erreurs du serveur, pas à un refus que l'application vient de décider.

### Qui remplit le formulaire

[`CurrentUserEditing`](../../librairies/Security/CurrentUserEditing.php) porte la personne qui saisit
et les deux droits que les formulaires consultent :

| droit | seuil | ce qu'il gouverne |
| --- | --- | --- |
| `canEditAdminFields` | `ADMIN` (4) | le fieldset « Admin » — statut et [note d'administration](#note-dadministration) —, et les valeurs réellement écrites |
| `canEditEditorFields` | `AUTHOR` (6) | sur un lieu : nom, préposition, catégories, organisateurs |

Chaque page en construit un depuis la session (`CurrentUserEditing::fromSession()`) et le passe au
formulaire, qui s'en sert pour ce qu'il accepte d'écrire pendant que la vue s'en sert pour ce
qu'elle propose. Les deux pages calculaient le même `Sgroupe <= ADMIN` de leur côté, puis le
passaient au formulaire par trois appels séparés dont l'oubli d'un seul se lisait comme un refus.

L'objet est en lecture seule, et un formulaire qu'on n'a pas renseigné porte
`CurrentUserEditing::withoutRights()` : le défaut refuse, il n'accorde pas.

### Qui peut modifier

Une seule règle, dans `Authorization::isPersonneAllowedToEditLieu()` — le formulaire et le lien
« Modifier ce lieu » de la fiche publique l'interrogent tous deux :

- niveau `AUTHOR` (6) ou au-dessus, sur n'importe quelle fiche ;
- une personne affiliée au lieu (table `affiliation`) ;
- une personne membre d'un organisateur rattaché au lieu.

L'auteur de la fiche n'y figure pas, contrairement à la règle des organisateurs : c'est celle
qu'appliquait déjà le formulaire, et l'y ajouter ouvrirait des fiches à des comptes qui n'y ont pas
accès aujourd'hui. **Créer** un lieu reste réservé au niveau `AUTHOR` : une fiche de lieu est
partagée par tous les événements qui s'y déroulent, un doublon se paie donc cher.

Le lieu modifié est celui que désigne l'url, dont le droit vient d'être vérifié. Il arrivait par un
champ caché `idLieu`, si bien qu'une personne autorisée sur un lieu pouvait en modifier n'importe
quel autre.

Un refus répond **403**, une requête sans lieu désigné **400**, un identifiant inconnu **404**.

### Champs réservés aux éditeurs

Le nom, la préposition, les catégories et les organisateurs engagent tous les événements qui se
déroulent dans le lieu. En dessous du niveau `AUTHOR`, ils sont montrés en lecture seule, et le
formulaire renvoie vers le formulaire de contact.

Leur valeur enregistrée est reprise en base quel que soit le contenu du POST : ils partaient
jusqu'ici en champs cachés, donc modifiables par n'importe quel client.

### Longueurs des champs, statut, catégories

`Lieu::FIELDS` porte, comme `Organisateur::FIELDS`, le type, les bornes et le caractère obligatoire
de chaque champ ; le formulaire en tire ses `maxlength`, `LieuEdition` sa validation. Les quatre
`maxlength` écrits en dur contredisaient la validation — `nom` s'arrêtait à 60 caractères pour 80,
`adresse` à 80 pour 100, `URL` à 80 pour 250.

`Lieu::STATUTS` reprend les libellés des organisateurs (`actif` → Publié, `inactif` → Dépublié,
`ancien` → Ancien), et le choix n'est proposé qu'à partir du niveau `ADMIN` (4). `Lieu::CATEGORIES`
porte les seize valeurs de la colonne `categories` (un `SET`), rendues par un Select2 multiple. Le
filtre « Catégorie » de `lieu/lieux.php` lit la même constante, et l'affichage en clair d'une fiche
passe par `Lieu::categoriesEnClair()`.

L'ordre de la constante et celui du `SET` diffèrent volontairement, et un test unitaire vérifie qu'ils
portent la même liste. Le `SET` est un masque de bits dont les positions viennent de l'ordre de
déclaration : une valeur nouvelle s'y ajoute **à la fin**, sans quoi les lignes déjà écrites
changeraient de sens. La constante, elle, sert l'affichage et garde « autre » en dernier. Ajouter une
catégorie, c'est donc : une entrée dans `Lieu::CATEGORIES`, une valeur appendée au `SET` par une
migration (voir [resources/database/README.md](../../resources/database/README.md)). Rien d'autre — aucune icône, aucune
classe CSS ni aucun slug ne dépend du code de catégorie.

### Localité, quartier et région

Le `<select>` reste « Localité/quartier » : Genève est la seule localité à se subdiviser, et ses
quartiers voyagent dans une valeur composée « 44_Pâquis » que `LieuEdition` redécoupe. Retirer la
colonne `quartier`, envisagé par l'issue #117, supposait qu'elle ne serve plus — la base dit le
contraire : **47 lieux sur 109 en portent un**, et 355 événements avec eux (mesuré sur une copie de
production). Le quartier reste donc, et le libellé le nomme, comme dans les deux autres formulaires
qui portent ce select.

La région d'un lieu suit le canton de sa localité, et rien d'autre. Une exception codée en dur y
rattachait la localité **529** à Genève, commentée « Nyon, vaudoise mais rattachée à Genève » :
Nyon porte l'identifiant 513, et 529 est Oulens-sur-Lucens, à soixante kilomètres de là. La règle
ne s'appliquait donc pas là où elle était voulue.

Ce qu'elle cherchait à dire est déjà en base : `localite.regions_covered` porte `ge,vd` pour tout
le district de Nyon depuis la 3.6.3. C'est là-dessus qu'il faudra s'appuyer le jour où les listes
de lieux en tiendront compte — la clause qui l'exploiterait est en commentaire dans
`Lieu::getLieux()`.

### Coordonnées

Latitude et longitude passent par [`Coordinates`](../../librairies/Utils/Coordinates.php), qui porte
leurs trois règles : la virgule décimale des pavés numériques européens est acceptée, les bornes du
globe sont vérifiées, et les deux vont ensemble ou pas du tout — le plan n'est affiché que si les
deux sont connues.

Une colonne à `NULL` (ou à `0`, comme avant la 3.13.0) se lit comme « pas de coordonnées » et rend
un champ vide. Une saisie non numérique est réaffichée telle quelle à côté de son message, jamais
écrite en base.

## Salles d'un lieu

`lieu/salle-edit.php` ajoute et modifie les salles. Ses refus passent par
[`_erreur_http.inc.php`](../../pages/_erreur_http.inc.php), comme ceux des fiches : **400** pour une action
inconnue ou une modification sans salle désignée, **403** pour un refus, **404** pour un `idS`
inconnu.

Le lieu d'une salle se fixe à la création. En modification, le `<select>` est en lecture seule :
il proposait d'en changer alors que l'enregistrement n'écrivait jamais `idLieu`, et les événements
qui citent la salle portent ce même `idLieu`.

## Descriptions et présentations d'un lieu

`lieu/text-edit.php` écrit les textes que la fiche d'un lieu affiche sous les infos pratiques. La
table `descriptionlieu` en porte deux sortes, séparées par sa colonne `type` :

- **description** : un avis, signé du pseudo de son auteur ; un lieu peut en porter plusieurs ;
- **présentation** : le lieu parlant en son nom ; une seule par lieu.

Le paramètre `?type=` n'a donc pas de valeur par défaut — deviner l'un pour l'autre écrirait le
texte au mauvais endroit, sous les mauvais droits. Son absence, comme une valeur inconnue, répond
**400**.

### Qui peut écrire

Deux règles, dans `Authorization::isPersonneAllowedToAddTexteLieu()` et
`isPersonneAllowedToEditTexteLieu()`, que la page et les liens de la fiche publique interrogent
tous deux :

| | Écrire | Reprendre un texte existant |
| --- | --- | --- |
| description | niveau `AUTHOR` (6) et au-dessus | son auteur, ou le niveau `ADMIN` (4) |
| présentation | qui peut modifier la fiche du lieu | idem |

Présenter un lieu et tenir sa fiche relèvent du même mandat : la présentation reprend donc
`isPersonneAllowedToEditLieu()`, avec le niveau `ACTOR` (8) pour plancher. Une description, elle,
est un avis : un autre éditeur ne la réécrit pas — le formulaire l'ouvrait à tout éditeur pour peu
qu'il change l'`idP` de l'url.

### Le lieu vient de l'url

Le lieu écrit est celui que l'url désigne, dont le droit vient d'être vérifié. Il arrivait d'une
liste déroulante, et le contrôle de droits, conditionné à un `idL` que l'url ne porte pas à
l'ajout, ne s'exécutait alors pas du tout : tout acteur pouvait présenter n'importe quel lieu. La
liste a disparu avec ce contrôle, et le titre nomme le lieu — « Ajouter une description au Chat
Noir », la préposition étant celle de la fiche.

Un refus répond **403**, une requête sans lieu, sans type ou sans auteur désigné **400**, un lieu
ou un texte inconnu **404** — rendus par [`_erreur_http.inc.php`](../../pages/_erreur_http.inc.php), comme
sur les trois formulaires de fiche.

### Un texte par personne et par lieu

La clé primaire de `descriptionlieu` est `(idLieu, idPersonne)`, sans le type : une personne ne
porte qu'un texte par lieu, quelle qu'en soit la sorte. Le contrôle de doublon ne regardait que les
lignes du même type, si bien qu'ajouter une présentation après une description partait en INSERT
refusé par la clé — et la page redirigeait vers la fiche en annonçant une réussite.

Le contenu passe par [`UserHtmlSanitizer`](../../librairies/Utils/UserHtmlSanitizer.php) **avant**
d'être validé : c'est le texte nettoyé qui sera enregistré, et lui seul dont la longueur veut dire
quelque chose — quarante caractères de balises retirées passaient le minimum de 30 pour
n'enregistrer rien.

### À venir

L'issue #235 propose de fondre `descriptionlieu` et les pages en dur d'`articles/` dans une table
`article` générique, servie par `article/article.php` et `article/edit.php`. Ce formulaire-ci en
est le point de départ ; il n'a délibérément pas de classe de traitement à lui, `FicheEdition`
supposant un nom, un statut et des images qu'un texte n'a pas.

## Note d'administration

Une fiche de lieu ou d'organisateur porte une note interne à la modération : un contact, une relance, un doublon soupçonné. Elle vit dans la colonne `admin_note` des tables `lieu` et `organisateur`, en `TEXT`, et vaut `NULL` quand il n'y en a pas, jamais la chaîne vide.

### Qui la lit, qui l'écrit

Les administrateurs seuls (niveau `ADMIN`, 4) : `Authorization::isPersonneAdmin()` pour les listes et les fiches, `CurrentUserEditing::canEditAdminFields` pour les formulaires. En dessous de ce niveau, elle n'est rendue nulle part, pas même en lecture seule.

### Où

- **formulaires** — le fieldset « Admin » réunit le statut et la note. Le statut y a son propre fieldset « Statut », qui donne aux radios leur libellé de groupe. La note est un textarea de texte brut, 2 000 caractères au plus (`Lieu::FIELDS`, `Organisateur::FIELDS`), sans `maxlength` : le navigateur compte un saut de ligne pour un caractère, le serveur pour deux ;
- **listes** — une colonne « Note » juste avant les colonnes mensuelles. En desktop, la note y est écrite en petit italique, ses 200 premiers caractères d'emblée (`HtmlShrink::ADMIN_NOTE_EXCERPT_LENGTH`) et la suite repliée dans un `<details>` « Suite » ; la coupure recule jusqu'au dernier mot entier. Sous 800 px, où les colonnes mensuelles sont masquées faute de place, une icône remplace le texte : son infobulle porte la note entière et s'ouvre au survol comme au focus, pour le toucher et le clavier ;
- **fiches** — le `<details>` des affiliés d'un lieu ou des membres d'un organisateur s'intitule « Affiliés (3), note », « Membres (3), note », ou « Note » seul. La note suit la liste, sauts de ligne rendus et liens cliquables.

Ce `<details>` est tout entier réservé aux administrateurs. Les pseudos et les e-mails qu'il replie s'affichaient à tout auteur pour les affiliés, et à l'auteur de la fiche comme à chacun des membres pour un organisateur.

### À l'enregistrement

Le champ n'étant pas rendu sous le niveau `ADMIN`, un auteur ou un acteur qui modifie une fiche ne poste aucune note. `FicheEdition::adminNoteToWrite()` reprend alors celle de la base, comme `statusToWrite()` le fait du statut : sans cela, le premier enregistrement d'un non-administrateur l'effacerait. Une note forgée dans le POST est ignorée pour la même raison.

`composer prod-copy` la vide et garde `NULL` — voir [la copie de la production](../exploitation/prod-copy.md).

## Sources des événements

Où un lieu ou un organisateur publie son agenda : page du site, événements Facebook, Instagram, OpenAgenda, flux iCal (#313). Deux usages : saisir à la main les événements des entités qui ne contribuent pas elles-mêmes, puis, plus tard, servir de liste d'entrée à un import automatique. Données internes, réservées à l'équipe éditoriale (`AUTHOR` et au-dessus, `Authorization::isPersonneEditor()`), et jamais montrées aux visiteurs.

### Table

`event_source` : une ligne par source, rattachée soit à un lieu (`lieu_id`), soit à un organisateur (`organisateur_id`). Deux clés étrangères nullables plutôt qu'un couple `entity_type`/`entity_id`, pour qu'InnoDB tienne l'intégrité, et une contrainte `CHECK` qui exige exactement l'une des deux. `last_checked_at` date le dernier passage de l'équipe, `NULL` tant que personne n'a regardé.

`priority` ordonne les sources d'une même entité : 1 pour la principale, 2 pour la suivante… Un ex aequo reste permis, l'id départage ; les index des deux propriétaires portent `(…_id, priority)`, pour lire les sources d'une fiche déjà triées.

`platform` vaut l'un des cas d'[`EventSourcePlatform`](../../librairies/EventSourcePlatform.php), stocké en `varchar` : ajouter une plateforme ne demande pas de migration. À la saisie, l'option « Déduire de l'adresse » la tire de l'URL (`fromUrl()`) : le domaine pour Facebook, Instagram et OpenAgenda, un chemin en `.ics`, un paramètre `?ical` ou le schéma `webcal://` pour un flux iCal, `website` pour le reste. Un choix explicite l'emporte.

### Saisie

Dans le fieldset « Sources des événements » des formulaires de lieu et d'organisateur, une ligne par source, la principale d'abord, puis une ligne vide pour en ajouter une ; pour en ajouter plusieurs, enregistrer entre chaque. [`EventSourceForm`](../../librairies/EventSourceForm.php) lit, valide et enregistre ces lignes, appelé par `FicheEdition` pour l'équipe éditoriale seulement (`CurrentUserEditing::$canEditEditorFields`) : en dessous, le POST n'est pas lu, et une source forgée est ignorée.

- une adresse sans schéma est complétée en `https://` ; seuls `http`, `https`, `webcal` et `webcals` sont acceptés ;
- l'ordre est un entier de 1 à 255 ; laissé vide, la source prend le rang qui suit le plus grand saisi, et plusieurs lignes vides se suivent dans l'ordre du formulaire ;
- chaque ligne existante est modifiée ou supprimée par son id, jamais effacée puis réinsérée : `last_checked_at` survit à l'enregistrement de la fiche ;
- l'id d'une source n'est accepté que pour la fiche à laquelle elle appartient ([`EventSourceRepository`](../../librairies/EventSourceRepository.php) filtre sur le propriétaire).

### Liste à consulter

`admin/event-sources.php`, ouverte à l'équipe éditoriale et liée par l'icône `fa-rss` de la barre jaune de l'en-tête (et depuis l'accueil de l'administration) : les sources jamais consultées d'abord, puis de la plus anciennement consultée à la plus récente. Chaque ligne donne la date du dernier événement paru de l'entité (hors `inactif` et `propose`, futur compris), en rouge au-delà de six mois ou s'il n'y en a aucun : l'entité ne publie peut-être plus rien. Une source de rang 1 porte la mention « principale ». Le bouton « Consultée » date la consultation du jour.

### Colonne des listes

`lieu/lieux.php` et `organisateur/organisateurs.php` ajoutent pour l'équipe éditoriale une colonne « Sources » ([`HtmlShrink::getEventSourcesCell()`](../../librairies/HtmlShrink.php)) : une source par ligne, dans l'ordre, rendue comme les liens de la description des événements par [`WebLink`](../../librairies/Utils/WebLink.php) (icône de plateforme, libellé court, nouvel onglet). Un flux `webcal://` garde son adresse sous le nom de son hôte, `WebLink` n'en connaissant pas le schéma. La note s'ouvre dans une infobulle ℹ️ (`.tooltip-texte`), au survol, au toucher et au clavier. Les sources de la page affichée se lisent en une requête (`EventSourceRepository::findForOwners()`).

## Activité mensuelle, en vue d'administration

Les listes `lieu/lieux.php` et `organisateur/organisateurs.php` affichent, pour les éditeurs et au-dessus, **douze colonnes** — une par mois, la dernière étant le mois en cours. Chaque cellule porte le nombre d'événements ajoutés ce mois-là, et en dessous, en bleu, celui du même mois un an plus tôt.

La date du dernier événement ne dit ni le rythme d'un lieu ni le moment où il a cessé d'annoncer. Douze colonnes en donnent la silhouette, et le rappel de l'année précédente évite de lire comme un décrochage ce qui n'est qu'une saison creuse : un lieu qui n'annonce rien en juillet n'a peut-être jamais rien annoncé en juillet.

### Ce qui est compté

- **des gestes d'ajout**, datés par `evenement.dateAjout`. Qu'un événement ait été dépublié ensuite n'y change rien : c'est l'activité de la personne qu'on mesure, pas l'état de la fiche ;
- **par des membres seulement** — les ajouts de l'équipe (groupe ≤ `AUTHOR`) mesureraient le travail des administrateurs et non celui du lieu ;
- **par des comptes actifs** — le statut filtré est celui de la personne, pas celui de l'événement ;
- les propositions sans auteur (`idPersonne = 0`) sont écartées par la jointure.

### Lecture

- un mois sans ajout laisse sa cellule vide plutôt que d'afficher « 0 » : douze zéros brouilleraient la silhouette qu'on cherche ;
- un rappel à zéro n'affiche rien non plus, mais le saut de ligne est écrit dans tous les cas — sans lui les cellules n'auraient pas la même hauteur et les compteurs cesseraient de se lire sur une ligne de base commune ;
- les mois révolus sont atténués, le mois en cours est en gras ;
- l'année n'apparaît qu'en infobulle de l'en-tête : la fenêtre de douze mois chevauche deux années, et l'écrire dans chaque colonne mangerait la place que ces colonnes étroites n'ont pas.

### Portée

Une seule requête par page ([`Stats\MonthlyAddedEvents`](../../librairies/Stats/MonthlyAddedEvents.php)), qui couvre vingt-quatre mois pour que chaque colonne affichée trouve son antécédent — les douze colonnes, elles, ne bougent pas. Le rendu des cellules est isolé dans `HtmlShrink`.

Les deux pages passent en pleine largeur en desktop, la colonne de gauche disparaissant. Les colonnes mensuelles sont masquées sous 800 px.
