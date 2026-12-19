<?php

declare(strict_types=1);

/**
 * Fabrique une copie locale et anonymisée de la base de production, réduite aux
 * N derniers événements ajoutés et à tout ce qu'ils référencent — lieux, salles,
 * organisateurs, personnes, descriptions, galeries.
 *
 * La production n'est lue qu'en lecture seule, par MySQL distant. L'anonymisation
 * a lieu entre le SELECT et l'INSERT : aucun fichier intermédiaire ne porte jamais
 * de donnée personnelle réelle, contrairement à la voie « mysqldump complet puis
 * anonymisation locale », qui aurait en plus imposé le transfert d'1 Go.
 *
 * Les identifiants d'origine sont conservés : les noms de fichiers des flyers et
 * des logos les encodent (« {idE}_{date}.jpg »), et toutes les tables de jonction
 * en dépendent.
 *
 * Les fichiers sont rapatriés par une seule connexion SSH, tar n'emportant que les
 * membres nommés sur son entrée standard. La voie HTTP qu'elle remplace demandait
 * des milliers de requêtes au serveur web, se faisait brider passé quelques
 * milliers, et n'atteignait jamais ce que .htaccess refuse de servir.
 *
 * Usage :
 *   php bin/prod-copy.php [--limit=1000] [--source=prod] [--dest=prod_copy]
 *                         [--only=db|files] [--password=…] [--force]
 *                         [--ssh=utilisateur@hote] [--ssh-path=CHEMIN]
 *                         [--uploads-dir=CHEMIN] [--reset-uploads]
 *
 * Les connexions « prod » et « prod_copy » se déclarent dans app/db.config.php,
 * que .gitignore exclut du dépôt, l'entrée « prod » portant aussi l'accès SSH.
 * Voir « Base de données » dans le README.
 */

use Ladecadanse\UserLevel;
use Ladecadanse\Utils\DbConnectorPdo;
use Ladecadanse\Utils\PasswordPolicy;

define('__ROOT__', dirname(__DIR__)); // DbConnectorPdo::getInstance() en a besoin

require __ROOT__ . '/vendor/autoload.php';

/**
 * Les 13 tables reprises. localite ne porte aucune donnée d'événement mais
 * evenement.localite_id et lieu.localite_id y renvoient : sans elle, aucune
 * adresse ne s'affiche.
 */
const TABLES_COPIEES = [
    'localite',
    'personne',
    'affiliation',
    'lieu',
    'descriptionlieu',
    'salle',
    'organisateur',
    'lieu_organisateur',
    'personne_organisateur',
    'evenement',
    'evenement_organisateur',
    'fichierrecu',
    'lieu_fichierrecu',
];

/**
 * Tables dont la copie reprend la structure, mais aucune ligne.
 *
 * Leurs lignes n'ont rien à faire sur un poste de développement : `user_reset_requests`
 * ne porte que des demandes de réinitialisation en cours — des jetons vivants, rattachés à
 * des comptes de production —, et `bot_monitor` les adresses IP des visiteurs.
 *
 * Sans la table, en revanche, ce qui la lit tombe : `user/reset.php` lève une exception PDO
 * dès la première demande, et `admin/bots.php` sur sa première requête. L'écriture, elle,
 * se tait — `BotMonitor` avale ses propres erreurs —, si bien que l'absence ne se découvre
 * qu'en ouvrant la page.
 *
 * `personne_evenement` porte les favoris de comptes réels. La copie reprenant le registre de
 * Doctrine Migrations, une table que la production a et que la copie n'aurait pas y passerait
 * pour créée : `db:migrate` ne la rattraperait plus. Absente de la source, elle est sautée —
 * le registre de la production ne l'a alors pas non plus, et `db:migrate` la créera.
 *
 * `remember_token` porte les jetons « Rester connecté-e » des comptes réels, pour la même
 * raison que `user_reset_requests` ; sans la table, une connexion avec la case cochée lève une
 * exception PDO.
 *
 * `event_source` (#313) ne porte rien de personnel, mais ses clés étrangères visent des lieux et
 * des organisateurs que la copie, partielle, n'a pas forcément. Sans la table, les formulaires de
 * fiche lèvent une exception PDO dès qu'un administrateur les ouvre. Créée après `lieu` et
 * `organisateur`, que ses clés étrangères exigent.
 */
const TABLES_STRUCTURE_SEULE = [
    'user_reset_requests',
    'bot_monitor',
    'personne_evenement',
    'remember_token',
    'event_source',
];

/**
 * Registre de Doctrine Migrations (cf. resources/database/migrations.php), repris tel quel : il ne porte que des
 * noms de classes et des dates d'exécution.
 */
const TABLE_MIGRATIONS = 'doctrine_migration_versions';

/**
 * Colonnes portant un nom de fichier, et sous-répertoire de web/uploads/ où le
 * fichier est écrit. Chacune a sa miniature préfixée « s_ », produite à l'upload
 * par ImageDriver2 et attendue par toutes les pages de liste.
 */
