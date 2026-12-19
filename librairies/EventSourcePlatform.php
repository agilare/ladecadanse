<?php

declare(strict_types=1);

namespace Ladecadanse;

/**
 * Où une source d'événements est publiée (table `event_source`, #313).
 *
 * La valeur est stockée telle quelle dans `event_source.platform`, un varchar : ajouter un cas
 * ici ne demande pas de migration. Elle sert à trier le travail d'import à venir : les flux
 * structurés (OpenAgenda, iCal) s'automatisent, Facebook et Instagram resteront manuels.
 */
enum EventSourcePlatform: string
{
    case Website = 'website';
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case OpenAgenda = 'openagenda';
    case Ical = 'ical';
    case Other = 'other';

    /** Hôte (expression régulière) => plateforme ; le premier qui correspond l'emporte. */
    private const array HOSTS = [
        '#(^|\.)(facebook\.com|fb\.com|fb\.me)$#' => 'facebook',
        '#(^|\.)instagram\.com$#'                 => 'instagram',
        '#(^|\.)openagenda\.com$#'                => 'openagenda',
    ];

    /**
     * Devine la plateforme d'après l'URL saisie. Rien qu'une lecture de l'adresse, sans requête
     * réseau : l'équipe corrige dans le formulaire si la règle se trompe.
     *
     * Le flux iCal se reconnaît avant l'hôte : un `.ics` servi par un site reste un flux.
     *
     * @param string $url URL brute, avec ou sans schéma (www.exemple.ch accepté)
     */
    public static function fromUrl(string $url): self
    {
        $url = trim($url);

        if ($url === '') {
            return self::Other;
        }

        if (preg_match('#^webcals?://#i', $url) === 1) {
            return self::Ical;
        }

        // Un schéma est un mot suivi de « : » ; « exemple.ch:8080 » n'en a pas, le port le trahit
        if (preg_match('#^[a-z][a-z0-9+.-]*:(?!\d)#i', $url) !== 1) {
            $url = 'https://' . $url;
        }

        $parts = parse_url($url);
        $scheme = mb_strtolower($parts['scheme'] ?? '');
        $host = mb_strtolower($parts['host'] ?? '');

        // mailto:, tel:… : pas une page où lire des événements
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return self::Other;
        }

        // « ?ical=1 » : le flux de l'extension WordPress The Events Calendar, très répandue
        parse_str($parts['query'] ?? '', $query);
        if (str_ends_with(mb_strtolower($parts['path'] ?? ''), '.ics') || array_key_exists('ical', $query)) {
            return self::Ical;
        }

        foreach (self::HOSTS as $pattern => $platform) {
            if (preg_match($pattern, $host) === 1) {
                return self::from($platform);
            }
        }

        return self::Website;
    }

    /** Libellé des formulaires et listes d'administration. */
    public function label(): string
    {
        return match ($this) {
            self::Website => 'Site web',
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::OpenAgenda => 'OpenAgenda',
            self::Ical => 'Flux iCal',
            self::Other => 'Autre',
        };
    }
}
