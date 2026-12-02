<?php

namespace App\Repository;

use App\Entity\Tag;
use App\Entity\Texte;
use App\Enum\Chambre;
use App\Service\RechercheNormalisee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Texte>
 */
class TexteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Texte::class);
    }

    /**
     * @return Texte[]
     */
    public function search(string $q, int $limit = 10, array $filtres = [], int $offset = 0): array
    {
        $mots = RechercheNormalisee::mots($q);
        if ([] === $mots && [] === array_filter($filtres)) {
            return [];
        }

        $connection = $this->getEntityManager()->getConnection();
        $champ = RechercheNormalisee::sql("concat_ws(' ', t.titre, t.objet, t.titre_court, t.synthese)");
        $titre = RechercheNormalisee::sql("concat_ws(' ', t.titre, t.objet, t.titre_court)");
        $conditions = [];
        $scores = [];
        $params = [];
        foreach ($mots as $index => $mot) {
            $key = 'mot'.$index;
            $conditions[] = $champ.' ~ :'.$key;
            $scores[] = '(CASE WHEN '.$titre.' ~ :'.$key.' THEN 1 ELSE 0 END)';
            $params[$key] = RechercheNormalisee::motif($mot);
        }
        if (!empty($filtres['chambre'])) {
            $conditions[] = 't.chambre = :chambre';
            $params['chambre'] = $filtres['chambre'];
        }
        if (!empty($filtres['theme'])) {
            $conditions[] = 'EXISTS (SELECT 1 FROM texte_tag tt JOIN tag tag ON tag.id = tt.tag_id WHERE tt.texte_id = t.id AND tag.slug = :theme)';
            $params['theme'] = $filtres['theme'];
        }
        foreach (['depuis' => '>=', 'jusquau' => '<='] as $key => $operator) {
            if (!empty($filtres[$key])) {
                $conditions[] = 't.date_scrutin '.$operator.' :'.$key;
                $params[$key] = $filtres[$key];
            }
        }
        if (!empty($filtres['type'])) {
            $objet = RechercheNormalisee::sql("concat_ws(' ', t.objet, t.titre)");
            $conditions[] = match ($filtres['type']) {
                'amendement' => $objet." LIKE '%amendement%'",
                'motion' => $objet." LIKE '%motion%'",
                'autre' => $objet." NOT LIKE '%amendement%' AND ".$objet." NOT LIKE '%motion%'",
                default => '1 = 1',
            };
        }
        foreach (['personne' => "concat_ws(' ', p.prenom, p.nom)", 'groupe' => "concat_ws(' ', g.nom, g.acronyme)"] as $key => $expression) {
            $termes = RechercheNormalisee::mots((string) ($filtres[$key] ?? ''));
            if ([] === $termes) {
                continue;
            }
            $sousConditions = [];
            foreach ($termes as $index => $mot) {
                $param = $key.$index;
                $sousConditions[] = RechercheNormalisee::sql($expression).' ~ :'.$param;
                $params[$param] = RechercheNormalisee::motif($mot);
            }
            $join = 'personne' === $key ? 'JOIN personnalite_politique p ON p.id = v.personalite_id' : 'JOIN groupe_politique g ON g.id = v.groupe_politique_id';
            $conditions[] = 'EXISTS (SELECT 1 FROM vote v '.$join.' WHERE v.texte_id = t.id AND '.implode(' AND ', $sousConditions).')';
        }

        $ordre = [] === $scores ? '' : implode(' + ', $scores).' DESC, ';
        $sql = 'SELECT t.id FROM texte t WHERE '.([] === $conditions ? '1 = 1' : implode(' AND ', $conditions))
            .' ORDER BY '.$ordre.'t.date_scrutin DESC NULLS LAST, t.id DESC LIMIT '.max(1, min($limit, 100)).' OFFSET '.max(0, $offset);
        $ids = $connection->fetchFirstColumn($sql, $params);
        if ([] === $ids) {
            return [];
        }
        $textes = $this->findBy(['id' => $ids]);
        $parId = [];
        foreach ($textes as $texte) {
            $parId[$texte->getId()] = $texte;
        }

        return array_values(array_map(static fn ($id) => $parId[$id], $ids));
    }

    /**
     * Sélectionne les textes à vulgariser.
     *
     * @param string|null $type 'amendement', 'dossier' ou null (tous)
     *
     * @return Texte[]
     */
    public function findPourVulgarisation(bool $force = false, ?int $limit = null, ?string $uid = null, ?string $type = null, ?int $shard = null, ?int $nbShards = null, ?Chambre $chambre = null): array
    {
        $qb = $this->createQueryBuilder('t')->orderBy('t.id', 'ASC');

        if (!$force) {
            $qb->andWhere('t.vulgarisation IS NULL');
        }

        if (null !== $uid && '' !== $uid) {
            $qb->andWhere('t.uidScrutin = :uid')->setParameter('uid', $uid);
        }

        if ('amendement' === $type) {
            $qb->andWhere("LOWER(t.objet) LIKE '%amendement%'");
        } elseif ('dossier' === $type) {
            $qb->andWhere("LOWER(t.objet) NOT LIKE '%amendement%'");
        }

        // Répartition stable entre processus parallèles : chaque texte tombe
        // dans un seul morceau (répartition modulo l'identifiant).
        if (null !== $shard && null !== $nbShards && $nbShards > 0) {
            $qb->andWhere('MOD(t.id, :nbShards) = :shard')
                ->setParameter('nbShards', $nbShards)
                ->setParameter('shard', $shard);
        }

        if (null !== $chambre) {
            $qb->andWhere('t.chambre = :chambre')->setParameter('chambre', $chambre->value);
        }

        if (null !== $limit && $limit > 0) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Textes restant à classer : ceux qui ne portent encore aucun thème.
     *
     * @return list<Texte>
     */
    public function findPourTaguage(bool $force = false, ?int $limit = null, ?string $uid = null, ?int $shard = null, ?int $nbShards = null, ?Chambre $chambre = null): array
    {
        $qb = $this->createQueryBuilder('t')->orderBy('t.id', 'ASC');

        if (!$force) {
            $qb->leftJoin('t.themes', 'tag')->andWhere('tag.id IS NULL');
        }

        if (null !== $uid && '' !== $uid) {
            $qb->andWhere('t.uidScrutin = :uid')->setParameter('uid', $uid);
        }

        if (null !== $shard && null !== $nbShards && $nbShards > 0) {
            $qb->andWhere('MOD(t.id, :nbShards) = :shard')
                ->setParameter('nbShards', $nbShards)
                ->setParameter('shard', $shard);
        }

        if (null !== $chambre) {
            $qb->andWhere('t.chambre = :chambre')->setParameter('chambre', $chambre->value);
        }

        if (null !== $limit && $limit > 0) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Textes restant à raccourcir : ceux qui n'ont pas encore de titre court.
     *
     * @return list<Texte>
     */
    public function findPourRenommage(bool $force = false, ?int $limit = null, ?string $uid = null, ?int $shard = null, ?int $nbShards = null, ?Chambre $chambre = null): array
    {
        $qb = $this->createQueryBuilder('t')->orderBy('t.id', 'ASC');

        if (!$force) {
            $qb->andWhere('t.titreCourt IS NULL');
        }

        if (null !== $uid && '' !== $uid) {
            $qb->andWhere('t.uidScrutin = :uid')->setParameter('uid', $uid);
        }

        if (null !== $shard && null !== $nbShards && $nbShards > 0) {
            $qb->andWhere('MOD(t.id, :nbShards) = :shard')
                ->setParameter('nbShards', $nbShards)
                ->setParameter('shard', $shard);
        }

        if (null !== $chambre) {
            $qb->andWhere('t.chambre = :chambre')->setParameter('chambre', $chambre->value);
        }

        if (null !== $limit && $limit > 0) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    public function compterAvecTitreCourt(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.titreCourt IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Pour chaque dossier législatif, choisit le texte le plus récent qui ne
     * soit pas un amendement lorsqu'il en existe un.
     *
     * @param list<string> $dossierRefs
     *
     * @return array<string, int>
     */
    public function idsRepresentatifsParDossierRef(array $dossierRefs): array
    {
        $dossierRefs = array_values(array_unique(array_filter(
            $dossierRefs,
            static fn (mixed $dossierRef): bool => \is_string($dossierRef) && '' !== $dossierRef,
        )));

        if ([] === $dossierRefs) {
            return [];
        }

        $textes = $this->createQueryBuilder('t')
            ->andWhere('t.dossierRef IN (:dossierRefs)')
            ->setParameter('dossierRefs', $dossierRefs)
            ->orderBy('t.id', 'DESC')
            ->getQuery()
            ->getResult();

        $selection = [];
        foreach ($textes as $texte) {
            $dossierRef = $texte->getDossierRef();
            if (!\is_string($dossierRef) || '' === $dossierRef) {
                continue;
            }

            $estAmendement = str_contains(
                mb_strtolower((string) ($texte->getObjet() ?? $texte->getTitre() ?? ''), 'UTF-8'),
                'amendement',
            );

            if (!isset($selection[$dossierRef]) || ($selection[$dossierRef]['amendement'] && !$estAmendement)) {
                $selection[$dossierRef] = [
                    'id' => $texte->getId(),
                    'amendement' => $estAmendement,
                ];
            }
        }

        return array_map(static fn (array $texte): int => $texte['id'], $selection);
    }

    public function compterTotal(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array<string, int>
     */
    public function compterParStatut(): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('t.vulgarisationStatut AS statut, COUNT(t.id) AS nombre')
            ->groupBy('t.vulgarisationStatut')
            ->getQuery()
            ->getArrayResult();

        $compteurs = [];
        foreach ($rows as $row) {
            $compteurs[(string) ($row['statut'] ?? 'null')] = (int) $row['nombre'];
        }

        return $compteurs;
    }

    public function compterVulgarises(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.vulgarisation IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Textes portant un thème, paginés (du plus récent au plus ancien).
     *
     * @return list<Texte>
     */
    public function findPourTheme(Tag $tag, int $limite, int $offset): array
    {
        /** @var list<Texte> $textes */
        $textes = $this->createQueryBuilder('t')
            ->innerJoin('t.themes', 'theme')
            ->andWhere('theme = :theme')
            ->setParameter('theme', $tag)
            ->orderBy('t.id', 'DESC')
            ->setMaxResults($limite)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();

        return $textes;
    }

    public function compterPourTheme(Tag $tag): int
    {
        return (int) $this->createQueryBuilder('t')
            ->innerJoin('t.themes', 'theme')
            ->andWhere('theme = :theme')
            ->setParameter('theme', $tag)
            ->select('COUNT(t.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Textes nécessitant au moins une étape du traitement IA.
     * Si force=true, tous les textes sont retournés.
     *
     * @return list<Texte>
     */
    public function findPourTraitementIa(bool $force = false, bool $faireTitre = true, bool $faireTags = true, bool $faireResume = true, ?int $limit = null, ?string $uid = null, ?int $shard = null, ?int $nbShards = null, ?Chambre $chambre = null): array
    {
        $qb = $this->createQueryBuilder('t')->orderBy('t.id', 'ASC');

        if (null !== $uid && '' !== $uid) {
            $qb->andWhere('t.uidScrutin = :uid')->setParameter('uid', $uid);
        }

        if (null !== $shard && null !== $nbShards && $nbShards > 0) {
            $qb->andWhere('MOD(t.id, :nbShards) = :shard')
                ->setParameter('nbShards', $nbShards)
                ->setParameter('shard', $shard);
        }

        if (!$force) {
            $conditions = [];
            if ($faireTitre) {
                $conditions[] = 't.titreCourt IS NULL';
            }
            if ($faireTags) {
                $conditions[] = 'tag.id IS NULL';
                $qb->leftJoin('t.themes', 'tag');
            }
            if ($faireResume) {
                $conditions[] = 't.vulgarisation IS NULL';
            }

            if ([] === $conditions) {
                return [];
            }

            $qb->andWhere('('.implode(' OR ', $conditions).')');
            if ($faireTags) {
                $qb->groupBy('t.id');
            }
        }

        if (null !== $chambre) {
            $qb->andWhere('t.chambre = :chambre')->setParameter('chambre', $chambre->value);
        }

        if (null !== $limit && $limit > 0) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    public function compterSansTitreCourt(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.titreCourt IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function compterSansTags(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(DISTINCT t.id)')
            ->leftJoin('t.themes', 'tag')
            ->andWhere('tag.id IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function compterSansVulgarisation(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.vulgarisation IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<int>
     */
    public function findAllIds(): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('t.id')
            ->orderBy('t.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }
}
