<?php

namespace Ladecadanse;

use DateTimeImmutable;
use Ladecadanse\Utils\DateHelper;
use Ladecadanse\Utils\DbConnectorPdo;

/**
 * Copie d'un événement vers d'autres dates (pages/event/copy.php).
 *
 * Chaque copie est un événement indépendant, dérivé de l'événement d'origine et jamais
 * d'une autre copie. Une date où le même événement se trouve déjà est sautée : sans recours
 * si c'est l'événement d'origine ou un autre à la même heure, avec confirmation possible
 * s'il est à une autre heure (plusieurs événements du même titre le même jour sont
 * légitimes).
 *
 * Les méthodes statiques ne touchent ni à la base ni à la requête HTTP : ce sont elles que
 * couvre tests/Unit/EventCopyTest.php.
 */
final class EventCopy
{
    /** Plafond de dates traitées par soumission, afin de ménager les ressources du système */
    public const MAX_DATES = 100;

    /** La date est celle de l'événement d'origine */
    public const SKIP_SOURCE = 'source';
    /** Un autre événement similaire commence à la même heure que la copie */
    public const SKIP_SAME_TIME = 'same_time';
    /** Un événement similaire existe à une autre heure : l'utilisateur peut confirmer */
    public const SKIP_OTHER_TIME = 'other_time';

    /**
     * Colonnes reprises telles quelles de l'événement d'origine. `flyer` et `image` n'y sont
     * pas : leur nom encode l'identifiant de la copie, connu seulement après l'INSERT.
     */
    private const COPIED_COLUMNS = [
        'idLieu', 'idSalle', 'genre', 'titre', 'nomLieu', 'adresse', 'quartier', 'localite_id',
        'region', 'urlLieu', 'description', 'ref', 'prix', 'horaire_complement', 'prelocations',
    ];

    private DbConnectorPdo $pdo;

    public function __construct(?DbConnectorPdo $pdo = null)
    {
        // Le connecteur est un singleton, qu'un défaut de paramètre ne sait pas appeler
        $this->pdo = $pdo ?? DbConnectorPdo::getInstance();
    }

    /**
     * Date saisie au format de l'application, jj.mm.aaaa, zéros initiaux facultatifs.
     *
     * @return DateTimeImmutable|null null si la saisie n'est pas une date ou si la date
     *     n'existe pas (31.02)
     */
    public static function parseAppDate(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!j.n.Y', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)))
        {
            return null;
        }

        return $date;
    }

    /**
     * Dates de destination d'une plage saisie dans le formulaire.
     *
     * En jours calendaires : aucune arithmétique en secondes, donc rien à rattraper au
     * changement d'heure.
     *
     * @param string $to vide : collage vers le seul jour $from
     * @param string $today date ISO du jour, injectée pour les tests
     * @return array{dates: list<string>, error: string} dates ISO dans l'ordre ; `error` vide
     *     si la plage est valide, sinon le message à afficher (et aucune date)
     */
    public static function datesFromRange(string $from, string $to, string $today): array
    {
        $dateFrom = self::parseAppDate($from);
        if ($dateFrom === null)
        {
            return ['dates' => [], 'error' => "Cette date n'existe pas"];
        }

        $dateTo = $to === '' ? $dateFrom : self::parseAppDate($to);
        if ($dateTo === null)
        {
            return ['dates' => [], 'error' => "La date de fin n'existe pas"];
        }

        if ($dateFrom->format('Y-m-d') < $today)
        {
            return ['dates' => [], 'error' => "L'événement doit être dans le futur"];
        }

        if ($dateFrom > $dateTo)
        {
            return ['dates' => [], 'error' => "La première date doit être avant la deuxième"];
        }

        $dates = [];
        // une de plus que le plafond suffit à capDates() pour savoir qu'il est dépassé ;
        // une plage de plusieurs siècles ne se déroule donc pas en entier
        for ($day = $dateFrom; $day <= $dateTo && count($dates) <= self::MAX_DATES; $day = $day->modify('+1 day'))
        {
            $dates[] = $day->format('Y-m-d');
        }

        return ['dates' => $dates, 'error' => ''];
    }

    /**
     * Dates de destination reçues en liste, lors de la confirmation des dates sautées.
     *
     * La liste vient d'un champ caché, donc du client : chaque date est revalidée, les dates
     * passées, mal formées ou répétées sont écartées.
     *
     * @param mixed $posted valeur de $_POST['dates']
     * @param string $today date ISO du jour
     * @return list<string> dates ISO, triées
     */
    public static function datesFromList(mixed $posted, string $today): array
    {
        if (!is_array($posted))
        {
            return [];
        }

        $dates = [];
        foreach ($posted as $value)
        {
            if (!is_string($value))
            {
                continue;
            }

            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            // l'aller-retour écarte « 2028-02-31 », que createFromFormat() reporte en mars
            if ($date === false || $date->format('Y-m-d') !== $value || $value < $today)
            {
                continue;
            }

            $dates[$value] = $value;
        }

        $dates = array_values($dates);
        sort($dates);

        return $dates;
    }

