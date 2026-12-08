<?php

/*
 * @package ladecadanse
 * @copyright  Copyright (c) 2007 - 2025 Michel Gaudry <michel@ladecadanse.ch>
 * @license    AGPL License; see LICENSE file for details.
 */

namespace Ladecadanse;

use PDO;

/**
 * @author Michel Gaudry <michel@ladecadanse.ch>
 */
class Personne
{
    // Statuts qu'un compte peut recevoir ; l'enum de la colonne garde « demande » pour les comptes anciens
    public static $statuts = ['actif', 'inactif'];

    public const int LOW_ACTIVITY_MONTHS_NB = 12;
    public const int VERY_LOW_ACTIVITY_MONTHS_NB = 24;

    /**
     * Champs texte du formulaire de compte (user/edit.php) et leurs règles de saisie.
     *
     * Les bornes hautes sont celles des colonnes, dont le formulaire tire aussi ses maxlength :
     * l'adresse se validait jusqu'à 250 caractères pour une colonne de 100, et MariaDB, hors
     * mode strict, tronquait l'excédent sans rien dire.
     */
    public const array FIELDS = [
        'pseudo'      => ['type' => 'texte', 'min' => 2, 'max' => 80,  'required' => false],
        'email'       => ['type' => 'email', 'min' => 4, 'max' => 100, 'required' => true],
        'affiliation' => ['type' => 'texte', 'min' => 2, 'max' => 255, 'required' => false],
    ];

    /**
     * Une valeur de la liste fusionnée des rattachements (#102) : « lieu:42 » ou « orga:17 ».
     *
     * Les tables lieu et organisateur ont chacune leurs identifiants, qui se recouvrent : la
     * valeur porte donc son type, comparé à une liste blanche. C'est lui qui décide de la
     * table, jamais la saisie.
     *
     * @return array{type: 'lieu'|'orga', id: int}|null null si la valeur ne désigne rien
     */
    public static function parseAffiliationOption(mixed $value): ?array
    {
        // is_scalar() écarte « affiliations[][]=x »
        if (!is_scalar($value))
        {
            return null;
        }

        [$type, $id] = array_pad(explode(':', (string) $value, 2), 2, '');

        if (($type !== 'lieu' && $type !== 'orga') || (int) $id <= 0)
        {
            return null;
        }

        return ['type' => $type, 'id' => (int) $id];
    }

    public static function getPersonnesOfOrganisateur(int $idOrga): array
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT p.idPersonne AS idPersonne, pseudo, p.email AS email
            FROM personne_organisateur po
            JOIN personne p ON po.idPersonne = p.idPersonne
            WHERE po.idOrganisateur=?");
        $stmt->execute([$idOrga]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    public static function getPersonneById(int $idPersonne): ?array
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT idPersonne, pseudo, email, groupe FROM personne WHERE idPersonne = ?");
        $stmt->execute([$idPersonne]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? null : $result;
    }


    /**
     * Le destinataire d'une notification de modération sur un événement, ou null s'il n'y
     * a personne à prévenir.
     *
     * Même règle que le fieldset « E-mail à l'auteur » de event/edit.php : l'auteur
     * enregistré s'il est contributeur (pas un membre de l'équipe, qui n'a pas à être
     * notifié de ses propres corrections), sinon l'adresse laissée par le formulaire public.
     *
     * @return array{email: string, name: string}|null
     */
    public static function resolveNotifiableAuthor(?int $idPersonne, ?string $submitterEmail): ?array
    {
        if (!empty($idPersonne))
        {
            $author = self::getPersonneById($idPersonne);

            if ($author === null || empty($author['email']) || (int) $author['groupe'] < UserLevel::AUTHOR)
            {
                return null;
            }

            return ['email' => (string) $author['email'], 'name' => (string) $author['pseudo']];
        }

        return empty($submitterEmail) ? null : ['email' => $submitterEmail, 'name' => ''];
    }


    /**
     * Nom sous lequel désigner un compte là où seuls son titulaire et les administrateurs
     * lisent : son nom d'utilisateur, ou à défaut son adresse, qui est alors son seul
     * identifiant.
     *
     * Le nom d'utilisateur est facultatif depuis l'inscription simplifiée. Sans ce repli,
     * les listes d'administration et la fiche de profil rendaient un lien au texte vide,
     * invisible et incliquable. En public, rien ne remplace un nom absent : voir
     * getSignatureHtml(), qui ne signe alors pas.
     */
    public static function displayName(?string $pseudo, ?string $email = null): string
    {
        $pseudo = trim((string) $pseudo);

        return $pseudo !== '' ? $pseudo : trim((string) $email);
    }


    /**
     * Cette adresse est-elle déjà celle d'un compte ?
     *
     * Unicité tenue par l'application, faute d'index UNIQUE : la production porte des
     * centaines d'adresses partagées, héritées. Le contrôle arrête donc leur nombre sans
     * rien exiger de l'existant, et il reste une fenêtre de course entre lui et l'écriture.
     *
     * $exceptIdPersonne écarte le compte en cours de modification, sans quoi enregistrer
     * son profil sans toucher à l'adresse se refuserait tout seul.
     *
     * La comparaison est celle de la base : la collation utf8mb4_unicode_ci ignore la casse
     * et les espaces finales, un LOWER() n'ajouterait rien.
     */
    public static function emailExists(string $email, int $exceptIdPersonne = 0): bool
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT 1 FROM personne
            WHERE email = :email AND idPersonne <> :idP LIMIT 1");
        $stmt->execute([':email' => $email, ':idP' => $exceptIdPersonne]);

        return $stmt->fetchColumn() !== false;
    }


