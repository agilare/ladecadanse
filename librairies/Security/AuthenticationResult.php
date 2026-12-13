<?php

declare(strict_types=1);

namespace Ladecadanse\Security;

use LogicException;

/**
 * Issue d'une vérification identifiant / mot de passe : le compte reconnu, ou le motif du refus.
 */
final class AuthenticationResult
{
    /**
     * @param array<string, mixed>|null $account ligne de `personne`, null en cas d'échec
     */
    private function __construct(
        private readonly ?array $account,
        public readonly ?AuthenticationFailure $failure,
    )
    {
    }

    /**
     * @param array<string, mixed> $account
     */
    public static function succeeded(array $account): self
    {
        return new self($account, null);
    }

    public static function failed(AuthenticationFailure $failure): self
    {
        return new self(null, $failure);
    }

    public function isSuccess(): bool
    {
        return $this->account !== null;
    }

    /** Niveau du compte reconnu (voir UserLevel). */
    public function userLevel(): int
    {
        return (int) $this->account()['groupe'];
    }

    /**
     * @internal lu par la classe qui ouvre la session, pas par les pages
     *
     * @return array<string, mixed>
     */
    public function account(): array
    {
        if ($this->account === null)
        {
            throw new LogicException('No account on a failed authentication.');
        }

        return $this->account;
    }
}
