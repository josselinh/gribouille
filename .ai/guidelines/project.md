# Gribouille

Gribouille is about drawing and guessing games: users build lists of custom words (word groups, gathered into group collections), alone or with others, then plan a game on them and play it on Gribouille, or export the words for another site such as Skribbl.io. `README.md` lists the features.

## Architecture

- The front-end is a Vue 3 + TypeScript single-page application in `resources/js`; Laravel is the JSON API it consumes, under `/api`. It is neither Inertia nor Blade: do not add Blade pages or Inertia.
- `routes/web.php` declares every SPA path, served by `PageController` with its meta tags: keep it in sync with `resources/js/router/index.ts`.
- Authentication uses Sanctum in SPA mode (session cookie) with headless Fortify.
- The content and the interface have separate languages: `App\Enums\Locale` is the language of the words, groups, collections and games, one per version of the site; `App\Enums\InterfaceLocale` is the language of the interface and of the emails.
- A collection never mixes languages, and the language of an item never changes.
