<?php
/**
 * Le bloc « Sources des événements » des formulaires de lieu et d'organisateur (#313) : où
 * l'entité publie son agenda, pour qui saisit ses événements à sa place. Données internes,
 * réservées à l'équipe éditoriale : à n'inclure que sous `$current_user->canEditEditorFields`.
 *
 * Une ligne par source enregistrée, puis une ligne vide pour en ajouter une ; d'autres
 * s'ajoutent en enregistrant, la page n'a pas de JavaScript pour en créer à la volée.
 *
 * Attend, définie par la page :
 *
 * @var Ladecadanse\FicheEdition $event_sources_form  le formulaire, lieu ou organisateur
 */

use Ladecadanse\EventSourceForm;
use Ladecadanse\EventSourcePlatform;

$event_source_rows = $event_sources_form->getEventSources()->rows();
// la ligne d'ajout, toujours offerte
$event_source_rows[] = ['id' => 0, 'priority' => '', 'url' => '', 'platform' => '', 'note' => '', 'delete' => false, 'last_checked_at' => null];
?>

<fieldset class="event-sources">
    <legend>Sources des événements</legend>

    <div class="guideChamp">Où cette entité publie son agenda (site, Facebook, OpenAgenda, flux iCal…), pour saisir ses événements à sa place. Jamais affiché aux visiteurs.<br>
        Ordre : 1 pour la source principale, 2 pour la suivante… Laissé vide, la source passe après les autres</div>

    <?php foreach ($event_source_rows as $i => $source) :
        $prefix = "event_sources[$i]";
        $id_prefix = "event_sources_$i";
        $is_new = $source['id'] === 0;
    ?>
    <fieldset class="event-source">
        <legend><?= $is_new ? 'Ajouter une source' : 'Source ' . ($i + 1) ?></legend>

        <?php if (!$is_new) : ?>
            <input type="hidden" name="<?= $prefix ?>[id]" value="<?= (int) $source['id'] ?>" />
        <?php endif; ?>

        <?php /* type="text" et non "url" : le navigateur refuserait « www.usine.ch/agenda »,
                 que la validation accepte et complète en https:// */ ?>
        <p>
            <label for="<?= $id_prefix ?>_url">Adresse</label>
            <input type="text" inputmode="url" name="<?= $prefix ?>[url]" id="<?= $id_prefix ?>_url" size="50" maxlength="<?= EventSourceForm::URL_MAX ?>" value="<?= sanitizeForHtml($source['url']) ?>" />
            <?= $event_sources_form->getHtmlErreur(EventSourceForm::fieldName($i, 'url')) ?>
        </p>

        <p>
            <label for="<?= $id_prefix ?>_priority">Ordre</label>
            <input type="number" name="<?= $prefix ?>[priority]" id="<?= $id_prefix ?>_priority" class="event-source-priority" min="<?= EventSourceForm::PRIORITY_MIN ?>" max="<?= EventSourceForm::PRIORITY_MAX ?>" step="1" value="<?= sanitizeForHtml($source['priority']) ?>" />
            <?= $event_sources_form->getHtmlErreur(EventSourceForm::fieldName($i, 'priority')) ?>
        </p>

        <p>
            <label for="<?= $id_prefix ?>_platform">Plateforme</label>
            <select name="<?= $prefix ?>[platform]" id="<?= $id_prefix ?>_platform">
                <option value=""<?= $source['platform'] === '' ? ' selected' : '' ?>>Déduire de l'adresse</option>
                <?php foreach (EventSourcePlatform::cases() as $platform) : ?>
                    <option value="<?= $platform->value ?>"<?= $source['platform'] === $platform->value ? ' selected' : '' ?>><?= sanitizeForHtml($platform->label()) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $event_sources_form->getHtmlErreur(EventSourceForm::fieldName($i, 'platform')) ?>
        </p>

        <p>
            <label for="<?= $id_prefix ?>_note">Note</label>
            <input type="text" name="<?= $prefix ?>[note]" id="<?= $id_prefix ?>_note" size="50" maxlength="<?= EventSourceForm::NOTE_MAX ?>" value="<?= sanitizeForHtml($source['note']) ?>" placeholder="ex. programme PDF publié le 1er du mois" />
            <?= $event_sources_form->getHtmlErreur(EventSourceForm::fieldName($i, 'note')) ?>
        </p>

        <?php if (!$is_new) : ?>
            <p>
                <input type="checkbox" name="<?= $prefix ?>[delete]" id="<?= $id_prefix ?>_delete" value="1"<?= $source['delete'] ? ' checked' : '' ?> />
                <label class="continu" for="<?= $id_prefix ?>_delete">Supprimer cette source</label>
            </p>
            <?php if ($source['last_checked_at'] !== null) : ?>
                <div class="guideChamp">Consultée le <?= sanitizeForHtml(date('d.m.Y', (int) strtotime($source['last_checked_at']))) ?></div>
            <?php endif; ?>
        <?php endif; ?>
    </fieldset>
    <?php endforeach; ?>
</fieldset>
