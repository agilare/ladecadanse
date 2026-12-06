<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Ladecadanse\Evenement;
use Ladecadanse\EvenementRenderer;
use Ladecadanse\EvenementTimeStatus;

/**
 * Couvre la valeur de la propriété hCalendar dtstart, que Google Search Console
 * signalait comme non conforme à la norme ISO 8601, le chargement différé des
 * vignettes (#84) et le rendu des repères de temporalité (#51).
 */
final class EvenementRendererTest extends Unit
{
    public function testDtstartIsoGardeDateEtHeureDeDebut(): void
    {
        $this->assertSame('2026-04-28T21:30:00', EvenementRenderer::dtstartIso('2026-04-28', '2026-04-28 21:30:00'));
    }

    /**
     * La journée d'agenda court jusqu'à 6h du matin : un événement qui commence à 2h
     * est rattaché à la veille, mais son dtstart réel est bien le lendemain.
     */
    public function testDtstartIsoSuitLeLendemainQuandLevenementCommenceApresMinuit(): void
    {
        $this->assertSame('2026-04-29T02:00:00', EvenementRenderer::dtstartIso('2026-04-28', '2026-04-29 02:00:00'));
    }

    public function testDtstartIsoSansHoraireRendLaDateSeule(): void
    {
        // sentinelle « sans horaire » : lendemain 06:00:01
        $this->assertSame('2026-04-28', EvenementRenderer::dtstartIso('2026-04-28', '2026-04-29 06:00:01'));
        // même sentinelle, variante posée le jour même (cf. resources/database/evenement-fix-horaires.sql)
        $this->assertSame('2026-04-28', EvenementRenderer::dtstartIso('2026-04-28', '2026-04-28 06:00:01'));
    }

    public function testDtstartIsoToleredonneesAbsentes(): void
    {
        $this->assertSame('2026-04-28', EvenementRenderer::dtstartIso('2026-04-28', '0000-00-00 00:00:00'));
        $this->assertSame('2026-04-28', EvenementRenderer::dtstartIso('2026-04-28', ''));
        $this->assertSame('2026-04-28', EvenementRenderer::dtstartIso('2026-04-28', null));
    }

    /** Une date d'horaire aberrante ne doit pas déplacer l'événement dans le temps. */
    public function testDtstartIsoIgnoreUneDateDhoraireIncoherente(): void
    {
        $this->assertSame('2026-04-28T20:00:00', EvenementRenderer::dtstartIso('2026-04-28', '2019-01-01 20:00:00'));
    }

