# Project Workflow

## Branches

- Always work on a branch: pushing to `main` is not allowed.
- Pull requests are merged with a merge commit, never squashed or rebased (GitHub only allows merge commits). Every commit of the branch therefore lands in `main`: keep each one clean and meaningful.

## Shipping

- When asked to ship to staging or production ("put it on staging", "put it in production", "mets sur staging", "mets en prod"), activate the `shipping` skill before doing anything else.