    /**
     * Applique le plafond de dates par soumission.
     *
     * @param list<string> $dates
     * @return array{0: list<string>, 1: bool} les dates retenues, et si des dates ont été écartées
     */
    public static function capDates(array $dates): array
    {
        if (count($dates) <= self::MAX_DATES)
        {
            return [$dates, false];
        }

        return [array_slice($dates, 0, self::MAX_DATES), true];
    }

    /**
     * Horaire de l'événement d'origine transposé à la date d'une copie : même heure, au
     * lendemain si l'original débordait après minuit ; la sentinelle « sans horaire » suit
     * la date.
     *
     * @param string $schedule `horaire_debut` ou `horaire_fin` de l'événement d'origine
     * @param string $sourceDate date ISO de l'événement d'origine
     * @param string $targetDate date ISO de la copie
     */
    public static function shiftSchedule(string $schedule, string $sourceDate, string $targetDate): string
    {
        $time = mb_substr($schedule, 11);
        if ($time === "06:00:01" || $schedule === "0000-00-00 00:00:00")
        {
            return Evenement::horaireAbsentDatetime($targetDate);
        }

        $day = mb_substr($schedule, 0, 10) > $sourceDate ? DateHelper::isoToNextDay($targetDate) : $targetDate;

        return $day . " " . $time;
    }

    /**
     * La copie doit-elle être sautée à une date, au vu des événements similaires qui s'y
     * trouvent déjà ?
     *
     * @param list<array<string, mixed>> $similarEvents événements similaires à cette date,
     *     tels que rendus par Evenement::findSimilarEvenementsOnDates()
     * @param string $copyStart `horaire_debut` qu'aurait la copie
     * @param bool $isConfirming l'utilisateur a demandé d'ajouter quand même les dates où
     *     l'événement existe à une autre heure
     * @return array{reason: self::SKIP_*, event: array<string, mixed>}|null null : la copie
     *     peut être créée ; sinon la raison et l'événement déjà présent
     */
    public static function findSkip(array $similarEvents, int $sourceId, string $copyStart, bool $isConfirming): ?array
    {
        $sameTime = null;
        foreach ($similarEvents as $similarEvent)
        {
            if ((int) $similarEvent['idEvenement'] === $sourceId)
            {
                return ['reason' => self::SKIP_SOURCE, 'event' => $similarEvent];
            }

            if ((string) $similarEvent['horaire_debut'] === $copyStart)
            {
                $sameTime ??= $similarEvent;
            }
        }

        if ($sameTime !== null)
        {
            return ['reason' => self::SKIP_SAME_TIME, 'event' => $sameTime];
        }

        if ($similarEvents !== [] && !$isConfirming)
        {
            return ['reason' => self::SKIP_OTHER_TIME, 'event' => $similarEvents[0]];
        }

        return null;
    }

