<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class ResilientDownloader
{
    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    public function download(string $url, string $destinationPath): void
    {
        if (is_file($destinationPath) && filesize($destinationPath) > 0 && filemtime($destinationPath) >= time() - 86400) {
            return;
        }

        // Une archive existante peut avoir changé, même si sa taille est identique.
        // Toujours télécharger une copie entière, sans toucher à la précédente avant succès.
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $temporary = tempnam(dirname($destinationPath), '.download-');
            if (false === $temporary) {
                throw new \RuntimeException('Impossible de créer un fichier temporaire pour le téléchargement.');
            }

            try {
                $response = $this->httpClient->request('GET', $url, ['timeout' => 30, 'http_version' => '1.1']);
                if (200 !== $response->getStatusCode()) {
                    throw new \RuntimeException(sprintf('Téléchargement impossible : HTTP %d.', $response->getStatusCode()));
                }

                $file = fopen($temporary, 'wb');
                if (false === $file) {
                    throw new \RuntimeException('Impossible d’écrire le fichier temporaire.');
                }
                try {
                    foreach ($this->httpClient->stream($response) as $chunk) {
                        $content = $chunk->getContent();
                        if (strlen($content) !== fwrite($file, $content)) {
                            throw new \RuntimeException('Écriture incomplète du téléchargement.');
                        }
                    }
                } finally {
                    fclose($file);
                }

                if (str_ends_with(mb_strtolower($destinationPath), '.zip')) {
                    $zip = new \ZipArchive();
                    if (true !== $zip->open($temporary, \ZipArchive::CHECKCONS)) {
                        throw new \RuntimeException('L’archive téléchargée est invalide ou incomplète.');
                    }
                    $zip->close();
                }

                if (!rename($temporary, $destinationPath)) {
                    throw new \RuntimeException('Impossible de remplacer le fichier téléchargé.');
                }

                return;
            } catch (\Throwable $e) {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
                if (3 === $attempt) {
                    throw new \RuntimeException(sprintf('Échec du téléchargement de %s après %d tentatives.', $url, $attempt), 0, $e);
                }
                sleep($attempt);
            }
        }
    }
}
