#!/bin/sh
set -e

# L'historique et les journaux d'import doivent survivre aux redémarrages.
exec php-fpm
