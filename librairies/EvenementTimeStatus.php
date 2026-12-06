<?php

/*
 * @package ladecadanse
 * @copyright  Copyright (c) 2007 - 2025 Michel Gaudry <michel@ladecadanse.ch>
 * @license    AGPL License; see LICENSE file for details.
 */

namespace Ladecadanse;

use Ladecadanse\Utils\DateHelper;

/**
 * Position d'un événement dans le temps par rapport à l'instant du chargement de la page (#51).
 *
 * Un événement ne peut être situé que si ses horaires le permettent, ce qui est loin d'être
 * toujours le cas (cf. #65) : sans horaire de début ni horaire de fin exploitables, la fabrique
 * rend null et la carte n'affiche aucun repère.
 *
 * Faute d'horaire de fin, la durée est estimée selon le genre plutôt qu'abandonnée : la carte le
 * dit alors d'un « ? » (endEstimated), ce qui vaut mieux que ne rien afficher là où l'agenda a
 * justement le plus besoin d'un repère. Cette fin estimée dépassée, l'événement est dit terminé
 * comme s'il s'agissait d'une fin annoncée : une soirée sans horaire de fin, lue à 2h du matin,
 * disait « en cours » indéfiniment.
 */
final class EvenementTimeStatus
{
    /** Pas encore commencé : le libellé est un compte à rebours (« dans 2h30 ») */
    public const string COMING = 'coming';

    /** En cours : le libellé est la part écoulée, arrondie (« 40 % ») */
    public const string RUNNING = 'running';

    /** Fini : le libellé le dit tel quel */
    public const string PAST = 'past';

    /**
     * Au-delà de ce délai, le compte à rebours s'arrondit à l'heure plutôt qu'à dix minutes :
     * savoir qu'un concert est « dans 5h » suffit, « dans 4h50 » ferait croire à une précision
     * que l'horaire annoncé par l'organisateur n'a de toute façon pas.
     */
    private const int COUNTDOWN_HOUR_ROUNDING_FROM_MINUTES = 180;

    /** Pas du compte à rebours en deçà de ce seuil, en minutes. */
    private const int COUNTDOWN_MINUTE_STEP = 10;

    /** Pas de la part écoulée, en points de pourcentage. */
    private const int PROGRESS_STEP = 5;

    /**
     * Genres où l'on ne rejoint pas une séance commencée : la salle est noire, la porte fermée.
     * Passé TOO_LATE_AFTER_START_MINUTES, la carte pâlit.
     */
    private const array GENRES_SEANCE = ['cinéma', 'théâtre'];

    /** Retard au-delà duquel une séance est considérée hors d'atteinte, en minutes. */
    private const int TOO_LATE_AFTER_START_MINUTES = 60;

    /**
     * Durée prêtée à un événement dont l'horaire de fin manque, par genre puis par heure de début :
     * genre => [heure de début à partir de laquelle la durée s'applique => minutes].
     *
     * Médianes des durées saisies en prod (décembre 2026), arrondies ; pour les fêtes et les
     * concerts, mesurées depuis la création de la catégorie « concerts » (2026-09-12), qui les
     * confondait auparavant. L'heure suit la journée d'agenda : un début à 1h compte pour 25h.
     * Les genres absents (expos, genre inconnu) suivent la règle de la soirée, cf. estimatedEnd().
     */
    private const array ESTIMATED_DURATIONS_MINUTES = [
        'fête'     => [0 => 480, 17 => 240, 23 => 360],
        'concerts' => [0 => 120, 19 => 180, 22 => 270],
        'théâtre'  => [0 => 80],
        'cinéma'   => [0 => 135],
        'divers'   => [0 => 135],
        'cours'    => [0 => 135],
    ];

    /** Durée prêtée à un événement dont le début dépasse la journée d'agenda, en minutes. */
    private const int FALLBACK_DURATION_MINUTES = 120;

    /**
     * Durée en deçà de laquelle minuit ne fait pas une fin plausible, en minutes : une soirée qui
     * commence à 23h30 ne s'arrête pas une demi-heure plus tard.
     */
    private const int MIN_DURATION_BEFORE_MIDNIGHT_MINUTES = 120;

