<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Ladecadanse\Security\AuthenticationFailure;
use Ladecadanse\Security\Authenticator;
use Ladecadanse\UserLevel;
use PDO;
use PDOStatement;
use Psr\Log\NullLogger;

/**
 * Vérification d'un couple identifiant / mot de passe — `authenticate()`.
 *
 * Le chemin le plus sensible du site, resté sans test tant que la vérification, l'ouverture
 * de session et les redirections tenaient dans une seule méthode terminée par exit() (#218).
 *
 * PDO est bouchonné : le SELECT rend les comptes fournis, les UPDATE sont journalisés.
 */
final class AuthenticatorTest extends Unit
{
    private const string PASSWORD = 'correct horse';

    /** @var list<array{sql: string, params: array<string, mixed>}> */
    private array $updates = [];

    /** @var array<string, mixed> paramètres du SELECT */
    private array $selectParams = [];

    protected function _before(): void
    {
        $this->updates = [];
        $this->selectParams = [];
        unset($_SESSION);
    }

    public function testUnMotDePasseJusteEstReconnu(): void
    {
        $result = $this->authenticator([$this->account(password_hash(self::PASSWORD, PASSWORD_DEFAULT))])
            ->authenticate('camille', self::PASSWORD);

        $this->assertTrue($result->isSuccess());
        $this->assertNull($result->failure);
        $this->assertSame(UserLevel::ACTOR, $result->userLevel());

        // la connexion est datée, le hash déjà à niveau n'est pas réécrit
        $this->assertCount(1, $this->updates);
        $this->assertStringContainsString('last_login = NOW()', $this->updates[0]['sql']);
        $this->assertArrayNotHasKey(':hash', $this->updates[0]['params']);
    }

    public function testUnMotDePasseFauxEstRefuse(): void
    {
        $result = $this->authenticator([$this->account(password_hash(self::PASSWORD, PASSWORD_DEFAULT))])
            ->authenticate('camille', 'autre chose');

        $this->assertFalse($result->isSuccess());
        $this->assertSame(AuthenticationFailure::WrongPassword, $result->failure);
        $this->assertSame([], $this->updates);
    }

    public function testUnCompteIntrouvableEstRefuse(): void
    {
        $result = $this->authenticator([])->authenticate('camille', self::PASSWORD);

        $this->assertSame(AuthenticationFailure::AccountNotFound, $result->failure);
        $this->assertSame([], $this->updates);
    }

    /** Une adresse partagée n'identifie personne, même si le mot de passe est celui d'un des comptes. */
    public function testUnEmailPartageParDeuxComptesEstAmbigu(): void
    {
        $hash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);

        $result = $this->authenticator([$this->account($hash), ['idPersonne' => 8, 'pseudo' => 'sacha'] + $this->account($hash)])
            ->authenticate('duo@example.org', self::PASSWORD);

        $this->assertSame(AuthenticationFailure::AmbiguousEmail, $result->failure);
        $this->assertSame('duo@example.org', $this->selectParams[':email'] ?? null);
        $this->assertSame([], $this->updates);
    }

    /** Un identifiant qui n'est pas une adresse ne cherche que dans les pseudos. */
    public function testUnIdentifiantNeChercheQueParmiLesPseudos(): void
    {
        $this->authenticator([])->authenticate('camille', self::PASSWORD, UserLevel::AUTHOR);

        $this->assertSame([':pseudo' => 'camille', ':groupe' => UserLevel::AUTHOR], $this->selectParams);
    }

    /** Le stockage historique est remis à niveau à la seule occasion où le mot de passe est connu en clair. */
    public function testUnCompteEncoreEnSha1EstReconnuEtRemisANiveau(): void
    {
        $gds = 'ancien-sel';
        $legacyHash = hash('sha1', $gds . hash('sha1', self::PASSWORD));

        $result = $this->authenticator([$this->account($legacyHash, $gds)])->authenticate('camille', self::PASSWORD);

        $this->assertTrue($result->isSuccess());
        $this->assertCount(1, $this->updates);
        $this->assertStringContainsString("gds = ''", $this->updates[0]['sql']);

        $newHash = $this->updates[0]['params'][':hash'];
        $this->assertTrue(password_verify(self::PASSWORD, $newHash));
        $this->assertFalse(password_needs_rehash($newHash, PASSWORD_DEFAULT));
        // la session s'ouvrira sur le nouveau hash : son empreinte doit être celle de la base
        $this->assertSame($newHash, $result->account()['mot_de_passe']);
    }

    public function testUnMauvaisMotDePasseSurUnCompteEnSha1EstRefuse(): void
    {
        $legacyHash = hash('sha1', 'ancien-sel' . hash('sha1', self::PASSWORD));

        $result = $this->authenticator([$this->account($legacyHash, 'ancien-sel')])->authenticate('camille', 'autre chose');

        $this->assertSame(AuthenticationFailure::WrongPassword, $result->failure);
        $this->assertSame([], $this->updates);
    }

    /** Hors bornes, la base n'est pas interrogée. */
    public function testUneSaisieHorsBornesNInterrogePasLaBase(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method('prepare');

        $result = (new Authenticator($pdo, new NullLogger()))->authenticate('c', self::PASSWORD);

        $this->assertSame(AuthenticationFailure::AccountNotFound, $result->failure);
    }

    /** Vérifier n'est pas ouvrir une session : c'est l'affaire de logIn(). */
    public function testNiLInstanciationNiLaVerificationNeTouchentALaSession(): void
    {
        $this->authenticator([$this->account(password_hash(self::PASSWORD, PASSWORD_DEFAULT))])
            ->authenticate('camille', self::PASSWORD);

        $this->assertFalse(isset($_SESSION));
    }

    /**
     * @return array<string, mixed>
     */
    private function account(string $storedPassword, string $gds = ''): array
    {
        return [
            'idPersonne' => 7,
            'pseudo' => 'camille',
            'mot_de_passe' => $storedPassword,
            'groupe' => UserLevel::ACTOR,
            'region' => 'ge',
            'email' => 'duo@example.org',
            'gds' => $gds,
            'session_epoch' => 0,
        ];
    }

    /**
     * @param list<array<string, mixed>> $accounts ce que rend la recherche du compte
     */
    private function authenticator(array $accounts): Authenticator
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturnCallback(function (string $sql) use ($accounts): PDOStatement {
            $statement = $this->createStub(PDOStatement::class);
            $isSelect = str_starts_with(ltrim($sql), 'SELECT');

            $statement->method('execute')->willReturnCallback(function (array $params) use ($sql, $isSelect): bool {
                if ($isSelect)
                {
                    $this->selectParams = $params;
                }
                else
                {
                    $this->updates[] = ['sql' => $sql, 'params' => $params];
                }

                return true;
            });
            $statement->method('fetchAll')->willReturn($isSelect ? $accounts : []);

            return $statement;
        });

        return new Authenticator($pdo, new NullLogger());
    }
}
