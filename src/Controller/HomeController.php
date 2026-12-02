<?php

namespace App\Controller;

use App\Dto\RechercheQuery;
use App\Entity\Tag;
use App\Entity\Texte;
use App\Repository\GroupePolitiqueRepository;
use App\Repository\PersonnalitePolitiqueRepository;
use App\Repository\TagRepository;
use App\Repository\TexteRepository;
use App\Service\AssembleeUrls;
use App\Service\TitreCourtGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    public function __construct(private readonly TitreCourtGenerator $titreCourt)
    {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        TexteRepository $texteRepository,
        GroupePolitiqueRepository $groupeRepository,
        PersonnalitePolitiqueRepository $personnaliteRepository,
        TagRepository $tagRepository,
        #[MapQueryString] RechercheQuery $query = new RechercheQuery(),
    ): Response {
        $q = trim($query->q);
        $filtres = $query->filtres();
        $recherche = '' !== $q || [] !== $filtres;
        $textes = $recherche ? $texteRepository->search($q, 51, $filtres, ($query->page - 1) * 50) : [];
        $pageSuivante = \count($textes) > 50;
        $textes = \array_slice($textes, 0, 50);
        $dossiers = [];
        foreach ($textes as $texte) {
            $cle = $texte->getDossierRef() ?: 'texte:'.$texte->getId();
            $dossiers[$cle][] = $texte;
        }

        return $this->render('home/index.html.twig', [
            'q' => $q,
            'query' => $query,
            'recherche' => $recherche,
            'textes' => $textes,
            'dossiers' => $dossiers,
            'pageSuivante' => $pageSuivante,
            'tags' => $tagRepository->findAvecTextes(),
            'groupes' => '' === $q || [] !== $filtres || $query->page > 1 ? [] : $groupeRepository->search($q, 10),
            'personnalites' => '' === $q || [] !== $filtres || $query->page > 1 ? [] : $personnaliteRepository->search($q, 12),
        ]);
    }

    #[Route('/api/recherche', name: 'app_recherche', methods: ['GET'])]
    public function recherche(
        TexteRepository $texteRepository,
        GroupePolitiqueRepository $groupeRepository,
        PersonnalitePolitiqueRepository $personnaliteRepository,
        #[MapQueryString] RechercheQuery $query = new RechercheQuery(),
    ): JsonResponse {
        $q = trim((string) $query->q);
        if ('' === $q) {
            return $this->json([]);
        }

        $items = [];
        $filtres = $query->filtres();

        foreach ([] === $filtres ? $groupeRepository->search($q, 5) : [] as $groupe) {
            $items[] = [
                'type' => 'parti',
                'label' => $groupe->getLibelleCourt(),
                'sub' => $groupe->getNom(),
                'url' => $this->generateUrl('app_partis_show', ['uid' => $groupe->getUid()]),
            ];
        }

        foreach ([] === $filtres ? $personnaliteRepository->search($q, 5) : [] as $personnalite) {
            $items[] = [
                'type' => 'personnalite',
                'label' => $personnalite->getNomComplet(),
                'sub' => $personnalite->getGroupePolitique()?->getLibelleCourt(),
                'url' => $this->generateUrl('app_personnalites_show', ['uid' => $personnalite->getUid()]),
            ];
        }

        foreach ($texteRepository->search($q, 10, $filtres) as $texte) {
            $items[] = [
                'type' => 'texte',
                'label' => $this->titreAffiche($texte),
                'sub' => implode(' · ', array_filter([$texte->getChambre()->label(), $texte->getDateScrutin()?->format('d/m/Y'), $texte->getSynthese()])),
                'url' => $this->generateUrl('app_texte_show', ['id' => $texte->getId()]),
            ];
        }

        return $this->json($items);
    }

    #[Route('/api/textes', name: 'app_textes_search', methods: ['GET'])]
    public function searchTextes(TexteRepository $texteRepository, #[MapQueryString] RechercheQuery $query = new RechercheQuery()): JsonResponse
    {
        $q = trim((string) $query->q);

        $textes = array_map(fn (Texte $texte): array => [
            'id' => $texte->getId(),
            'titre' => $this->titreAffiche($texte),
            'titreLong' => $texte->getTitreLong(),
            'synthese' => $texte->getSynthese(),
            'themes' => array_map(static fn (Tag $tag): array => [
                'label' => $tag->getNom(),
                'slug' => $tag->getSlug(),
                'couleur' => $tag->getCouleur(),
            ], $texte->getThemes()->toArray()),
        ], $texteRepository->search($q));

        return $this->json($textes);
    }

    #[Route('/textes/{id}', name: 'app_texte_show', methods: ['GET'])]
    public function show(Texte $texte, AssembleeUrls $urls): Response
    {
        return $this->render('texte/show.html.twig', [
            'texte' => $texte,
            'documentVulgariseUrl' => null !== $texte->getVulgarisationDocumentUid() ? $urls->documentHtmlUrl($texte->getVulgarisationDocumentUid()) : null,
        ]);
    }

    private function titreAffiche(Texte $texte): string
    {
        $court = trim((string) $texte->getTitreCourt());
        if ('' !== $court) {
            return $court;
        }

        return $this->titreCourt->genererSansIa($texte->getTitreLong()) ?? $texte->getTitreLong();
    }
}