    /**
     * Copie l'événement vers chaque date, sauf là où il se trouve déjà.
     *
     * Les écritures d'une soumission forment une transaction : une erreur en cours de route
     * n'en laisse aucune. Les fichiers ne sont copiés qu'une fois la transaction validée.
     *
     * @param list<string> $targetDates dates ISO, déjà validées et plafonnées
     * @return list<array{date: string, created: bool, event_id: int, skip_reason: string, horaire_debut: string, horaire_fin: string, existing_debut: string, existing_fin: string}>
     *     une ligne par date. `event_id` : la copie créée, ou l'événement déjà présent ;
     *     `horaire_*` : l'horaire de la copie ; `existing_*` : celui de l'événement déjà
     *     présent, pour une date sautée
     * @throws \RuntimeException si l'événement d'origine n'existe pas
     * @throws \PDOException si une écriture échoue ; rien n'est alors enregistré
     */
    public function copy(int $sourceId, int $personId, array $targetDates, bool $isConfirming): array
    {
        $pdo = $this->pdo->getPDO();

        $stmt = $pdo->prepare("SELECT " . implode(', ', self::COPIED_COLUMNS) . ", dateEvenement, horaire_debut, horaire_fin, flyer, image FROM evenement WHERE idEvenement = :id");
        $stmt->execute([':id' => $sourceId]);
        $source = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($source === false)
        {
            throw new \RuntimeException("Event $sourceId not found");
        }

        $sourceDate = (string) $source['dateEvenement'];
        $sourceFlyer = (string) ($source['flyer'] ?? '');
        $sourceImage = (string) ($source['image'] ?? '');

        // une requête pour toutes les dates
        $similarByDate = Evenement::findSimilarEvenementsOnDates((string) $source['titre'], (int) $source['idLieu'], (string) $source['nomLieu'], $targetDates);

        $insertColumns = [...self::COPIED_COLUMNS, 'idPersonne', 'dateEvenement', 'horaire_debut', 'horaire_fin', 'flyer', 'image', 'dateAjout', 'date_derniere_modif'];
        $insert = $pdo->prepare("INSERT INTO evenement (" . implode(', ', $insertColumns) . ") VALUES (:" . implode(', :', $insertColumns) . ")");
        $rename = $pdo->prepare("UPDATE evenement SET flyer = :flyer, image = :image WHERE idEvenement = :id");
        $copyOrganisers = $pdo->prepare("INSERT INTO evenement_organisateur (idEvenement, idOrganisateur) SELECT :copyId, idOrganisateur FROM evenement_organisateur WHERE idEvenement = :sourceId");

        $rows = [];
        /** @var list<array{0: string, 1: string}> $filesToCopy fichier d'origine, fichier de la copie */
        $filesToCopy = [];

        $pdo->beginTransaction();
        try
        {
            foreach ($targetDates as $targetDate)
            {
                $start = self::shiftSchedule((string) $source['horaire_debut'], $sourceDate, $targetDate);
                $end = self::shiftSchedule((string) $source['horaire_fin'], $sourceDate, $targetDate);
                $row = ['date' => $targetDate, 'created' => false, 'event_id' => 0, 'skip_reason' => '', 'horaire_debut' => $start, 'horaire_fin' => $end, 'existing_debut' => '', 'existing_fin' => ''];

                $skip = self::findSkip($similarByDate[$targetDate] ?? [], $sourceId, $start, $isConfirming);
                if ($skip !== null)
                {
                    $row['skip_reason'] = $skip['reason'];
                    $row['event_id'] = (int) $skip['event']['idEvenement'];
                    $row['existing_debut'] = (string) $skip['event']['horaire_debut'];
                    $row['existing_fin'] = (string) $skip['event']['horaire_fin'];
                    $rows[] = $row;
                    continue;
                }

                $now = date('Y-m-d H:i:s');
                $values = [
                    ':idPersonne' => $personId,
                    ':dateEvenement' => $targetDate,
                    ':horaire_debut' => $start,
                    ':horaire_fin' => $end,
                    ':flyer' => '',
                    ':image' => '',
                    ':dateAjout' => $now,
                    ':date_derniere_modif' => $now,
                ];
                foreach (self::COPIED_COLUMNS as $column)
                {
                    $values[':' . $column] = $source[$column];
                }
                $insert->execute($values);
                $copyId = (int) $pdo->lastInsertId();

                /*
                 * Le nom des fichiers encode l'identifiant de la copie, que seul
                 * l'AUTO_INCREMENT attribue : les colonnes partent vides et sont complétées
                 * ici. Un « MAX(idEvenement) + 1 » lu avant l'INSERT donnait un nom décalé dès
                 * qu'un événement avait été supprimé.
                 */
                $copyFlyer = $sourceFlyer !== '' ? $copyId . '_' . $targetDate . (string) mb_strrchr($sourceFlyer, '.') : '';
                $copyImage = $sourceImage !== '' ? $copyId . '_' . $targetDate . '_img' . (string) mb_strrchr($sourceImage, '.') : '';
                if ($copyFlyer !== '' || $copyImage !== '')
                {
                    $rename->execute([':flyer' => $copyFlyer, ':image' => $copyImage, ':id' => $copyId]);
                }
                if ($copyFlyer !== '')
                {
                    $filesToCopy[] = [$sourceFlyer, $copyFlyer];
                }
                if ($copyImage !== '')
                {
                    $filesToCopy[] = [$sourceImage, $copyImage];
                }

                $copyOrganisers->execute([':copyId' => $copyId, ':sourceId' => $sourceId]);

                $row['created'] = true;
                $row['event_id'] = $copyId;
                $rows[] = $row;
            }

            $pdo->commit();
        }
        catch (\Throwable $e)
        {
            $pdo->rollBack();
            throw $e;
        }

        foreach ($filesToCopy as [$sourceFile, $copyFile])
        {
            Evenement::safeCopyWithMiniature($sourceFile, $copyFile);
        }

        return $rows;
    }
}
