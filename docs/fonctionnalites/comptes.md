# Comptes

Les quatre pages de compte — connexion, inscription, réinitialisation du mot de passe, déconnexion — vivent sous `user/`, avec le profil (`user/dashboard.php`). Elles partagent la même mécanique : traitement complet avant la première ligne de HTML, jeton de formulaire comparé par `hash_equals()` — une soumission sans jeton est refusée même quand la session n'en porte pas encore, deux chaînes vides n'étant plus tenues pour égales (`SecurityToken::check()`) —, pot de miel, erreurs rassemblées dans un récapitulatif en haut de page et champs fautifs marqués `champ_errone` / `aria-invalid`. La feuille `web/css/compte.css` leur donne largeur, centrage et grille libellé/champ communes.

| Page | Fichier |
| --- | --- |
| Connexion | `user/login.php` |
| Inscription | `user/register.php` |
| Mot de passe oublié (demande) | `user/reset.php` |
| Nouveau mot de passe (lien reçu) | `user/reset2.php` |
| Déconnexion | `user/logout.php` |
| Profil | `user/dashboard.php` |

## Mot de passe

Les règles sont portées par [`Ladecadanse\Utils\PasswordPolicy`](../../librairies/Utils/PasswordPolicy.php) :

- de **10 à 100 caractères** ;
- **au moins un chiffre** ;
- les deux saisies identiques ;
- absent de la liste des mots de passe refusés ;
- pas un simple dérivé d'un mot du contexte du site.

