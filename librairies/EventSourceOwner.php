<?php

declare(strict_types=1);

namespace Ladecadanse;

/**
 * À qui appartient une source d'événements : un lieu ou un organisateur (#313).
 *
 * La valeur est le nom de la colonne de `event_source` qui porte la clé : EventSourceRepository
 * l'insère dans son SQL, ce que seule une liste fermée comme celle-ci autorise.
 */
enum EventSourceOwner: string
{
    case Lieu = 'lieu_id';
    case Organisateur = 'organisateur_id';
}