const COLONNES_FICHIERS = [
    'evenement'    => ['repertoire' => 'evenements',    'colonnes' => ['flyer', 'image']],
    'lieu'         => ['repertoire' => 'lieux',         'colonnes' => ['logo', 'photo1']],
    'organisateur' => ['repertoire' => 'organisateurs', 'colonnes' => ['logo', 'photo']],
];


/**
 * sql_mode de l'application (cf. DbConnectorPdo) : sans lui, un MySQL 8 par
 * défaut refuse les « 0000-00-00 00:00:00 » dont la base est truffée, aussi bien
 * dans les DEFAULT des CREATE TABLE que dans les lignes copiées.
 */
const SQL_MODE = 'IGNORE_SPACE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

/**
 * Arborescence de web/uploads/, telle que git la suit par ses .gitkeep. Sert à la
 * recréer après --reset-uploads : ces répertoires disparus, git status les
 * signalerait comme des suppressions.
 */
const SQUELETTE_UPLOADS = ['', 'evenements', 'fichiers/lieux', 'lieux', 'lieux/galeries', 'organisateurs'];

/**
 * Emplacement de l'archive intermédiaire, supprimée en fin de rapatriement.
 */
const ARCHIVE_TEMPORAIRE = 'ladecadanse-uploads.tar';

/**
 * Interrompt le script sur une erreur d'usage ou d'environnement.
 */
function abandonner(string $message): never
{
    fwrite(STDERR, 'ERREUR : ' . $message . "\n");
    exit(1);
}

/**
 * Valeurs entières distinctes d'une colonne, le 0 écarté.
 *
 * evenement.idLieu, idSalle et idPersonne valent 0 quand le lieu a été saisi à la
 * main ou l'événement proposé par un visiteur non connecté ; un IN (0, …) irait
 * chercher n'importe quoi.
 *
 * @param list<array<string, mixed>> $lignes
 * @return list<int>
 */
function idsDistincts(array $lignes, string $colonne): array
{
    $ids = [];

    foreach ($lignes as $ligne) {
        $id = (int) $ligne[$colonne];
        if ($id > 0) {
            $ids[$id] = true;
        }
    }

    return array_map('intval', array_keys($ids));
}

/**
 * Fusionne des listes d'identifiants sans doublon.
 *
 * @param list<int> ...$listes
 * @return list<int>
 */
function fusionnerIds(array ...$listes): array
{
    return array_values(array_unique(array_merge(...$listes)));
}

/**
 * Lignes complètes d'une table, filtrées sur une colonne d'identifiants.
 *
 * Les listes sont découpées : une clause IN de plusieurs milliers de marqueurs
 * approche la limite du protocole préparé.
 *
 * @param list<int> $ids
 * @return list<array<string, mixed>>
 */
function lire(DbConnectorPdo $db, string $table, string $colonne, array $ids, int $paquet = 1000): array
{
    if ($ids === []) {
        return [];
    }

    $lignes = [];

    foreach (array_chunk($ids, $paquet) as $tranche) {
        [$clause, $params] = $db->buildInClause('`' . $colonne . '`', $tranche);

        $stmt = $db->prepare("SELECT * FROM `{$table}` WHERE {$clause}");
        if ($stmt === false) {
            abandonner("préparation impossible du SELECT sur {$table}");
        }

        $stmt->execute($params);

        foreach ($stmt->fetchAll() as $ligne) {
            $lignes[] = $ligne;
        }
    }

    return $lignes;
}

/**
 * INSERT par lots, colonnes déduites de la première ligne.
 *
 * Marqueurs positionnels plutôt que nommés : une même colonne revient à chaque
 * ligne du lot, et un marqueur nommé réutilisé fait échouer PDO en HY093 tant que
 * EMULATE_PREPARES vaut false — ce qui est le cas ici.
 *
 * @param list<array<string, mixed>> $lignes
 */
function ecrire(PDO $pdo, string $table, array $lignes, int $lot = 200): int
{
    if ($lignes === []) {
        return 0;
    }

    $colonnes = array_keys($lignes[0]);
    $liste = '`' . implode('`, `', $colonnes) . '`';
    $ligneMarqueurs = '(' . implode(', ', array_fill(0, count($colonnes), '?')) . ')';
    $ecrites = 0;

    foreach (array_chunk($lignes, $lot) as $tranche) {
        $valeurs = [];
        foreach ($tranche as $ligne) {
            foreach ($colonnes as $colonne) {
                $valeurs[] = $ligne[$colonne];
            }
        }

        $marqueurs = implode(', ', array_fill(0, count($tranche), $ligneMarqueurs));

        $stmt = $pdo->prepare("INSERT INTO `{$table}` ({$liste}) VALUES {$marqueurs}");
        if ($stmt === false) {
            abandonner("préparation impossible de l'INSERT dans {$table}");
        }

        $stmt->execute($valeurs);
        $ecrites += count($tranche);
    }

    return $ecrites;
}

