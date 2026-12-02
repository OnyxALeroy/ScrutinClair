# ScrutinClair

La vie parlementaire expliquée simplement : lecture des scrutins de l'Assemblée
nationale, résultat des votes par groupe politique et — quand la génération IA est
activée — résumé « en clair » de chaque texte de loi.

## Démarrage

```bash
make init        # build des images + dépendances PHP + démarrage (avec Ollama)
make init-light  # idem sans Ollama (dev léger)
make up          # démarre la stack (base, PHP, nginx, Ollama)
```

L'application est alors disponible sur <http://localhost:8000>.

## Permissions des fichiers

Le conteneur PHP tourne avec l'`uid`/`gid` de l'utilisateur hôte : le `Makefile` les
exporte (`UID`/`GID`) et `docker-compose.yml` les applique via `user:`. Les fichiers
générés dans le répertoire du projet — `data/` (archives open data), `var/` (cache,
logs), `vendor/` (dépendances) — appartiennent donc à l'utilisateur et se suppriment
sans `sudo` :

```bash
rm -rf data/     # OK, aucune erreur de permission
```

Passe par `make` (ou exporte `UID`/`GID`) pour que l'uid corresponde à l'utilisateur
courant. Pour purger des fichiers créés par une ancienne version de la stack (donc
encore appartenant à `root`) :

```bash
docker compose exec -T -u root php sh -c 'rm -rf /var/www/symfony/data'
```

## Utilitaires

| Cible | Effet |
| --- | --- |
| `make clean` | Supprime les archives open data téléchargées (`data/`) et vide le cache Symfony. Les archives seront retéléchargées au prochain import. |
| `make cache` | Vide le cache Symfony. |
| `make shell` | Ouvre un terminal dans le conteneur PHP. |
| `make db-shell` | Ouvre la console `psql` dans le conteneur Postgres. |
| `make migrate` / `make diff` | Applique les migrations Doctrine / en génère une nouvelle. |
| `make db-reset` | Supprime la base, la recrée et rejoue les migrations. |
| `make restart` | Redémarre les conteneurs. |

### Couverture et actualisation

`make audit` indique la période des
scrutins présents, la date du dernier import connu, les résumés, les décomptes
officiels et les votes sans groupe associé. Une période affichée ne garantit pas
que tous les scrutins de cette période sont présents. Les dates d'import avant
l'ajout de ce suivi restent inconnues.

Après la migration, `make backfill-textes` complète les décomptes officiels de
l'Assemblée à partir des archives locales. Les imports suivants alimentent aussi
ces décomptes pour les deux chambres.

`make actualiser` met à jour les personnalités, les scrutins de l'Assemblée et les
deux dernières sessions du Sénat. Pour l'exécuter chaque jour, programmer sur
l'hôte la ligne suivante avec cron ou le planificateur de votre hébergeur (le projet
ne modifie pas le cron de la machine). Adapter les chemins et l'horaire :

```bash
0 4 * * * cd /chemin/vers/ScrutinClair && make actualiser >> /chemin/vers/scrutinclair-import.log 2>&1
```

Surveiller les codes de sortie et journaux du planificateur. Les imports concurrents sont
refusés par Symfony Lock ; pour plusieurs serveurs, configurer `LOCK_DSN` avec un
stockage partagé. Les fichiers d'archive sont rafraîchis au plus tôt après 24 h.

## IA / vulgarisation

