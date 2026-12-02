<?php

namespace App\Repository;

use App\Entity\GroupePolitique;
use App\Service\RechercheNormalisee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GroupePolitique>
 */
class GroupePolitiqueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GroupePolitique::class);
    }

    /**
     * Recherche par nom ou acronyme.
     *
     * @return GroupePolitique[]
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
        $champ = RechercheNormalisee::sql("concat_ws(' ', g.nom, g.acronyme)");
        $conditions = [];
        $params = [];
        foreach ($mots as $index => $mot) {
            $conditions[] = $champ.' ~ :mot'.$index;
            $params['mot'.$index] = RechercheNormalisee::motif($mot);
        }
        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT g.id FROM groupe_politique g WHERE '.implode(' AND ', $conditions).' ORDER BY g.ordre LIMIT '.max(1, min(100, $limit)),
            $params,
        );

        return [] === $ids ? [] : $this->findBy(['id' => $ids], ['ordre' => 'ASC']);
    }

    /**
     * Tous les groupes, de la gauche vers la droite de l'hémicycle.
     *
     * @return GroupePolitique[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('g')
            ->orderBy('g.chambre', 'ASC')
            ->addOrderBy('g.ordre', 'ASC')
            ->addOrderBy('g.acronyme', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
