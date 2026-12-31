# NeoPHP Admin

Centre de contrôle du VPS (`admin.neophp.fr`), construit avec [NeoPHP](https://github.com/NeoPHP-Framework/neophp).

- `/login` : connexion (5 essais par minute, « rester connecté » 7 jours)
- `/sites` : liste des sites, création depuis GitHub ; pour chacun : mise à jour, historique des déploiements, commandes, base de données, journaux, `.env.local`, suppression
- `/` : tableau de bord avec processeur, mémoire, disque, charge, swap et temps de fonctionnement, actualisé toutes les 5 secondes

Tout le site exige `ROLE_ADMIN`, sauf `/login` (`access_control` dans `config/packages/security.yaml`).

## En local

```bash
g up
g neo migration:migrate
g neo app:admin moi@example.com
```

Le site répond sur https://dashboard.wsl. Le fichier `.g` nomme le projet `neophp-admin`, car le nom `dashboard` est déjà celui d'un routeur de Traefik. Les réglages de la machine vont dans `.env.local`.

`app:admin` demande le mot de passe (12 caractères minimum). Relancée avec le même email, elle le change.

En local, le tableau de bord affiche l'état de WSL, pas celui du VPS.

## Interface

`templates/admin.html.twig` porte la barre latérale, l'en-tête et la zone défilante. Une nouvelle page l'étend, définit `page` et remplit les blocs `heading` et `content`.

## État du VPS

`src/Server/ServerProbe.php` lit `/proc` et l'espace disque de la machine **sur laquelle PHP s'exécute**, sans commande shell. Une valeur illisible (`open_basedir`, par exemple) s'affiche « Indisponible ». Seuils : à surveiller dès 75 %, critique dès 90 % (`src/Server/Level.php`).

## Sites

Les sites sont trouvés dans les dossiers de `deploy.sh` : `/var/www/neophp.fr` et `/var/www/wildcard/xxxx.neophp.fr` (`SITES_*` dans `.env`). Chaque action tourne en arrière-plan (`app:operation`), avec un journal dans `var/operations/`.

- **Création** : clone, `composer install`, `.env.local` de production avec un `APP_SECRET`, assets, cache. Dépôts GitHub publics uniquement. Si la configuration utilise des variables absentes du `.env` du projet, l'admin les liste et attend qu'elles soient renseignées pour compiler le site. Il reste à renseigner la base, puis à lancer les migrations.
- **Mise à jour** : `git pull --ff-only`, `composer install --no-dev`, migrations si la case est cochée, Tailwind si le projet l'utilise, assets, cache. Refusée si des fichiers suivis ont été modifiés sur le serveur.
- **Déploiements** : l'historique vient du journal de Git (`git reflog`) ; les mises à jour faites avec `deploy.sh` y figurent aussi. Git oublie les entrées de plus de 90 jours.
- **Commandes** : `neo`, `composer`, `git` ou `php`, sans shell (ni `|`, ni `>`), 15 minutes maximum, avec un bouton d'arrêt. Une seule opération à la fois par site.
- **Base de données** : connexion avec le `DATABASE_URL` du site. Les requêtes sont en lecture seule ; avec « Autoriser les modifications », elles sont exécutées et gardées dans l'historique.
- **Journaux** : la fin des fichiers `var/log/*.log` du site.
- **Suppression** : le dossier part dans `/var/www/wildcard/.trash/`, à vider à la main. La base est conservée. `neophp.fr` et cette administration ne peuvent pas être supprimés.

Tout s'exécute avec l'utilisateur de PHP, jamais en root. À faire une fois sur le VPS :

```bash
sudo install -d -o www-data -g www-data /var/www/wildcard
```

`git`, `composer` et PHP en ligne de commande doivent être installés pour tous les utilisateurs.

Ces pages permettent d'exécuter du code sur le VPS : le mot de passe est redemandé si la session vient de « rester connecté ».

En local, `.env.local` pointe vers `var/sites/` : les sites créés y sont installés, mais `https://xxxx.neophp.fr` reste l'adresse du vrai VPS.

## Données

Les comptes sont dans une base SQLite, `var/data.db`, pour que l'admin reste accessible même si MariaDB est arrêté. Ce fichier n'est pas dans git : à sauvegarder, et à ne pas effacer en déployant.

## En production

`.env.local` sur le VPS :

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=<php -r "echo bin2hex(random_bytes(32));">
APP_URL=https://admin.neophp.fr
TRUSTED_HOSTS=admin.neophp.fr
# Si PHP est derrière un reverse proxy : son IP, sinon la limite d'essais est commune à tous les visiteurs
TRUSTED_PROXIES=
```

Premier déploiement : `sudo ./deploy.sh`, choix 2, sous-domaine `admin`, puis dans `/var/www/wildcard/admin.neophp.fr` :

```bash
sudo -u www-data composer install --no-dev --optimize-autoloader
sudo -u www-data php bin/neo migration:migrate -n
sudo -u www-data php bin/neo asset:reload --minify
sudo -u www-data php bin/neo cache:clear
sudo -u www-data php bin/neo app:admin moi@example.com
sudo -u www-data php bin/neo doctor --env=prod --strict
```

Les mises à jour suivantes se font depuis la page Sites. La racine web est `public/`, en HTTPS. L'utilisateur de PHP doit pouvoir écrire dans `var/`, y compris `var/data.db`.
