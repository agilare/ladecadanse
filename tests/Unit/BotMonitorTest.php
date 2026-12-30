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
 * des IP passées par le piège ou qui dépassent le débit permis.
 */
final class BotMonitorTest extends Unit
{
    private const FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:131.0) Gecko/20100101 Firefox/131.0';
    private const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    private const SERVE = [BotMonitor::VERDICT_SERVE, 0];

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

    public function testRecentlyTrappedIpIsRefused(): void
    {
        $this->assertSame([BotMonitor::VERDICT_TRAPPED, 0], $this->monitorReading($this->verdictRow(trapAge: 3600))->verdict(true, false));
    }

    public function testIpTrappedLongAgoIsServed(): void
    {
        $row = $this->verdictRow(trapAge: BotMonitor::BLOCK_DAYS * 86400 + 1);

        $this->assertSame(self::SERVE, $this->monitorReading($row)->verdict(true, false));
    }

    public function testIpWithoutTrapDateIsServed(): void
    {
        $this->assertSame(self::SERVE, $this->monitorReading($this->verdictRow())->verdict(true, false));
    }

    public function testUnknownIpIsServed(): void
    {
        $this->assertSame(self::SERVE, $this->monitorReading(false)->verdict(true, true));
    }

    public function testTrapIsIgnoredWhileItsRefusalIsOff(): void
    {
        $this->assertSame(self::SERVE, $this->monitorReading($this->verdictRow(trapAge: 3600))->verdict(false, true));
    }

    public function testTrapOutranksRate(): void
    {
        $row = $this->verdictRow(trapAge: 3600, windowHits: BotMonitor::RATE_LIMIT);

        $this->assertSame([BotMonitor::VERDICT_TRAPPED, 0], $this->monitorReading($row)->verdict(true, true));
    }

    public function testRateLimitAllowsExactlyRateLimitPages(): void
    {
        // window_hits compte les pages déjà servies : à RATE_LIMIT, la suivante est refusée
        $this->assertFalse(BotMonitor::isOverLimit(BotMonitor::RATE_LIMIT - 1));
        $this->assertTrue(BotMonitor::isOverLimit(BotMonitor::RATE_LIMIT));
    }

    public function testConfiguredLimitReplacesTheDefault(): void
    {
        $row = $this->verdictRow(windowHits: 80, windowLeft: 240);

        $this->assertSame([BotMonitor::VERDICT_THROTTLED, 240], $this->monitorReading($row)->verdict(false, true, 80));
        $this->assertSame(self::SERVE, $this->monitorReading($row)->verdict(false, true, 81));
    }

    public function testInvalidLimitFallsBackToTheDefault(): void
    {
        // un seuil à 0 refuserait tout le monde
        $this->assertFalse(BotMonitor::isOverLimit(1, 0));
        $this->assertFalse(BotMonitor::isOverLimit(1, -5));
        $this->assertTrue(BotMonitor::isOverLimit(BotMonitor::RATE_LIMIT, 0));
    }

    public function testIpOverTheLimitIsThrottledUntilTheWindowEnds(): void
    {
        $row = $this->verdictRow(windowHits: BotMonitor::RATE_LIMIT, windowLeft: 240);

        $this->assertSame([BotMonitor::VERDICT_THROTTLED, 240], $this->monitorReading($row)->verdict(false, true));
    }

    public function testRetryAfterIsNeverZero(): void
    {
        $row = $this->verdictRow(windowHits: BotMonitor::RATE_LIMIT, windowLeft: 0);

        $this->assertSame([BotMonitor::VERDICT_THROTTLED, 1], $this->monitorReading($row)->verdict(false, true));
    }

    public function testRateIsIgnoredWhileItsRefusalIsOff(): void
    {
        $row = $this->verdictRow(windowHits: BotMonitor::RATE_LIMIT * 10);

        $this->assertSame(self::SERVE, $this->monitorReading($row)->verdict(true, false));
    }

    public function testBrowserOverTheLimitIsThrottledWithoutLookup(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = self::FIREFOX;
        $monitor = $this->monitorReading($this->verdictRow(windowHits: BotMonitor::RATE_LIMIT), 'crawl-192-0-2-10.googlebot.com');

        $this->assertSame(BotMonitor::VERDICT_THROTTLED, $monitor->verdict(false, true)[0]);
        $this->assertSame(0, $monitor->lookups);
    }

    public function testVerifiedGooglebotIsServedAndRemembered(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = self::GOOGLEBOT;
        $writes = [];
        $monitor = $this->monitorReading($this->verdictRow(windowHits: BotMonitor::RATE_LIMIT), 'crawl-192-0-2-10.googlebot.com', ['192.0.2.10'], $writes);

        $this->assertSame(self::SERVE, $monitor->verdict(false, true));
        $this->assertSame([[':verified' => 1, ':ip' => '192.0.2.10']], $writes);
    }

    public function testImpersonatedGooglebotIsThrottledAndRemembered(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = self::GOOGLEBOT;
        $writes = [];
        $monitor = $this->monitorReading($this->verdictRow(windowHits: BotMonitor::RATE_LIMIT), 'host.example.net', ['192.0.2.10'], $writes);

        $this->assertSame(BotMonitor::VERDICT_THROTTLED, $monitor->verdict(false, true)[0]);
        $this->assertSame([[':verified' => 0, ':ip' => '192.0.2.10']], $writes);
    }

    public function testPreviousVerificationIsNotRepeated(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = self::GOOGLEBOT;
        $served = $this->monitorReading($this->verdictRow(windowHits: BotMonitor::RATE_LIMIT, verified: 1));
        $refused = $this->monitorReading($this->verdictRow(windowHits: BotMonitor::RATE_LIMIT, verified: 0));

        $this->assertSame(self::SERVE, $served->verdict(false, true));
        $this->assertSame(BotMonitor::VERDICT_THROTTLED, $refused->verdict(false, true)[0]);
        $this->assertSame(0, $served->lookups + $refused->lookups);
    }

    public function testCrawlerConfirmation(): void
    {
        $google = ['.googlebot.com', '.google.com'];

        $this->assertTrue(BotMonitor::confirmsCrawler('66.249.64.32', 'crawl-66-249-64-32.googlebot.com.', ['66.249.64.32'], $google));
        // le nom inverse appartient à qui détient l'adresse : sans résolution directe concordante, rien n'est prouvé
        $this->assertFalse(BotMonitor::confirmsCrawler('192.0.2.10', 'crawl-66-249-64-32.googlebot.com', ['66.249.64.32'], $google));
        $this->assertFalse(BotMonitor::confirmsCrawler('192.0.2.10', 'googlebot.com.example.net', ['192.0.2.10'], $google));
        $this->assertFalse(BotMonitor::confirmsCrawler('192.0.2.10', 'fakegooglebot.com', ['192.0.2.10'], $google));
        // une IPv6 s'écrit de plusieurs façons
        $this->assertTrue(BotMonitor::confirmsCrawler('2001:4860:4801:10::1', 'crawl.googlebot.com', ['2001:4860:4801:0010:0:0:0:1'], $google));
    }

    public function testRequestWithoutValidIpIsServedWithoutQuery(): void
    {
        $_SERVER['REMOTE_ADDR'] = 'pas une ip';
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method('prepare');

        $this->assertSame(self::SERVE, (new BotMonitor($pdo))->verdict(true, true));
    }

    public function testDatabaseFailureServesThePageAndLogs(): void
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException(new \PDOException('Unknown column crawler_verified'));
        $logs = new TestHandler();

        $this->assertSame(self::SERVE, (new BotMonitor($pdo, new Logger('test', [$logs])))->verdict(true, true));
        $this->assertTrue($logs->hasWarningThatContains('verdict'));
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

    public function testShortPurgeSparesNotableAddresses(): void
    {
        $queries = [];
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturnCallback(function (string $sql) use (&$queries): PDOStatement {
            $queries[] = $sql;

            return $this->createStub(PDOStatement::class);
        });

        (new BotMonitor($pdo))->purge();

        $this->assertCount(3, $queries);
        foreach (['honeypot_triggered = 0', 'is_crawler_detect = 0', 'hit_count <= 20', 'error_hits < 10', 'INTERVAL 14 DAY'] as $condition) {
            $this->assertStringContainsString($condition, $queries[0]);
        }
    }

    public function testOrdinaryAddressIsBelowEveryDashboardThreshold(): void
    {
        // sinon la purge courte viderait la vue des rafales de ce qu'elle doit montrer
        $this->assertLessThan(BotMonitor::BURST_THRESHOLD, BotMonitor::ORDINARY_MAX_HITS);
        $this->assertLessThan(BotMonitor::RETENTION_DAYS, BotMonitor::RETENTION_DAYS_ORDINARY);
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
     * Ligne lue par verdict(), avec les types que rendent les prepares natifs.
     *
     * @return array<string, int|null>
     */
    private function verdictRow(?int $trapAge = null, int $windowHits = 0, int $windowLeft = 300, ?int $verified = null): array
    {
        return ['trap_age' => $trapAge, 'window_hits' => $windowHits, 'window_left' => $windowLeft, 'crawler_verified' => $verified];
    }

    /**
     * BotMonitor dont la lecture rend $row (false : aucune ligne), dont la résolution DNS rend
     * $host et $addresses sans réseau, et qui verse dans $writes les paramètres des écritures.
     *
     * @param array<string, int|null>|false $row
     * @param list<string> $addresses
     * @param list<array<string, mixed>> $writes
     */
    private function monitorReading(array|false $row, ?string $host = null, array $addresses = [], array &$writes = []): BotMonitor
    {
        $read = $this->createStub(PDOStatement::class);
        $read->method('fetch')->willReturn($row);
        $write = $this->createStub(PDOStatement::class);
        $write->method('execute')->willReturnCallback(function (array $params) use (&$writes): bool {
            $writes[] = $params;

            return true;
        });
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturnCallback(fn (string $sql) => str_starts_with($sql, 'UPDATE') ? $write : $read);

        return new class ($pdo, $host, $addresses) extends BotMonitor {
            public int $lookups = 0;

            /** @param list<string> $addresses */
            public function __construct(PDO $pdo, private readonly ?string $host, private readonly array $addresses)
            {
                parent::__construct($pdo);
            }

            protected function reverseLookup(string $ip): ?string
            {
                $this->lookups++;

                return $this->host;
            }

            protected function forwardLookup(string $host): array
            {
                $this->lookups++;

                return $this->addresses;
            }
        };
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
