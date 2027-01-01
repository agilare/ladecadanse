<?php

require_once("../../app/bootstrap.php");

// 'logo' : fichier de web/content/, facultatif ; 'logo_dark' : logo clair, à poser sur un fond foncé ;
// 'description' : facultative
$links = [
    [
        'url' => 'https://www.raggasessions.ch/',
        'name' => 'Raggasessions.ch',
        'description' => 'Agenda de concerts et soirées reggae en Suisse',
        'logo' => 'raggasessions.png',
    ],
    [
        'url' => 'https://reprezent.ch/',
        'name' => 'Reprezent',
        'description' => 'Actualité du hip hop en Suisse Romande',
        'logo' => 'reprezent.png',
    ],
    [
        'url' => 'https://womeninthecity-geneva.ch/',
        'name' => "womeninthecity-geneva.ch - Balade d'un autre genre",
        'description' => 'Partir sur les traces de femmes qui ont marqué l’Histoire de la Cité via une application mobile téléchargeable gratuitement',
        'logo' => 'women-in-the-city.png',
    ],
    [
        'url' => 'https://grandconseildelanuit.ch/',
        'name' => 'Grand Conseil de la Nuit (GCN)',
        'description' => 'Association qui s’intéresse à la vie nocturne à Genève',
    ],
    [
        'url' => 'https://lapetitesouris.club1.fr/',
        'name' => 'La Petite Souris',
        'description' => 'Calendrier participatif d’événements, un peu partout en France',
        'logo' => 'la-petite-souris.png',
    ],
    [
        'url' => 'https://optf.ch/',
        'name' => 'OPTF',
        'description' => 'Agenda culturel de l’arc jurassien et de Bienne',
        'logo' => 'optf.png',
        'logo_dark' => true,
    ],
];

$page_titre = "liens";
$page_description = "Liens";
include("../_header.inc.php");
?>

<main id="contenu" class="colonne">
	<header id="entete_contenu">
		<h1>Liens</h1>
        <div class="spacer"></div>
	</header>

	<article class="rubrique">
        <ul class="links">
            <?php foreach ($links as $link) : ?>
                <li>
                    <a href="<?= sanitizeForHtml($link['url']) ?>" rel="external" target="_blank">
                        <span class="links-logo<?= !empty($link['logo_dark']) ? ' links-logo-dark' : '' ?>">
                            <?php if (isset($link['logo'])) : ?>
                                <img src="/web/content/<?= sanitizeForHtml($link['logo']) ?>" alt="">
                            <?php else : ?>
                                <i class="fa fa-globe" aria-hidden="true"></i>
                            <?php endif; ?>
                        </span>
                        <span class="links-text">
                            <span class="links-name"><?= sanitizeForHtml($link['name']) ?></span>
                            <?php if (isset($link['description'])) : ?>
                                <span class="links-description"><?= sanitizeForHtml($link['description']) ?></span>
                            <?php endif; ?>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="links-credit">Dessin de La Petite Souris : Acacio Ortas, sous licence <a href="https://creativecommons.org/licenses/by/4.0/deed.fr" rel="license external" target="_blank">CC BY 4.0</a> (recadré)</p>
    </article>
</main>

<div id="colonne_gauche" class="colonne">
<?php include("../event/_navigation_calendrier.inc.php"); ?>
</div>

<div id="colonne_droite" class="colonne">
</div>

<?php
include("../_footer.inc.php");
?>