    public function testDtstartIsoAccepteUneDateEvenementDatetime(): void
    {
        $this->assertSame('2026-04-28T21:30:00', EvenementRenderer::dtstartIso('2026-04-28 00:00:00', '2026-04-28 21:30:00'));
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function evenementsProvider(): array
    {
        return [
            'avec horaire'      => ['2026-04-28', '2026-04-28 21:30:00'],
            'après minuit'      => ['2026-04-28', '2026-04-29 02:00:00'],
            'sans horaire'      => ['2026-04-28', '2026-04-29 06:00:01'],
            'horaire manquant'  => ['2026-04-28', '0000-00-00 00:00:00'],
        ];
    }

    /**
     * @dataProvider evenementsProvider
     */
    public function testDtstartIsoEstToujoursParsableCommeIso8601(string $dateEvenement, ?string $horaireDebut): void
    {
        $dtstart = EvenementRenderer::dtstartIso($dateEvenement, $horaireDebut);
        $format = mb_strlen($dtstart) === 10 ? 'Y-m-d' : 'Y-m-d\TH:i:s';

        $this->assertInstanceOf(\DateTimeImmutable::class, \DateTimeImmutable::createFromFormat($format, $dtstart));
        $this->assertSame([], \DateTimeImmutable::getLastErrors() ?: []);
    }

    /**
     * Colonne « par » des listes d'administration.
     */
    public function testAuthorLinkHtmlRendLeLienVersLaFiche(): void
    {
        $this->assertSame(
            '<a href="/user/dashboard.php?idP=42" title="michel">michel</a>',
            EvenementRenderer::authorLinkHtml(42, 'michel')
        );
    }

    /**
     * Un événement proposé sans compte n'a pas d'auteur : la colonne rendait quand même
     * un lien, vers `idP=0`, sans libellé ni infobulle.
     */
    public function testAuthorLinkHtmlSansAuteurNeRendAucunLien(): void
    {
        foreach ([[0, null], [0, ''], [0, 'restant'], [42, null]] as [$idPersonne, $pseudo])
        {
            $html = EvenementRenderer::authorLinkHtml($idPersonne, $pseudo);

            $this->assertSame('anonyme', $html);
            $this->assertStringNotContainsString('<a', $html);
        }
    }

    /**
     * Le nom d'utilisateur est facultatif depuis l'inscription simplifiée : un compte qui
     * n'en a pas reste un compte, et son lien doit mener à sa fiche. La chaîne vide dit
     * « compte sans nom », null dit « aucun compte » — le second seul rend « anonyme ».
     */
    public function testAuthorLinkHtmlSansPseudoRendUnLienVersLaFiche(): void
    {
        $html = EvenementRenderer::authorLinkHtml(42, '');

        $this->assertStringContainsString('href="/user/dashboard.php?idP=42"', $html);
        $this->assertStringContainsString('>#42<', $html);
        $this->assertStringContainsString('title="#42"', $html);
    }

    /**
     * Le texte visible est coupé — un seul pseudo long élargissait toute la colonne —
     * mais le pseudo entier reste dans l'infobulle.
     */
    public function testAuthorLinkHtmlCoupeLeTexteEtGardeLePseudoEnInfobulle(): void
    {
        $html = EvenementRenderer::authorLinkHtml(42, 'michelangelo', 10);

        $this->assertStringContainsString('title="michelangelo"', $html);
        $this->assertStringContainsString('>michelange…<', $html);
    }

    public function testAuthorLinkHtmlEchappeLePseudo(): void
    {
        $html = EvenementRenderer::authorLinkHtml(42, '<script>x</script>');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /**
     * Le titre arrive brut de la base et l'échappement est centralisé ici : un titre proposé par
     * le formulaire public, lu par les éditeurs, ne doit pas s'exécuter (XSS stockée).
     */
    public function testTitreSelonStatutHtmlEchappeLeTitre(): void
    {
        $html = EvenementRenderer::titreSelonStatutHtml('<img src=x onerror=alert(1)>', 'actif');

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img', $html);
    }

    /** L'habillage de statut est fait de nos propres balises : elles survivent à l'échappement du titre. */
    public function testTitreSelonStatutHtmlEchappeSousUnStatutHabille(): void
    {
        $html = EvenementRenderer::titreSelonStatutHtml('<b>x</b>', 'annule');

        $this->assertStringContainsString('<strike>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b&gt;', $html);
    }

    /**
     * Le lien « Dépublier » porte le jeton CSRF qu'event/actions.php exige, et le crée en
     * session s'il n'existe pas encore : une page qui rend ce lien n'a rien d'autre à faire.
     * Le jeton ne change pas d'un lien à l'autre.
     */
    public function testUnpublishLinkHtmlCreeEtPorteLeJetonDeLaSession(): void
    {
        unset($_SESSION['token']);

        try
        {
            $html = EvenementRenderer::unpublishLinkHtml(42, 'Dépublier');

            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $_SESSION['token'] ?? '');
            $this->assertStringContainsString('data-token="' . $_SESSION['token'] . '"', $html);
            $this->assertSame($html, EvenementRenderer::unpublishLinkHtml(42, 'Dépublier'));
        }
        finally
        {
            unset($_SESSION['token']);
        }
    }

    /** Le lien « Accepter » porte ce qu'event/actions.php exige : l'identifiant et le jeton. */
    public function testAcceptLinkHtmlPorteLIdentifiantEtLeJeton(): void
    {
        unset($_SESSION['token']);

        try
        {
            $html = EvenementRenderer::acceptLinkHtml(42);

            $this->assertStringContainsString('class="btn_event_accept"', $html);
            $this->assertStringContainsString('data-id="42" data-token="' . $_SESSION['token'] . '"', $html);
        }
        finally
        {
            unset($_SESSION['token']);
        }
    }

    /**
     * Le menu des motifs de dépublication propose chaque motif présent dans le catalogue qui
     * donne le texte du mail, et porte l'identifiant et le jeton qu'event/actions.php exige.
     */
    public function testUnpublishWithReasonMenuHtmlProposeLesMotifsDuCatalogue(): void
    {
        // config.php ne s'inclut pas ici (constantes déjà définies) : on y cherche les clés
        $config = (string) file_get_contents(dirname(__DIR__, 2) . '/app/config.php');
        unset($_SESSION['token']);

        try
        {
            // l'action exige le niveau administrateur : en dessous, rien à rendre
            $_SESSION['Sgroupe'] = \Ladecadanse\UserLevel::AUTHOR;
            $this->assertSame('', EvenementRenderer::unpublishWithReasonMenuHtml(42));

            $_SESSION['Sgroupe'] = \Ladecadanse\UserLevel::ADMIN;
            $html = EvenementRenderer::unpublishWithReasonMenuHtml(42, EvenementRenderer::UNPUBLISH_THEN_HIDE);

            $this->assertStringContainsString('data-id="42" data-token="' . $_SESSION['token'] . '" data-on-success="hide"><li class="event-unpublish-reason-menu__header">et notifier l\'auteur :</li><li><button', $html);

            foreach (EvenementRenderer::UNPUBLISH_REASONS as $motif => $label)
            {
                $this->assertMatchesRegularExpression("/^\\s*'" . $motif . "'\\s*=>/m", $config);
                $this->assertStringContainsString('data-motif="' . $motif . '">' . sanitizeForHtml($label) . '<', $html);
            }
        }
        finally
        {
            unset($_SESSION['token'], $_SESSION['Sgroupe']);
        }
    }

    /**
     * Le menu « Catégorie » propose les catégories ouvertes à la saisie, désactive celle de
     * l'événement et porte ce qu'event/actions.php exige : l'identifiant et le jeton.
     */
    public function testRecategorizeMenuHtmlDesactiveLaCategorieActuelle(): void
    {
        $translatorBefore = $GLOBALS['translator'] ?? null;
        $GLOBALS['translator'] = new \Ladecadanse\Translator(dirname(__DIR__, 2) . '/resources/messages.yml');
        unset($_SESSION['token']);

        try
        {
            $html = EvenementRenderer::recategorizeMenuHtml(42, 'cinéma');

            $this->assertStringContainsString('data-id="42" data-token="' . $_SESSION['token'] . '"', $html);
            $this->assertStringContainsString('data-category="cinéma" disabled aria-current="true">Ciné<', $html);
            $this->assertStringContainsString('data-category="expos">Expos<', $html);
            $this->assertSame(1, substr_count($html, ' disabled'));
            $this->assertStringContainsString('type="checkbox" class="js-event-recategorize-notify" checked', $html);
        }
        finally
        {
            $GLOBALS['translator'] = $translatorBefore;
            unset($_SESSION['token']);
        }
    }

    /**
     * mainFigureHtml() ne demande à son environnement que l'URL des fichiers : le préfixe
     * d'URL de l'entité et le versionneur d'assets, tous deux posés au bootstrap en
     * production.
     */
    private function prepareFigureContext(): void
    {
        Evenement::$urlDirPath = '/uploads/evenements/';
        // getThumbFilePath() teste l'existence du .webp : sans répertoire, aucun n'existe et
        // le repli historique s'applique, ce qui est le cas voulu ici.
        Evenement::$systemDirPath = sys_get_temp_dir() . '/ldd_absent_' . uniqid() . '/';

        $GLOBALS['assets'] = new class {
            public function get(string $path): string
            {
                return $path . '?v=00000000';
            }
        };

        EvenementRenderer::resetFiguresRendered();
    }

    /**
     * Les premières vignettes occupent le premier écran : les différer retarderait leur
     * affichage au lieu de l'avancer.
     */
    public function testMainFigureHtmlDoesNotDeferTheFirstFigures(): void
    {
        $this->prepareFigureContext();

        for ($rank = 1; $rank <= EvenementRenderer::EAGER_FIGURES_PER_REQUEST; $rank++)
        {
            $html = EvenementRenderer::mainFigureHtml("flyer$rank.jpg", '', "Événement $rank", 100);

            $this->assertStringNotContainsString('loading="lazy"', $html, "vignette $rank");
        }
    }

    public function testMainFigureHtmlDefersTheFollowingFigures(): void
    {
        $this->prepareFigureContext();

        $firstDeferredRank = EvenementRenderer::EAGER_FIGURES_PER_REQUEST + 1;
        for ($rank = 1; $rank < $firstDeferredRank; $rank++)
        {
            EvenementRenderer::mainFigureHtml("flyer$rank.jpg", '', "Événement $rank", 100);
        }

        $html = EvenementRenderer::mainFigureHtml('flyer-suivant.jpg', '', 'Événement suivant', 100);

        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('decoding="async"', $html);
    }

    /**
     * Un événement sans flyer ni illustration ne rend aucune balise : il ne doit pas
     * consommer le quota de vignettes immédiates, sans quoi une journée qui commence par
     * des événements sans image ferait différer les premières vignettes visibles.
     */
    public function testMainFigureHtmlDoesNotCountEventsWithoutAnImage(): void
    {
        $this->prepareFigureContext();

        for ($rank = 1; $rank <= EvenementRenderer::EAGER_FIGURES_PER_REQUEST; $rank++)
        {
            $this->assertSame('', EvenementRenderer::mainFigureHtml('', '', "Sans image $rank", 100));
        }

        $html = EvenementRenderer::mainFigureHtml('flyer.jpg', '', 'Premier avec image', 100);

        $this->assertStringNotContainsString('loading="lazy"', $html);
    }

    public function testMainFigureHtmlHonoursAnExplicitLazyFlag(): void
    {
        $this->prepareFigureContext();

        $forcedLazy = EvenementRenderer::mainFigureHtml('flyer.jpg', '', 'Forcée en différé', 100, null, true);
        $this->assertStringContainsString('loading="lazy"', $forcedLazy);

        EvenementRenderer::resetFiguresRendered();
        for ($rank = 1; $rank <= EvenementRenderer::EAGER_FIGURES_PER_REQUEST + 3; $rank++)
        {
            EvenementRenderer::mainFigureHtml("flyer$rank.jpg", '', "Événement $rank", 100);
        }

        $forcedEager = EvenementRenderer::mainFigureHtml('flyer.jpg', '', 'Forcée en immédiat', 100, null, false);
        $this->assertStringNotContainsString('loading="lazy"', $forcedEager);
    }

    /** Le compteur ne doit pas survivre d'une page rendue à la suivante. */
    public function testResetFiguresRenderedRestartsTheCount(): void
    {
        $this->prepareFigureContext();

        for ($rank = 1; $rank <= EvenementRenderer::EAGER_FIGURES_PER_REQUEST + 2; $rank++)
        {
            EvenementRenderer::mainFigureHtml("flyer$rank.jpg", '', "Événement $rank", 100);
        }

        EvenementRenderer::resetFiguresRendered();
        $html = EvenementRenderer::mainFigureHtml('flyer.jpg', '', 'Nouvelle page', 100);

        $this->assertStringNotContainsString('loading="lazy"', $html);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function flyersProvider(): array
    {
        return [
            // la vignette ouvre son tampon au milieu de celui de l'article
            'avec flyer' => ['flyer.jpg'],
            // sans image, mainFigureHtml() ressort sans rien rendre
            'sans image' => [''],
        ];
    }

    /**
     * Un tampon de sortie laissé ouvert par la vignette — ob_clean() le vide sans le fermer —
     * recevait la suite du gabarit : l'article retourné commençait après <figure class="flyer">.
     * L'agenda n'en voyait rien, PHP vidant les tampons orphelins dans l'ordre en fin de script ;
     * un appelant qui garde la chaîne au lieu de l'émettre perdait le début du HTML.
     *
     * @dataProvider flyersProvider
     */
    public function testEventShortArticleHtmlRetourneLarticleEntierEtFermeSesTampons(string $flyer): void
    {
        $this->prepareFigureContext();

        $tab_even = [
            'e_idEvenement' => 12,
            'e_titre' => 'Bal',
            'e_statut' => 'actif',
            'e_dateEvenement' => '2026-04-28',
            'e_horaire_debut' => '2026-04-29 06:00:01',
            'e_horaire_fin' => '2026-04-29 06:00:01',
            'e_horaire_complement' => 'dès 20h',
            'e_flyer' => $flyer,
            'e_image' => '',
            'e_description' => 'Un bal.',
            'e_prix' => '15.- / 12.-',
            'e_idLieu' => 0,
            'e_nomLieu' => 'Cave du coin',
            'e_adresse' => 'rue de la Chapelle 12',
            'e_quartier' => 'Jonction',
            'e_localite' => 'Genève',
            'e_region' => 'ge',
            'e_urlLieu' => '',
        ];

        $level = ob_get_level();
        $html = EvenementRenderer::eventShortArticleHtml($tab_even);

        $this->assertStringStartsWith('<article id="event-12"', ltrim($html));
        $this->assertSame($level, ob_get_level(), 'tampon de sortie laissé ouvert');
    }


    public function testTimeStatusHtmlSansStatutNeRendRien(): void
    {
        $this->assertSame('', EvenementRenderer::timeStatusHtml(null));
    }

    /** Le compte à rebours prend sa propre ligne, sous l'horaire. */
    public function testTimeStatusHtmlDuCompteAReboursPrendUneLigne(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:30:00', null, '2026-04-28 20:50:00');

        $html = EvenementRenderer::timeStatusHtml($status);

        $this->assertStringStartsWith('<br>', $html);
        $this->assertStringContainsString('dans 40min', $html);
        // avant le début, le compte à rebours est seul : une barre vide n'apprendrait rien de plus
        $this->assertStringNotContainsString('even-time-bar', $html);
    }

    /** Terminé : la barre, pleine et terne, porte « Terminé » à la place de la part écoulée. */
    public function testTimeStatusHtmlDeLevenementTermineRendUneBarrePleine(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-29 01:30:00');

        $html = EvenementRenderer::timeStatusHtml($status);

        $this->assertStringStartsWith('<br>', $html);
        $this->assertStringContainsString('<span class="even-time-bar even-time-bar-over" style="width:80px" title="Terminé">', $html);
        $this->assertStringContainsString('<progress class="even-time-progress" max="100" value="100" aria-label="Terminé">Terminé</progress>', $html);
        $this->assertStringContainsString(
            '<span class="even-time-bar-label" aria-hidden="true"><i class="fa fa-check-square" aria-hidden="true"></i>&nbsp;Terminé</span>',
            $html
        );
    }

    /**
     * Une séance commencée depuis trop longtemps ne dit pas « Terminé » : la projection dure
     * encore, elle garde sa part écoulée. C'est son horaire qui pâlit, par la classe de la carte.
     */
    public function testTimeStatusHtmlDeLaSeanceTropTardGardeSaPartEcoulee(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:30:00', '2026-04-28 22:15:00', 'cinéma');

        $html = EvenementRenderer::timeStatusHtml($status);

        $this->assertTrue($status?->tooLate);
        $this->assertStringContainsString('<span class="even-time-bar" style="width:50px"', $html);
        $this->assertStringContainsString('value="50"', $html);
        $this->assertStringNotContainsString('Terminé', $html);
        $this->assertStringNotContainsString('even-time-bar-over', $html);
    }

    /** Hors d'atteinte, terminé ou séance commencée de trop : la carte porte la classe qui pâlit son horaire. */
    public function testEventShortArticleHtmlPalitLhoraireDuneSeanceTropTard(): void
    {
        $this->prepareFigureContext();

        $tab_even = [
            'e_idEvenement' => 7,
            'e_titre' => 'Projection',
            'e_statut' => 'actif',
            'e_genre' => 'cinéma',
            'e_dateEvenement' => date('Y-m-d', strtotime('-3 hours')),
            'e_horaire_debut' => date('Y-m-d H:i:00', strtotime('-2 hours')),
            'e_horaire_fin' => date('Y-m-d H:i:00', strtotime('+1 hour')),
            'e_horaire_complement' => '',
            'e_flyer' => '',
            'e_image' => '',
            'e_description' => 'Un film.',
            'e_prix' => '10.-',
            'e_idLieu' => 0,
            'e_idSalle' => 0,
            'e_nomLieu' => 'Cinéma du coin',
            'e_adresse' => 'rue de la Chapelle 12',
            'e_quartier' => 'Jonction',
            'e_localite' => 'Genève',
            'e_region' => 'ge',
            'e_urlLieu' => '',
        ];

        $html = EvenementRenderer::eventShortArticleHtml($tab_even, [], true);

        $this->assertStringContainsString('<span class="even-time-line-over">', $html);
        $this->assertStringNotContainsString('Terminé', $html);
    }

    /**
     * La part écoulée passe en barre, longue de 20px par heure, portant son pourcentage au
     * milieu ; pour les aides techniques, c'est le nom de la barre qui le dit.
     */
    public function testTimeStatusHtmlDeLevenementEnCoursRendUneBarre(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-28 23:00:00');

        $html = EvenementRenderer::timeStatusHtml($status);

        $this->assertStringStartsWith('<br>', $html);
        $this->assertStringContainsString('<span class="even-time-bar" style="width:80px"', $html);
        $this->assertStringContainsString('<progress class="even-time-progress" max="100" value="50"', $html);
        $this->assertStringContainsString('aria-label="En cours, 50 % écoulés"', $html);
        $this->assertStringContainsString('<span class="even-time-bar-label" aria-hidden="true">50&nbsp;%</span>', $html);
        $this->assertStringNotContainsString('even-time-bar-over', $html);
        $this->assertStringNotContainsString('?', $html);
    }

    /** Au-delà d'une heure, l'horaire suffit : aucun repère. */
    public function testTimeStatusHtmlSansRepereAuDelaDUneHeure(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-28 19:55:00');

        $this->assertSame(EvenementTimeStatus::COMING, $status?->state);
        $this->assertSame('', EvenementRenderer::timeStatusHtml($status));
    }

    /** Une heure pile reste dans l'horizon. */
    public function testTimeStatusHtmlGardeLeRepereAUneHeurePile(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-28 20:00:00');

        $this->assertStringContainsString('dans 1h', EvenementRenderer::timeStatusHtml($status));
    }

    /** Moins d'une demi-heure avant le début, le compte à rebours passe en gras. */
    public function testTimeStatusHtmlMetLeCompteAReboursEnGrasQuandLeDebutApproche(): void
    {
        $imminent = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 20:35:00');
        $this->assertStringContainsString('even-time-status-coming even-time-urgent', EvenementRenderer::timeStatusHtml($imminent));

        $plusLoin = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 20:25:00');
        $this->assertStringNotContainsString('even-time-urgent', EvenementRenderer::timeStatusHtml($plusLoin));
    }

    /** Fin inconnue : un bouton « ? » suit la barre, et porte de quoi remplir la bulle. */
    public function testTimeStatusHtmlSignaleUneFinEstimee(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', null, '2026-04-28 22:00:00');

        $html = EvenementRenderer::timeStatusHtml($status);

        $this->assertStringContainsString('value="35"', $html);
        $this->assertStringContainsString('aria-label="En cours, 35 % écoulés — fin inconnue, estimée vers 00:00"', $html);
        $this->assertStringContainsString(
            '<button type="button" class="even-time-estimated js-even-time-estimate"'
                . ' data-estimate="Fin inconnue, estimée vers 00:00" aria-label="Fin inconnue, estimée vers 00:00">'
                . '<i class="fa fa-question-circle" aria-hidden="true"></i></button>',
            $html
        );
        $this->assertStringNotContainsString('title="Fin inconnue', $html);
    }

    /**
     * Dans la colonne d'un tableau, la barre prend la largeur disponible : aucune largeur en
     * ligne, une classe qui la pousse à 100 %.
     */
    public function testTimeStatusHtmlDeLaBarrePleineLargeur(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-28 23:00:00');

        $html = EvenementRenderer::timeStatusHtml($status, EvenementRenderer::BAR_FULL_WIDTH);

        $this->assertStringContainsString('<span class="even-time-bar even-time-bar-full"', $html);
        $this->assertStringNotContainsString('style="width:', $html);
    }

    /** Sans barre, l'état s'écrit en toutes lettres : la colonne de date de la recherche est étroite. */
    public function testTimeStatusHtmlSansBarreEcritLetat(): void
    {
        $termine = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-28 23:00:00', '2026-04-28 23:30:00');
        $html = EvenementRenderer::timeStatusHtml($termine, EvenementRenderer::BAR_NONE);

        $this->assertStringNotContainsString('even-time-bar', $html);
        $this->assertStringContainsString('fa-check-square', $html);
        $this->assertStringContainsString('&nbsp;Terminé</span>', $html);

        $enCours = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:00:00', '2026-04-29 01:00:00', '2026-04-28 23:00:00');
        $html = EvenementRenderer::timeStatusHtml($enCours, EvenementRenderer::BAR_NONE);

        $this->assertStringContainsString('&nbsp;En cours</span>', $html);
        $this->assertStringContainsString('title="En cours, 50 % écoulés"', $html);
    }

    /** Sur la fiche d'un événement, le repère suit l'horaire sur la même ligne. */
    public function testTimeStatusHtmlPeutSuivreSurLaMemeLigne(): void
    {
        $status = EvenementTimeStatus::fromHoraires('2026-04-28', '2026-04-28 21:30:00', null, '2026-04-28 20:50:00');

        $html = EvenementRenderer::timeStatusHtml($status, onItsOwnLine: false);

        $this->assertStringStartsWith(' <span', $html);
        $this->assertStringNotContainsString('<br>', $html);
    }

    /** Un repère ne se pose que sur la journée du jour : ailleurs, la date dit déjà tout. */
    public function testTimeStatusOfTheDayNeSituerQueLesEvenementsDuJour(): void
    {
        $GLOBALS['glo_auj_6h'] = '2026-04-28';

        $this->assertNotNull(EvenementRenderer::timeStatusOfTheDay([
            'e_dateEvenement' => '2026-04-28',
            'e_horaire_debut' => '2026-04-28 21:00:00',
            'e_horaire_fin' => '2026-04-29 01:00:00',
        ]));

        $this->assertNull(EvenementRenderer::timeStatusOfTheDay([
            'e_dateEvenement' => '2026-04-27',
            'e_horaire_debut' => '2026-04-27 21:00:00',
            'e_horaire_fin' => '2026-04-28 01:00:00',
        ]));

        $this->assertNull(EvenementRenderer::timeStatusOfTheDay([]));
    }

    /** L'exemple de #51 : coupé au mot près sous 40 caractères, entier dans l'infobulle. */
    public function testPriceShortHtmlCoupeUnPrixTropLong(): void
    {
        $prix = '30.- les soirée ; 50.- journée complète du samedi- gratuit pour les enfants';

        $html = EvenementRenderer::priceShortHtml($prix);

        $this->assertSame(
            '<i class="fa fa-money fa-fw" aria-hidden="true"></i>'
                . '<span class="pratique-price" title="' . $prix . '">30.- les soirée ; 50.- journée complète (...)</span>',
            $html
        );
    }

    public function testPriceShortHtmlLaisseUnPrixCourtIntact(): void
    {
        $this->assertSame(
            '<i class="fa fa-money fa-fw" aria-hidden="true"></i><span class="pratique-price">15.- / 12.-</span>',
            EvenementRenderer::priceShortHtml('15.- / 12.-')
        );
    }

    public function testPriceShortHtmlEchappeLePrix(): void
    {
        $html = EvenementRenderer::priceShortHtml('<b>gratuit</b> & "prix libre" pour les membres du collectif');

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b&gt;gratuit&lt;/b&gt; &amp;', $html);
        $this->assertStringContainsString('title="&lt;b&gt;gratuit&lt;/b&gt; &amp; &quot;prix libre&quot;', $html);
    }

    /**
     * Le prix se range sous l'adresse, chacun précédé de son icône, que la carte porte ou non les
     * repères de temporalité : la mise en page du bloc « pratique » ne dépend pas de la date.
     * Horaires absents : le test ne dépend pas de l'heure.
     */
    public function testEventShortArticleHtmlRangeLePrixSousLadresse(): void
    {
        $this->prepareFigureContext();

        $tab_even = [
            'e_idEvenement' => 12,
            'e_titre' => 'Bal',
            'e_statut' => 'actif',
            'e_genre' => 'fête',
            'e_dateEvenement' => '2026-04-28',
            'e_horaire_debut' => '2026-04-29 06:00:01',
            'e_horaire_fin' => '2026-04-29 06:00:01',
            'e_horaire_complement' => 'dès 20h',
            'e_flyer' => '',
            'e_image' => '',
            'e_description' => 'Un bal.',
            'e_prix' => '15.- / 12.-',
            'e_idLieu' => 0,
            'e_idSalle' => 0,
            'e_nomLieu' => 'Cave du coin',
            'e_adresse' => 'rue de la Chapelle 12',
            'e_quartier' => 'Jonction',
            'e_localite' => 'Genève',
            'e_region' => 'ge',
            'e_urlLieu' => '',
        ];

        $colonneGauche = '#<span class="left">'
            . '<i class="fa fa-location-arrow fa-fw" aria-hidden="true"></i><span>[^<]*rue de la Chapelle 12[^<]*</span>'
            . '<i class="fa fa-money fa-fw" aria-hidden="true"></i><span class="pratique-price">15\.- / 12\.-</span>'
            . '</span>#';

        $withMarkers = EvenementRenderer::eventShortArticleHtml($tab_even, [], true);
        $this->assertMatchesRegularExpression($colonneGauche, $withMarkers);
        // un horaire qu'aucun repère ne qualifie n'est pas enveloppé : rien ne le fera pâlir
        $this->assertMatchesRegularExpression('#<span class="right">\s*dès 20h\s*</span>#', $withMarkers);

        $without = EvenementRenderer::eventShortArticleHtml($tab_even, [], false);
        $this->assertMatchesRegularExpression($colonneGauche, $without);
        $this->assertMatchesRegularExpression('#<span class="right">\s*dès 20h\s*</span>#', $without);
    }
}
