<p align="center">
  <img src="public/icons/icon.svg" alt="" width="96" height="96">
</p>

# Skribblio Tools

**Skribblio Tools** helps you prepare [Skribbl.io](https://skribbl.io) games: build lists of custom words, alone or with others, and export them ready to paste as the custom words of a game.

It runs at <https://skribbl-tools.josselinh.fr/>.

## Features

- **Word groups and collections**: gather words in groups, and groups in collections, in English, French or German.
- **Prepare a game**: pick a language, add groups one by one or whole collections, and export their words for Skribbl.io: a comma-separated list ready to paste, with word and character counters, duplicate removal, shuffling, a random selection that fits Skribbl.io's limit, and the option to leave out the words voted down.
- **Collaboration**: open a group or a collection to contributions from everyone, or only from the people you invite; the words you add stay yours to rename or delete.
- **Planned games**: plan a prepared game on a date, public or shared by a private link; players register, get reminders and the link of the Skribbl.io room shortly before it starts, and the home page shows the games of the month in a calendar.
- **Votes**: give each word a thumb up or down, so that contributors see which ones work.
- **Sharing private lists** through a secret link: people ask for access, you accept or refuse, and you can revoke it later.
- **Explorer**: browse and search what others share, your own lists, your favorites and the lists shared with you.
- **No account needed to browse**: visitors can open public groups and collections and prepare a game with them; an account is only needed to create, contribute, vote, favorite and plan a game.
- **Notifications** in the app, and by email if you want them.
- **Interface in English, French and Simplified Chinese**, light and dark themes, two styles, installable as a web app.

## Tech stack

- [Laravel](https://laravel.com) 13 (PHP 8.5): JSON API
- [Laravel Sanctum](https://laravel.com/docs/sanctum) (SPA mode) and [Laravel Fortify](https://laravel.com/docs/fortify) (headless) for authentication
- [Vue 3](https://vuejs.org) + [TypeScript](https://www.typescriptlang.org), with [Vue Router](https://router.vuejs.org), [Pinia](https://pinia.vuejs.org), [vue-i18n](https://vue-i18n.intlify.dev) and [axios](https://axios-http.com): single-page application
- [Vite](https://vite.dev) and [Tailwind CSS](https://tailwindcss.com) 4 for the build and the styles
- [Laravel Lang](https://laravel-lang.com) for the framework's translations
- [Laravel Sail](https://laravel.com/docs/sail) for the Docker development environment
- MySQL 8.4 for the database, the cache and the job queue
- Mailpit to catch emails locally

## Running the project with Sail

### Requirements

- [Docker](https://docs.docker.com/get-docker/) with Docker Compose
- Git

PHP, Composer and Node do not need to be installed on your machine: everything runs in the Sail containers.

### Installation

1. Clone the repository:

   ```sh
   git clone git@github.com:josselinh/skribblio.git
   cd skribblio
   ```

2. Create the environment file:

   ```sh
   cp .env.example .env
   ```

3. Install the PHP dependencies (Sail is not available yet at this point, so a Composer container does it):

   ```sh
   docker run --rm \
       -u "$(id -u):$(id -g)" \
       -v "$(pwd):/var/www/html" \
       -w /var/www/html \
       laravelsail/php84-composer:latest \
       composer install --ignore-platform-reqs
   ```

   There is no `laravelsail/php85-composer` image yet: the PHP 8.4 one is enough to install the dependencies. The application itself runs on PHP 8.5 in the Sail container.

4. Build the application image, then start the containers:

   ```sh
   ./vendor/bin/sail build
   ./vendor/bin/sail up -d
   ```

   The `sail-8.5/app` image is not published on any registry: it is built locally from `vendor/laravel/sail/runtimes/8.5`. Without `sail build`, `sail up -d` first tries to download it and fails with `failed to resolve reference "sail-8.5/app:latest"`. The first build takes about ten minutes. Run `./vendor/bin/sail build` again after updating `laravel/sail`.

5. Generate the application key and create the tables:

   ```sh
   ./vendor/bin/sail artisan key:generate
   ./vendor/bin/sail artisan migrate --seed
   ```

6. Install the front-end dependencies and start Vite:

   ```sh
   ./vendor/bin/sail npm install
   ./vendor/bin/sail npm run dev
   ```

   `npm run dev` stays in the foreground: keep this terminal open while you work on the application. To do without the Vite server, build the front-end once with `./vendor/bin/sail npm run build` (and delete `public/hot` if it exists).

The application is then available at <http://localhost:8000>.

### Processing jobs

Jobs (such as emails) go to a queue stored in the database (`jobs` table). To run them, start a worker in a dedicated terminal:

```sh
./vendor/bin/sail artisan queue:work
```

### Services

| Service             | URL / port                  |
| ------------------- | --------------------------- |
| Application         | <http://localhost:8000>     |
| Vite (dev server)   | <http://localhost:5173>     |
| Mailpit (web)       | <http://localhost:8025>     |
| MySQL               | `localhost:3306`            |

Ports can be changed in the `.env` file (`APP_PORT`, `VITE_PORT`, `FORWARD_DB_PORT`, `FORWARD_MAILPIT_DASHBOARD_PORT`).

### Useful commands

```sh
./vendor/bin/sail up -d               # Start the containers
./vendor/bin/sail stop                # Stop the containers
./vendor/bin/sail artisan test        # Run the tests
./vendor/bin/sail bin pint            # Format the PHP code
./vendor/bin/sail npm run type-check  # Check the TypeScript types
./vendor/bin/sail npm run build       # Check the types, then build the front-end
./vendor/bin/sail shell               # Open a shell in the container
```

## Releases and deployment

Every change goes through a pull request; the `Tests` workflow (code style, dependency audit, type-check, build and PHPUnit) must pass before it is merged into `main`.

Publishing a [release](https://github.com/josselinh/skribblio/releases) (a `vX.Y.Z` tag on `main`, notes generated from the pull requests) deploys it to production through the `Deploy` workflow. On the server, the deploy key can only run `deploy.sh`. A release can be deployed again by running the workflow from its tag in the Actions tab.

## Security

Please report vulnerabilities privately, as explained in [SECURITY.md](SECURITY.md).

## License

Skribblio Tools is free software released under the [MIT license](LICENSE). It is an independent project, not affiliated with Skribbl.io.
