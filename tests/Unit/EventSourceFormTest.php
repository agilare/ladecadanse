<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Ladecadanse\EventSourceForm;
use Ladecadanse\EventSourceOwner;
use Ladecadanse\EventSourcePlatform;
use Ladecadanse\EventSourceRepository;
use Ladecadanse\Utils\Validateur;

/**
 * Le bloc « Sources des événements » des formulaires de fiche (#313) : ce qu'il lit du POST,
 * ce qu'il refuse, et ce qu'il demande au dépôt d'écrire.
 */
final class EventSourceFormTest extends Unit
{
    public function testEmptyNewRowIsIgnored(): void
    {
        $form = new EventSourceForm();
        $form->readPosted([['url' => '  ', 'platform' => '', 'note' => '']]);

        $this->assertSame([], $form->rows());
    }

    public function testMalformedPostIsIgnored(): void
    {
        $form = new EventSourceForm();
        $form->readPosted('pas un tableau');
        $this->assertSame([], $form->rows());

        $form->readPosted([['url' => ['tableau'], 'note' => 'n'], 'ligne non tableau']);
        $this->assertSame('', $form->rows()[0]['url']);
        $this->assertCount(1, $form->rows());
    }

    /** Une case « Supprimer » forgée sur la ligne d'ajout ne vise rien. */
    public function testDeleteOnlyAppliesToStoredRows(): void
    {
        $form = new EventSourceForm();
        $form->readPosted([['url' => 'https://a.ch', 'delete' => '1']]);

        $this->assertFalse($form->rows()[0]['delete']);
    }

    /**
     * @dataProvider invalidRowProvider
     *
     * @param array<string, string> $row
     */
    public function testInvalidRowsAreRefused(array $row, string $errorField): void
    {
        $form = new EventSourceForm();
        $form->readPosted([$row]);
        $verif = new Validateur();

        $this->assertFalse($form->validate($verif));
        $this->assertArrayHasKey(EventSourceForm::fieldName(0, $errorField), $verif->getErreurs());
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function invalidRowProvider(): array
    {
        return [
            'adresse vidée'      => [['id' => '5', 'url' => '', 'note' => 'n'], 'url'],
            'note sans adresse'  => [['url' => '', 'note' => 'n'], 'url'],
            'schéma refusé'      => [['url' => 'javascript://alert(1)'], 'url'],
            'mailto'             => [['url' => 'mailto:info@example.ch'], 'url'],
            'adresse trop longue' => [['url' => 'https://a.ch/' . str_repeat('x', 250)], 'url'],
            'plateforme forgée'  => [['url' => 'https://a.ch', 'platform' => 'myspace'], 'platform'],
            'note trop longue'   => [['url' => 'https://a.ch', 'note' => str_repeat('é', 256)], 'note'],
        ];
    }

    public function testValidRowsPass(): void
    {
        $form = new EventSourceForm();
        $form->readPosted([
            ['url' => 'www.usine.ch/agenda'],
            ['url' => 'webcal://example.ch/agenda', 'platform' => 'ical'],
            ['id' => '7', 'url' => '', 'delete' => '1'],
        ]);
        $verif = new Validateur();

        $this->assertTrue($form->validate($verif));
        $this->assertSame([], $verif->getErreurs());
    }

    public function testSaveDispatchesEachRow(): void
    {
        $form = new EventSourceForm();
        $form->readPosted([
            ['id' => '3', 'url' => 'https://www.facebook.com/usine', 'platform' => 'facebook', 'note' => 'n'],
            ['id' => '4', 'url' => 'https://x.ch', 'delete' => '1'],
            ['url' => 'www.usine.ch/agenda', 'platform' => '', 'note' => ''],
            ['url' => 'https://www.facebook.com/usine/events', 'platform' => 'website'],
        ]);

        $repository = $this->createMock(EventSourceRepository::class);
        $repository->expects($this->once())->method('update')
            ->with(EventSourceOwner::Lieu, 12, 3, 'https://www.facebook.com/usine', EventSourcePlatform::Facebook, 'n');
        $repository->expects($this->once())->method('delete')
            ->with(EventSourceOwner::Lieu, 12, 4);

        $added = [];
        $repository->expects($this->exactly(2))->method('add')
            ->willReturnCallback(function (EventSourceOwner $owner, int $ownerId, string $url, EventSourcePlatform $platform, ?string $note) use (&$added): int {
                $added[] = [$owner, $ownerId, $url, $platform, $note];
                return 1;
            });

        $form->save($repository, EventSourceOwner::Lieu, 12);

        $this->assertSame([
            // sans schéma : complétée en https, plateforme déduite, note vide écrite NULL
            [EventSourceOwner::Lieu, 12, 'https://www.usine.ch/agenda', EventSourcePlatform::Website, null],
            // la plateforme choisie l'emporte sur celle que l'adresse suggère
            [EventSourceOwner::Lieu, 12, 'https://www.facebook.com/usine/events', EventSourcePlatform::Website, null],
        ], $added);
    }
}