Les résumés « en clair » sont produits par [Ollama](https://ollama.com/) (modèle
`qwen2.5:1.5b-instruct` par défaut dans l'application), lancé dans un conteneur dédié. Ce conteneur est
lourd : il n'est construit et démarré que si le profil Docker `ai` est activé.

| Cible | Effet |
| --- | --- |
| `make up` | Stack complète : Ollama démarre et l'IA est activée. |
| `make up-light` | **Mode dev léger** : ni build ni lancement d'Ollama, et l'IA est désactivée dans l'application. |
| `make ai-up` | Démarre Ollama (avec réservation GPU NVIDIA), télécharge le modèle et active l'IA. |
| `make ai-down` | Arrête Ollama et repasse l'application en mode sans IA. |
| `make ai-status` | Liste les modèles Ollama chargés. |
| `make vulgarise` | Lance la génération des résumés (`bin/console app:vulgariser`). |

### Le drapeau `AI_ENABLED`

C'est lui qui décide si l'application a le droit de générer — et d'annoncer — des
résumés par IA :

- `AI_ENABLED=1` (défaut dans `.env`) : l'IA est autorisée. Un texte sans résumé
  affiche « pas encore vulgarisé » ; un résumé déjà généré est affiché tel quel.
- `AI_ENABLED=0` : l'IA est désactivée. Un texte sans résumé affiche « aucun rapport
  ne peut être généré » ; les résumés déjà en base restent visibles, accompagnés d'une
  mention indiquant que plus aucun nouveau résumé ne sera produit.

En Docker, c'est la cible `make` utilisée qui fait foi (`make up-light` force
`AI_ENABLED=0` dans le conteneur PHP). Hors Docker, on positionne la variable dans
`.env.local` :

```dotenv
AI_ENABLED=0
```

### Génération des résumés

```bash
make vulgarise-dry      # résout les sources sans appeler l'IA (mesure la couverture)
make vulgarise          # génération complète (reprise automatique)
make vulgarise-limit N=200
make vulgarise-status   # compteurs d'avancement
```

La commande `app:vulgariser` refuse de s'exécuter si `AI_ENABLED=0` : aucun rapport ne
peut alors être produit.

Les documents longs sont traités par morceaux sur toute leur longueur. Les nouveaux
résumés de dossier conservent l'identifiant du document utilisé ; pour les
amendements, seul le dispositif est résumé. La qualité dépend toujours du modèle :
les limites observées et la méthode de contrôle figurent dans
[`docs/qualite-ia.md`](docs/qualite-ia.md).

## Thèmes politiques

En plus du résumé « en clair », l'IA classe chaque texte dans un catalogue fermé de
**23 thèmes** (finances publiques, fiscalité, écologie, travail, santé, numérique…).
Le catalogue fait foi : il est défini une seule fois, dans `src/Enum/Theme.php`.

- Un **dossier** est classé à partir de la synthèse finale de sa vulgarisation
  (c'est elle qui résume le contenu réel du texte de loi).
- Un **amendement** est classé à partir de son texte brut, plus signalétique.
- Un texte porte l'union des deux.

Le classement est fait par le modèle, en JSON contraint (`format: json` côté Ollama).
Une réponse illisible, ou un thème absent du catalogue, est ignoré : mieux vaut un
texte sans thème qu'un thème inventé. Le cache par dossier (`vulgarisation_dossier`)
évite de reclasser les 8 900 textes un par un : 88 dossiers suffisent.

Les thèmes sont affichés sur la page du texte, dans l'API `/api/textes` (champ
`themes`) et sur la page `/themes`, qui liste le catalogue et les textes de chaque
thème.

```bash
make vulgarise-limit N=20   # vulgate et classe 20 textes
make vulgarise-status       # compteurs, dont « Textes taggés »
```

### Faire évoluer le catalogue

Ajouter un thème = ajouter un cas dans `src/Enum/Theme.php` (libellé, couleur,
éclaircissement). Le modèle le prendra en compte immédiatement. Les thèmes déjà
enregistrés en base qui ne correspondent plus à un thème du catalogue sont ignorés
à la lecture : il faut alors rejouer la classification (`app:vulgariser --force`).

## Tests

```bash
make test    # migre la base de test puis lance PHPUnit
```

La base de test est la base `app_test` (suffixe ajouté automatiquement par Doctrine
en environnement `test`) : les migrations doivent y être appliquées, d'où la première
ligne de la cible `make test`.
