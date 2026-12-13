<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Ladecadanse\EventCopy;

/**
 * Couvre la partie de la copie d'un événement qui ne touche pas à la base : dates de
 * destination, transposition de l'horaire, décision de sauter une date (#48, #311).
 *
 * La date du jour est injectée : sans cela ces cas se périmeraient.
 */
final class EventCopyTest extends Unit
{
    private const TODAY = '2027-03-10';

    public function testParseAppDateAccepteLesZerosInitiauxFacultatifs(): void
    {
        $this->assertSame('2027-04-05', EventCopy::parseAppDate('05.04.2027')?->format('Y-m-d'));
        $this->assertSame('2027-04-05', EventCopy::parseAppDate('5.4.2027')?->format('Y-m-d'));
    }

    public function testParseAppDateRefuseUneDateInexistanteOuMalFormee(): void
    {
        $this->assertNull(EventCopy::parseAppDate('31.02.2027'));
        $this->assertNull(EventCopy::parseAppDate('2027-04-05'));
        $this->assertNull(EventCopy::parseAppDate('demain'));
        $this->assertNull(EventCopy::parseAppDate(''));
    }

    public function testPlageDonneUneDateParJourBornesComprises(): void
    {
        $range = EventCopy::datesFromRange('30.03.2027', '02.04.2027', self::TODAY);

        $this->assertSame('', $range['error']);
        $this->assertSame(['2027-03-30', '2027-03-31', '2027-04-01', '2027-04-02'], $range['dates']);
    }

    public function testDeuxiemeDateVideCopieVersUnSeulJour(): void
    {
        $range = EventCopy::datesFromRange('12.03.2027', '', self::TODAY);

        $this->assertSame(['2027-03-12'], $range['dates']);
    }

    /** Le passage à l'heure d'été (28 mars 2027) ne doit ni sauter ni répéter un jour. */
    public function testPlageATraversLeChangementDHeure(): void
    {
        $range = EventCopy::datesFromRange('27.03.2027', '29.03.2027', self::TODAY);

        $this->assertSame(['2027-03-27', '2027-03-28', '2027-03-29'], $range['dates']);
    }

    public function testPlageRefuseeAvecSonMessage(): void
    {
        $this->assertSame("Cette date n'existe pas", EventCopy::datesFromRange('31.02.2027', '', self::TODAY)['error']);
        $this->assertSame("La date de fin n'existe pas", EventCopy::datesFromRange('12.03.2027', 'x', self::TODAY)['error']);
        $this->assertSame("L'événement doit être dans le futur", EventCopy::datesFromRange('09.03.2027', '12.03.2027', self::TODAY)['error']);
        $this->assertSame("La première date doit être avant la deuxième", EventCopy::datesFromRange('12.03.2027', '11.03.2027', self::TODAY)['error']);
        $this->assertSame([], EventCopy::datesFromRange('12.03.2027', '11.03.2027', self::TODAY)['dates']);
    }

    public function testLeJourMemeEstAccepte(): void
    {
        $this->assertSame(['2027-03-10'], EventCopy::datesFromRange('10.03.2027', '', self::TODAY)['dates']);
    }

    public function testPlageDemesureeNEstPasDerouleeEnEntier(): void
    {
        $range = EventCopy::datesFromRange('12.03.2027', '12.03.2999', self::TODAY);
        [$dates, $isTruncated] = EventCopy::capDates($range['dates']);

        $this->assertCount(EventCopy::MAX_DATES + 1, $range['dates']);
        $this->assertCount(EventCopy::MAX_DATES, $dates);
        $this->assertTrue($isTruncated);
        $this->assertSame('2027-03-12', $dates[0]);
    }

    public function testPlafondNonAtteint(): void
    {
        [$dates, $isTruncated] = EventCopy::capDates(['2027-03-12', '2027-03-13']);

        $this->assertSame(['2027-03-12', '2027-03-13'], $dates);
        $this->assertFalse($isTruncated);
    }

