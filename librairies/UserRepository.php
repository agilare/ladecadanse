<?php

declare(strict_types=1);

namespace Ladecadanse;

use PDO;

/**
 * Accès à la table des comptes (`personne`, future `user` — #250).
 *
 * Tiré de Security\Authenticator (#310), qui ne garde que les règles de connexion. Limité
 * pour l'instant à ce dont la connexion a besoin : ce n'est pas le lieu de toutes les
 * requêtes sur les comptes.
 */
class UserRepository
{
    /**
     * Colonnes dont la connexion a besoin. Listées une fois : session, formulaire et cookie
     * « Rester connecté-e » doivent recevoir le même tableau, puisque tous trois ouvrent ou
     * rafraîchissent la même session. `gds` ne sert qu'à vérifier un mot de passe encore
     * stocké en sha1 salé.
     */
    private const LOGIN_COLUMNS = 'idPersonne, pseudo, mot_de_passe, groupe, region, email, gds, session_epoch';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null le compte, null s'il n'existe pas ou n'est pas actif
     */
    public function findActiveById(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT " . self::LOGIN_COLUMNS . "
             FROM personne
             WHERE idPersonne = :idP AND statut = 'actif'"
        );
        $stmt->execute([':idP' => $userId]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        return $account === false ? null : $account;
    }

    /**
     * Comptes actifs que désigne une saisie de connexion.
     *
     * Le nom d'utilisateur est unique ; une adresse peut être partagée par plusieurs comptes,
     * d'où la liste. C'est à l'appelant de dire si la saisie a la forme d'une adresse.
     *
     * @param int $maxLevel niveau le moins privilégié accepté, voir UserLevel
     *
     * @return list<array<string, mixed>>
     */
    public function findActiveByLogin(string $login, bool $matchEmail, int $maxLevel): array
    {
        // deux marqueurs pour la même valeur : les requêtes préparées natives (PDO est
        // configuré sans émulation) refusent qu'un marqueur nommé serve deux fois
        $stmt = $this->pdo->prepare(
            "SELECT " . self::LOGIN_COLUMNS . "
             FROM personne
             WHERE " . ($matchEmail ? "(pseudo = :pseudo OR email = :email)" : "pseudo = :pseudo") . "
               AND groupe <= :groupe AND statut = 'actif'"
        );

        $params = [':pseudo' => $login, ':groupe' => $maxLevel];

        if ($matchEmail)
        {
            $params[':email'] = $login;
        }

        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Date la connexion, par mot de passe comme par cookie.
     *
     * `inactivity_notified_at` repart à NULL : qui revient après un avertissement d'inactivité
     * retrouve son délai complet (voir InactiveAccountRetention).
     *
     * @param string|null $upgradedPasswordHash hash à enregistrer à la place du stockage
     *                                          historique, dont le sel (`gds`) est alors vidé
     */
    public function recordLogin(int $userId, ?string $upgradedPasswordHash = null): void
    {
        if ($upgradedPasswordHash === null)
        {
            $stmt = $this->pdo->prepare("UPDATE personne SET last_login = NOW(), inactivity_notified_at = NULL WHERE idPersonne = :idP");
            $stmt->execute([':idP' => $userId]);

            return;
        }

        $stmt = $this->pdo->prepare(
            "UPDATE personne SET last_login = NOW(), inactivity_notified_at = NULL, mot_de_passe = :hash, gds = ''
             WHERE idPersonne = :idP"
        );
        $stmt->execute([':hash' => $upgradedPasswordHash, ':idP' => $userId]);
    }

    /**
     * Incrémente le compteur qui ferme les sessions ouvertes du compte, et rend sa nouvelle valeur.
     */
    public function incrementSessionEpoch(int $userId): int
    {
        $stmt = $this->pdo->prepare("UPDATE personne SET session_epoch = session_epoch + 1 WHERE idPersonne = :idP");
        $stmt->execute([':idP' => $userId]);

        $stmt = $this->pdo->prepare("SELECT session_epoch FROM personne WHERE idPersonne = :idP");
        $stmt->execute([':idP' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Lieu auquel le compte est affilié, 0 s'il n'en a pas.
     */
    public function findVenueAffiliationId(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT idAffiliation FROM affiliation WHERE idPersonne = :idP AND genre = 'lieu'"
        );
        $stmt->execute([':idP' => $userId]);
        $idAffiliation = $stmt->fetchColumn();

        return $idAffiliation === false ? 0 : (int) $idAffiliation;
    }
}
