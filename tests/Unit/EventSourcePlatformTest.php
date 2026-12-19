<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Ladecadanse\EventSourcePlatform;

/**
 * La plateforme déduite de l'URL d'une source d'événements (#313).
 */
final class EventSourcePlatformTest extends Unit
{
    /**
     * @dataProvider urlProvider
     */
    public function testFromUrl(string $url, EventSourcePlatform $expected): void
    {
        $this->assertSame($expected, EventSourcePlatform::fromUrl($url));
    }

    /** @return array<string, array{string, EventSourcePlatform}> */
    public static function urlProvider(): array
    {
        return [
            'site'                         => ['https://www.usine.ch/agenda', EventSourcePlatform::Website],
            'site sans schéma'             => ['www.usine.ch/agenda', EventSourcePlatform::Website],
            'facebook'                     => ['https://www.facebook.com/lusine/events', EventSourcePlatform::Facebook],
            'facebook mobile'              => ['https://m.facebook.com/lusine', EventSourcePlatform::Facebook],
            'facebook raccourci'           => ['https://fb.me/e/abc123', EventSourcePlatform::Facebook],
            'instagram'                    => ['https://instagram.com/lusine', EventSourcePlatform::Instagram],
            'openagenda'                   => ['https://openagenda.com/fr/geneve', EventSourcePlatform::OpenAgenda],
            'api openagenda'               => ['https://api.openagenda.com/v2/agendas/123/events', EventSourcePlatform::OpenAgenda],
            'fichier ics'                  => ['https://example.ch/agenda/events.ICS', EventSourcePlatform::Ical],
            'webcal'                       => ['webcal://example.ch/agenda', EventSourcePlatform::Ical],
            'the events calendar'          => ['https://example.ch/events/?ical=1', EventSourcePlatform::Ical],
            'ics google prime sur l\'hôte' => ['https://calendar.google.com/calendar/ical/x/public/basic.ics', EventSourcePlatform::Ical],
            'domaine qui finit pareil'     => ['https://notfacebook.com/events', EventSourcePlatform::Website],
            'facebook en sous-chemin'      => ['https://example.ch/facebook.com', EventSourcePlatform::Website],
            'sans schéma avec port'        => ['example.ch:8080/agenda', EventSourcePlatform::Website],
            'vide'                       => ['   ', EventSourcePlatform::Other],
            'sans hôte'                    => ['mailto:info@example.ch', EventSourcePlatform::Other],
        ];
    }

    /** La valeur stockée en base doit rester stable : `event_source.platform` la garde telle quelle. */
    public function testStoredValues(): void
    {
        $this->assertSame(
            ['website', 'facebook', 'instagram', 'openagenda', 'ical', 'other'],
            array_map(static fn (EventSourcePlatform $p): string => $p->value, EventSourcePlatform::cases())
        );
    }
}