/**
 * Remplace les seules colonnes déjà présentes dans la ligne.
 *
 * Le schéma est celui de la production, qui peut avoir dérivé : ajouter une clé
 * absente de la table ferait échouer l'INSERT sur un décalage de colonnes.
 *
 * @param array<string, mixed> $ligne
 * @param array<string, mixed> $remplacements
 * @return array<string, mixed>
 */
function remplacer(array $ligne, array $remplacements): array
{
    foreach ($remplacements as $colonne => $valeur) {
        if (array_key_exists($colonne, $ligne)) {
            $ligne[$colonne] = $valeur;
        }
    }

    return $ligne;
}

/**
 * Connexion à la destination. Sans $avecBase, le DSN n'indique aucune base : c'est
 * la seule façon d'émettre le CREATE DATABASE, DbConnectorPdo construisant
 * toujours son DSN avec dbname.
 *
 * @param array{host: string, dbname: string, user: string, password: string} $config
 */
function connecterDestination(array $config, bool $avecBase): PDO
{
    $dsn = 'mysql:host=' . $config['host']
        . ($avecBase ? ';dbname=' . $config['dbname'] : '')
        . ';charset=utf8mb4';

    $pdo = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $pdo->exec("SET SESSION sql_mode = '" . SQL_MODE . "'");

    return $pdo;
}

/**
 * Met de côté le contenu actuel des uploads et recrée l'arborescence vide.
 *
 * Le répertoire est déplacé, jamais vidé : les fichiers d'une instance précédente
 * appartiennent à une autre base, mais ce sont les fichiers de quelqu'un. Le
 * chemin de la sauvegarde est retourné pour être annoncé.
 *
 * Les .gitkeep sont repris de la sauvegarde plutôt que recréés vides : ils sont
 * suivis par git, et un fichier vide là où git attend un saut de ligne
 * apparaîtrait comme une modification.
 */
function mettreDeCoteLesUploads(string $repUploads): string
{
    $sauvegarde = $repUploads . '-backup-' . date('Ymd-His');

    if (!rename($repUploads, $sauvegarde)) {
        abandonner("déplacement de {$repUploads} vers {$sauvegarde} impossible.");
    }

    foreach (SQUELETTE_UPLOADS as $sousRep) {
        $chemin = rtrim($repUploads . '/' . $sousRep, '/');

        if (!is_dir($chemin) && !mkdir($chemin, 0775, true)) {
            abandonner("création de {$chemin} impossible.");
        }

        $temoinOrigine = rtrim($sauvegarde . '/' . $sousRep, '/') . '/.gitkeep';
        if (is_file($temoinOrigine)) {
            copy($temoinOrigine, $chemin . '/.gitkeep');
        }
    }

    return $sauvegarde;
}

/**
 * Fichiers présents sous les uploads qu'aucune ligne de la copie ne référence.
 *
 * Presque toujours ceux d'une instance de développement antérieure : ils ne
 * gênent pas, mais mêlent deux jeux de données sans que rien ne le dise.
 *
 * @param array<string, mixed> $attendus chemins attendus, en clés
 */
