<?php

declare(strict_types=1);

namespace Ladecadanse;

use Ladecadanse\Utils\Validateur;

/**
 * Le bloc « Sources des événements » des formulaires de lieu et d'organisateur (#313) :
 * les lignes affichées, lues dans le POST, validées puis enregistrées.
 *
 * Réservé à l'équipe éditoriale : FicheEdition ne l'appelle que pour elle.
 *
 * Chaque ligne existante est modifiée ou supprimée par son id, jamais toutes effacées puis
 * réinsérées : `last_checked_at` survit ainsi à l'enregistrement de la fiche.
 *
 * Champs postés : `event_sources[n][id|priority|url|platform|note|delete]`. Une ligne sans id
 * est un ajout ; vide, elle est ignorée.
 *
 * L'ordre (`priority`) : 1 pour la source principale, 2 pour la suivante… Laissé vide, la
 * source passe après les autres. Deux sources de même rang restent permises : l'id les
 * départage, et refuser l'enregistrement de toute la fiche pour un ex aequo serait cher payé.
 *
 * @phpstan-type FormRow array{id: int, priority: string, url: string, platform: string, note: string, delete: bool, last_checked_at: string|null}
 */
final class EventSourceForm
{
    /** Longueurs des colonnes `event_source.url` et `note`. */
    public const int URL_MAX = 255;
    public const int NOTE_MAX = 255;

    /** Bornes de `event_source.priority`, un tinyint non signé. */
    public const int PRIORITY_MIN = 1;
    public const int PRIORITY_MAX = 255;

    /** Schémas acceptés : une page web, ou un flux iCal. */
    private const array SCHEMES = ['http', 'https', 'webcal', 'webcals'];

    /** @var list<FormRow> */
    private array $rows = [];

    /**
     * Les sources enregistrées, au premier affichage du formulaire.
     *
     * @param list<array{id: int, priority: int, url: string, platform: EventSourcePlatform, note: string|null, last_checked_at: string|null}> $stored
     */
    public function load(array $stored): void
    {
        $this->rows = [];
        foreach ($stored as $source) {
            $this->rows[] = [
                'id' => $source['id'],
                'priority' => (string) $source['priority'],
                'url' => $source['url'],
                'platform' => $source['platform']->value,
                'note' => $source['note'] ?? '',
                'delete' => false,
                'last_checked_at' => $source['last_checked_at'],
            ];
        }
    }

    /**
     * @param mixed $posted `$_POST['event_sources']`, tel quel : le POST peut porter n'importe quoi
     */
    public function readPosted(mixed $posted): void
    {
        $this->rows = [];
        if (!is_array($posted)) {
            return;
        }

        foreach ($posted as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = (int) self::scalar($row['id'] ?? 0);
            $url = trim(self::scalar($row['url'] ?? ''));
            $note = trim(self::scalar($row['note'] ?? ''));

            // la ligne vide offerte pour un ajout, restée vide
            if ($id <= 0 && $url === '' && $note === '') {
                continue;
            }

            $this->rows[] = [
                'id' => max(0, $id),
                'priority' => trim(self::scalar($row['priority'] ?? '')),
                'url' => $url,
                'platform' => trim(self::scalar($row['platform'] ?? '')),
                'note' => $note,
                'delete' => $id > 0 && isset($row['delete']),
                'last_checked_at' => null,
            ];
        }
    }

