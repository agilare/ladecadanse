<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Ladecadanse\BotMonitor;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PDO;
use PDOStatement;

/**
 * Lecture d'un User-Agent, genre d'une ligne de bot_monitor pour le tableau de bord, et refus
 * des IP passées par le piège.
 */
final class BotMonitorTest extends Unit
{
    private const FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:131.0) Gecko/20100101 Firefox/131.0';

    public function testUserAgentWithoutBrowserSignatureIsAScript(): void
    {
        $this->assertSame(BotMonitor::FAMILY_SCRIPT, BotMonitor::detectBotFamily('node'));
        $this->assertSame(BotMonitor::FAMILY_SCRIPT, BotMonitor::detectBotFamily('n8n'));
        $this->assertSame(BotMonitor::FAMILY_SCRIPT, BotMonitor::detectBotFamily('OazisDigest/1.0 (+https://oazis.app)'));
        $this->assertSame(BotMonitor::FAMILY_SCRIPT, BotMonitor::detectBotFamily(''));
    }

    public function testBrowserWithoutBotMarkerIsNotABot(): void
    {
        $this->assertNull(BotMonitor::detectBotFamily(self::FIREFOX));
        $this->assertNull(BotMonitor::detectBotFamily('Opera/9.80 (Windows NT 6.1) Presto/2.12.388 Version/12.18'));
    }

    public function testGenericBotMarkerInsideABrowserSignature(): void
    {
        $this->assertSame(BotMonitor::FAMILY_OTHER_BOT, BotMonitor::detectBotFamily('Mozilla/5.0 (compatible; UnknownBot/1.0; +https://example.org/bot)'));
        $this->assertSame(BotMonitor::FAMILY_OTHER_BOT, BotMonitor::detectBotFamily('Mozilla/5.0 (X11; Linux x86_64) HeadlessChrome/126.0.0.0 Safari/537.36'));
    }

    public function testProductDeclaredAsCompatibleIsABot(): void
    {
        $this->assertSame(BotMonitor::FAMILY_OTHER_BOT, BotMonitor::detectBotFamily('Mozilla/5.0 (compatible; NoctiPulse/0.1; +https://noctipulse.app)'));
        $this->assertSame(BotMonitor::FAMILY_OTHER_BOT, BotMonitor::detectBotFamily('Mozilla/5.0 (compatible; BestWayCatalogueAudit/1.0)'));
        // les navigateurs qui ont employé cette forme
        $this->assertNull(BotMonitor::detectBotFamily('Mozilla/5.0 (compatible; MSIE 10.0; Windows NT 6.1; Trident/6.0)'));
        $this->assertNull(BotMonitor::detectBotFamily('Mozilla/5.0 (compatible; Konqueror/4.5; Linux) KHTML/4.5.5 (like Gecko)'));
    }

    public function testKnownFamilies(): void
    {
        $this->assertSame('Google', BotMonitor::detectBotFamily('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
        $this->assertSame('Meta', BotMonitor::detectBotFamily('meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler)'));
        // les aperçus de liens ne sont pas la collecte pour l'IA
        $this->assertSame('Facebook (aperçus)', BotMonitor::detectBotFamily('facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'));
    }

    public function testHoneypotOutranksEverything(): void
    {
        $row = ['honeypot_triggered' => 1, 'bot_family' => 'Google', 'is_crawler_detect' => 1, 'hit_count' => 3, 'peak_hits' => 1];

        $this->assertSame(BotMonitor::KIND_SCRAPER, BotMonitor::classify($row, 150));
    }

    public function testDeclaredFamilyGivesItsKindWhateverTheVolume(): void
    {
        $this->assertSame(BotMonitor::KIND_SEARCH, BotMonitor::classify($this->row('Google', 100000), 150));
        $this->assertSame(BotMonitor::KIND_AI, BotMonitor::classify($this->row('OpenAI', 100000), 150));
        $this->assertSame(BotMonitor::KIND_SEO, BotMonitor::classify($this->row('Ahrefs', 10), 150));
        $this->assertSame(BotMonitor::KIND_SCRIPT, BotMonitor::classify($this->row(BotMonitor::FAMILY_SCRIPT, 10), 150));
        $this->assertSame(BotMonitor::KIND_BOT, BotMonitor::classify($this->row(BotMonitor::FAMILY_OTHER_BOT, 10), 150));
        // une famille ajoutée à la détection avant d'être rangée dans un genre
        $this->assertSame(BotMonitor::KIND_BOT, BotMonitor::classify($this->row('Inconnue', 10), 150));
    }

    public function testBrowserBecomesSuspectOnVolumeOrBurst(): void
    {
        $this->assertSame(BotMonitor::KIND_HUMAN, BotMonitor::classify($this->row(null, 150), 150));
        $this->assertSame(BotMonitor::KIND_SUSPECT, BotMonitor::classify($this->row(null, 151), 150));
        $this->assertSame(BotMonitor::KIND_SUSPECT, BotMonitor::classify($this->row(null, 10, BotMonitor::BURST_THRESHOLD), 150));
        $this->assertSame(BotMonitor::KIND_HUMAN, BotMonitor::classify($this->row(null, 10, BotMonitor::BURST_THRESHOLD - 1), 150));
    }

    public function testCrawlerFlagWithoutFamilyIsStillABot(): void
    {
        // ligne enregistrée avant que la famille ne le soit
        $row = $this->row(null, 10);
        $row['is_crawler_detect'] = 1;

        $this->assertSame(BotMonitor::KIND_BOT, BotMonitor::classify($row, 150));
    }

    public function testDeclaredIdentityOfAScraper(): void
    {
        $this->assertSame('navigateur', BotMonitor::declaredIdentity(null, self::FIREFOX));
        $this->assertSame('script', BotMonitor::declaredIdentity(null, 'node'));
        $this->assertSame('script', BotMonitor::declaredIdentity(BotMonitor::FAMILY_SCRIPT, 'node'));
        $this->assertSame('Google', BotMonitor::declaredIdentity('Google', self::FIREFOX));
    }

    public function testEveryFamilyKindHasALabel(): void
    {
        foreach (['Google', 'OpenAI', 'Ahrefs', 'Scrapy', BotMonitor::FAMILY_SCRIPT, BotMonitor::FAMILY_OTHER_BOT, null] as $family)
        {
            $this->assertArrayHasKey(BotMonitor::familyKind($family), BotMonitor::KIND_LABELS);
        }
    }

    public function testBlockLastsExactlyBlockDays(): void
    {
        $limit = BotMonitor::BLOCK_DAYS * 86400;

        $this->assertTrue(BotMonitor::isWithinBlock(0));
        $this->assertTrue(BotMonitor::isWithinBlock($limit - 1));
        $this->assertFalse(BotMonitor::isWithinBlock($limit));
        // jamais piégée, ou piégée avant que la date ne soit enregistrée
        $this->assertFalse(BotMonitor::isWithinBlock(null));
    }

    public function testRecentlyTrappedIpIsBlocked(): void
    {
        $this->assertTrue($this->monitorReturningAge('3600')->isBlocked());
    }

    public function testIpTrappedLongAgoIsServed(): void
    {
        $this->assertFalse($this->monitorReturningAge((string) (BotMonitor::BLOCK_DAYS * 86400 + 1))->isBlocked());
    }

    public function testIpWithoutTrapDateIsServed(): void
    {
        $this->assertFalse($this->monitorReturningAge(null)->isBlocked());
    }

    public function testUnknownIpIsServed(): void
    {
        $this->assertFalse($this->monitorReturningAge(false)->isBlocked());
    }

    public function testRequestWithoutValidIpIsServedWithoutQuery(): void
    {
        $_SERVER['REMOTE_ADDR'] = 'pas une ip';
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method('prepare');

        $this->assertFalse((new BotMonitor($pdo))->isBlocked());
    }

    public function testDatabaseFailureServesThePageAndLogs(): void
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException(new \PDOException('Unknown column honeypot_at'));
        $logs = new TestHandler();

        $this->assertFalse((new BotMonitor($pdo, new Logger('test', [$logs])))->isBlocked());
        $this->assertTrue($logs->hasWarningThatContains('isBlocked'));
    }

    public function testSearchEngineInTheTrapIsLogged(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)';
        $logs = new TestHandler();

        (new BotMonitor($this->pdoAcceptingWrites(), new Logger('test', [$logs])))->recordHoneypot();

        $this->assertTrue($logs->hasWarningThatContains('Bing'));
    }

    public function testBrowserInTheTrapIsNotLogged(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = self::FIREFOX;
        $logs = new TestHandler();

        (new BotMonitor($this->pdoAcceptingWrites(), new Logger('test', [$logs])))->recordHoneypot();

        $this->assertFalse($logs->hasWarningRecords());
    }

    protected function _before(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
    }

    protected function _after(): void
    {
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']);
    }

    /**
     * BotMonitor dont la lecture rend l'âge donné, tel que PDO le rend : chaîne, null
     * (honeypot_at vide) ou false (aucune ligne).
     */
    private function monitorReturningAge(string|false|null $age): BotMonitor
    {
        $stmt = $this->createStub(PDOStatement::class);
        $stmt->method('fetchColumn')->willReturn($age);
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        return new BotMonitor($pdo);
    }

    private function pdoAcceptingWrites(): PDO
    {
        $stmt = $this->createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        return $pdo;
    }

    /** @return array<string, mixed> */
    private function row(?string $family, int $hits, int $peak = 1): array
    {
        return [
            'honeypot_triggered' => 0,
            'bot_family' => $family,
            'is_crawler_detect' => $family === null ? 0 : 1,
            'hit_count' => $hits,
            'peak_hits' => $peak,
        ];
    }
}
