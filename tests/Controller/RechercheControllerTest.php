<?php

namespace App\Tests\Controller;

use App\Entity\GroupePolitique;
use App\Entity\PersonnalitePolitique;
use App\Entity\Texte;
use App\Entity\Vote;
use App\Enum\Chambre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RechercheControllerTest extends WebTestCase
{
    public function testRechercheMultiMotsSansAccentsEtFiltres(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $token = bin2hex(random_bytes(4));
        $groupe = (new GroupePolitique())->setUid('G'.$token)->setNom('Groupe '.$token)->setAcronyme('G'.$token)->setCouleur('#123456')->setOrdre(1);
        $personne = (new PersonnalitePolitique())->setUid('P'.$token)->setPrenom('Émilie')->setNom('Test'.$token);
        $texte = (new Texte())->setTitre('Réforme des retraites '.$token)->setObjet('Amendement retraite '.$token)->setChambre(Chambre::Senat)->setDateScrutin(new \DateTimeImmutable('2025-01-02'));
        $autre = (new Texte())->setTitre('Réforme retraites '.$token)->setChambre(Chambre::AssembleeNationale)->setDateScrutin(new \DateTimeImmutable('2024-01-02'));
        $vote = (new Vote())->setTexte($texte)->setPersonalite($personne)->setGroupePolitique($groupe)->setStatut('Pour');
        foreach ([$groupe, $personne, $texte, $autre, $vote] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $id = $texte->getId();

        try {
            $client->request('GET', '/', ['q' => 'reforme retraites '.$token, 'chambre' => 'SENAT', 'type' => 'amendement', 'personne' => 'emilie test'.$token, 'groupe' => 'groupe '.$token, 'depuis' => '2025-01-01']);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('a[href="/textes/'.$id.'"]');
            self::assertSelectorNotExists('a[href="/textes/'.$autre->getId().'"]');
            self::assertSelectorTextContains('.results__meta', '02/01/2025');
            $client->request('GET', '/', ['chambre' => 'SENAT', 'personne' => 'emilie test'.$token]);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('a[href="/textes/'.$id.'"]');
        } finally {
            $em = static::getContainer()->get(EntityManagerInterface::class);
            foreach ([$vote, $texte, $autre, $personne, $groupe] as $entity) {
                $managed = $em->find($entity::class, $entity->getId());
                if (null !== $managed) {
                    $em->remove($managed);
                }
            }
            $em->flush();
        }
    }
}
