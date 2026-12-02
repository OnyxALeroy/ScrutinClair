<?php

namespace App\Tests\Service;

use App\Entity\PersonnalitePolitique;
use App\Entity\Texte;
use App\Entity\Vote;
use App\Service\AssembleeNationaleImporter;
use App\Service\AssembleeUrls;
use App\Service\ResilientDownloader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AssembleeNationaleImporterTest extends KernelTestCase
{
    public function testReimportForcePreserveLeScrutinEtRemplaceSesVotes(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $token = bin2hex(random_bytes(4));
        $uid = 'VTEST'.$token;
        $personne = (new PersonnalitePolitique())->setUid('PA'.$token)->setPrenom('Marie')->setNom('Test');
        $em->persist($personne);
        $em->flush();

        $directory = sys_get_temp_dir().'/sc-import-'.$token;
        mkdir($directory);
        mkdir($directory.'/data');
        $archive = $directory.'/source.zip';
        $writeArchive = static function (string $statut, ?string $acteur = null) use ($archive, $uid, $personne): void {
            $zip = new \ZipArchive();
            $zip->open($archive, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $zip->addFromString('json/'.$uid.'.json', json_encode(['scrutin' => [
                'uid' => $uid, 'dateScrutin' => '2026-01-01', 'titre' => 'Scrutin de test',
                'syntheseVote' => ['decompte' => ['pour' => '1', 'contre' => '0', 'abstentions' => '0']],
                'ventilationVotes' => ['organe' => ['groupes' => ['groupe' => [
                    'organeRef' => 'UNKNOWN', 'vote' => ['decompteNominatif' => [
                        $statut => ['votant' => ['acteurRef' => $acteur ?? $personne->getUid()]],
                    ]],
                ]]]],
            ]], JSON_THROW_ON_ERROR));
            $zip->close();
        };

        try {
            $writeArchive('pours');
            $http = new MockHttpClient(static fn () => new MockResponse((string) file_get_contents($archive)));
            $importer = new AssembleeNationaleImporter($directory, $em, static::getContainer()->get(AssembleeUrls::class), new ResilientDownloader($http), $em->getConnection());
            $importer->importTextes(limit: 1);
            $texte = $em->getRepository(Texte::class)->findOneBy(['uidScrutin' => $uid]);
            self::assertNotNull($texte);
            $id = $texte->getId();
            $texte->setVulgarisation('Résumé conservé');
            $em->flush();

            $writeArchive('contres');
            // Expire le cache pour simuler une archive officielle mise à jour.
            touch($directory.'/data/scrutins.zip', time() - 90000);
            $importer->importTextes(limit: 1, force: true);
            $em->clear();
            $texte = $em->getRepository(Texte::class)->findOneBy(['uidScrutin' => $uid]);
            self::assertSame($id, $texte?->getId());
            self::assertSame('Résumé conservé', $texte?->getVulgarisation());
            self::assertSame(1, $texte?->getPourOfficiel());
            self::assertNotNull($texte?->getImporteAt());
            $votes = $em->getRepository(Vote::class)->findBy(['texte' => $texte]);
            self::assertCount(1, $votes);
            self::assertSame('Contre', $votes[0]->getStatut());

            $writeArchive('pours', 'PAINCONNU');
            touch($directory.'/data/scrutins.zip', time() - 90000);
            clearstatcache(true, $directory.'/data/scrutins.zip');
            try {
                $importer->importTextes(limit: 1, force: true);
                self::fail('Un réimport sans aucun votant reconnu doit être refusé.');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('aucun vote individuel reconnu', $e->getMessage());
            }
            $em->clear();
            $texte = $em->getRepository(Texte::class)->findOneBy(['uidScrutin' => $uid]);
            $votes = $em->getRepository(Vote::class)->findBy(['texte' => $texte]);
            self::assertCount(1, $votes);
            self::assertSame('Contre', $votes[0]->getStatut());
        } finally {
            $em->clear();
            $texte = $em->getRepository(Texte::class)->findOneBy(['uidScrutin' => $uid]);
            if ($texte) {
                $em->remove($texte);
            }
            $personne = $em->getRepository(PersonnalitePolitique::class)->findOneBy(['uid' => 'PA'.$token]);
            if ($personne) {
                $em->remove($personne);
            }
            $em->flush();
            foreach (glob($directory.'/data/scrutins_extraits/json/*') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($directory.'/data/scrutins_extraits/json');
            @rmdir($directory.'/data/scrutins_extraits');
            @unlink($directory.'/data/scrutins.zip');
            @unlink($archive);
            rmdir($directory.'/data');
            rmdir($directory);
        }
    }
}