    /** La liste vient d'un champ caché : rien de ce qu'elle contient n'est tenu pour sûr. */
    public function testListeEcarteLesDatesInvalidesPasseesOuRepetees(): void
    {
        $dates = EventCopy::datesFromList(
            ['2027-03-14', '2027-03-12', '2027-03-14', '2027-03-09', '2027-02-31', '14.03.2027', ['2027-03-15'], 42],
            self::TODAY
        );

        $this->assertSame(['2027-03-12', '2027-03-14'], $dates);
    }

    public function testListeAbsenteOuNonTableau(): void
    {
        $this->assertSame([], EventCopy::datesFromList(null, self::TODAY));
        $this->assertSame([], EventCopy::datesFromList('2027-03-12', self::TODAY));
    }

    public function testHoraireTransposeALaDateDeLaCopie(): void
    {
        $this->assertSame('2027-03-20 19:30:00', EventCopy::shiftSchedule('2027-03-12 19:30:00', '2027-03-12', '2027-03-20'));
    }

    /** Une fin à 2 h du matin appartient au lendemain calendaire de l'événement. */
    public function testHoraireApresMinuitResteAuLendemain(): void
    {
        $this->assertSame('2027-04-01 02:00:00', EventCopy::shiftSchedule('2027-03-13 02:00:00', '2027-03-12', '2027-03-31'));
    }

    public function testSentinelleSansHoraireSuitLaDate(): void
    {
        $this->assertSame('2027-03-21 06:00:01', EventCopy::shiftSchedule('2027-03-13 06:00:01', '2027-03-12', '2027-03-20'));
        $this->assertSame('2027-03-21 06:00:01', EventCopy::shiftSchedule('0000-00-00 00:00:00', '2027-03-12', '2027-03-20'));
    }

    public function testAucunEvenementSimilaireLaCopieEstCreee(): void
    {
        $this->assertNull(EventCopy::findSkip([], 10, '2027-03-20 19:30:00', false));
    }

    public function testLaDateDeLEvenementDOrigineEstSautee(): void
    {
        $skip = EventCopy::findSkip([self::event(11, '21:00:00'), self::event(10, '19:30:00')], 10, '2027-03-20 19:30:00', true);

        $this->assertSame(EventCopy::SKIP_SOURCE, $skip['reason'] ?? null);
        $this->assertSame(10, $skip['event']['idEvenement'] ?? null);
    }

    public function testMemeHeureEstSauteeMemeEnConfirmation(): void
    {
        $similar = [self::event(11, '17:00:00'), self::event(12, '19:30:00')];

        foreach ([false, true] as $isConfirming)
        {
            $skip = EventCopy::findSkip($similar, 10, '2027-03-20 19:30:00', $isConfirming);

            $this->assertSame(EventCopy::SKIP_SAME_TIME, $skip['reason'] ?? null);
            $this->assertSame(12, $skip['event']['idEvenement'] ?? null);
        }
    }

    public function testAutreHeureEstSauteePuisLeveeParLaConfirmation(): void
    {
        $similar = [self::event(11, '17:00:00')];

        $skip = EventCopy::findSkip($similar, 10, '2027-03-20 19:30:00', false);

        $this->assertSame(EventCopy::SKIP_OTHER_TIME, $skip['reason'] ?? null);
        $this->assertSame(11, $skip['event']['idEvenement'] ?? null);
        $this->assertNull(EventCopy::findSkip($similar, 10, '2027-03-20 19:30:00', true));
    }

    /** @return array<string, mixed> ligne telle que la rend Evenement::findSimilarEvenementsOnDates() */
    private static function event(int $id, string $startTime): array
    {
        return ['idEvenement' => $id, 'horaire_debut' => '2027-03-20 ' . $startTime, 'horaire_fin' => '2027-03-21 06:00:01'];
    }
}