    private function __construct(
        public readonly string $state,
        public readonly string $label,
        /** Part écoulée en pourcent : 0 avant le début, [5, 95] en cours, 100 une fois terminé */
        public readonly ?int $percent = null,
        /** Durée de l'événement en minutes, fin estimée comprise ; null faute d'horaire de début */
        public readonly ?int $durationMinutes = null,
        /** Fin de l'événement (ISO datetime), réelle ou estimée ; null faute d'horaire de début */
        public readonly ?string $end = null,
        /** Faute d'horaire de fin, durée et part écoulée reposent sur une fin estimée */
        public readonly bool $endEstimated = false,
        /** Séance de ciné ou de théâtre commencée depuis trop longtemps pour qu'on l'y rejoigne */
        public readonly bool $tooLate = false,
        /**
         * Minutes restantes avant le début, non arrondies ; null dès que l'événement a commencé.
         *
         * Le libellé, lui, est arrondi : c'est cette valeur brute que l'affichage interroge pour
         * décider ce qu'il montre — la barre au-delà d'un certain horizon, l'urgence du compte à
         * rebours —, sans avoir à défaire l'arrondi.
         */
        public readonly ?int $minutesUntilStart = null,
        /**
         * Temps restant avant la fin d'un événement en cours, arrondi comme le compte à rebours
         * mais sans préfixe : « 1h30 », « 40min » ; null hors de l'état en cours.
         */
        public readonly ?string $remainingLabel = null,
    ) {
    }

    /**
     * @param array<string, mixed> $tab_even ligne d'événement préfixée e_, telle que la lisent les listes
     * @param string|null $now ISO datetime, injectable pour les tests ; défaut : maintenant
     */
    public static function fromEvent(array $tab_even, ?string $now = null): ?self
    {
        // annulé, l'événement n'a ni compte à rebours ni progression
        if (($tab_even['e_statut'] ?? null) === 'annule')
        {
            return null;
        }

        return self::fromHoraires(
            (string) ($tab_even['e_dateEvenement'] ?? ''),
            isset($tab_even['e_horaire_debut']) ? (string) $tab_even['e_horaire_debut'] : null,
            isset($tab_even['e_horaire_fin']) ? (string) $tab_even['e_horaire_fin'] : null,
            $now,
            isset($tab_even['e_genre']) ? (string) $tab_even['e_genre'] : null
        );
    }

    /**
     * @param string $dateEvenement ISO date (YYYY-MM-DD)
     * @param string|null $horaireDebut ISO datetime, ou null/sentinelle si non renseigné
     * @param string|null $horaireFin ISO datetime, ou null/sentinelle si non renseigné
     * @param string|null $now ISO datetime, injectable pour les tests ; défaut : maintenant
     * @param string|null $genre clé d'EventCategory::ALL, qui décide du sort des séances
     */
    public static function fromHoraires(
        string $dateEvenement,
        ?string $horaireDebut,
        ?string $horaireFin,
        ?string $now = null,
        ?string $genre = null
    ): ?self {
        if ($dateEvenement === '')
        {
            return null;
        }

        $debut = DateHelper::horaireInstant($dateEvenement, $horaireDebut);
        $fin = DateHelper::horaireInstant($dateEvenement, $horaireFin);
        $now ??= date('Y-m-d H:i:s');

        // horaires incohérents : une fin avant le début ne dit rien de la temporalité
        if ($debut !== null && $fin !== null && $fin <= $debut)
        {
            $fin = null;
        }

        // sans horaire de début, seule une fin annoncée et dépassée apprend quelque chose
        if ($debut === null)
        {
            return $fin !== null && $now > $fin ? new self(self::PAST, 'terminé', 100) : null;
        }

        $endEstimated = $fin === null;
        $fin ??= self::estimatedEnd($dateEvenement, $debut, $genre);
        $durationMinutes = intdiv(self::timestamp($fin) - self::timestamp($debut), 60);

        if ($now > $fin)
        {
            return new self(self::PAST, 'terminé', 100, $durationMinutes, $fin, $endEstimated);
        }

        if ($now < $debut)
        {
            $minutesUntilStart = (int) ceil((self::timestamp($debut) - self::timestamp($now)) / 60);

            return new self(
                self::COMING,
                self::countdownLabel($minutesUntilStart),
                0,
                $durationMinutes,
                $fin,
                $endEstimated,
                minutesUntilStart: $minutesUntilStart
            );
        }

        $percent = self::progressPercent($debut, $fin, $now);

        return new self(
            self::RUNNING,
            $percent . ' %',
            $percent,
            $durationMinutes,
            $fin,
            $endEstimated,
            self::isTooLateToJoin($debut, $now, $genre),
            remainingLabel: self::durationLabel((int) ceil((self::timestamp($fin) - self::timestamp($now)) / 60))
        );
    }

    /**
     * Temps restant avant le début, du plus fin au plus grossier : « dans 40min », « dans 2h30 »,
     * « dans 5h », « dans 3j ».
     *
     * Le pas est de dix minutes, puis d'une heure au-delà de trois heures. Le plancher de dix
     * minutes évite un « dans 0min » qui se lirait comme « c'est commencé » : quand la dernière
     * demi-dizaine de minutes s'égrène, l'horaire affiché juste au-dessus reste la référence.
     *
     * @param int $minutes minutes restantes avant le début, non arrondies
     */
    private static function countdownLabel(int $minutes): string
    {
        return 'dans ' . self::durationLabel($minutes);
    }

