<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RechercheQuery
{
    public function __construct(
        #[Assert\Length(max: 200)]
        public string $q = '',
        #[Assert\Choice(choices: ['', 'AN', 'SENAT'])]
        public string $chambre = '',
        #[Assert\Choice(choices: ['', 'amendement', 'motion', 'autre'])]
        public string $type = '',
        #[Assert\Length(max: 50)]
        public string $theme = '',
        #[Assert\Length(max: 100)]
        public string $personne = '',
        #[Assert\Length(max: 100)]
        public string $groupe = '',
        #[Assert\Date]
        public string $depuis = '',
        #[Assert\Date]
        public string $jusquau = '',
        #[Assert\Range(min: 1, max: 10000)]
        public int $page = 1,
    ) {
    }

    /** @return array<string, string> */
    public function filtres(): array
    {
        return array_filter([
            'chambre' => $this->chambre, 'type' => $this->type, 'theme' => $this->theme,
            'personne' => trim($this->personne), 'groupe' => trim($this->groupe),
            'depuis' => $this->depuis, 'jusquau' => $this->jusquau,
        ], static fn (string $value): bool => '' !== $value);
    }
}