La liste est `resources/bad_p.txt` : 19 999 entrées venant de [tarraschk/richelieu](https://github.com/tarraschk/richelieu) (mots de passe français les plus courants, issus de fuites publiques, CC BY 4.0), plus les quelques entrées propres au site qui n'y figuraient pas — dont les « qwertz » du clavier suisse. Elle n'est chargée qu'une fois par requête, et seulement si les règles précédentes sont satisfaites : elle ne dirait rien de plus sur un mot de passe déjà refusé. Si le fichier est illisible, les autres règles s'appliquent quand même et l'incident part dans le log — une inscription ne doit pas échouer là-dessus.

Aucune fuite générale ne contient les mots propres au site et à sa région — « ladecadanse », « servette », « pâquis » — que des membres genevois, vaudois ou de France voisine sont susceptibles de choisir. Ils vivent dans `resources/bad_p_context.txt`, en orthographe naturelle. La comparaison exacte ne servirait à rien ici : ces mots font souvent moins de 10 caractères, et ce sont leurs dérivés que l'on choisit (`Servette1890!`, `p@quis2024`, `GeneveCarouge`). Le mot de passe est donc normalisé : minuscules, accents retirés, leet courant défait (`@`/`4` → a, `3` → e, `0` → o, `1`/`!` → i ou l…), chiffres et symboles écartés. Il est refusé si ce qui reste est une racine, ou deux racines accolées. On ne cherche pas une racine *contenue* dans le mot de passe, sinon une phrase comme `automne-a-geneve-sous-la-pluie` serait refusée. Les racines de moins de 3 lettres une fois normalisées sont ignorées : elles produiraient surtout des faux positifs par concaténation.

Le changement de mot de passe depuis le profil (`user/pwd-edit.php`, #249) applique les mêmes règles. Il demande le mot de passe actuel pour son propre compte, superadmin compris ; le superadmin seul change celui d'un autre compte, sans le connaître. Les champs portent `autocomplete="username"`, `current-password` et `new-password`, sans quoi les gestionnaires de mots de passe ne reconnaissent pas un formulaire de changement. La date du changement est gardée dans `personne.password_updated` — écrite aussi à l'inscription et à la réinitialisation, `NULL` pour les comptes d'avant la 3.14.0 — et la fiche de profil l'affiche, arrondie à l'année, sans alerte d'ancienneté : la rotation forcée est déconseillée (NIST SP 800-63B).

Rien n'est vérifié rétroactivement : un mot de passe existant qui ne satisferait plus les règles reste valable jusqu'à son prochain changement.

## Réinitialisation

Une demande (`user/reset.php`) n'aboutit que pour un compte **actif**, c'est-à-dire `statut = 'actif'`. C'est le filtre qu'Authenticator applique à la connexion : réinitialiser un autre compte laisserait la personne bloquée à l'écran suivant. Un compte désactivé ou encore en attente ne reçoit donc pas de lien, et aucune demande n'est enregistrée pour lui.

Le message affiché est le même dans tous les cas — compte trouvé ou non, actif ou non. La page ne dit jamais si un compte existe.

Le lien reçu vaut **24 h**. Son jeton vient de `random_bytes(32)`. Jusqu'à la 3.13.0, c'était un sha256 calculé sur un sel écrit en dur dans ce dépôt public, une graine que l'attaquant connaît — l'adresse ou le nom d'utilisateur visé — et `random_int(0, 1000)` pour tout aléa : un millier de valeurs à essayer en 24 h, sans limitation sur `reset2.php`, suffisait à prendre un compte dont on connaissait l'adresse.

Sur `user/reset2.php` :

- la liste des comptes réinitialisables est établie une fois, avant le traitement, pour les deux formes de demande (par identifiant ou par email) ; affichage et contrôle du POST lisent la même liste et ne peuvent pas diverger ;
- un candidat unique s'impose de lui-même, sans champ caché à falsifier. Le choix n'est demandé — donc l'erreur possible — que si plusieurs comptes actifs partagent l'adresse ;
- liste vide (compte désactivé entre la demande et le clic) : message explicite, pas de formulaire ;
- jeton absent, mal formé (lien coupé par un client de messagerie) ou expiré : « demande invalide ». Ces trois cas se valent, et aucun ne lève d'erreur.

## Rester connecté-e

La case du formulaire de connexion pose le cookie `ladecadanse_remember`, valable **30 jours** et prolongé à chaque retour. Chaque appareil a son jeton, une ligne de la table `remember_token` (`Ladecadanse\Security\RememberTokens`) : se connecter sur le téléphone ne déconnecte plus l'ordinateur, ce que faisait l'ancienne colonne unique `personne.cookie`.

Le cookie porte `selector:validator`. Le selector retrouve la ligne ; du validator, la table ne garde que l'empreinte SHA-256, si bien qu'une fuite de la base ne livre aucun jeton utilisable. Le validator est renouvelé à chaque retour par le cookie, qui met aussi `last_login` à jour : c'est sur cette date que se mesure l'[inactivité d'un compte](vie-privee.md#comptes-inactifs).

Un jeton disparaît :

- à la déconnexion, pour l'appareil qui se déconnecte seulement ;
- au changement de mot de passe, par `user/pwd-edit.php` ou par une réinitialisation, pour **tous** les appareils du compte (`Authenticator::revokeRememberedDevices()`). L'appareil depuis lequel la personne change le sien reçoit un jeton neuf ;
- à l'anonymisation du compte ;
- à son expiration, au fil des connexions suivantes ;
- par « Se déconnecter des autres appareils », voir ci-dessous.

## Se déconnecter des autres appareils

Le profil (`user/dashboard.php`) dit sur combien d'appareils la connexion est mémorisée, et propose de fermer toutes les autres (`Authenticator::logoutOtherDevices()`). Supprimer les jetons ne suffit pas : une session déjà ouverte sur un autre appareil survivrait jusqu'à une heure d'inactivité, et indéfiniment tant qu'on y navigue. Le compteur `personne.session_epoch`, copié en session à la connexion, est donc incrémenté ; `restoreUserContext()` ferme toute session dont la copie ne correspond plus.

L'appareil qui le demande reste connecté, avec un jeton neuf s'il était mémorisé. Un administrateur qui gère la fiche peut faire de même pour un compte compromis : le compte est alors déconnecté de tous ses appareils, sans que la session de l'administrateur soit touchée.

## Déconnexion

`user/logout.php` n'accepte que **POST**, avec un jeton. Toute autre requête repart en `303` vers l'accueil sans rien détruire, et sans dire si une session était ouverte.

Le point d'entrée reste nécessaire — la session est côté serveur, le cookie est `HttpOnly` — mais une déconnexion en GET partait toute seule au moindre préchargement de lien (navigateur, antivirus, scanner d'e-mail) et s'imposait depuis n'importe quel site tiers.

Le jeton `form_token_user_logout` est déposé en session par `_header.inc.php` et vaut **pour toute la session**, et non par affichage comme sur `user/login.php` : le bouton « Sortir » est rendu sur toutes les pages, donc dans tous les onglets ouverts, et un jeton à usage unique bloquerait la déconnexion depuis un onglet resté en arrière-plan.

`Authenticator::logout()` efface aussi le cookie « Rester connecté-e » et le jeton de cet appareil. Son `setcookie()` doit porter le `path` explicitement : sans lui, PHP retombe sur le répertoire du script appelant, donc `/user`, et le cookie posé sur `/` survit — Authenticator rouvre alors une session à la requête suivante. Trois cas sont verrouillés dans `tests/Site/UserLogoutCest.php`, dont celui-là.
