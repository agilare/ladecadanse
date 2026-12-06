<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Ladecadanse\EvenementTimeStatus;

/**
 * Couvre la temporalité d'un événement par rapport à l'instant du chargement (#51).
 *
 * L'instant de référence est injecté : sans cela ces cas ne seraient testables qu'en journée.
 */
final class EvenementTimeStatusTest extends Unit
{
    public function testAvantLeDebutCompteARebours(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:30:00', null, '2026-04-28 19:00:00');

        $this->assertNotNull($status);
        $this->assertSame(EvenementTimeStatus::COMING, $status->state);
        $this->assertSame('dans 2h30', $status->label);
    }

    public function testCompteAReboursSansMinutesResteEnHeures(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:30:00', null, '2026-04-28 19:30:00');

        $this->assertSame('dans 2h', $status?->label);
    }

    public function testCompteAReboursSousUneHeureEstEnMinutes(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:30:00', null, '2026-04-28 21:00:00');

        $this->assertSame('dans 30min', $status?->label);
    }

    /** Le pas est de dix minutes, à l'arrondi le plus proche : 44 minutes se disent « 40min ». */
    public function testCompteAReboursArrondiADixMinutes(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 20:16:00');
        $this->assertSame('dans 40min', $status?->label);

        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 20:14:00');
        $this->assertSame('dans 50min', $status?->label);
    }

    /** Le plancher de dix minutes : la dernière poignée de minutes n'affiche pas « dans 0min ». */
    public function testCompteAReboursNeDescendPasSousDixMinutes(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:30:00', null, '2026-04-28 21:29:01');

        $this->assertSame('dans 10min', $status?->label);
    }

    /** Trois heures pile relèvent encore du pas de dix minutes. */
    public function testCompteAReboursDeTroisHeuresResteAuPasDeDixMinutes(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 18:00:00');
        $this->assertSame('dans 3h', $status?->label);

        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 18:20:00');
        $this->assertSame('dans 2h40', $status?->label);
    }

    /** Au-delà de trois heures, le pas passe à l'heure : plus de minutes affichées. */
    public function testCompteAReboursAuDelaDeTroisHeuresEstEnHeuresEntieres(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 16:50:00');
        $this->assertSame('dans 4h', $status?->label);

        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 17:47:00');
        $this->assertSame('dans 3h', $status?->label);
    }

    public function testCompteAReboursAuDelaDeVingtQuatreHeuresEstEnJours(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-05-01', '2026-05-01 20:00:00', null, '2026-04-28 18:00:00');

        $this->assertSame('dans 3j', $status?->label);
    }

    /** Un événement qui se termine après minuit reste rattaché à la journée d'agenda de la veille. */
    public function testPendantLevenementDonneLaPartEcoulee(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-28 22:24:00');

        $this->assertNotNull($status);
        $this->assertSame(EvenementTimeStatus::RUNNING, $status->state);
        $this->assertSame('35 %', $status->label);
        $this->assertSame(35, $status->percent);
        $this->assertSame(240, $status->durationMinutes);
        $this->assertFalse($status->endEstimated);
        // 2h36 avant la fin, au pas de dix minutes
        $this->assertSame('2h40', $status->remainingLabel);
    }

    /** Le temps restant suit les pas du compte à rebours, plancher de dix minutes compris. */
    public function testTempsRestantArrondiCommeLeCompteARebours(): void
    {
        $presqueFini = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 22:57:00');
        $this->assertSame('10min', $presqueFini?->remainingLabel);

        $longue = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 05:00:00', '2026-04-28 21:30:00');
        $this->assertSame('8h', $longue?->remainingLabel);

        $aVenir = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 20:00:00');
        $this->assertNull($aVenir?->remainingLabel);
    }

    /** Le pas est de 5 % : 12,5 % de la soirée écoulés se disent « 15 % », et non « 10 % ». */
    public function testPartEcouleeArrondieACinqPourCent(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-28 21:30:00');

        $this->assertSame(15, $status?->percent);
    }