    /**
     * Les erreurs vont au Validateur de la fiche, sous la clé fieldName($index, $field) : elles
     * comptent dans le total que la page annonce, et la vue les place sous leur champ.
     */
    public function validate(Validateur $verif): bool
    {
        $valid = true;

        foreach ($this->rows as $index => $row) {
            if ($row['delete']) {
                continue;
            }

            $urlField = self::fieldName($index, 'url');
            if ($row['url'] === '') {
                $verif->setErreur($urlField, "L'adresse est obligatoire ; cochez « Supprimer » pour retirer la source");
                $valid = false;
            } elseif (mb_strlen(self::normalizeUrl($row['url'])) > self::URL_MAX) {
                $verif->setErreur($urlField, 'Au plus ' . self::URL_MAX . ' caractères');
                $valid = false;
            } elseif (!self::isValidUrl(self::normalizeUrl($row['url']))) {
                $verif->setErreur($urlField, "Ce format d'URL n'est pas correct");
                $valid = false;
            }

            if ($row['priority'] !== '' && self::priority($row['priority']) === null) {
                $verif->setErreur(self::fieldName($index, 'priority'), 'Un nombre entier de ' . self::PRIORITY_MIN . ' à ' . self::PRIORITY_MAX);
                $valid = false;
            }

            if ($row['platform'] !== '' && EventSourcePlatform::tryFrom($row['platform']) === null) {
                $verif->setErreur(self::fieldName($index, 'platform'), "Cette plateforme n'existe pas");
                $valid = false;
            }

            if (mb_strlen($row['note']) > self::NOTE_MAX) {
                $verif->setErreur(self::fieldName($index, 'note'), 'Au plus ' . self::NOTE_MAX . ' caractères');
                $valid = false;
            }
        }

        return $valid;
    }

    /**
     * À n'appeler qu'après validate() et l'enregistrement de la fiche : un ajout a besoin de
     * son id. Une ligne dont l'id n'appartient pas à cette fiche est ignorée par le dépôt.
     *
     * Une ligne sans ordre prend le rang qui suit le plus grand saisi, dans l'ordre des lignes.
     */
    public function save(EventSourceRepository $repository, EventSourceOwner $owner, int $ownerId): void
    {
        $kept = array_filter($this->rows, static fn (array $row): bool => !$row['delete']);
        $next = max([0, ...array_map(static fn (array $row): int => self::priority($row['priority']) ?? 0, $kept)]);

        foreach ($this->rows as $row) {
            if ($row['delete']) {
                $repository->delete($owner, $ownerId, $row['id']);
                continue;
            }

            $priority = self::priority($row['priority']) ?? min(++$next, self::PRIORITY_MAX);
            $url = self::normalizeUrl($row['url']);
            $platform = EventSourcePlatform::tryFrom($row['platform']) ?? EventSourcePlatform::fromUrl($url);
            $note = $row['note'] === '' ? null : $row['note'];

            if ($row['id'] > 0) {
                $repository->update($owner, $ownerId, $row['id'], $priority, $url, $platform, $note);
            } else {
                $repository->add($owner, $ownerId, $priority, $url, $platform, $note);
            }
        }
    }

    /**
     * @return list<FormRow>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /** Clé d'erreur d'un champ de ligne, pour FicheEdition::getHtmlErreur(). */
    public static function fieldName(int $index, string $field): string
    {
        return "event_sources[$index][$field]";
    }

    /**
     * « www.usine.ch/agenda » se range en « https://www.usine.ch/agenda ». Un schéma est un mot
     * suivi de « : », comme dans EventSourcePlatform::fromUrl() : chercher « :// » prendrait
     * « mailto:x@y.ch » pour une adresse sans schéma, et la validerait une fois complétée.
     */
    private static function normalizeUrl(string $url): string
    {
        return preg_match('#^[a-z][a-z0-9+.-]*:(?!\d)#i', $url) === 1 ? $url : 'https://' . $url;
    }

    private static function isValidUrl(string $url): bool
    {
        $scheme = mb_strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, self::SCHEMES, true)) {
            return false;
        }

        // FILTER_VALIDATE_URL ne connaît pas webcal : il juge l'adresse sous son équivalent https
        $asHttp = preg_replace('#^webcals?://#i', 'https://', $url) ?? $url;

        return filter_var($asHttp, FILTER_VALIDATE_URL) !== false;
    }

    /** Le rang saisi, s'il est un entier dans les bornes de la colonne ; null sinon. */
    private static function priority(string $value): ?int
    {
        if (preg_match('/^\d{1,3}$/', $value) !== 1) {
            return null;
        }
        $priority = (int) $value;

        return $priority >= self::PRIORITY_MIN && $priority <= self::PRIORITY_MAX ? $priority : null;
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
