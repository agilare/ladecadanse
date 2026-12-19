<?php

declare(strict_types=1);

namespace Ladecadanse;

use PDO;

/**
 * Accès à la table `event_source` : où chaque lieu ou organisateur publie ses événements (#313).
 *
 * Données internes, réservées aux admins : c'est aux pages de le vérifier, le dépôt ne connaît
 * pas l'utilisateur. Il ne valide rien non plus (longueur, forme de l'URL) : la saisie passe par
 * le formulaire, qui le fait.
 *
 * Modifier et supprimer exigent le propriétaire en plus de l'id : un id de source trafiqué dans
 * le formulaire d'un lieu ne touche pas la source d'un autre.
 *
 * @phpstan-type EventSourceRow array{
 *     id: int,
 *     url: string,
 *     platform: EventSourcePlatform,
 *     note: string|null,
 *     last_checked_at: string|null,
 *     created: string
 * }
 * @phpstan-type EventSourceToCheckRow array{
 *     id: int,
 *     url: string,
 *     platform: EventSourcePlatform,
 *     note: string|null,
 *     last_checked_at: string|null,
 *     owner: EventSourceOwner,
 *     owner_id: int,
 *     owner_name: string,
 *     owner_status: string,
 *     last_event_date: string|null
 * }
 */
class EventSourceRepository
{
    /** Événements qui comptent comme parus : ceux que l'agenda public montre. */
    private const string PUBLISHED_EVENT = "e.statut NOT IN ('inactif', 'propose')";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<EventSourceRow> dans l'ordre de saisie
     */
    public function findFor(EventSourceOwner $owner, int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, url, platform, note, last_checked_at, created
             FROM event_source
             WHERE {$owner->value} = :owner_id
             ORDER BY id"
        );
        $stmt->execute([':owner_id' => $ownerId]);

        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'url' => (string) $row['url'],
                'platform' => self::platform($row['platform']),
                'note' => $row['note'] === null ? null : (string) $row['note'],
                'last_checked_at' => $row['last_checked_at'] === null ? null : (string) $row['last_checked_at'],
                'created' => (string) $row['created'],
            ];
        }

        return $rows;
    }

    /**
     * @return int l'id de la source créée
     */
    public function add(EventSourceOwner $owner, int $ownerId, string $url, EventSourcePlatform $platform, ?string $note): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO event_source ({$owner->value}, url, platform, note)
             VALUES (:owner_id, :url, :platform, :note)"
        );
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':url' => $url,
            ':platform' => $platform->value,
            ':note' => $note,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * `last_checked_at` reste tel quel : corriger une note ne dit pas qu'on a consulté la source.
     *
     * @return bool false si la source n'existe pas ou n'appartient pas à ce propriétaire
     */
    public function update(EventSourceOwner $owner, int $ownerId, int $id, string $url, EventSourcePlatform $platform, ?string $note): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE event_source
             SET url = :url, platform = :platform, note = :note
             WHERE id = :id AND {$owner->value} = :owner_id"
        );
        $stmt->execute([
            ':url' => $url,
            ':platform' => $platform->value,
            ':note' => $note,
            ':id' => $id,
            ':owner_id' => $ownerId,
        ]);

        return $this->exists($owner, $ownerId, $id);
    }

    public function delete(EventSourceOwner $owner, int $ownerId, int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM event_source WHERE id = :id AND {$owner->value} = :owner_id");
        $stmt->execute([':id' => $id, ':owner_id' => $ownerId]);
    }

    /**
     * @return bool false si la source n'existe pas
     */
    public function markChecked(int $id): bool
    {
        $stmt = $this->pdo->prepare("UPDATE event_source SET last_checked_at = NOW() WHERE id = :id");
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Toutes les sources, les jamais consultées d'abord, puis de la plus anciennement consultée
     * à la plus récente. La date du dernier événement paru de leur propriétaire, futur compris,
     * signale les entités qui ne publient plus rien.
     *
     * @return list<EventSourceToCheckRow>
     */
    public function findToCheck(): array
    {
        $stmt = $this->pdo->query(
            "SELECT es.id, es.url, es.platform, es.note, es.last_checked_at,
                    es.lieu_id, es.organisateur_id,
                    COALESCE(l.nom, o.nom) AS owner_name,
                    COALESCE(l.statut, o.statut) AS owner_status,
                    CASE WHEN es.lieu_id IS NOT NULL
                        THEN (SELECT MAX(e.dateEvenement)
                              FROM evenement e
                              WHERE e.idLieu = es.lieu_id AND " . self::PUBLISHED_EVENT . ")
                        ELSE (SELECT MAX(e.dateEvenement)
                              FROM evenement e
                              JOIN evenement_organisateur eo ON eo.idEvenement = e.idEvenement
                              WHERE eo.idOrganisateur = es.organisateur_id AND " . self::PUBLISHED_EVENT . ")
                    END AS last_event_date
             FROM event_source es
             LEFT JOIN lieu l ON l.idLieu = es.lieu_id
             LEFT JOIN organisateur o ON o.idOrganisateur = es.organisateur_id
             ORDER BY es.last_checked_at IS NOT NULL, es.last_checked_at, es.id"
        );

        $rows = [];
        foreach ($stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $isLieu = $row['lieu_id'] !== null;
            $rows[] = [
                'id' => (int) $row['id'],
                'url' => (string) $row['url'],
                'platform' => self::platform($row['platform']),
                'note' => $row['note'] === null ? null : (string) $row['note'],
                'last_checked_at' => $row['last_checked_at'] === null ? null : (string) $row['last_checked_at'],
                'owner' => $isLieu ? EventSourceOwner::Lieu : EventSourceOwner::Organisateur,
                'owner_id' => (int) ($isLieu ? $row['lieu_id'] : $row['organisateur_id']),
                'owner_name' => (string) $row['owner_name'],
                'owner_status' => (string) $row['owner_status'],
                'last_event_date' => $row['last_event_date'] === null ? null : (string) $row['last_event_date'],
            ];
        }

        return $rows;
    }

    /**
     * Sans changement, UPDATE ne compte aucune ligne : rowCount() ne distingue pas une source
     * inchangée d'une source absente.
     */
    private function exists(EventSourceOwner $owner, int $ownerId, int $id): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM event_source WHERE id = :id AND {$owner->value} = :owner_id");
        $stmt->execute([':id' => $id, ':owner_id' => $ownerId]);

        return $stmt->fetchColumn() !== false;
    }

    /** Une valeur inconnue en base (cas retiré de l'enum) se lit « autre » plutôt que de tout casser. */
    private static function platform(mixed $value): EventSourcePlatform
    {
        return EventSourcePlatform::tryFrom((string) $value) ?? EventSourcePlatform::Other;
    }
}