    public function testPartEcouleeBorneeACinqPourCent(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-28 21:05:00');

        $this->assertSame('5 %', $status?->label);
    }

    public function testPartEcouleeBorneeAQuatreVingtQuinzePourCent(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-29 00:55:00');

        $this->assertSame('95 %', $status?->label);
    }

    public function testApresLaFinEstTermine(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-29 01:30:00');

        $this->assertNotNull($status);
        $this->assertSame(EvenementTimeStatus::PAST, $status->state);
        $this->assertSame('terminé', $status->label);
    }

    /** Rare mais possible : seule la fin est renseignée, ce qui suffit à savoir que c'est fini. */
    public function testTermineSeDeduitDeLaSeuleFin(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-29 06:00:01', '2026-04-28 23:00:00', '2026-04-29 00:00:00');

        $this->assertSame(EvenementTimeStatus::PAST, $status?->state);
    }

    /**
     * Commencé, fin inconnue (cf. #65) : la progression est estimée jusqu'à minuit et signalée
     * comme telle, plutôt que passée sous silence.
     */
    public function testCommenceSansHoraireDeFinEstEstimeJusquaMinuit(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 06:00:01', '2026-04-28 22:00:00');

        $this->assertNotNull($status);
        $this->assertSame(EvenementTimeStatus::RUNNING, $status->state);
        $this->assertTrue($status->endEstimated);
        $this->assertSame('2026-04-29 00:00:00', $status->end);
        $this->assertSame(180, $status->durationMinutes);
        // une heure écoulée sur les trois qui séparent le début de minuit
        $this->assertSame(35, $status->percent);
    }

    /** Un concert du soir sans horaire de fin dure trois heures, pas jusqu'à minuit. */
    public function testConcertDuSoirSansHoraireDeFinDureTroisHeures(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 20:00:00', null, '2026-04-28 19:00:00', 'concerts');

        $this->assertSame('2026-04-28 23:00:00', $status?->end);
        $this->assertSame(180, $status->durationMinutes);
    }

    /** Une séance de ciné sans horaire de fin reçoit la durée médiane d'une séance. */
    public function testSeanceSansHoraireDeFinRecoitLaDureeDeSonGenre(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 21:30:00', 'cinéma');

        $this->assertSame(EvenementTimeStatus::RUNNING, $status?->state);
        $this->assertTrue($status->endEstimated);
        $this->assertSame('2026-04-28 23:15:00', $status->end);
        $this->assertSame(135, $status->durationMinutes);
        $this->assertSame(20, $status->percent);
    }

    /**
     * La durée d'une fête dépend de l'heure où elle commence : longue en journée, quatre heures
     * en soirée, six heures passé 23h.
     *
     * @dataProvider provideFetesSansHoraireDeFin
     */
    public function testFeteSansHoraireDeFinDureSelonSonHeureDeDebut(string $debut, string $finAttendue): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', $debut, null, '2026-04-28 08:00:00', 'fête');

