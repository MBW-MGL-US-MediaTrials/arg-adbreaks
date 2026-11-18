# Git and GitHub workflow

## Branches and scope

- Use short-lived, descriptive branches for focused work, such as
  `feat/vimeo-playback`, `fix/player-seeking`, or `docs/media-handoff`.
- Target `main` through pull requests rather than committing directly to it.
  `init` contains the initial application setup.
- Before editing, inspect the current branch, working tree, and staged changes.
  Preserve unrelated work; never discard another contributor's changes.
- Start new branches from an up-to-date intended base. Fetch first, then use
  fast-forward-only pulls on a clean working tree. If histories diverge, inspect
  the difference and agree on how to reconcile it rather than forcing a reset.

## Commits

- Make small, coherent commits with imperative messages explaining the change.
  Separate dependency setup, documentation, and feature work when practical.
- Stage explicit paths or reviewed hunks. Review `git diff --cached` and run
  `git diff --cached --check` before committing.
- Commit dependency manifests and their lock files together.
- Never commit `.env`, credentials, signed media links, local databases, logs,
  dependency directories, or generated builds. Obtain permission before adding
  proprietary vendor distributions; confirm licensing and repository access.
- Run the smallest relevant validation before committing. For application
  changes, use the existing tests and build commands documented in
  [README.md](README.md). Documentation-only changes need a diff and link review.
- Include the Copilot co-author trailer on Copilot-assisted commits:

  ```text
  Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>
  ```

## Publishing and pull requests

- Push every commit to its feature branch as soon as it is made. Work that
  exists only on one machine is not saved.
- Treat opening a PR and merging as separate actions. Agents should perform
  them only when the owner requests them.
- Publish a branch with `git push --set-upstream origin <branch>` on its first
  push. Verify the remote branch and upstream after publication.
- Never amend published commits, force-push shared branches, rewrite history,
  or run destructive Git commands without explicit approval.
- Prefer the `gh` CLI for GitHub operations. Keep PRs focused and describe the
  purpose, scope, validation results, and remaining limitations.
- In the PR body, use one `Closes #123` line per issue fully resolved by a
  PR targeting `main`. GitHub closes those issues on merge, not when the PR
  opens. Use `Refs #123` for partial work, epics, and PRs targeting a different
  branch; put the closing keyword on the eventual PR to `main`.
- Before merging, review each referenced issue against its acceptance criteria.
  Leave unfinished issues open, comment with the PR link and remaining work,
  and apply an appropriate existing label (for example `question` if a decision
  is needed) or update the project status. Link a follow-up issue if there is
  separate work to track. Check the linked issues after merge; do not mark
  unfinished work Done.
- Document intentional behavior changes, migrations, configuration
  requirements, and manual browser checks.
- Request review and resolve feedback with focused follow-up commits. Merge
  only after required checks and approvals pass; do not bypass protection rules.
- Report exactly what was committed, pushed, or merged. Do not describe a local
  commit as published or a test that was not run as passing.

These are contributor guidelines, not automatically enforced branch protections
or CI checks.
