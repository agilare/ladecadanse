<?php

use Tests\Support\SiteTester;

use Codeception\Util\HttpCode;

/**
 * Tableau de bord admin/bots.php (monitoring des bots).
 *
 * Vues en lecture seule : aucune écriture, aucune purge déclenchée.
 */
class AdminBotsCest
{
    private const VIEWS = ['scrapers', 'suspects', 'rafales', 'sondeurs', 'cumuls', 'refus', 'officiels'];

    /** vues filtrées par un seuil ; les autres n'en ont pas */
    private const THRESHOLD_VIEWS = ['suspects', 'rafales', 'sondeurs', 'cumuls'];

    /**
     * La page est fermée aux non-admins.
     *
     * admin/bots.php:12-13 envoie un 403 *puis* un `Location:` ; PHP écrase alors
     * le statut par 302 (un Location remplace tout code hors 201 et 3xx), si bien
     * que le client ne voit jamais le 403. On asserte donc la redirection réelle,
     * pas le code que le source laisse espérer.
     */
    public function anonymousIsRedirectedToLogin(SiteTester $I)
    {
        $I->stopFollowingRedirects();
        $I->amOnPage('/admin/bots.php');
        $I->seeResponseCodeIsRedirection();

        $I->startFollowingRedirects();
        $I->amOnPage('/admin/bots.php');
        $I->seeCurrentUrlEquals('/user/login.php');
    }

    /**
     * Toutes les vues répondent et marquent leur onglet comme actif.
     */
    public function adminSeesAllTheViews(SiteTester $I)
    {
        $I->skipUnlessConfigured('LADECADANSE_SITE_ADMIN_USER', 'LADECADANSE_SITE_ADMIN_PASS');

        $I->loginAsAdmin();

        foreach (self::VIEWS as $view)
        {
            $I->amOnPage('/admin/bots.php?view=' . $view);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeElement('nav.tabs a.ici[href="?view=' . $view . '"]');
            $I->seeElement('ul.bots-totaux');
            // l'aide de la page, puis celle de l'onglet : une phrase visible, le détail replié
            $I->seeElement('details.bots-help--global > summary');
            $I->seeElement('details.bots-help:not(.bots-help--global) > summary');
        }
    }

    /**
     * Les en-têtes qui demandent une explication portent un bouton qui vise une bulle du même
     * identifiant, et chaque ligne porte son type.
     */
    public function columnsCarryTheirHelpAndRowsTheirKind(SiteTester $I)
    {
        $I->skipUnlessConfigured('LADECADANSE_SITE_ADMIN_USER', 'LADECADANSE_SITE_ADMIN_PASS');

        // la visite anonyme garantit au moins une ligne dans « Plus forts pics » au seuil 1
        $I->amOnPage('/articles/apropos.php');

        $I->loginAsAdmin();
        $I->amOnPage('/admin/bots.php?view=rafales&seuil=1');

        $I->seeElement('th button.help-trigger[popovertarget="help-peak"]');
        $I->seeElement('#help-peak.help-popover[popover]');
        $I->seeElement('table#ajouts td.bots-kind .bots-kind-badge');
    }

    /**
     * Les vues à seuil proposent le filtre, qui renvoie sur la vue d'où il part ;
     * les autres ne l'affichent pas.
     */
    public function thresholdViewsOfferTheirFilter(SiteTester $I)
    {
        $I->skipUnlessConfigured('LADECADANSE_SITE_ADMIN_USER', 'LADECADANSE_SITE_ADMIN_PASS');

        $I->loginAsAdmin();

        foreach (self::VIEWS as $view)
        {
            $I->amOnPage('/admin/bots.php?view=' . $view);

            if (in_array($view, self::THRESHOLD_VIEWS, true))
            {
                $I->seeElement('#filters input#seuil[name=seuil]');
                $I->seeElement('#filters input[type=hidden][name=view][value=' . $view . ']');
            }
            else
            {
                $I->dontSeeElement('#filters input#seuil');
            }
        }
    }

    /**
     * La vue « cumuls » regroupe par adresse ou par User-Agent, et le regroupement choisi
     * reste sélectionné ; une valeur inconnue retombe sur l'adresse.
     */
    public function cumulsKeepsItsGrouping(SiteTester $I)
    {
        $I->skipUnlessConfigured('LADECADANSE_SITE_ADMIN_USER', 'LADECADANSE_SITE_ADMIN_PASS');

        $I->loginAsAdmin();

        foreach (['ip' => 'ip', 'ua' => 'ua', 'valeur_invalide' => 'ip'] as $par => $expected)
        {
            $I->amOnPage('/admin/bots.php?view=cumuls&seuil=1&par=' . $par);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeElement('#filters select#par option[value=' . $expected . '][selected]');
        }
    }

    /**
     * Une valeur de `view` inconnue retombe sur « scrapers » (ligne 22) plutôt que
     * de partir en erreur : c'est ce qui rend l'URL non exploitable pour sonder l'app.
     */
    public function unknownViewFallsBackToScrapers(SiteTester $I)
    {
        $I->skipUnlessConfigured('LADECADANSE_SITE_ADMIN_USER', 'LADECADANSE_SITE_ADMIN_PASS');

        $I->loginAsAdmin();
        $I->amOnPage('/admin/bots.php?view=valeur_invalide');

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('nav.tabs a.ici[href="?view=scrapers"]');
    }
}
