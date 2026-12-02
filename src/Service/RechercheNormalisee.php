<?php

namespace App\Service;

final class RechercheNormalisee
{
    private const ACCENTS = 'àâäáãåçéèêëíìîïñóòôöõúùûüýÿœæ';
    private const SIMPLES = 'aaaaaaceeeeiiiinooooouuuuyyoa';

    /** @return list<string> */
    public static function mots(string $q): array
    {
        $q = strtr(mb_strtolower($q), array_combine(mb_str_split(self::ACCENTS), mb_str_split(self::SIMPLES)));
        $mots = preg_split('/[^\p{L}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $significatifs = array_values(array_filter($mots, static fn (string $mot): bool => !\in_array($mot, ['de', 'des', 'du', 'le', 'la', 'les', 'un', 'une', 'et', 'sur', 'pour', 'au', 'aux', 'en', 'a', 'l', 'd'], true)));

        return array_slice(array_values(array_unique([] === $significatifs ? $mots : $significatifs)), 0, 10);
    }

    /** L'expression ne doit contenir que des colonnes SQL contrôlées par l'application. */
    public static function sql(string $expression): string
    {
        return sprintf('lower(%s)', $expression);
    }

    public static function motif(string $mot): string
    {
        $variantes = [
            'a' => '[aàâäáãå]', 'c' => '[cç]', 'e' => '[eéèêë]', 'i' => '[iíìîï]',
            'n' => '[nñ]', 'o' => '[oóòôöõœ]', 'u' => '[uúùûü]', 'y' => '[yýÿ]',
        ];

        return implode('', array_map(static fn (string $lettre): string => $variantes[$lettre] ?? preg_quote($lettre, '/'), mb_str_split($mot)));
    }
}
