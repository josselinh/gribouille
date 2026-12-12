# Project Workflow

These rules take precedence over the "Test Enforcement" and PHPUnit rules below.

## Branches

- Always work on a branch: pushing to `main` is not allowed.
- Pull requests are merged with a merge commit, never squashed or rebased (GitHub only allows merge commits). Every commit of the branch therefore lands in `main`: keep each one clean and meaningful.

## During Development

- Only write, edit, delete or run tests when the user asks for it.
- Only write the French translations (`resources/js/lang/fr/`, `lang/fr/`, `lang/fr.json`). Do not touch the other languages.

## Deploying to Staging

When the user says to "put it on staging", you may, in this order:

1. add the translations for the other languages of `App\Enums\InterfaceLocale` (`resources/js/lang/<locale>/`, `lang/<locale>/`, `lang/<locale>.json`), before the tests: `LocaleTest` checks that every French translation exists in every language;
2. write, edit, delete and run the tests;
3. force push the working branch to the `staging` branch;
4. watch the tests and the deployment triggered by that push (the "Tests" then "Deploy staging" workflows).

## Deploying to Production

When the user says to "put it in production", it means they have approved the work. You may then, in this order:

1. add the translations for the other languages of `App\Enums\InterfaceLocale` (`resources/js/lang/<locale>/`, `lang/<locale>/`, `lang/<locale>.json`), before the tests: `LocaleTest` checks that every French translation exists in every language;
2. write, edit, delete and run the tests;
3. rename the branch if its name no longer reflects all the work done;
4. push the branch and open the pull request;
5. watch the tests triggered by the pull request and make sure they pass;
6. merge the pull request with a merge commit;
7. create a release with a new `vX.Y.Z` tag: choose the number yourself from the latest tag, based on the work done (fix: Z; new feature: Y; breaking change: X);
8. watch the deployment triggered by the release (the "Deploy" workflow) and make sure it succeeds.
