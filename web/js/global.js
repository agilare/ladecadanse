import { Shortcuts } from './shortcuts.js';
import { Mouseless } from './mouseless.js';

export const FADE_SPEED_MEDIUM_IN_MS = 400;
const FADE_SPEED_SHORT_IN_MS = 100;

export const AppGlobal =
{
    init : function init()
    {
        this.commonInteractions();
        this.mainNavigation();
        Forms.init();
        Events.init();
        Lieux.init();
        LieuInfo.init();
        HelpPopover.init();
        TimeEstimate.init();
        HomePage.init();
        Calendar.init();
        LatestAdded.init();
        Shortcuts.init();
        Mouseless.init();
    },
    commonInteractions : function bindEventsOfVariousInteractions()
    {
        $('.dropdown').click(function dropdownTarget()
        {
            $('#' + $(this).data('target')).toggle();
            return false;
        });

        if ('showPopover' in HTMLElement.prototype) {
            // Browsers with Popover API support (Safari 17+, Chrome 114+, Firefox 125+).
            // Position each popover below its trigger; re-run on scroll so it tracks
            // the button, and clean up the scroll listener when the popover closes.
            // Listened on document (toggle does not bubble, hence the capture phase): menus
            // inserted after load, such as a guest's favorites list, are covered too.
            document.addEventListener('toggle', function(e)
            {
                const menu = e.target;
                if (!(menu instanceof Element) || !menu.matches('.calendar-export-menu')) return;

                const trigger = document.querySelector('[popovertarget="' + menu.id + '"]');
                if (!trigger) return;

                function setPos()
                {
                    const rect = trigger.getBoundingClientRect();
                    menu.style.top = (rect.bottom + 4) + 'px';
                    // un déclencheur proche du bord droit ferait sortir le menu de l'écran
                    menu.style.left = Math.max(8, Math.min(rect.left, document.documentElement.clientWidth - menu.offsetWidth - 8)) + 'px';
                }

                // e.newState may be absent in early Safari; fall back to :popover-open check.
                const isOpen = e.newState === 'open' || (e.newState === undefined && menu.matches(':popover-open'));
                if (isOpen) {
                    setPos();
                    // Store the reference so we can pass the exact same function to removeEventListener.
                    menu._scrollHandler = setPos;
                    window.addEventListener('scroll', setPos, { passive: true });
                } else if (menu._scrollHandler) {
                    window.removeEventListener('scroll', menu._scrollHandler);
                    delete menu._scrollHandler;
                }
            }, true);
        } else {
            // Fallback for browsers without the Popover API (Safari < 17, etc.).
            // The <ul> renders as a normal visible element without support; we hide it
            // with --fallback and toggle --open on click. Position is handled by CSS
            // (position: absolute within the position: relative wrapper) — no JS coords needed.
            // A single delegated listener, so that menus inserted after load work too.
            document.querySelectorAll('.calendar-export-menu').forEach(function(menu)
            {
                menu.classList.add('calendar-export-menu--fallback');
            });

            document.addEventListener('click', function(e)
            {
                const trigger = e.target instanceof Element ? e.target.closest('[popovertarget]') : null;
                const menu = trigger ? document.getElementById(trigger.getAttribute('popovertarget')) : null;
                const isCalendarTrigger = menu !== null && menu.matches('.calendar-export-menu');
                const wasOpen = isCalendarTrigger && menu.classList.contains('calendar-export-menu--open');

                // Close the open menu when clicking anywhere, its own trigger included.
                document.querySelectorAll('.calendar-export-menu--open').forEach(function(other)
                {
                    other.classList.remove('calendar-export-menu--open');
                });

                if (isCalendarTrigger && !wasOpen) {
                    menu.classList.add('calendar-export-menu--fallback', 'calendar-export-menu--open');
                }
            });
        }

        $('.btn_toggle').on('click', function toggleTarget()
        {
            $('.element_toggle').toggle();
            //return false;
        });

        $('#show-description-btn').on('click', function showDescription()
        {
            $('#show-presentation-btn a').removeClass('actif');
            $(this).addClass('actif');
            showhide('description', 'presentation');
            return false;
        });

        $('#show-presentation-btn').on('click', function showPresentation()
        {
            $('#show-description-btn a').removeClass('actif');
            $(this).addClass('actif');
            showhide('presentation', 'description');
            return false;
        });

        $('.js-auto-submiter').on('change', function autosubmit()
        {
            this.form.submit();
        });

        const backToTopBtn = document.getElementById('back-to-top');
        if (backToTopBtn) {
            function updateBackToTop()
            {
                backToTopBtn.classList.toggle('is-visible', window.scrollY > 300);
            }
            window.addEventListener('scroll', updateBackToTop, { passive: true });
            updateBackToTop();

            backToTopBtn.addEventListener('click', function (e)
            {
                e.preventDefault();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        }

        this.readMoreOnClippedDescriptions();
        this.collapsibleTexts();
    },
    /**
     * Le CSS plafonne les descriptions des cartes d'événement à 6 lignes
     * (line-clamp). PHP pose déjà le lien « Lire la suite » quand il a tronqué
     * en caractères, mais il ne peut pas savoir si le navigateur a rogné le
     * texte : cela dépend du retour à la ligne automatique, donc de la largeur
     * de la colonne et de la taille de police. On révèle donc le lien sur les
     * blocs réellement coupés, et on resynchronise au redimensionnement, où le
     * nombre de lignes rendues change.
     *
     * Sans JS, seul le lien posé par PHP reste visible : c'est le comportement
     * d'avant le line-clamp, pas une régression.
     */
    readMoreOnClippedDescriptions : function revealReadMoreLinkOnClippedDescriptions()
    {
        const descriptions = document.querySelectorAll('.evenement-short .description .js-description-clamp');
        if (descriptions.length === 0)
        {
            return;
        }

        // mémorise la décision du serveur : elle ne doit jamais être défaite
        descriptions.forEach(function memorizeServerDecision(paragraph)
        {
            const link = paragraph.parentNode.querySelector('.js-lire-la-suite');
            if (link)
            {
                link.dataset.shownByServer = link.hidden ? '0' : '1';
            }
        });

        function syncReadMoreLinks()
        {
            descriptions.forEach(function toggleOneLink(paragraph)
            {
                const link = paragraph.parentNode.querySelector('.js-lire-la-suite');
                if (!link)
                {
                    return;
                }

                // 1px de marge : les hauteurs sous-pixel font mentir la comparaison stricte
                const isClipped = paragraph.scrollHeight > paragraph.clientHeight + 1;

                link.hidden = (link.dataset.shownByServer === '0' && !isClipped);
            });
        }

        syncReadMoreLinks();

        let resyncTimer = null;
        window.addEventListener('resize', function scheduleResync()
        {
            window.clearTimeout(resyncTimer);
            resyncTimer = window.setTimeout(syncReadMoreLinks, FADE_SPEED_SHORT_IN_MS);
        }, { passive: true });
    },
    /**
     * Textes repliables des fiches lieu et organisateur (_texte_repliable.inc.php).
     *
     * Le repli n'est pas fait ici : il est posé par le serveur et plafonné par le CSS, pour
     * que le texte ne s'affiche jamais en entier avant de se raccourcir sous les yeux du
     * visiteur — c'est ce que faisait la librairie read-smore, remplacée par ce mécanisme.
     * Ce JS n'a donc que deux rôles : basculer à la demande, et retirer la bascule quand le
     * serveur l'a posée pour rien.
     *
     * Cette correction ne va que dans un sens, et c'est voulu : le serveur n'estime qu'une
     * longueur en caractères, sans connaître la largeur de la colonne ni la taille de police.
     * Quand il sous-estime, il ne rend aucun conteneur et le texte s'affiche entier ; le seul
     * défaut possible est donc un texte plus long que prévu, jamais un texte tronqué sans
     * moyen de le déplier.
     *
     * @returns {undefined}
     */
    collapsibleTexts : function bindCollapsibleTexts()
    {
        const toggles = document.querySelectorAll('.js-texte-repliable-bascule');
        if (toggles.length === 0)
        {
            return;
        }

        const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        toggles.forEach(function setupOneCollapsibleText(toggle)
        {
            const block = document.getElementById(toggle.getAttribute('aria-controls'));
            if (!block)
            {
                return;
            }

            const content = block.querySelector('.texte-repliable__contenu');
            const label = toggle.querySelector('.texte-repliable__label');

            // Le fondu du ::after transitionne lui aussi, et son transitionend remonte sur le
            // bloc. Une écoute posée à chaque clic avec `once` se faisait donc consommer par
            // l'opacité, plus rapide, avant la fin de l'animation de hauteur : le plafond
            // restait posé et rognait la dernière ligne du texte déplié. D'où cette écoute
            // unique et permanente, filtrée sur la propriété et sur l'absence de pseudo-élément.
            block.addEventListener('transitionend', function releaseMaxHeightOnceExpanded(event)
            {
                if (event.propertyName !== 'max-height' || event.pseudoElement)
                {
                    return;
                }

                // un repli déclenché avant la fin de l'ouverture ne doit pas être défait
                if (block.classList.contains('texte-repliable--deplie'))
                {
                    block.style.maxHeight = 'none';
                }
            });

            toggle.addEventListener('click', function toggleOneCollapsibleText()
            {
                const isExpanded = block.classList.toggle('texte-repliable--deplie');

                toggle.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
                label.textContent = isExpanded ? 'Réduire' : 'Lire la suite';

                if (prefersReducedMotion)
                {
                    block.style.maxHeight = isExpanded ? 'none' : '';

                    return;
                }

                // `auto` ne s'interpole pas : on anime vers une hauteur mesurée. On mesure le
                // bloc et non le contenu : overflow:hidden en fait un contexte de formatage,
                // donc la marge du premier paragraphe compte dans la hauteur du bloc mais pas
                // dans celle du contenu, et le texte déplié se retrouvait rogné d'une ligne.
                block.style.maxHeight = block.scrollHeight + 'px';

                if (isExpanded)
                {
                    // le plafond sera relâché à la fin de l'animation, pour que le bloc suive
                    // ensuite ses propres reflows
                    return;
                }

                // repli : la hauteur mesurée vient d'être posée, sans quoi la transition
                // partirait de `none` et le bloc se refermerait d'un coup
                void block.offsetHeight; // force le recalcul avant de redescendre
                // on retire le plafond en ligne plutôt que d'y réécrire une valeur mesurée :
                // le CSS reprend la main, donc la hauteur repliée suit le passage desktop/mobile
                block.style.maxHeight = '';
            });

            if (typeof window.ResizeObserver !== 'function')
            {
                return;
            }

            // On observe le contenu et non le bloc : la hauteur du bloc change à chaque
            // bascule, l'observer ferait boucler la mesure. Le contenu, lui, garde sa hauteur
            // naturelle. Cela couvre du même coup le redimensionnement de la fenêtre et le
            // cas de l'onglet « Le lieu se présente », rendu en display:none et révélé plus
            // tard : mesuré caché, il donnerait 0 et ferait disparaître la bascule à tort.
            const observer = new window.ResizeObserver(function syncToggleVisibility()
            {
                if (block.classList.contains('texte-repliable--deplie') || content.offsetParent === null)
                {
                    return;
                }

                // On mesure le bloc et non le contenu : overflow:hidden en fait un contexte
                // de formatage, donc les marges des paragraphes comptent dans sa hauteur mais
                // pas dans celle du contenu. Comparer les deux boîtes laisserait passer une
                // dernière ligne rognée sans bascule.
                // 1px de marge : les hauteurs sous-pixel font mentir la comparaison stricte
                const isClipped = block.scrollHeight > block.clientHeight + 1;

                block.classList.toggle('texte-repliable--entier', !isClipped);
            });

            observer.observe(content);
        });
    },
    /**
     * only used in mobile view
     * @returns {undefined}
     */
    mainNavigation : function bindEventsOfMainNavigation()
    {
        $('#btn_menu_pratique').on('click', function toggleMenuPratique(e)
        {
            e.preventDefault();

            if (!$('#menu_pratique').is(':visible'))
            {
                $('#menu_pratique').fadeIn(FADE_SPEED_MEDIUM_IN_MS);
                //$('#main_menu').toggle(vitesse_fondu);
            }
            else
            {
                $('#menu_pratique').fadeOut(FADE_SPEED_MEDIUM_IN_MS);
                //$('#main_menu').toggle(vitesse_fondu);
            }
        });

        // Sur une page sans calendrier, le lien suit son cours vers celui de l'agenda, qui
        // s'ouvre à l'arrivée grâce à l'ancre.
        $('#btn_calendrier').click(function toggleCalendrier()
        {
            if ($('#navigation_calendrier').length === 0)
            {
                return true;
            }
            $('#navigation_calendrier').toggle();
            return false;
        });

        if (window.location.hash === '#ouvrir-calendrier')
        {
            $('#navigation_calendrier').show();
        }

        $('#btn_search').on('click', function toggleSearchField()
        {
            $('.recherche_mobile').toggle(FADE_SPEED_MEDIUM_IN_MS);
            $('form.recherche_mobile').find('input[type="search"]').focus();
            //return false;
        });
    }

};

const Forms = {
    init : function bindEventsOfForms()
    {
        // La limite vient du champ MAX_FILE_SIZE, qu'un formulaire d'envoi porte
        // déjà et que PHP valorise depuis UPLOAD_MAX_FILESIZE. La recopier ici
        // reviendrait à la voir diverger : c'est ce qui s'était produit, le JS
        // en annonçant 2 Mo quand la constante en valait 3.
        const DEFAUT_TAILLE_MAX_EN_OCTETS = 5242880;

        function tailleMaxAutorisee(champ)
        {
            const champMax = champ.form && champ.form.querySelector('input[name="MAX_FILE_SIZE"]');
            const valeur = champMax ? parseInt(champMax.value, 10) : NaN;

            return Number.isFinite(valeur) && valeur > 0 ? valeur : DEFAUT_TAILLE_MAX_EN_OCTETS;
        }

        $('.js-file-upload-size-max').on('change', function alertOnFilesizeUpload()
        {
            const tailleMax = tailleMaxAutorisee(this);

            if (this.files.length > 0 && this.files[0].size > tailleMax)
            {
                const enMo = (tailleMax / 1048576).toFixed(1).replace(/[.,]0$/, '').replace('.', ',');
                alert('La taille du fichier que vous avez sélectionné dépasse la limite autorisée (' + enMo + ' Mo), merci d’en choisir un plus léger');
            }
        });

        const dirtyForms = new Set();

        $('form.js-submit-freeze-wait').submit(function disableSubmit(e)
        {
            // Confirmation portée par le balisage : `data-confirm` sur le formulaire, ou sur une
            // case cochée quand elle demande mieux (une suppression n'est pas un écrasement).
            // La confirmation vit dans ce même gestionnaire, et non dans un second : le nôtre
            // gèle le bouton, et un `return false` venu d'ailleurs laisserait « Envoi... » figé.
            const caseCochee = this.querySelector('input[type="checkbox"][data-confirm]:checked');
            const confirmation = caseCochee ? caseCochee.dataset.confirm : this.dataset.confirm;

            if (confirmation && !window.confirm(confirmation))
            {
                e.preventDefault();
                return false;
            }

            dirtyForms.delete(this);
            $('input[type="submit"]', this).val('Envoi...').attr('disabled', 'disabled');
            return true;
        });

        // 1re itération : limité au formulaire d'édition d'événement (event/edit.php)
        if (document.body.dataset.page === 'event/edit')
        {
            $('form.js-submit-freeze-wait').on('input change', function markFormDirty()
            {
                dirtyForms.add(this);
            });

            window.addEventListener('beforeunload', function warnOnUnsavedFormChanges(e)
            {
                if (dirtyForms.size === 0)
                {
                    return;
                }
                e.preventDefault();
                e.returnValue = '';
            });
        }

        $('.js-clear-search-field').on('click', function clearAndSubmitSearchField()
        {
            const form = $(this).closest('form')[0];

            // Ne vider que le champ de la croix cliquée : depuis que le back-office porte
            // plusieurs filtres dans un même formulaire, vider tous les `input[type=search]`
            // effaçait aussi ceux auxquels on ne touchait pas. Le repli sur le formulaire
            // entier couvre un balisage sans `.search-field` autour du champ.
            const champs = $(this).closest('.search-field').find('input[type="search"]');
            (champs.length > 0 ? champs : $(form).find('input[type="search"]')).val('');

            // Un champ nommé « submit » masque form.submit() : le formulaire expose ses champs
            // comme propriétés, et jQuery, ne trouvant plus de fonction, n'envoyait rien. Passer
            // par le prototype contourne cet écrasement.
            HTMLFormElement.prototype.requestSubmit.call(form);
        });

        // Fieldset conditionnel, commandé par une case à cocher (inscription : les champs
        // du contributeur). La feuille de la page le masque déjà en CSS seule, par :has() ;
        // ce gestionnaire couvre les navigateurs qui ne connaissent pas encore ce sélecteur,
        // et `trigger` pose l'état initial — la case peut arriver cochée.
        $('.js-toggle-fieldset').on('change', function toggleConditionalFieldset()
        {
            const fieldset = document.getElementById(this.dataset.target);

            if (fieldset)
            {
                fieldset.hidden = !this.checked;
            }
        }).trigger('change');

        // Bouton « œil » d'un champ de mot de passe. Les formulaires qui en fixent un
        // (inscription, réinitialisation) n'ont plus de champ de confirmation : c'est en
        // relisant sa saisie qu'on vérifie ce qu'on a tapé. `data-target` porte l'id du
        // champ ; l'icône étant muette pour les technologies d'assistance, le nom du bouton
        // vit dans aria-label, et son état dans aria-pressed.
        $('.js-toggle-password').on('click', function togglePasswordVisibility()
        {
            const field = document.getElementById(this.dataset.target);

            if (!field)
            {
                return;
            }

            const willShow = field.type === 'password';
            const label = willShow ? 'Masquer le mot de passe' : 'Afficher le mot de passe';
            const icon = this.querySelector('i');

            field.type = willShow ? 'text' : 'password';
            this.setAttribute('aria-pressed', willShow ? 'true' : 'false');
            this.setAttribute('aria-label', label);
            this.setAttribute('title', label);

            if (icon)
            {
                icon.className = willShow ? 'fa fa-eye-slash' : 'fa fa-eye';
            }

            field.focus();
        });

        // Listes lieux/organisateurs : le lien « Passés » du mois en cours ouvre ou referme les
        // onze colonnes mensuelles révolues (table#derniers_lieux.mois-passes-ouvert, voir
        // web/css/lieu/lieux.css et web/css/organisateur/organisateurs.css).
        $('.js-toggle-mois-passes').on('click', function toggleMoisPasses(e)
        {
            e.preventDefault();

            const $lien = $(this);
            const ouvert = $lien.closest('table').toggleClass('mois-passes-ouvert').hasClass('mois-passes-ouvert');

            $lien.attr('aria-expanded', ouvert ? 'true' : 'false');
            $lien.attr('title', ouvert ? 'Masquer les mois précédents' : 'Afficher les mois précédents');
            $lien.attr('aria-label', ouvert ? 'Masquer les onze mois précédents' : 'Afficher les onze mois précédents');
            $lien.html(ouvert ? 'Passés&nbsp;<i class="fa fa-times" aria-hidden="true"></i>' : 'Passés');
        });

//        $('form#ajouter_editer #titre').on('paste', function(e)
//        {
//            // Récupère le texte collé
//            const pastedText = (e.originalEvent.clipboardData || window.clipboardData).getData('text');
//
//            const maxLength = parseInt($(this).prop('maxLength'));
//
//            if (!maxLength) {
//                return;
//            }
//
//            if (pastedText.length > maxLength)
//            {
//                alert(`Le texte collé dans ce champ dépasse la longueur maximale de ${maxLength} caractères, il a donc été tronqué`);
//            }
//        });
    // better than above
        function alertOnMaxLength()
        {
            const maxLength = this.maxLength;
            const currentLength = this.value.length;

            if (currentLength >= maxLength) {
                alert(`Le texte dans ce champ ne peut dépasser la longueur maximale de ${maxLength} caractères`);
            }
        }

        $('form#ajouter_editer #titre, form#ajouter_editer #horaire_complement, form#ajouter_editer #prix, form#ajouter_editer #prelocations').on("input", alertOnMaxLength);
    }
};


// pages specific

/**
* used in pages lieu, lieux, organisateur, organisateurs
*
* @returns {undefined}
*/
const Lieux = {
    init : function bindLieuxEvents()
    {
        $('#btn_listelieux').on('click', function toggleMenuLieux(e)
        {
            e.preventDefault();

            if (!$('#menu_lieux').is(':visible'))
            {
                $('#menu_lieux').fadeIn(FADE_SPEED_MEDIUM_IN_MS);
                //$('#main_menu').toggle(vitesse_fondu);
            }
            else
            {
                $('#menu_lieux').fadeOut(FADE_SPEED_MEDIUM_IN_MS);
                //$('#main_menu').toggle(vitesse_fondu);
            }
        });
    }
};



/**
 * Popover d'info-lieu du <select> « Nom du lieu » (event/edit.php) : icône visible
 * seulement quand un lieu est sélectionné, popover chargé par fetch au survol/focus de
 * l'icône, fermé au clic extérieur (API Popover native — repli par classes CSS sur les
 * navigateurs qui ne la supportent pas encore, Safari < 17 notamment).
 *
 * @returns {undefined}
 */
const LieuInfo = {
    init : function bindLieuInfoPopover()
    {
        const $select = $('#idLieu');
        const trigger = document.getElementById('lieu-info-trigger');
        const popover = document.getElementById('lieu-info-popover');

        if ($select.length === 0 || !trigger || !popover)
        {
            return;
        }

        const supportsPopoverApi = 'showPopover' in HTMLElement.prototype;

        if (!supportsPopoverApi)
        {
            popover.classList.add('lieu-info-popover--fallback');
        }

        let idLieuCharge = null;
        let requeteEnCours = 0;

        function idLieuSelectionne()
        {
            // la valeur peut être « idLieu_idSalle » : seul idLieu nous intéresse ici
            const valeur = String($select.val() || '').split('_')[0];
            return /^[0-9]+$/.test(valeur) ? valeur : null;
        }

        function positionner()
        {
            const rect = trigger.getBoundingClientRect();
            popover.style.top = (rect.bottom + 4) + 'px';
            popover.style.left = rect.left + 'px';
        }

        function fermerPopover()
        {
            if (supportsPopoverApi)
            {
                popover.hidePopover();
            }
            else
            {
                popover.classList.remove('lieu-info-popover--open');
            }
        }

        function chargerContenu(idLieu)
        {
            idLieuCharge = idLieu;
            popover.innerHTML = '<p class="lieu-info-popover__loading">Chargement…</p>';

            const requeteCourante = ++requeteEnCours;

            fetch(`/event/actions.php?action=lieu-for-event&idL=${encodeURIComponent(idLieu)}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function checkResponse(response)
                {
                    if (!response.ok)
                    {
                        throw new Error('Network response was not ok');
                    }
                    return response.text();
                })
                .then(function afficher(html)
                {
                    // une ouverture plus récente (autre lieu) a pu prendre le relais entretemps
                    if (requeteCourante === requeteEnCours)
                    {
                        popover.innerHTML = html;
                    }
                })
                .catch(function afficherErreur()
                {
                    if (requeteCourante === requeteEnCours)
                    {
                        popover.innerHTML = '<p class="lieu-info-popover__erreur">Impossible de charger les informations du lieu</p>';
                    }
                });
        }

        function ouvrirPopover(idLieu)
        {
            positionner();

            if (supportsPopoverApi)
            {
                popover.showPopover();
            }
            else
            {
                popover.classList.add('lieu-info-popover--open');
            }

            if (idLieuCharge !== idLieu)
            {
                chargerContenu(idLieu);
            }
        }

        trigger.addEventListener('mouseenter', function ouvrirAuSurvol()
        {
            const idLieu = idLieuSelectionne();
            if (idLieu !== null)
            {
                ouvrirPopover(idLieu);
            }
        });

        trigger.addEventListener('focus', function ouvrirAuFocus()
        {
            const idLieu = idLieuSelectionne();
            if (idLieu !== null)
            {
                ouvrirPopover(idLieu);
            }
        });

        if (!supportsPopoverApi)
        {
            document.addEventListener('click', function fermerSiClicExterieur(e)
            {
                if (popover.classList.contains('lieu-info-popover--open')
                    && !popover.contains(e.target) && !trigger.contains(e.target))
                {
                    fermerPopover();
                }
            });
        }

        $select.on('change', function actualiserIcone()
        {
            const idLieu = idLieuSelectionne();

            trigger.hidden = (idLieu === null);

            if (idLieu === null)
            {
                idLieuCharge = null;
                fermerPopover();
            }
        });

        trigger.hidden = (idLieuSelectionne() === null);
    }
};

/**
 * Bulles d'explication génériques (HtmlShrink::helpPopover()) : un bouton « i » par bulle, qui
 * l'ouvre au clic ou au clavier par son attribut popovertarget, sans script. Le script ne fait
 * que placer la bulle sous son bouton — l'API la centrerait dans la fenêtre — et tenir le repli
 * des navigateurs sans l'API (Safari < 17), par classes, comme LieuInfo.
 *
 * @returns {undefined}
 */
const HelpPopover = {
    init : function bindHelpPopovers()
    {
        const popovers = document.querySelectorAll('.help-popover');

        if (popovers.length === 0)
        {
            return;
        }

        const supportsPopoverApi = 'showPopover' in HTMLElement.prototype;

        function triggerOf(popover)
        {
            return document.querySelector('[popovertarget="' + popover.id + '"]');
        }

        popovers.forEach(function bindOne(popover)
        {
            const trigger = triggerOf(popover);

            if (!trigger)
            {
                return;
            }

            function positionner()
            {
                const rect = trigger.getBoundingClientRect();
                // alignée sur le bouton, ramenée dans la fenêtre si elle en déborderait à droite
                const left = Math.max(8, Math.min(rect.left, window.innerWidth - popover.offsetWidth - 8));
                popover.style.top = (rect.bottom + 4) + 'px';
                popover.style.left = left + 'px';
            }

            if (supportsPopoverApi)
            {
                popover.addEventListener('toggle', function placerALOuverture(e)
                {
                    if (e.newState === 'open')
                    {
                        positionner();
                    }
                });
                return;
            }

            popover.classList.add('help-popover--fallback');

            trigger.addEventListener('click', function basculer(e)
            {
                e.preventDefault();
                popover.classList.toggle('help-popover--open');
            });
        });

        if (!supportsPopoverApi)
        {
            document.addEventListener('click', function fermerSiClicExterieur(e)
            {
                document.querySelectorAll('.help-popover--open').forEach(function fermer(popover)
                {
                    const trigger = triggerOf(popover);

                    if (!popover.contains(e.target) && !(trigger && trigger.contains(e.target)))
                    {
                        popover.classList.remove('help-popover--open');
                    }
                });
            });
        }
    }
};

/**
 * Bulle du bouton « ? » des repères de temporalité de l'agenda (#51), qui dit à quelle heure la
 * fin d'un événement a été estimée. Une seule bulle sert toute la liste : elle est remplie depuis
 * data-estimate et placée sous le bouton à chaque ouverture.
 *
 * Survol et focus là où l'on pointe, touche partout — une infobulle native (title) ne s'ouvre pas
 * au doigt, et l'agenda se lit beaucoup sur téléphone. API Popover native, avec un repli par
 * classes CSS sur les navigateurs qui ne la supportent pas encore (Safari < 17 notamment).
 *
 * @returns {undefined}
 */
const TimeEstimate = {
    init : function bindTimeEstimatePopover()
    {
        const popover = document.getElementById('even-time-estimate-popover');
        const boutons = document.querySelectorAll('.js-even-time-estimate');

        if (!popover || boutons.length === 0)
        {
            return;
        }

        const supportsPopoverApi = 'showPopover' in HTMLElement.prototype;
        // sans survol (téléphone, tablette), l'ouverture au survol se déclencherait à la touche
        // puis serait défaite par le clic émulé qui suit
        const peutSurvoler = window.matchMedia('(hover: hover)').matches;
        const MARGE_PX = 4;

        if (!supportsPopoverApi)
        {
            popover.classList.add('even-time-estimate-popover--fallback');
        }

        function estOuverte()
        {
            return supportsPopoverApi
                ? popover.matches(':popover-open')
                : popover.classList.contains('even-time-estimate-popover--open');
        }

        function placer(bouton)
        {
            const rect = bouton.getBoundingClientRect();
            const largeur = popover.getBoundingClientRect().width;
            const gaucheMax = document.documentElement.clientWidth - largeur - MARGE_PX;

            popover.style.top = (rect.bottom + MARGE_PX) + 'px';
            // le bouton est collé au bord droit de la colonne : sans ce rattrapage, la bulle
            // déborderait de la fenêtre sur les petits écrans
            popover.style.left = Math.max(MARGE_PX, Math.min(rect.left, gaucheMax)) + 'px';
        }

        function ouvrir(bouton)
        {
            popover.textContent = bouton.dataset.estimate || '';

            if (supportsPopoverApi)
            {
                if (!estOuverte())
                {
                    popover.showPopover();
                }
            }
            else
            {
                popover.classList.add('even-time-estimate-popover--open');
            }

            // après l'ouverture seulement : une bulle masquée n'a pas de largeur, donc pas de
            // rattrapage possible. Le navigateur ne peint qu'une fois le gestionnaire terminé,
            // le déplacement ne se voit pas.
            placer(bouton);
        }

        function fermer()
        {
            if (!estOuverte())
            {
                return;
            }

            if (supportsPopoverApi)
            {
                popover.hidePopover();
            }
            else
            {
                popover.classList.remove('even-time-estimate-popover--open');
            }
        }

        boutons.forEach(function brancherBouton(bouton)
        {
            // le clic ouvre plutôt qu'il ne bascule : au doigt, on referme en touchant ailleurs,
            // et au survol la bulle est déjà ouverte quand le clic arrive
            bouton.addEventListener('click', function ouvrirAuClic()
            {
                ouvrir(bouton);
            });

            bouton.addEventListener('focus', function ouvrirAuFocus()
            {
                ouvrir(bouton);
            });

            bouton.addEventListener('blur', fermer);

            if (peutSurvoler)
            {
                bouton.addEventListener('mouseenter', function ouvrirAuSurvol()
                {
                    ouvrir(bouton);
                });

                bouton.addEventListener('mouseleave', fermer);
            }
        });

        // l'API Popover ferme d'elle-même au clic extérieur et à Échap ; le repli, non
        if (!supportsPopoverApi)
        {
            document.addEventListener('click', function fermerSiClicExterieur(e)
            {
                if (!popover.contains(e.target) && !e.target.closest('.js-even-time-estimate'))
                {
                    fermer();
                }
            });

            document.addEventListener('keydown', function fermerAEchap(e)
            {
                if (e.key === 'Escape')
                {
                    fermer();
                }
            });
        }
    }
};

const EVENT_ACTION_LABELS = { delete: 'suppression', unpublish: 'dépublication', accept: 'acceptation', recategorize: 'modification de la catégorie', 'unpublish-notify': 'dépublication avec motif' };

/**
 * used in pages evenement-agenda, index, lieu, organisateur
 *
 * @returns {undefined}
 */
export const Events = {
    init : function bindEventsEvents ()
    {
        const $content = $('#contenu');

        if ($content.length === 0)
        {
            return;
        }

        $content.on('click', '.btn_event_del', function requestEventDel(e)
        {
            e.preventDefault();
            const $btn = $(this);
            Events.requestAction('delete', $btn.data('id'), $btn.attr('data-token'))
                .then(() => $btn.closest('tr').fadeOut('fast'))
                .catch(error => alert(`Erreur : ${error.message}`));
        });

        // data-on-success sur le lien décide de ce qu'on fait de l'événement dépublié :
        // 'hide' (défaut) sur les listes d'agenda, 'status' sur les tableaux de gestion
        // qui affichent aussi les événements dépubliés, 'reload' sur la fiche événement.
        $content.on('click', '.btn_event_unpublish', function requestUnpublishEvent(e)
        {
            e.preventDefault();
            const $btn = $(this);
            Events.requestAction('unpublish', $btn.data('id'), $btn.attr('data-token'))
                .then(function unpublishDone()
                {
                    const onSuccess = $btn.attr('data-on-success');

                    if (onSuccess === 'reload')
                    {
                        window.location.reload();
                    }
                    else if (onSuccess === 'status')
                    {
                        $btn.closest('tr')
                            .find('.even-icon-status-round')
                            .attr('class', 'even-icon-status-round statut-inactif')
                            .attr('title', 'Dépublié');
                        $btn.fadeOut(FADE_SPEED_SHORT_IN_MS);
                    }
                    else
                    {
                        $btn.closest('tr, article.evenement-short').fadeOut('fast');
                    }
                })
                .catch(error => alert(`Erreur : ${error.message}`));
        });

        // Lien « Accepter » d'un événement proposé : le serveur le publie et dépose le message
        // de confirmation en session, la page rechargée l'affiche avec le nouveau statut.
        $content.on('click', '.btn_event_accept', function requestEventAccept(e)
        {
            e.preventDefault();
            const btn = this;

            // l'envoi du mail fait attendre la réponse : un second clic n'en envoie pas un second
            if (btn.getAttribute('aria-busy') === 'true')
            {
                return;
            }

            btn.setAttribute('aria-busy', 'true');
            btn.insertAdjacentHTML('beforeend', ' <i class="fa fa-spinner fa-spin" aria-hidden="true"></i>');

            Events.requestAction('accept', btn.dataset.id, btn.dataset.token)
                .then(() => window.location.reload())
                .catch(function acceptFailed(error)
                {
                    btn.removeAttribute('aria-busy');
                    btn.querySelector('.fa-spinner')?.remove();
                    alert(`Erreur : ${error.message}`);
                });
        });

        // Menu « Catégorie » : le clic sur une catégorie vaut validation. Le serveur dépose
        // le message de confirmation en session, la page rechargée l'affiche.
        $content.on('click', '.btn_event_recategorize', function requestEventRecategorize()
        {
            const btn = this;
            const menu = btn.closest('.event-recategorize-menu');

            // un second clic pendant l'aller-retour n'envoie pas un second mail
            if (menu.classList.contains('event-recategorize-menu--busy'))
            {
                return;
            }

            // L'envoi du mail fait attendre la réponse plusieurs secondes : la catégorie
            // cliquée tourne et le reste du menu s'estompe, jusqu'au rechargement de la page.
            menu.classList.add('event-recategorize-menu--busy');
            menu.setAttribute('aria-busy', 'true');
            btn.classList.add('btn_event_recategorize--pending');
            btn.insertAdjacentHTML('beforeend', ' <i class="fa fa-spinner fa-spin" aria-hidden="true"></i>');

            const notify = menu.querySelector('.js-event-recategorize-notify').checked;

            Events.requestAction('recategorize', menu.dataset.id, menu.dataset.token, { category: btn.dataset.category, notify: notify ? '1' : '' })
                .then(() => window.location.reload())
                .catch(function recategorizeFailed(error)
                {
                    menu.classList.remove('event-recategorize-menu--busy');
                    menu.removeAttribute('aria-busy');
                    btn.classList.remove('btn_event_recategorize--pending');
                    btn.querySelector('.fa-spinner')?.remove();
                    alert(`Erreur : ${error.message}`);
                });
        });

        // Motifs attenants à « Dépublier » : dépublication et mail chez un tiers, d'où la
        // confirmation, que le menu « Catégorie » n'a pas. data-on-success décide de la suite :
        // 'reload' sur la fiche, qui affiche le compte rendu en message flash ; 'hide' sur les
        // listes, qui effacent l'événement comme « Dépublier » et n'alertent que si l'auteur
        // n'a pas reçu le motif.
        $content.on('click', '.btn_event_unpublish_notify', function requestEventUnpublishNotify()
        {
            const btn = this;
            const menu = btn.closest('.event-unpublish-reason-menu');
            const reload = menu.dataset.onSuccess === 'reload';

            if (menu.classList.contains('event-recategorize-menu--busy')
                || !confirm(`Dépublier cet événement et envoyer à l'auteur le motif « ${btn.textContent.trim()} » ?`))
            {
                return;
            }

            menu.classList.add('event-recategorize-menu--busy');
            menu.setAttribute('aria-busy', 'true');
            btn.classList.add('btn_event_unpublish_notify--pending');
            btn.insertAdjacentHTML('beforeend', ' <i class="fa fa-spinner fa-spin" aria-hidden="true"></i>');

            Events.requestAction('unpublish-notify', menu.dataset.id, menu.dataset.token, { motif: btn.dataset.motif, flash: reload ? '1' : '' })
                .then(function unpublishNotifyDone(response)
                {
                    if (reload)
                    {
                        window.location.reload();
                        return;
                    }

                    menu.hidePopover?.();
                    $(menu).closest('tr, article.evenement-short').fadeOut('fast');

                    return response.json().then(function reportUnpublishNotify(result)
                    {
                        // déjà dépublié (page périmée) : rien n'est parti, rien à dire
                        if (result.unpublished && !result.notified)
                        {
                            alert(result.message);
                        }
                    });
                })
                .catch(function unpublishNotifyFailed(error)
                {
                    menu.classList.remove('event-recategorize-menu--busy');
                    menu.removeAttribute('aria-busy');
                    btn.classList.remove('btn_event_unpublish_notify--pending');
                    btn.querySelector('.fa-spinner')?.remove();
                    alert(`Erreur : ${error.message}`);
                });
        });

        $content.on('click', '#js-event-delete-btn', function confirmEventDel()
        {
            return confirm('Voulez-vous vraiment supprimer cet événement ?');
        });
    },

    /**
     * Demande l'action à event/actions.php, qui n'accepte que POST avec le jeton CSRF de la
     * session : les liens le portent dans data-token. Tout part dans le corps, rien dans l'url.
     *
     * @param {string} action 'delete', 'unpublish', 'accept', 'recategorize' ou 'unpublish-notify'
     * @param {number} eventId
     * @param {string|undefined} token absent d'une page rendue avant que les liens le portent
     * @param {Object<string, string>} extraFields champs propres à l'action
     * @returns {Promise<Response>} rejetée, avec un message à montrer, si le serveur refuse
     */
    requestAction : function requestEventAction(action, eventId, token, extraFields = {})
    {
        return fetch('/event/actions.php', {
            method: 'POST',
            body: new URLSearchParams({ action: action, id: eventId, token: token ?? '', ...extraFields })
        })
            .then(function checkEventActionResponse(response)
            {
                // jeton refusé : la page vient d'une session qui n'a plus cours
                if (response.status === 400)
                {
                    throw new Error('le système de sécurité du site n\'a pu authentifier votre action. Veuillez recharger la page et réessayer');
                }

                if (!response.ok)
                {
                    throw new Error(`${EVENT_ACTION_LABELS[action]} refusée (${response.status})`);
                }

                return response;
            });
    }
};


// page specific

const HomePage =
{
    init : function bindHomeEvents()
    {
        if ($('.js-alert-close-btn').length === 0)
        {
            return;
        }

        // la fermeture est mémorisée sous la clé propre à l'annonce, cf. index.php
        $('.js-alert-close-btn').on('click', function hideHomeBannerAndRemember()
        {
            const banner = this.parentNode;
            banner.hidden = true;
            try {
                localStorage.setItem(banner.dataset.bannerKey, '1');
            } catch (e) {
                // stockage indisponible (navigation privée, bloqué) : fermée pour cette page seulement
            }
            return false;
        });
    }
};



/*
 * Pagination de la colonne « Derniers événements ajoutés » de l'accueil sans recharger la page :
 * le fragment rendu par EvenementRenderer::latestAddedListHtml() remplace le contenu du
 * conteneur. Le lien garde son href, suivi tel quel sans JS ou si la requête échoue.
 * L'événement `ladecadanse:content-inserted` permet aux autres modules (favoris) de traiter
 * les éléments injectés.
 */
const LatestAdded =
{
    init : function bindLatestAddedPagination()
    {
        const $container = $('#derniers_evenements');
        if ($container.length === 0)
        {
            return;
        }

        $container.on('click', '.latest-pagination a[data-page]', function handleLatestAddedNav(e)
        {
            e.preventDefault();
            if ($container.attr('aria-busy') === 'true')
            {
                return;
            }
            LatestAdded.loadPage($container[0], $(this).data('page'), this.href);
        });
    },

    loadPage : function fetchAndReplaceLatestAdded(container, page, fallbackUrl)
    {
        container.setAttribute('aria-busy', 'true');

        fetch(`/event/latest-added.php?page=${encodeURIComponent(page)}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function handleResponse(response)
            {
                if (!response.ok)
                {
                    throw new Error('Network response was not ok');
                }
                return response.text();
            })
            .then(function replaceLatestAddedHtml(html)
            {
                container.innerHTML = html;
                container.removeAttribute('aria-busy');
                container.dispatchEvent(new CustomEvent('ladecadanse:content-inserted', { bubbles: true }));

                // le clic se fait au pied de la liste : on ramène son début à l'écran
                const section = document.getElementById('latests_events') || container;
                if (section.getBoundingClientRect().top < 0)
                {
                    section.scrollIntoView({ block: 'start' });
                }
            })
            .catch(function fallbackToFullNavigation()
            {
                window.location.href = fallbackUrl;
            });
    }
};

const Calendar =
{
    pageCourant : '',

    init : function bindCalendarNavigation()
    {
        const $container = $('#navigation_calendrier');
        if ($container.length === 0)
        {
            return;
        }

        Calendar.pageCourant = $container.data('page-courant') || '';

        $container.on('click', '.js-calendar-nav', function handleCalendarNav(e)
        {
            e.preventDefault();
            const courant = $(this).data('courant');
            Calendar.loadMonth(courant);
        });
    },

    loadMonth : function fetchAndReplaceCalendar(courant)
    {
        const pageCourant = Calendar.pageCourant || '';
        fetch(`/event/calendrier-ajax.php?courant=${encodeURIComponent(courant)}&page_courant=${encodeURIComponent(pageCourant)}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function handleResponse(response)
            {
                if (!response.ok)
                {
                    throw new Error('Network response was not ok');
                }
                return response.text();
            })
            .then(function replaceCalendarHtml(html)
            {
                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = html;
                const newNav = tempDiv.querySelector('#navigation_calendrier');
                if (newNav)
                {
                    $('#navigation_calendrier').html(newNav.innerHTML);
                }
            })
            .catch(function fallbackToFullNavigation()
            {
                window.location.href = `/index.php?courant=${encodeURIComponent(courant)}`;
            });
    }
};


function showhide(show, hide)
{
    $('.type-' + show).fadeIn(FADE_SPEED_SHORT_IN_MS);
    $('.btn-' + show).addClass('ici');
    $('.type-' + hide).fadeOut(FADE_SPEED_SHORT_IN_MS);
    $('.btn-' + hide).removeClass('ici');
}
