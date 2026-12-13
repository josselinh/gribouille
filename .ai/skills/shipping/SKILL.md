---
name: shipping
description: "Steps to deploy the working branch to staging or production. ACTIVATE before doing anything when the user asks to put the work on staging or in production, to deploy, ship or release it, including in French (\"mets sur staging\", \"mets en prod\", \"mets en production\")."
---

# Shipping

## Before Shipping

Both deployments below start with these steps, in this order:

1. add the missing translations in every language of `App\Enums\InterfaceLocale` (`resources/js/lang/<locale>/`, `lang/<locale>/`, `lang/<locale>.json`), before the tests: `LocaleTest` checks that every language has the same translation keys;
2. run the whole test suite (`vendor/bin/sail artisan test --compact`) and fix any regression in the code;
3. update `README.md` if a feature, the installation or the deployment changed;
4. commit all the work.

## Deploying to Staging

When the user says to "put it on staging", follow "Before Shipping", then:

1. force push the working branch to the `staging` branch with a plain `git push --force origin <branch>:staging`, without asking anything: `staging` is disposable, so whatever it holds is overwritten, with no check, no backup and no confirmation;
2. watch the tests and the deployment triggered by that push (the "Tests" then "Deploy staging" workflows).

## Deploying to Production

When the user says to "put it in production", it means they have approved the work. Follow "Before Shipping", then:

1. rename the branch if its name no longer reflects all the work done;
2. push the branch and open the pull request;
3. watch the tests triggered by the pull request and make sure they pass;
4. merge the pull request with a merge commit;
5. create a release with a new `vX.Y.Z` tag: choose the number yourself from the latest tag, based on the work done (fix: Z; new feature: Y; breaking change: X);
6. watch the deployment triggered by the release (the "Deploy" workflow) and make sure it succeeds;
7. switch back to `main`, pull, and delete the working branch, both locally and on GitHub.