    /**
     * Ce nom d'utilisateur est-il déjà pris ?
     *
     * Appelé seulement sur un pseudo non vide : celui-ci est facultatif depuis
     * l'inscription simplifiée, et la chaîne vide est partagée par tous les comptes qui
     * n'en ont pas.
     */
    public static function pseudoExists(string $pseudo, int $exceptIdPersonne = 0): bool
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT 1 FROM personne
            WHERE pseudo = :pseudo AND idPersonne <> :idP LIMIT 1");
        $stmt->execute([':pseudo' => $pseudo, ':idP' => $exceptIdPersonne]);

        return $stmt->fetchColumn() !== false;
    }


    /**
     * Réglages personnels bruts (JSON), à passer à UserSettings.
     *
     * Lecture ciblée plutôt que mise en session : Authenticator ne place en session que des scalaires, et
     * y ajouter les réglages obligerait à toucher les trois requêtes de login tout en risquant de
     * servir une valeur périmée après modification du profil.
     */
    public static function getSettingsJson(int $idPersonne): ?string
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT settings FROM personne WHERE idPersonne = ?");
        $stmt->execute([$idPersonne]);
        $settings = $stmt->fetchColumn();

        return is_string($settings) ? $settings : null;
    }


    /**
     * Fiche de profil telle que l'affiche user/dashboard.php, en une requête.
     */
    public static function getProfil(int $idPersonne): ?array
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT idPersonne, pseudo, email, affiliation, groupe, statut, dateAjout, password_updated, settings
            FROM personne WHERE idPersonne = ?");
        $stmt->execute([$idPersonne]);
        $profil = $stmt->fetch(PDO::FETCH_ASSOC);

        return $profil === false ? null : $profil;
    }


    /**
     * Tous les lieux auxquels la personne est affiliée.
     *
     * La page de profil n'en lisait qu'un seul, alors qu'une personne peut en avoir plusieurs.
     */
    public static function getAffiliationsLieux(int $idPersonne): array
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT l.idLieu AS idLieu, l.nom AS nom
            FROM affiliation a
            JOIN lieu l ON a.idAffiliation = l.idLieu
            WHERE a.idPersonne = ? AND a.genre = 'lieu'
            ORDER BY l.nom");
        $stmt->execute([$idPersonne]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Organisateurs dont la personne est membre, au format attendu par
     * Organisateur::getListLinkedHtml() (clés idOrganisateur, nom, url).
     */
    public static function getOrganisateurs(int $idPersonne): array
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT o.idOrganisateur AS idOrganisateur, o.nom AS nom, o.URL AS url
            FROM personne_organisateur po
            JOIN organisateur o ON po.idOrganisateur = o.idOrganisateur
            WHERE po.idPersonne = ?
            ORDER BY o.nom");
        $stmt->execute([$idPersonne]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Signature d'auteur, telle qu'elle apparaît au bas d'un événement : « Juju (Bureau culturel) ».
     *
     * Le nom du lieu d'affiliation l'emporte sur le texte libre personne.affiliation. Cette méthode
     * remplace deux implémentations qui divergeaient sur ce point précis : celle d'evenement.php,
     * reprise ici, et HtmlShrink::authorSignatureForHtml(), supprimée, qui donnait la priorité au
     * texte libre.
     *
     * personne.signature est un enum à quatre valeurs, mais la table n'a ni prénom ni nom :
     * « prenom » et « nomcomplet » sont donc sans effet, comme « aucune ». Le code d'origine avait
     * déjà ce comportement, sans le dire.
     */
    public static function getSignatureHtml(int $idPersonne): string
    {
        global $connectorPdo;

        // LIMIT 1 : une personne peut avoir plusieurs affiliations, la signature n'en porte qu'une
        $stmt = $connectorPdo->prepare("SELECT p.pseudo, p.affiliation, p.signature, p.avec_affiliation,
            l.nom AS lieu_nom
            FROM personne p
            LEFT JOIN affiliation a ON a.idPersonne = p.idPersonne AND a.genre = 'lieu'
            LEFT JOIN lieu l ON a.idAffiliation = l.idLieu
            WHERE p.idPersonne = ?
            LIMIT 1");
        $stmt->execute([$idPersonne]);
        $auteur = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($auteur === false)
        {
            return "";
        }

        $signature = "";

        // Un compte sans nom d'utilisateur ne signe pas. Sans ce contrôle la méthode rendait
        // « <strong></strong> », qui n'est pas une chaîne vide : les pages qui testent la
        // signature écrivaient « Ajouté par  le 3 mars », et la fiche de profil affichait du
        // vide là où elle annonce « aucune ».
        //
        // Un nom d'utilisateur qui est une adresse électronique ne signe pas non plus : la
        // signature est le seul endroit public où ce champ paraisse, et des comptes y ont mis
        // leur adresse — publiée telle quelle sous chacune de leurs annonces, à portée des
        // moissonneurs. Le champ étant en lecture seule hors SUPERADMIN (user/edit.php), ces
        // personnes ne pouvaient pas le corriger elles-mêmes.
        if ($auteur['signature'] === 'pseudo'
            && trim((string) $auteur['pseudo']) !== ''
            && !self::looksLikeEmail((string) $auteur['pseudo']))
        {
            $signature = "<strong>" . sanitizeForHtml($auteur['pseudo']) . "</strong>";
        }

        if ($auteur['avec_affiliation'] === 'oui')
        {
            $nom_affiliation = $auteur['lieu_nom'] ?? $auteur['affiliation'];

            if (!empty($nom_affiliation))
            {
                $signature .= ($signature === "" ? "" : " ") . "(" . sanitizeForHtml($nom_affiliation) . ")";
            }
        }

        return $signature;
    }

    /**
     * Cette valeur ressemble-t-elle à une adresse électronique ?
     *
     * Volontairement plus large que `FILTER_VALIDATE_EMAIL` : il s'agit d'écarter ce qui se lit
     * comme une adresse, pas de valider une adresse. Une saisie mal formée — espace manquant,
     * domaine incomplet — reste lisible par un moissonneur, et doit donc être écartée aussi.
     *
     * Un point est exigé après l'arobase : sans lui, un pseudo de la forme « @dj_machin »
     * perdrait sa signature alors qu'il ne porte aucune adresse.
     */
    public static function looksLikeEmail(string $value): bool
    {
        return (bool) preg_match('/\S+@\S+\.\S+/', trim($value));
    }


    /** Colonnes de tri acceptées par getPersonnes() ; toute autre valeur retombe sur dateAjout. */
    public const SORTABLE_COLUMNS = ['pseudo', 'groupe', 'statut', 'dateAjout', 'date_derniere_modif', 'last_login'];

    public static function getPersonnes(array $filters,string $orderBy = 'dateAjout', string $orderDir = 'DESC', ?int $page = null, ?int $nbLignes = null): array
    {
        global $connectorPdo;

        $params = [];
        $conditions = [];

        if (!empty($filters['terme']))
        {
            $conditions[] = "(p.pseudo LIKE :terme OR p.email LIKE :terme2)";
            $params[':terme'] = "%" . $filters['terme'] . "%";
            $params[':terme2'] = "%" . $filters['terme'] . "%";
        }

        // vide : tous les statuts
        if (!empty($filters['statut']))
        {
            $conditions[] = "p.statut = :statut";
            $params[':statut'] = $filters['statut'];
        }

        $where = $conditions === [] ? '' : " WHERE " . implode(" AND ", $conditions);

        $limit = '';
        if (!empty($page))
        {
            $limit = " LIMIT " . (int) (($page - 1) * (int) $nbLignes) . ", " . (int) $nbLignes;
        }

        // ORDER BY ne se paramètre pas : les deux valeurs sont interpolées, donc bornées ici
        // plutôt que par un contrat implicite avec l'appelant
        if (!in_array($orderBy, self::SORTABLE_COLUMNS, true))
        {
            $orderBy = 'dateAjout';
        }
        $orderDir = strtolower($orderDir) === 'asc' ? 'ASC' : 'DESC';

        // FIXME: replace left join with affiliation and lieu temp; create a separate query
        $sql_event = "SELECT
          p.*,
          l.idLieu AS idLieu,
          l.nom AS l_nom,
          DATE(p.dateAjout) AS dateAjout,
          DATE(p.last_login) AS last_login
          FROM personne p
          LEFT JOIN affiliation a ON p.idPersonne = a.idPersonne
          LEFT JOIN lieu l ON a.idAffiliation = l.idLieu
          $where ORDER BY $orderBy $orderDir $limit
           ";

        //echo $sql_event;
        $stmt = $connectorPdo->prepare($sql_event);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Anonymise un compte, en réponse à une demande d'effacement.
     *
     * La LPD (art. 6 al. 4) et le RGPD (considérant 26) admettent l'anonymisation en lieu
     * et place de la suppression : des données qui ne se rapportent plus à une personne
     * identifiable sortent du champ des deux textes. Le choix se justifie surtout ici par
     * ce qu'il évite — la ligne survit, donc aucun `evenement.idPersonne` ni
     * `descriptionlieu.idPersonne` ne se retrouve orphelin, et les annonces publiées
     * gardent leur place dans l'agenda sans garder leur auteur.
     *
     * Ce qui est vidé va au-delà des deux colonnes évidentes :
     *   - `pseudo` : getSignatureHtml() ne signe pas un compte sans nom, la signature
     *     publique des événements disparaît donc d'elle-même
     *   - `email` : remplacé plutôt que vidé, displayName() y retombe quand le nom manque
     *     et rendrait sinon un lien au texte vide dans les écrans d'administration. Le TLD
     *     `.invalid` est réservé par la RFC 2606, aucune adresse réelle ne peut le porter
     *   - `settings` : il porte le lieu et les organisateurs par défaut du formulaire
     *     d'ajout, qui désignent une personne aussi sûrement qu'un nom
     *   - `affiliation` : texte libre, le plus souvent le nom d'un lieu
     * et les lignes d'`affiliation`, de `personne_organisateur` et de
     * `user_reset_requests` partent pour la même raison : elles rattachent le compte à une
     * structure nommée, la dernière portant en outre l'adresse en clair.
     *
     * Irréversible, et voulu tel : une anonymisation qui se défait n'anonymise rien.
     *
     * Les tables liées d'abord : aucune transaction n'enveloppe ces écritures (#161). Si
     * l'opération s'interrompt en chemin, la ligne `personne` porte encore ses valeurs et
     * un second appel reprend le travail — l'inverse laisserait des rattachements
     * pointant sur un compte déjà vidé, sans moyen de les retrouver.
     *
     * Ne traite pas les journaux applicatifs (var/logs/), qui gardent nom et adresse
     * jusqu'à leur rotation.
     */
    public static function anonymize(int $idPersonne): bool
    {
        global $connectorPdo;

        $stmt = $connectorPdo->prepare("SELECT email FROM personne WHERE idPersonne = :idP");
        $stmt->execute([':idP' => $idPersonne]);
        $currentEmail = $stmt->fetchColumn();

        if ($currentEmail === false)
        {
            return false;
        }

        foreach (['affiliation', 'personne_organisateur'] as $table)
        {
            // noms de tables littéraux, jamais une valeur reçue
            $stmt = $connectorPdo->prepare("DELETE FROM $table WHERE idPersonne = :idP");
            $stmt->execute([':idP' => $idPersonne]);
        }

        // idPersonne y est nullable : une demande de réinitialisation retrouvée par la
        // seule adresse survivrait à une suppression qui ne viserait que l'identifiant
        $stmt = $connectorPdo->prepare("DELETE FROM user_reset_requests WHERE idPersonne = :idP OR email = :email");
        $stmt->execute([':idP' => $idPersonne, ':email' => $currentEmail]);

        // le statut inactif suffit à les refuser, mais rien ne justifie de les garder
        $stmt = $connectorPdo->prepare("DELETE FROM remember_token WHERE user_id = :idP");
        $stmt->execute([':idP' => $idPersonne]);

        $stmt = $connectorPdo->prepare("UPDATE personne SET
            pseudo = '',
            email = :email,
            mot_de_passe = '',
            cookie = '',
            gds = '',
            affiliation = '',
            settings = NULL,
            signature = 'aucune',
            avec_affiliation = 'non',
            statut = 'inactif',
            actif = 0,
            last_login = NULL,
            date_derniere_modif = NOW()
            WHERE idPersonne = :idP");

        return $stmt->execute([
            ':email' => 'anonyme-' . $idPersonne . '@supprime.invalid',
            ':idP' => $idPersonne,
        ]);
    }
}