function compterOrphelins(string $repUploads, array $attendus): int
{
    if (!is_dir($repUploads)) {
        return 0;
    }

    $orphelins = 0;
    $parcours = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($repUploads, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($parcours as $fichier) {
        if (!$fichier->isFile() || $fichier->getFilename() === '.gitkeep') {
            continue;
        }

        $chemin = str_replace(DIRECTORY_SEPARATOR, '/', $fichier->getPathname());
        if (!isset($attendus[$chemin])) {
            $orphelins++;
        }
    }

    return $orphelins;
}

/**
 * Lance un programme sans passer par un shell et retourne [code, sortie d'erreur].
 *
 * La forme tableau de proc_open() épargne toute question de guillemets, ce qui
 * compte sous Windows, et les redirections passent par les descripteurs plutôt que
 * par une syntaxe de shell — « < » et « | » ne s'écrivent pas pareil selon qu'on
 * est sous cmd.exe ou sous sh.
 *
 * @param list<string> $commande
 * @param resource|null $entree
 * @param resource|null $sortie
 * @return array{int, string}
 */
function lancer(array $commande, $entree = null, $sortie = null): array
{
    $descripteurs = [
        0 => $entree ?? ['pipe', 'r'],
        1 => $sortie ?? ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $processus = proc_open($commande, $descripteurs, $tuyaux);
    if (!is_resource($processus)) {
        abandonner('lancement impossible de : ' . implode(' ', $commande));
    }

    foreach ([0, 1] as $numero) {
        if (isset($tuyaux[$numero])) {
            fclose($tuyaux[$numero]);
        }
    }

    $erreurs = (string) stream_get_contents($tuyaux[2]);
    fclose($tuyaux[2]);

    return [proc_close($processus), $erreurs];
}

/**
 * Rapatrie les fichiers demandés en une seule connexion SSH.
 *
 * tar n'emporte que les membres nommés sur son entrée standard (« -T - ») : c'est
 * la liste qui décide, pas le contenu du répertoire distant. --ignore-failed-read
 * ramène un fichier disparu à un avertissement au lieu d'interrompre l'archive.
 *
 * Une connexion au lieu de plusieurs milliers de requêtes HTTP : ni limitation de
 * débit, ni pare-feu 8G, et les fichiers que le serveur web refuse de servir —
 * extensions hors jpg/png/gif/webp, documents de uploads/fichiers/ — descendent
 * comme les autres.
 *
 * @param list<string> $relatifs chemins relatifs à la racine des uploads
 * @return array{recuperes: int, manquants: int, octets: int}
 */
function rapatrier(string $cible, string $cheminDistant, string $repUploads, array $relatifs): array
{
    $liste = tempnam(sys_get_temp_dir(), 'ldd_liste_');
    $archive = sys_get_temp_dir() . DIRECTORY_SEPARATOR . ARCHIVE_TEMPORAIRE;

    // Sauts de ligne Unix quoi qu'il arrive : le fichier est lu par le tar du
    // serveur, où un \r final ferait partie du nom demandé.
    file_put_contents($liste, implode("\n", $relatifs) . "\n");

    $entree = fopen($liste, 'r');
    $sortie = fopen($archive, 'w');
    if ($entree === false || $sortie === false) {
        abandonner('ouverture impossible des fichiers temporaires du rapatriement.');
    }

    printf("  connexion à %s…\n", $cible);

    [$code, $erreurs] = lancer(
        [
            'ssh',
            '-o', 'BatchMode=yes',
            $cible,
            'tar -C ' . escapeshellarg($cheminDistant) . ' -cf - -T - --ignore-failed-read',
        ],
        $entree,
        $sortie
    );

    fclose($entree);
    fclose($sortie);
    unlink($liste);

    // tar signale chaque fichier absent sur sa sortie d'erreur et rend malgré tout
    // une archive exploitable ; le code de retour est alors 1, pas 0.
    $manquants = substr_count($erreurs, 'Cannot stat');
    $tailleArchive = (int) filesize($archive);

    if ($tailleArchive === 0) {
        $detail = trim($erreurs) === '' ? '' : "\n         " . trim($erreurs);
        unlink($archive);
        abandonner("le rapatriement n'a rien ramené (code {$code})." . $detail);
    }

    // L'archive arrive par l'entrée standard plutôt que par « -f chemin ». Deux
    // pièges tombent d'un coup : GNU tar prend « C:/… » pour un hôte distant et
    // exige --force-local, que le bsdtar livré avec Windows ne connaît pas — et
    // c'est lui que PHP trouve en premier, quel que soit le PATH de Git Bash.
    $archiveLue = fopen($archive, 'r');
    if ($archiveLue === false) {
        abandonner("relecture de l'archive impossible.");
    }

    [$codeExtraction, $erreursExtraction] = lancer(
        ['tar', '-C', $repUploads, '-xf', '-'],
        $archiveLue
    );

    fclose($archiveLue);
    unlink($archive);

    if ($codeExtraction !== 0) {
        abandonner("extraction de l'archive impossible.\n         " . trim($erreursExtraction));
    }

    $recuperes = 0;
    foreach ($relatifs as $relatif) {
        if (is_file($repUploads . '/' . $relatif)) {
            $recuperes++;
        }
    }

    return ['recuperes' => $recuperes, 'manquants' => $manquants, 'octets' => $tailleArchive];
}

// ---------------------------------------------------------------------------
// Options et configuration
// ---------------------------------------------------------------------------

$options = getopt('', ['limit::', 'source::', 'dest::', 'only::', 'password::', 'ssh::', 'ssh-path::', 'uploads-dir::', 'force', 'reset-uploads']);

$limite = (int) ($options['limit'] ?? 1000);
$nomSource = (string) ($options['source'] ?? 'prod');
$nomDest = (string) ($options['dest'] ?? 'prod_copy');
$phase = (string) ($options['only'] ?? 'tout');
$motDePasse = (string) ($options['password'] ?? 'decadanse1');
$repUploads = rtrim((string) ($options['uploads-dir'] ?? __ROOT__ . '/web/uploads'), "/\\");
$force = isset($options['force']);
$reinitialiserUploads = isset($options['reset-uploads']);

if ($limite < 1) {
    abandonner('--limit attend un nombre d\'événements supérieur à 0.');
}

if (!in_array($phase, ['tout', 'db', 'files'], true)) {
    abandonner('--only accepte db ou files.');
}

// user/login.php refuse un mot de passe hors de ces bornes avant même de regarder
// la base : un mot de passe plus court rendrait tous les comptes de la copie
// inutilisables, sans que rien dans la sortie du script ne le laisse deviner.
if (mb_strlen($motDePasse) < 4 || mb_strlen($motDePasse) > PasswordPolicy::LONGUEUR_MAX) {
    abandonner(sprintf(
        "--password doit faire entre 4 et %d caractères, sans quoi la page de connexion\n"
        . "         le refuse (user/login.php).",
        PasswordPolicy::LONGUEUR_MAX
    ));
}

$cheminConfig = __ROOT__ . '/app/db.config.php';
if (!is_file($cheminConfig)) {
    abandonner("app/db.config.php introuvable. Le copier depuis app/db.config_model.php.");
}

/**
 * Les clés « ssh » et « ssh_uploads » n'existent que sur l'entrée de production, et
 * seule la phase fichiers les lit : elles sont donc facultatives.
 *
 * @var array<string, array{host: string, dbname: string, user: string, password: string, ssh?: string, ssh_uploads?: string}> $configs
 */
$configs = require $cheminConfig;

// La source ne sert qu'à la phase base : --only=files doit pouvoir tourner sur
// une machine où aucun accès à la production n'est configuré.
$connexionsRequises = $phase === 'files' ? [$nomDest] : [$nomSource, $nomDest];

foreach ($connexionsRequises as $nom) {
    if (!isset($configs[$nom])) {
        abandonner(
            "connexion « {$nom} » absente de app/db.config.php.\n"
            . "         Les entrées « prod » et « prod_copy » sont décrites dans app/db.config_model.php."
        );
    }
}

// L'accès SSH à la production accompagne naturellement ses identifiants de base :
// les deux servent à joindre la même machine, et db.config.php est déjà le fichier
// gitignoré qui les porte. La ligne de commande garde le dernier mot.
$sshCible = (string) ($options['ssh'] ?? $configs[$nomSource]['ssh'] ?? '');
$sshChemin = rtrim((string) ($options['ssh-path'] ?? $configs[$nomSource]['ssh_uploads'] ?? ''), '/');

$configDest = $configs[$nomDest];
$baseDest = $configDest['dbname'];

// Le nom passe dans des identifiants entre accents graves, qu'aucun marqueur PDO
// ne sait porter : il ne peut valoir que ce qu'un nom de base MySQL accepte.
if (preg_match('/^[A-Za-z0-9_]+$/', $baseDest) !== 1) {
    abandonner("nom de base de destination invalide : « {$baseDest} ».");
}


// ---------------------------------------------------------------------------
// Phase base de données
// ---------------------------------------------------------------------------

if ($phase !== 'files') {
    // La destination est éprouvée avant que la source ne soit lue : découvrir
    // qu'il manque --force après une minute de requêtes sur la production serait
    // une minute perdue pour rien.
    $pdoRacine = connecterDestination($configDest, false);

    $stmt = $pdoRacine->query('SHOW DATABASES LIKE ' . $pdoRacine->quote($baseDest));
    if ($stmt !== false && $stmt->fetchColumn() !== false && !$force) {
        abandonner(
            "la base « {$baseDest} » existe déjà.\n"
            . "         --force la supprime et la recrée ; la copie n'étant pas transactionnelle,\n"
            . "         c'est aussi ce qui rattrape une exécution interrompue."
        );
    }

    try {
        $source = DbConnectorPdo::getInstance($nomSource);
    } catch (Exception $e) {
        abandonner("connexion à la source « {$nomSource} » impossible.\n         " . $e->getMessage());
    }

    $pdoSource = $source->getPDO();

    printf("Source : %s@%s, %d derniers événements ajoutés\n", $configs[$nomSource]['dbname'], $configs[$nomSource]['host'], $limite);

    // --- Fermeture des identifiants ---------------------------------------
    //
    // Chaque étape ne s'appuie que sur des ensembles déjà connus. L'ordre compte :
    // les personnes ne peuvent être arrêtées qu'une fois lieux, salles,
    // organisateurs et descriptions retenus, chacun apportant les siennes.

    echo "\nFermeture des identifiants…\n";

    $stmt = $pdoSource->query(
        'SELECT idevenement, idLieu, idSalle, idPersonne FROM evenement ORDER BY dateAjout DESC LIMIT ' . $limite
    );
    if ($stmt === false) {
        abandonner('lecture de la table evenement impossible.');
    }
    $tete = $stmt->fetchAll();

    if ($tete === []) {
        abandonner('aucun événement dans la source.');
    }

    $idsEvenement = idsDistincts($tete, 'idevenement');
    $idsLieu = idsDistincts($tete, 'idLieu');
    $idsSalleEvenement = idsDistincts($tete, 'idSalle');

    $lieux = lire($source, 'lieu', 'idLieu', $idsLieu);

    // Toutes les salles des lieux retenus, pour que la liste déroulante du
    // formulaire d'événement soit complète, plus celles qu'un événement désigne
    // sans qu'elles appartiennent à son lieu.
    $salles = lire($source, 'salle', 'idLieu', $idsLieu);
    $sallesManquantes = array_values(array_diff($idsSalleEvenement, idsDistincts($salles, 'idSalle')));
    $salles = array_merge($salles, lire($source, 'salle', 'idSalle', $sallesManquantes));

    $evenementOrganisateur = lire($source, 'evenement_organisateur', 'idEvenement', $idsEvenement);
    $lieuOrganisateur = lire($source, 'lieu_organisateur', 'idLieu', $idsLieu);

    $idsOrganisateur = fusionnerIds(
        idsDistincts($evenementOrganisateur, 'idOrganisateur'),
        idsDistincts($lieuOrganisateur, 'idOrganisateur')
    );

    $organisateurs = lire($source, 'organisateur', 'idOrganisateur', $idsOrganisateur);
    $descriptions = lire($source, 'descriptionlieu', 'idLieu', $idsLieu);
    $personneOrganisateur = lire($source, 'personne_organisateur', 'idOrganisateur', $idsOrganisateur);

    $lieuFichiers = lire($source, 'lieu_fichierrecu', 'idLieu', $idsLieu);
    $fichiers = lire($source, 'fichierrecu', 'idFichierrecu', idsDistincts($lieuFichiers, 'idFichierrecu'));

    // lieu.idpersonne s'écrit tout en minuscules, contrairement à toutes les
    // autres colonnes du même rôle.
    $idsPersonne = fusionnerIds(
        idsDistincts($tete, 'idPersonne'),
        idsDistincts($lieux, 'idpersonne'),
        idsDistincts($salles, 'idPersonne'),
        idsDistincts($organisateurs, 'idPersonne'),
        idsDistincts($descriptions, 'idPersonne'),
        idsDistincts($personneOrganisateur, 'idPersonne')
    );

    $personnes = lire($source, 'personne', 'idPersonne', $idsPersonne);

    // affiliation.idAffiliation désigne un idLieu quand genre vaut « lieu ». Une
    // ligne pointant hors de la copie ferait joindre Personne::… dans le vide.
    $lieuxRetenus = array_flip($idsLieu);
    $affiliations = array_values(array_filter(
        lire($source, 'affiliation', 'idPersonne', $idsPersonne),
        static fn (array $a): bool => $a['genre'] !== 'lieu' || isset($lieuxRetenus[(int) $a['idAffiliation']])
    ));

    $stmt = $pdoSource->query('SELECT * FROM localite');
    if ($stmt === false) {
        abandonner('lecture de la table localite impossible.');
    }
    $localites = $stmt->fetchAll();

    $evenements = lire($source, 'evenement', 'idevenement', $idsEvenement);

    // --- Anonymisation -----------------------------------------------------

    $hash = password_hash($motDePasse, PASSWORD_DEFAULT);

    $personnes = array_map(
        static function (array $p) use ($hash): array {
            $id = (int) $p['idPersonne'];

            return remplacer($p, [
                // Un pseudo vide le reste : le nom d'utilisateur est facultatif depuis
                // l'inscription simplifiée, et lui en donner un dans la copie masquerait en
                // développement tout ce qui suppose encore qu'il existe.
                'pseudo' => trim((string) $p['pseudo']) === '' ? '' : 'user' . $id,
                'mot_de_passe' => $hash,
                'email' => 'user' . $id . '@example.test',
                'cookie' => '',
                // sel du stockage sha1 historique : le laisser ferait tenter à
                // Authenticator l'ancienne vérification avant password_verify()
                'gds' => '',
                'affiliation' => '',
            ]);
        },
        $personnes
    );

    $evenements = array_map(
        static function (array $e): array {
            $courriel = (string) ($e['user_email'] ?? '');

            return remplacer($e, [
                'user_email' => $courriel === '' ? $e['user_email'] : 'visiteur' . (int) $e['idevenement'] . '@example.test',
                // note privée à l'administrateur, jamais publiée : elle porte
                // parfois un téléphone ou un nom
                'remarque' => $e['remarque'] === null ? null : '',
            ]);
        },
        $evenements
    );

    $organisateurs = array_map(
        static function (array $o): array {
            $courriel = (string) ($o['email'] ?? '');

            return remplacer($o, [
                'email' => $courriel === '' ? $o['email'] : 'orga' . (int) $o['idOrganisateur'] . '@example.test',
                // note d'administration, comme evenement.remarque : un contact, une relance
                'admin_note' => ($o['admin_note'] ?? null) === null ? null : '',
            ]);
        },
        $organisateurs
    );

    // `?? null` : une production que la migration v3-13-0 n'a pas encore touchée n'a pas la
    // colonne, que remplacer() laisse alors de côté
    $lieux = array_map(
        static fn (array $l): array => remplacer($l, [
            'admin_note' => ($l['admin_note'] ?? null) === null ? null : '',
        ]),
        $lieux
    );

    /** @var array<string, list<array<string, mixed>>> $copie */
    $copie = [
        'localite' => $localites,
        'personne' => $personnes,
        'affiliation' => $affiliations,
        'lieu' => $lieux,
        'descriptionlieu' => $descriptions,
        'salle' => $salles,
        'organisateur' => $organisateurs,
        'lieu_organisateur' => $lieuOrganisateur,
        'personne_organisateur' => $personneOrganisateur,
        'evenement' => $evenements,
        'evenement_organisateur' => $evenementOrganisateur,
        'fichierrecu' => $fichiers,
        'lieu_fichierrecu' => $lieuFichiers,
    ];

    // --- Création de la base ----------------------------------------------
    //
    // Le schéma est celui de la production, lu par SHOW CREATE TABLE, et non celui
    // de resources/database/ladecadanse.sql. Ce dernier est figé à la 3.13.0 et ne sert
    // qu'à une installation neuve, que `composer db:migrate` complète ; ici les lignes viennent de la
    // production, donc le schéma qui les accueille doit être le sien. Un écart d'une
    // seule colonne ferait échouer les INSERT.

    printf("\nCréation de %s…\n", $baseDest);

    $pdoRacine->exec("DROP DATABASE IF EXISTS `{$baseDest}`");
    $pdoRacine->exec("CREATE DATABASE `{$baseDest}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $pdoDest = connecterDestination($configDest, true);

    $absentes = [];

    foreach (array_merge(TABLES_COPIEES, TABLES_STRUCTURE_SEULE) as $table) {
        if (in_array($table, TABLES_STRUCTURE_SEULE, true)) {
            $stmt = $pdoSource->query("SHOW TABLES LIKE '{$table}'");
            if ($stmt === false || $stmt->fetchColumn() === false) {
                $absentes[] = $table;
                continue;
            }
        }

        $stmt = $pdoSource->query("SHOW CREATE TABLE `{$table}`");
        if ($stmt === false) {
            abandonner("table « {$table} » absente de la source.");
        }

        $creation = $stmt->fetch();

        try {
            $pdoDest->exec((string) $creation['Create Table']);
        } catch (PDOException $e) {
            abandonner(
                "création de la table « {$table} » refusée par le serveur local.\n"
                . "         " . $e->getMessage() . "\n"
                . "         Le schéma est rejoué tel quel : un MariaDB en production et un\n"
                . "         MySQL en local ne se rendent pas toujours le même CREATE TABLE."
            );
        }
    }

    // --- Copie -------------------------------------------------------------

    echo "\nCopie :\n";

    foreach ($copie as $table => $lignes) {
        printf("  %-28s %6d\n", $table, ecrire($pdoDest, $table, $lignes));
    }

    // Les tables sans lignes sont annoncées elles aussi : absentes du décompte, on les
    // chercherait dans la copie avant de comprendre qu'elles y sont bien, mais vides.
    foreach (TABLES_STRUCTURE_SEULE as $table) {
        printf(
            "  %-28s %6s\n",
            $table,
            in_array($table, $absentes, true) ? 'absente de la source, à créer par composer db:migrate' : 'vide'
        );
    }

    // Le registre de Doctrine Migrations suit le schéma, qui est celui de la production :
    // sans lui, `composer db:migrate` rejouerait sur la copie une migration déjà passée.
    // Facultatif, une production que `db:migrate` n'a encore jamais touchée ne l'ayant pas.
    $stmt = $pdoSource->query("SHOW TABLES LIKE '" . TABLE_MIGRATIONS . "'");
    if ($stmt !== false && $stmt->fetchColumn() !== false) {
        $creation = $pdoSource->query('SHOW CREATE TABLE `' . TABLE_MIGRATIONS . '`');
        $versions = $pdoSource->query('SELECT * FROM `' . TABLE_MIGRATIONS . '`');
        if ($creation === false || $versions === false) {
            abandonner('lecture de la table ' . TABLE_MIGRATIONS . ' impossible.');
        }

        $pdoDest->exec((string) $creation->fetch()['Create Table']);
        printf("  %-28s %6d\n", TABLE_MIGRATIONS, ecrire($pdoDest, TABLE_MIGRATIONS, $versions->fetchAll()));
    }

    // Sous quel compte se connecter : le mot de passe est le même partout, seul
    // le groupe distingue ce qu'on pourra faire une fois connecté.
    $parGroupe = [];
    foreach ($personnes as $p) {
        $parGroupe[(int) $p['groupe']][] = (int) $p['idPersonne'];
    }
    ksort($parGroupe);

    printf("\nComptes copiés — mot de passe « %s » pour tous :\n", $motDePasse);
    foreach ($parGroupe as $groupe => $ids) {
        printf(
            "  %-11s %4d compte(s), par ex. user%d\n",
            UserLevel::getName($groupe),
            count($ids),
            $ids[0]
        );
    }
}


// ---------------------------------------------------------------------------
// Phase fichiers
// ---------------------------------------------------------------------------


if ($phase !== 'db') {
    // La liste se lit sur la copie, jamais sur la production : --only=files se
    // relance ainsi sans refaire la base, et ne rapatrie que ce qui a été copié.
    try {
        $pdoDest = connecterDestination($configDest, true);
    } catch (PDOException $e) {
        abandonner("la base « {$baseDest} » n'est pas accessible. La construire d'abord, sans --only=files.");
    }

    if ($sshCible === '' || $sshChemin === '') {
        abandonner(
            "la phase fichiers a besoin de --ssh=utilisateur@hote et de --ssh-path=CHEMIN,\n"
            . "         ou des clés « ssh » et « ssh_uploads » de l'entrée « {$nomSource} »\n"
            . "         dans app/db.config.php. Voir app/db.config_model.php."
        );
    }

    $relatifs = [];

    /**
     * Une image et sa miniature, en chemins relatifs à la racine des uploads.
     *
     * basename() écarte tout chemin qui traînerait dans la colonne : la valeur vient
     * de la production, pas d'ici.
     */
    $ajouter = static function (string $repertoire, string $nom) use (&$relatifs): void {
        $nom = basename($nom);
        if ($nom === '') {
            return;
        }

        foreach (['', 's_'] as $prefixe) {
            $relatifs[$repertoire . '/' . $prefixe . $nom] = true;

            if ($repertoire !== 'evenements') {
                continue;
            }

            /*
             * Les images d'événements des années révolues sont rangées dans un
             * sous-répertoire par année, et htaccess/50-routage.conf redirige le
             * chemin plat vers lui en 301. La voie HTTP suivait cette redirection
             * sans le savoir — et écrivait le fichier au chemin plat, que le
             * .htaccess local redirige à son tour vers un fichier absent. tar, lui,
             * ne redirige rien : les deux emplacements sont demandés, celui qui
             * n'existe pas ne coûte qu'un avertissement.
             */
            if (preg_match('/^(?:s_)?\d+_(\d{4})-\d{2}-\d{2}/', $nom, $trouve) === 1
                && (int) $trouve[1] < (int) date('Y')) {
                $relatifs[$repertoire . '/' . $trouve[1] . '/' . $prefixe . $nom] = true;
            }
        }
    };

    foreach (COLONNES_FICHIERS as $table => $definition) {
        $colonnes = '`' . implode('`, `', $definition['colonnes']) . '`';

        $stmt = $pdoDest->query("SELECT {$colonnes} FROM `{$table}`");
        if ($stmt === false) {
            abandonner("lecture des noms de fichiers de « {$table} » impossible.");
        }

        foreach ($stmt->fetchAll() as $ligne) {
            foreach ($ligne as $nom) {
                if (is_string($nom) && $nom !== '') {
                    $ajouter($definition['repertoire'], $nom);
                }
            }
        }
    }

    // Galerie d'un lieu : le nom du fichier se reconstruit depuis l'identifiant et
    // l'extension, la colonne n'en garde pas trace (cf. LieuEdition::enregistrer).
    $stmt = $pdoDest->query(
        "SELECT f.idFichierrecu, f.extension
         FROM fichierrecu f
         JOIN lieu_fichierrecu lf ON lf.idFichierrecu = f.idFichierrecu
         WHERE f.type = 'image'"
    );
    if ($stmt === false) {
        abandonner('lecture des galeries de lieux impossible.');
    }

    foreach ($stmt->fetchAll() as $ligne) {
        $ajouter('lieux/galeries', $ligne['idFichierrecu'] . '.' . $ligne['extension']);
    }

    printf("\nFichiers demandés : %d (miniatures et années d'archive comprises)\n", count($relatifs));

    // Les fichiers d'une instance précédente répondent à une autre base. Ils ne
    // seront pas écrasés, mais resteront mêlés à ceux de la copie sans que rien
    // ne l'indique.
    if ($reinitialiserUploads) {
        printf("  contenu précédent déplacé dans %s\n", basename(mettreDeCoteLesUploads($repUploads)));
    } else {
        $attendus = [];
        foreach (array_keys($relatifs) as $relatif) {
            $attendus[$repUploads . '/' . $relatif] = true;
        }

        $orphelins = compterOrphelins($repUploads, $attendus);
        if ($orphelins > 0) {
            printf(
                "  %d fichier(s) déjà présent(s) qu'aucune ligne de la copie ne référence.\n"
                . "  --reset-uploads les déplace dans un répertoire daté avant de rapatrier.\n",
                $orphelins
            );
        }
    }

    $bilan = rapatrier($sshCible, $sshChemin, $repUploads, array_keys($relatifs));

    printf(
        "  %d fichier(s) en place (%.1f Mo transférés), %d introuvable(s) en production\n",
        $bilan['recuperes'],
        $bilan['octets'] / 1048576,
        $bilan['manquants']
    );
}

echo "\nTerminé.\n";
