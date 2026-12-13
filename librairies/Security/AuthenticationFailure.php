<?php

declare(strict_types=1);

namespace Ladecadanse\Security;

/**
 * Pourquoi un couple identifiant / mot de passe n'a pas ouvert de session.
 *
 * Le motif sert au journal et à la page de connexion ; celle-ci ne distingue pas
 * AccountNotFound de WrongPassword devant le visiteur, ce qui dirait quels comptes existent.
 */
enum AuthenticationFailure
{
    case AccountNotFound;
    case WrongPassword;
    /** L'adresse saisie est celle de plusieurs comptes : elle n'identifie personne. */
    case AmbiguousEmail;
}
