# Analyse statique du code

Les analyseurs de code PHP se lancent par Composer. Le [README](../../README.md#analyse-du-code) en donne la liste et les commandes ; ce fichier-ci dit comment les lire.

Points communs :

- ils sont configurés pour la version de PHP requise (8.4) ;
- le niveau d'analyse est réglé aussi haut que possible, mais pas trop, pour ne pas relever les erreurs dues à l'ancienneté du code ; certaines erreurs peu ou pas pertinentes sont ignorées ;
- les répertoires `vendor`, `var`, etc. sont ignorés.

## PHPStan

```sh
$ composer phpstan
```

Les erreurs nombreuses et peu importantes sont ignorées via `phpstan-baseline.neon`.

## Rector

Aperçu, sans modifier les fichiers :

```sh
$ composer rector:dry-run
```

## Swiss Knife

Outils d'appoint, séparés de Rector (`rector/swiss-knife`, qui remplace `rector/jack`, abandonné). Lancé sans argument, il liste ses commandes :

```sh
$ ./vendor/bin/swiss-knife
```

Dépendances Composer :

- `breakpoint` : échoue si plus de 5 paquets sont en retard (seuil réglable par `--limit`) ;
- `open-versions --dry-run` : assouplit les contraintes vers la version suivante ;
- `raise-to-installed --dry-run` : aligne `composer.json` sur les versions installées.

Sans `--dry-run`, les deux dernières modifient `composer.json`.

Code, en lecture seule :

- `duplicated-code pages librairies app` : copier-coller, utile avant d'extraire du code commun ;
- `check-commented-code pages librairies app` : code laissé en commentaire ; bruyant, tout bloc de plus de 5 lignes de commentaires est relevé, y compris de la prose.

`finalize-classes` et `privatize-constants` réécrivent le code : ne les lancer que pour un commit dédié, à relire.

## Psalm

```sh
$ composer psalm
```

Doit rester vert : les problèmes connus sont dans `psalm-baseline.xml`, à régénérer avec `./vendor/bin/psalm --set-baseline=psalm-baseline.xml` après une montée de version.

Les globales du legacy (`$connector`, `$glo_*`, `$rep_*`…) sont déclarées dans la section `<globals>` de `psalm.xml` : l'ajout d'une globale dans `app/config.php` ou `app/bootstrap.php` implique de l'y déclarer aussi.

### Analyse de teinte

Recherche de données utilisateur atteignant un point sensible : SQL, `include`, en-têtes, requêtes réseau… Complémentaire de PHPStan, qui ne fait pas ce type d'analyse :

```sh
$ composer psalm:taint
```

Attention au bruit : l'essentiel des résultats est du `TaintedHtml`/`TaintedTextWithQuotes` sur le vieux code d'affichage. Les catégories à regarder en priorité sont `TaintedSql`, `TaintedFile`, `TaintedSSRF`, `TaintedHeader` et `TaintedCookie`.

Deux `TaintedSql` restent, ancrés sur le sink et donc non supprimables via `@psalm-suppress` (constaté le 26.10.2026) :

- sur `DbConnector::query()`, tracé jusqu'au nom d'image concaténé par `event/edit.php` : ce nom est relu en base, pas saisi ;
- sur `DbConnectorPdo::prepare()`, tracé jusqu'au sens du tri d'`admin/users.php`, passé à `Personne::getPersonnes()` : la valeur n'est filtrée que comme alphanumérique, ce qui exclut espaces et guillemets mais pas une valeur absurde, qui ferait échouer la requête. Une liste blanche `asc` / `desc` le ferait taire.

Celui de `user/edit.php`, faux positif sur les *clés* de `$champs`, a disparu avec la réécriture de la page en PDO à colonnes littérales (#120).

## PHPCompatibility

Disponible de PHP 8.0 à 8.4. Pour 8.4 :

```sh
$ composer sniffer:php84
```

> [!NOTE]
> `squizlabs/php_codesniffer` reste volontairement sur la branche `^3.13` : la version 4.0 n'est pour l'instant supportée que par une version alpha de `phpcompatibility/php-compatibility` (`10.0.0-alpha2`). À réévaluer quand une version stable sortira.
