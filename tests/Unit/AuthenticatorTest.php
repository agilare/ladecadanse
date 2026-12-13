<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Ladecadanse\Security\AuthenticationFailure;
use Ladecadanse\Security\Authenticator;
use Ladecadanse\Security\RememberTokens;
use Ladecadanse\UserLevel;
use Ladecadanse\UserRepository;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;

/**
 * Vérification d'un couple identifiant / mot de passe — `authenticate()`.
 *
 * Le chemin le plus sensible du site, resté sans test tant que la vérification, l'ouverture
 * de session et les redirections tenaient dans une seule méthode terminée par exit() (#218).
 *
 * Le dépôt des comptes est bouchonné (#310) : il rend les comptes fournis, et les tests
 * disent ce qu'ils attendent qu'on y écrive.
 */
final class AuthenticatorTest extends Unit
{
    private const string PASSWORD = 'correct horse';

    private UserRepository&MockObject $users;

    protected function _before(): void
    {
        $this->users = $this->createMock(UserRepository::class);
        unset($_SESSION);
    }

    public function testUnMotDePasseJusteEstReconnu(): void
    {
        $this->givenAccounts([$this->account(password_hash(self::PASSWORD, PASSWORD_DEFAULT))]);
        // la connexion est datée, le hash déjà à niveau n'est pas réécrit
        $this->users->expects($this->once())->method('recordLogin')->with(7);

        $result = $this->authenticator()->authenticate('camille', self::PASSWORD);

        $this->assertTrue($result->isSuccess());
        $this->assertNull($result->failure);
        $this->assertSame(UserLevel::ACTOR, $result->userLevel());
    }

    public function testUnMotDePasseFauxEstRefuse(): void
    {
        $this->givenAccounts([$this->account(password_hash(self::PASSWORD, PASSWORD_DEFAULT))]);
        $this->users->expects($this->never())->method('recordLogin');

        $result = $this->authenticator()->authenticate('camille', 'autre chose');

        $this->assertFalse($result->isSuccess());
        $this->assertSame(AuthenticationFailure::WrongPassword, $result->failure);
    }

    public function testUnCompteIntrouvableEstRefuse(): void
    {
        $this->givenAccounts([]);
        $this->users->expects($this->never())->method('recordLogin');

        $result = $this->authenticator()->authenticate('camille', self::PASSWORD);

        $this->assertSame(AuthenticationFailure::AccountNotFound, $result->failure);
    }

    /** Une adresse partagée n'identifie personne, même si le mot de passe est celui d'un des comptes. */
    public function testUnEmailPartageParDeuxComptesEstAmbigu(): void
    {
        $hash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);

        $this->users->expects($this->once())->method('findActiveByLogin')
            ->with('duo@example.org', true, UserLevel::MEMBER)
            ->willReturn([$this->account($hash), ['idPersonne' => 8, 'pseudo' => 'sacha'] + $this->account($hash)]);
        $this->users->expects($this->never())->method('recordLogin');

        $result = $this->authenticator()->authenticate('duo@example.org', self::PASSWORD);

        $this->assertSame(AuthenticationFailure::AmbiguousEmail, $result->failure);
    }

    /** Un identifiant qui n'est pas une adresse ne cherche que dans les noms d'utilisateur. */
    public function testUnIdentifiantNeChercheQueParmiLesPseudos(): void
    {
        $this->users->expects($this->once())->method('findActiveByLogin')
            ->with('camille', false, UserLevel::AUTHOR)
            ->willReturn([]);

        $this->authenticator()->authenticate('camille', self::PASSWORD, UserLevel::AUTHOR);
    }

    /** Le stockage historique est remis à niveau à la seule occasion où le mot de passe est connu en clair. */
    public function testUnCompteEncoreEnSha1EstReconnuEtRemisANiveau(): void
    {
        $gds = 'ancien-sel';
        $this->givenAccounts([$this->account(hash('sha1', $gds . hash('sha1', self::PASSWORD)), $gds)]);

        $newHash = null;
        $this->users->expects($this->once())->method('recordLogin')
            ->willReturnCallback(function (int $userId, ?string $hash = null) use (&$newHash): void {
                $this->assertSame(7, $userId);
                $newHash = $hash;
            });

        $result = $this->authenticator()->authenticate('camille', self::PASSWORD);

        $this->assertTrue($result->isSuccess());
        $this->assertIsString($newHash);
        $this->assertTrue(password_verify(self::PASSWORD, $newHash));
        $this->assertFalse(password_needs_rehash($newHash, PASSWORD_DEFAULT));
        // la session s'ouvrira sur le nouveau hash : son empreinte doit être celle de la base
        $this->assertSame($newHash, $result->account()['mot_de_passe']);
    }

    public function testUnMauvaisMotDePasseSurUnCompteEnSha1EstRefuse(): void
    {
        $this->givenAccounts([$this->account(hash('sha1', 'ancien-sel' . hash('sha1', self::PASSWORD)), 'ancien-sel')]);
        $this->users->expects($this->never())->method('recordLogin');

        $result = $this->authenticator()->authenticate('camille', 'autre chose');

        $this->assertSame(AuthenticationFailure::WrongPassword, $result->failure);
    }

    /** Hors bornes, la base n'est pas interrogée. */
    public function testUneSaisieHorsBornesNInterrogePasLaBase(): void
    {
        $this->users->expects($this->never())->method('findActiveByLogin');

        $result = $this->authenticator()->authenticate('c', self::PASSWORD);

        $this->assertSame(AuthenticationFailure::AccountNotFound, $result->failure);
    }

    /** Vérifier n'est pas ouvrir une session : c'est l'affaire de logIn(). */
    public function testNiLInstanciationNiLaVerificationNeTouchentALaSession(): void
    {
        $this->givenAccounts([$this->account(password_hash(self::PASSWORD, PASSWORD_DEFAULT))]);

        $this->authenticator()->authenticate('camille', self::PASSWORD);

        $this->assertFalse(isset($_SESSION));
    }

    /**
     * @param list<array<string, mixed>> $accounts ce que rend la recherche du compte
     */
    private function givenAccounts(array $accounts): void
    {
        $this->users->method('findActiveByLogin')->willReturn($accounts);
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

    private function authenticator(): Authenticator
    {
        return new Authenticator($this->users, $this->createStub(RememberTokens::class), new NullLogger());
    }
}