    /**
     * Une durée selon les pas du compte à rebours, sans préfixe : « 40min », « 2h30 », « 5h », « 3j ».
     *
     * Sert aussi au temps restant d'un événement en cours, que le même arrondi rend lisible d'un
     * coup d'œil.
     *
     * @param int $minutes durée en minutes, non arrondie
     */
    private static function durationLabel(int $minutes): string
    {
        if ($minutes > self::COUNTDOWN_HOUR_ROUNDING_FROM_MINUTES)
        {
            $heures = (int) round($minutes / 60);

            return $heures >= 24
                ? intdiv($heures, 24) . 'j'
                : $heures . 'h';
        }

        $minutes = max(
            self::COUNTDOWN_MINUTE_STEP,
            (int) round($minutes / self::COUNTDOWN_MINUTE_STEP) * self::COUNTDOWN_MINUTE_STEP
        );

        if ($minutes >= 60)
        {
            $reste = $minutes % 60;
            return intdiv($minutes, 60) . 'h' . ($reste > 0 ? sprintf('%02d', $reste) : '');
        }

        return $minutes . 'min';
    }

    /**
     * Part écoulée de l'événement, arrondie à 5 %.
     *
     * Bornée à [5 %, 95 %] : « 0 % » et « 100 % » se liraient comme « pas commencé » et
     * « terminé », alors que l'événement est justement en cours.
     */
    private static function progressPercent(string $debut, string $fin, string $now): int
    {
        $ecoule = self::timestamp($now) - self::timestamp($debut);
        $duree = self::timestamp($fin) - self::timestamp($debut);

        $pas = self::PROGRESS_STEP;

        return min(100 - $pas, max($pas, (int) round($ecoule / $duree * 100 / $pas) * $pas));
    }

    /**
     * Trop tard pour rejoindre une séance de ciné ou de théâtre ?
     *
     * Une soirée se rejoint à toute heure, une projection non : passée la première heure,
     * l'événement n'est plus une sortie possible mais une information d'archive.
     */
    private static function isTooLateToJoin(string $debut, string $now, ?string $genre): bool
    {
        if (!in_array($genre, self::GENRES_SEANCE, true))
        {
            return false;
        }

        return self::timestamp($now) > self::timestamp($debut) + self::TOO_LATE_AFTER_START_MINUTES * 60;
    }

    /**
     * La fin prêtée à un événement dont l'horaire de fin manque (#65).
     *
     * Un genre mesuré reçoit sa durée habituelle à cette heure (ESTIMATED_DURATIONS_MINUTES),
     * sans dépasser la fin de la journée d'agenda, 06:00. Les autres — expos, genre inconnu —
     * courent jusqu'au minuit qui clôt la soirée ; commencés tard (23:30) ou après ce minuit
     * (00:30, rattaché à la veille), ils n'ont plus devant eux le temps d'une soirée et courent
     * jusqu'à 06:00. Un début postérieur à 06:00 est un horaire aberrant ; il reçoit
     * FALLBACK_DURATION_MINUTES, ce qui garantit au moins une fin après le début.
     *
     * @return string ISO datetime, toujours postérieur à $debut
     */
    private static function estimatedEnd(string $dateEvenement, string $debut, ?string $genre): string
    {
        $jour = mb_substr($dateEvenement, 0, 10);
        $lendemain = DateHelper::isoToNextDay($jour);
        $finDeJournee = $lendemain . ' ' . DateHelper::AGENDA_DAY_END_TIME;

        if ($finDeJournee <= $debut)
        {
            return self::addMinutes($debut, self::FALLBACK_DURATION_MINUTES);
        }

        if ($genre !== null && isset(self::ESTIMATED_DURATIONS_MINUTES[$genre]))
        {
            $heure = (int) mb_substr($debut, 11, 2) + (mb_substr($debut, 0, 10) > $jour ? 24 : 0);
            $minutes = 0;
            foreach (self::ESTIMATED_DURATIONS_MINUTES[$genre] as $aPartirDe => $duree)
            {
                if ($heure >= $aPartirDe)
                {
                    $minutes = $duree;
                }
            }

            return min(self::addMinutes($debut, $minutes), $finDeJournee);
        }

        $minuit = $lendemain . ' 00:00:00';
        if ($minuit >= self::addMinutes($debut, self::MIN_DURATION_BEFORE_MIDNIGHT_MINUTES))
        {
            return $minuit;
        }

        return $finDeJournee;
    }

    private static function addMinutes(string $isoDatetime, int $minutes): string
    {
        return (new \DateTimeImmutable($isoDatetime))->modify('+' . $minutes . ' minutes')->format('Y-m-d H:i:s');
    }

    private static function timestamp(string $isoDatetime): int
    {
        return (new \DateTimeImmutable($isoDatetime))->getTimestamp();
    }
}