        $this->assertSame($finAttendue, $status?->end);
    }

    /** @return array<string, array{string, string}> */
    public static function provideFetesSansHoraireDeFin(): array
    {
        return [
            'journée' => ['2026-04-28 10:00:00', '2026-04-28 18:00:00'],
            'début de soirée' => ['2026-04-28 18:00:00', '2026-04-28 22:00:00'],
            'soirée, dernière heure' => ['2026-04-28 22:00:00', '2026-04-29 02:00:00'],
            'nuit' => ['2026-04-28 23:00:00', '2026-04-29 05:00:00'],
        ];
    }

    /** Un concert tardif reçoit sa durée, mais jamais au-delà de la fin de la journée d'agenda. */
    public function testDureeEstimeeBorneeALaFinDeLaJourneeDagenda(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-29 03:00:00', null, '2026-04-28 20:00:00', 'concerts');

        $this->assertSame('2026-04-29 06:00:00', $status?->end);
        $this->assertSame(180, $status->durationMinutes);
    }

    /** Une expo n'a pas de durée mesurée : elle garde la règle de la soirée. */
    public function testExpoSansHoraireDeFinCourtJusquaMinuit(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 18:00:00', null, '2026-04-28 17:00:00', 'expos');

        $this->assertSame('2026-04-29 00:00:00', $status?->end);
    }

    /**
     * Commencé après minuit, un événement n'a plus de minuit devant lui : il court jusqu'à la fin
     * de la journée d'agenda, et non jusqu'au minuit suivant.
     */
    public function testCommenceApresMinuitSansHoraireDeFinCourtJusquaSixHeures(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-29 01:00:00', null, '2026-04-29 02:00:00', 'fête');

        $this->assertSame('2026-04-29 06:00:00', $status?->end);
        $this->assertSame(300, $status->durationMinutes);
        $this->assertSame(20, $status->percent);
    }

    /** Commencée à 23h30, une soirée sans horaire de fin ne finit pas à minuit mais à 6h. */
    public function testCommenceTardSansHoraireDeFinCourtJusquaSixHeures(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 23:30:00', null, '2026-04-29 02:00:00');

        $this->assertSame(EvenementTimeStatus::RUNNING, $status?->state);
        $this->assertTrue($status->endEstimated);
        $this->assertSame('2026-04-29 06:00:00', $status->end);
    }

    /** Un début aberrant, postérieur à la journée d'agenda, garde une fin après son début. */
    public function testDebutApresLaJourneeDagendaGardeUneDureePositive(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-29 14:00:00', null, '2026-04-28 20:00:00', 'fête');

        $this->assertSame(EvenementTimeStatus::COMING, $status?->state);
        $this->assertSame(120, $status->durationMinutes);
    }

    /** Avant le début, la barre est vide et sa longueur dit déjà la durée. */
    public function testAvantLeDebutLaBarreEstVideEtPorteLaDuree(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:30:00', '2026-04-28 23:30:00', '2026-04-28 19:00:00');

        $this->assertSame(EvenementTimeStatus::COMING, $status?->state);
        $this->assertSame(0, $status->percent);
        $this->assertSame(120, $status->durationMinutes);
        $this->assertFalse($status->endEstimated);
    }

    /**
     * Le temps restant voyage non arrondi à côté du libellé, qui l'est : c'est lui que l'affichage
     * interroge pour décider s'il montre un repère, et s'il presse.
     */
    public function testAvantLeDebutLeTempsRestantEstPorteSansArrondi(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 20:33:00');

        $this->assertSame('dans 30min', $status?->label);
        $this->assertSame(27, $status->minutesUntilStart);
    }

    public function testUneFoisCommenceLeTempsRestantNaPlusDeSens(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 21:30:00');

        $this->assertSame(EvenementTimeStatus::RUNNING, $status?->state);
        $this->assertNull($status->minutesUntilStart);
    }

    public function testAvantLeDebutSansHoraireDeFinLaDureeEstEstimee(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 20:00:00', null, '2026-04-28 19:00:00', 'théâtre');

        $this->assertSame(EvenementTimeStatus::COMING, $status?->state);
        $this->assertTrue($status->endEstimated);
        $this->assertSame(80, $status->durationMinutes);
    }

    /** Minuit passé, la fin restant inconnue, la barre plafonne sans jamais dire « terminé ». */
    /**
     * Une fin estimée dépassée dit « terminé » au même titre qu'une fin annoncée : sans cela, une
     * soirée sans horaire de fin, lue à 3h du matin, restait « en cours » indéfiniment.
     */
    public function testEstimationDepasseeDitTermine(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-29 03:00:00');

        $this->assertSame(EvenementTimeStatus::PAST, $status?->state);
        $this->assertSame(100, $status->percent);
        $this->assertTrue($status->endEstimated);
        $this->assertSame('2026-04-29 00:00:00', $status->end);
    }

    public function testSansHoraireDeDebutRienNestSituable(): void
    {
        $this->assertNull(EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-29 06:00:01', '2026-04-29 06:00:01', '2026-04-28 22:00:00'));
        $this->assertNull(EvenementTimeStatus::fromHoraires('2026-04-28', '0000-00-00 00:00:00', '0000-00-00 00:00:00', '2026-04-28 22:00:00'));
        $this->assertNull(EvenementTimeStatus::fromHoraires('2026-04-28', null, null, '2026-04-28 22:00:00'));
    }

    /** Une fin antérieure au début est une donnée cassée : elle ne doit pas rendre l'événement passé. */
    public function testFinAnterieureAuDebutEstIgnoree(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 20:00:00', '2026-04-28 22:00:00');

        $this->assertSame(EvenementTimeStatus::RUNNING, $status?->state);
        $this->assertTrue($status->endEstimated);
    }

    /** Une date d'horaire aberrante est ramenée au jour de l'événement, pas prise au mot. */
    public function testDateDhoraireAberranteNeRendPasLevenementPasse(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2019-01-01 20:00:00', null, '2026-04-28 18:00:00');

        $this->assertSame(EvenementTimeStatus::COMING, $status?->state);
        $this->assertSame('dans 2h', $status->label);
    }

    /** Une séance de ciné commencée depuis plus d'une heure ne se rattrape plus. */
    public function testSeanceCommenceeDepuisPlusDuneHeureEstTropTard(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 22:01:00', 'cinéma');

        $this->assertSame(EvenementTimeStatus::RUNNING, $status?->state);
        $this->assertTrue($status->tooLate);
    }

    /** Trois quarts d'heure de retard, qui suffisaient avant, ne suffisent plus. */
    public function testSeanceCommenceeDepuisMoinsDuneHeureResteAtteignable(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 21:45:00', 'théâtre');

        $this->assertFalse($status?->tooLate);
    }

    /** La durée prêtée à une séance écoulée, elle est terminée comme une autre. */
    public function testSeanceAuDelaDeSonEstimationEstTerminee(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 22:30:00', 'théâtre');

        $this->assertSame(EvenementTimeStatus::PAST, $status?->state);
        $this->assertSame(80, $status->durationMinutes);
    }

    /** Une soirée se rejoint à toute heure : le retard ne la met pas hors d'atteinte. */
    public function testUneFeteCommenceeResteAtteignable(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 04:00:00', '2026-04-29 01:00:00', 'fête');

        $this->assertFalse($status?->tooLate);
    }

    /** Sans genre connu, on ne présume pas d'une séance : l'événement reste atteignable. */
    public function testSansGenreLevenementResteAtteignable(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 22:00:00');

        $this->assertFalse($status?->tooLate);
    }

    /** Un ciné terminé est terminé : « trop tard » ne concerne que les séances en cours. */
    public function testUneSeanceTermineeNestPasMarqueeTropTard(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 23:30:00', 'cinéma');

        $this->assertSame(EvenementTimeStatus::PAST, $status?->state);
        $this->assertFalse($status->tooLate);
    }

    public function testFromEventLitLaLigneDevenement(): void
    {
        $tab_even = [
            'e_dateEvenement' => '2026-04-28',
            'e_horaire_debut' => '2026-04-28 21:00:00',
            'e_horaire_fin' => '2026-04-29 01:00:00',
            'e_genre' => 'cinéma',
        ];

        $status = EvenementTimeStatus::fromEvent($tab_even, '2026-04-28 23:00:00');

        $this->assertSame(EvenementTimeStatus::RUNNING, $status?->state);
        $this->assertSame('50 %', $status->label);
        $this->assertTrue($status->tooLate);
    }

    public function testUnEvenementAnnuleNestPasSitue(): void
    {
        $tab_even = [
            'e_dateEvenement' => '2026-04-28',
            'e_horaire_debut' => '2026-04-28 21:00:00',
            'e_horaire_fin' => '2026-04-29 01:00:00',
            'e_statut' => 'annule',
        ];

        $this->assertNull(EvenementTimeStatus::fromEvent($tab_even, '2026-04-28 23:00:00'));
    }
}
