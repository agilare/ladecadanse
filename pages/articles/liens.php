<?php

require_once("../../app/bootstrap.php");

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
        <ul>
            <li><a href="https://www.raggasessions.ch/" rel="external" target="_blank">Raggasessions.ch</a> : agenda de concerts et soirées reggae en Suisse</li>
            <li><a href="https://reprezent.ch/" rel="external" target="_blank">Reprezent</a> : actualité du hip hop en Suisse Romande</li>
            <li><a href="https://womeninthecity-geneva.ch/" rel="external" target="_blank">womeninthecity-geneva.ch - Balade d'un autre genre</a> :  partir sur les traces de femmes qui ont marqué l’Histoire de la Cité via une application mobile téléchargeable gratuitement</li>
            <li><a href="https://grandconseildelanuit.ch/" rel="external" target="_blank">Grand Conseil de la Nuit (GCN)</a> : association qui s’intéresse à la vie nocturne à Genève</li>
        </ul>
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
