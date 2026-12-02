<?php

namespace App\Repository;

use App\Entity\GroupePolitique;
use App\Entity\PersonnalitePolitique;
use App\Enum\Chambre;
use App\Service\RechercheNormalisee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PersonnalitePolitique>
 */
class PersonnalitePolitiqueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PersonnalitePolitique::class);
    }

    /**
     * Recherche par nom ou prénom.
     *
     * @return PersonnalitePolitique[]
     */
    public function search(string $q, int $limit = 20): array
    {
        $q = trim($q);
        if ('' === $q) {
            return [];
        }

        $mots = RechercheNormalisee::mots($q);
        if ([] === $mots) {
            return [];
        }
        $champ = RechercheNormalisee::sql("concat_ws(' ', p.nom, p.prenom)");
        $conditions = [];
        $params = [];
        foreach ($mots as $index => $mot) {
            $conditions[] = $champ.' ~ :mot'.$index;
            $params['mot'.$index] = RechercheNormalisee::motif($mot);
        }
        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT p.id FROM personnalite_politique p WHERE '.implode(' AND ', $conditions).' ORDER BY p.nom, p.prenom LIMIT '.max(1, min(100, $limit)),
            $params,
        );
        if ([] === $ids) {
            return [];
        }
        $personnes = $this->findBy(['id' => $ids], ['nom' => 'ASC', 'prenom' => 'ASC']);

        return $personnes;
    }

    /**
     * Toutes les personnalités, triées par nom.
     *
     * @return PersonnalitePolitique[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.nom', 'ASC')
            ->addOrderBy('p.prenom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Membres d'un groupe politique, triés par nom.
     *
     * @return PersonnalitePolitique[]
     */
    public function findByGroupe(GroupePolitique $groupe): array
    {
        $champ = Chambre::Senat === $groupe->getChambre() ? 'p.groupePolitiqueSenat' : 'p.groupePolitique';

        return $this->createQueryBuilder('p')
            ->andWhere($champ.' = :groupe')
            ->setParameter('groupe', $groupe)
            ->orderBy('p.nom', 'ASC')
            ->addOrderBy('p.prenom', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
