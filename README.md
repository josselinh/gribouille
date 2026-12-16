<p align="center">
  <img src="public/icons/icon.svg" alt="" width="96" height="96">
</p>

# Gribouille

**Gribouille** is about drawing and guessing games: build lists of custom words, alone or with others, then plan a game on them and play it right on Gribouille, or export its words, ready to paste as the custom words of a [Skribbl.io](https://skribbl.io) game.

It runs at <https://gribouille.josselinh.fr/>.

## Features

- **Word groups and collections**: gather words in groups, and groups in collections, in English, French or German.
- **Collaboration**: open a group or a collection to contributions from everyone, or only from the people you invite; the words you add stay yours to rename or delete.
- **Planned games**: plan a game on groups of words, on a date, public or shared by a private link, to be played on Gribouille, on Skribbl.io or elsewhere; players find it in "Find a game" (or save alerts on their filters to be notified of new matching games), register, choose a reminder and are told when its room opens or its link comes, shortly before it starts; its organizer ends it when it is over.
- **Play on Gribouille**: the room of a game opens on the site, in real time: players take turns drawing a word they pick (or one picked at random) while the others guess in the chat, or only the organizer draws if the game is set so (games can be filtered by who draws), with points, a ranking, a gallery of the drawings, a pause that turns the room into a big chat, quick reactions for spectators and players who found the word, PNG capture of the current drawing, and votes to exclude a player or report a drawing. Drawers get a colour palette with dark, normal and light shades, undo and redo, and can place the tools on the right, left or both sides of the canvas. Each player gets a screen made for their role, on a computer as on a phone.
- **Free draw**: practice drawing freely outside a game with the room's tools and download your picture as PNG.
- **Export for Skribbl.io and elsewhere**: the organizer exports the words of a game, a comma-separated list ready to paste, with duplicate removal, shuffling, a random selection that fits Skribbl.io's limit, and the option to leave out the words voted down.
- **Spectators**: watch a game without playing it, and comment on it with the other spectators, out of the players' sight.
- **Votes**: give each word a thumb up or down, so that contributors see which ones work.
- **Sharing private lists** through a secret link: people ask for access, you accept or refuse, and you can revoke it later.
- **Explorer**: browse and search what others share, your own lists, your favorites and the lists shared with you.
- **No account needed to browse**: visitors can open public groups and collections and their games, with the ranking and drawings of those played (the players not named); an account is only needed to create, contribute, vote, favorite, plan and play a game.
- **Logging in**: with an email address and a password, with a Google account, or, on a TV or a computer, by confirming with your phone, without typing the password.
- **Notifications** in the app, updated in real time, and by email if you want them.
- **Interface in English, French, German and Simplified Chinese**, a version of the site per language of the content (English, French, German), light and dark themes, six styles, installable as a web app.
- **Administration & moderation (`/admin`)**: dashboard with platform statistics, user management (search, filters, renaming, suspension with reason, role management, deletion), moderation of reported drawings (approve to show in game results or keep hidden), and game room exclusions history, accessible to administrators and moderators (scoped permissions).

## Tech stack

- [Laravel](https://laravel.com) 13 (PHP 8.5): JSON API
- [Laravel Sanctum](https://laravel.com/docs/sanctum) (SPA mode) and [Laravel Fortify](https://laravel.com/docs/fortify) (headless) for authentication, [Laravel Socialite](https://laravel.com/docs/socialite) for logging in with Google
- [Laravel Reverb](https://reverb.laravel.com) (WebSocket server) and [Laravel Echo](https://laravel.com/docs/broadcasting) for real time: the rooms of the games and the notifications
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
   git clone git@github.com:josselinh/gribouille.git
   cd gribouille
   ```

2. Create the environment file:

   ```sh
   cp .env.example .env
   ```

   It comes with Reverb credentials that are only good locally: give `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` random values in production.

   Logging in with Google is optional locally: to try it, create an OAuth client in the [Google Cloud console](https://console.cloud.google.com/apis/credentials), with `http://localhost:8000/auth/google/callback` as an authorized redirect URI, and set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.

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

5. Generate the application key:

   ```sh
   ./vendor/bin/sail artisan key:generate
   ```

6. Create the tables and fill them with the demo data:

   ```sh
   ./vendor/bin/sail artisan migrate --seed
   ```

   Reverb does not need to be running yet: the seeders turn broadcasting off while they run. To reset the data later, run `./vendor/bin/sail artisan migrate:fresh --seed`.

   The seeders create these accounts, with verified emails, to log in with. They all have the password `password`:

   | Email                | Name           | Interface | Role                                                                              |
   | -------------------- | -------------- | --------- | --------------------------------------------------------------------------------- |
   | `test@example.com`   | Test User      | English   | Demo account: its own lists, shared items, access requests, games, notifications  |
   | `emma@example.com`   | Emma Johnson   | English   | Member of the community                                                           |
   | `oliver@example.com` | Oliver Smith   | English   | Member of the community                                                           |
   | `sophia@example.com` | Sophia Brown   | English   | Member of the community                                                           |
   | `jack@example.com`   | Jack Wilson    | English   | Member of the community                                                           |
   | `amelia@example.com` | Amelia Taylor  | English   | Member of the community                                                           |
   | `noah@example.com`   | Noah Davis     | English   | Member of the community                                                           |
   | `chloe@example.com`  | Chloé Tremblay | French    | Member of the community                                                           |

   Logging in with two of them in two browsers (or a private window) is a quick way to play a game or answer an access request.

7. Install the front-end dependencies and start Vite:

   ```sh
   ./vendor/bin/sail npm install
   ./vendor/bin/sail npm run dev
   ```

   `npm run dev` stays in the foreground: keep this terminal open while you work on the application. To do without the Vite server, build the front-end once with `./vendor/bin/sail npm run build` (and delete `public/hot` if it exists).

The application is then available at <http://localhost:8000>.

### Real time, jobs and scheduled tasks

The rooms of the games and the notifications need three more processes besides Vite, each in its own terminal:

```sh
./vendor/bin/sail artisan reverb:start      # WebSocket server, published on port 8080
./vendor/bin/sail artisan queue:work        # Jobs: emails, notifications, deadlines of the rooms
./vendor/bin/sail artisan schedule:work     # Scheduled tasks: reminders, digests, opening and moving on the rooms
```

Jobs go to a queue stored in the database (`jobs` table). `./vendor/bin/sail composer run dev` starts Reverb, a queue worker, the logs and Vite in a single terminal instead (not the scheduler), if none of them is running yet. Without Reverb, the pages still work, but the rooms of the games stay on "Reconnecting" and the bell's badge only updates when the page is reloaded.

### Services

| Service             | URL / port                  |
| ------------------- | --------------------------- |
| Application         | <http://localhost:8000>     |
| Vite (dev server)   | <http://localhost:5173>     |
| Reverb (WebSocket)  | `localhost:8080`            |
| Mailpit (web)       | <http://localhost:8025>     |
| MySQL               | `localhost:3306`            |

Ports can be changed in the `.env` file (`APP_PORT`, `VITE_PORT`, `FORWARD_REVERB_PORT` with `REVERB_PORT`, `FORWARD_DB_PORT`, `FORWARD_MAILPIT_DASHBOARD_PORT`).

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

Pushing any branch to `staging`, force pushes included, deploys it to the staging server through the `Deploy staging` workflow, once its tests pass.

Publishing a [release](https://github.com/josselinh/gribouille/releases) (a `vX.Y.Z` tag on `main`, notes generated from the pull requests) deploys it to production through the `Deploy` workflow. On the server, the deploy key can only run `deploy.sh`, which also restarts Reverb; Reverb runs as its own program at its own address, and the scheduler (`schedule:run` every minute) and a queue worker must be running too. A release can be deployed again by running the workflow from its tag in the Actions tab.

## Security

Please report vulnerabilities privately, as explained in [SECURITY.md](SECURITY.md).

## License

Gribouille is free software released under the [MIT license](LICENSE). It is an independent project, not affiliated with Skribbl.io.
