# Contributing

## Setup

1. Clone the repo.
2. Enable the Git hooks (required once per clone):

   ```sh
   git config core.hooksPath .githooks
   ```

3. Install PHP 8.2 or later and Composer, then run `composer install`.

## Workflow

1. Branch from `main`: `git switch -c <type>/<short-description>`.
2. Make your change. Keep PRs small and focused.
3. Commit using [Conventional Commits](https://www.conventionalcommits.org). release-please builds the changelog and
   version bumps from these messages.
4. Push and open a pull request. Fill in the PR template.
5. Wait for CI to pass and for review before merging.

## Commit messages

Format: `type(scope): summary`, for example `fix(googlecontacts): skip contacts without numbers`.

| Type | Use for | In changelog |
| --- | --- | --- |
| `feat` | New functionality | Features |
| `fix` | Bug fixes | Fixes |
| `perf` | Performance improvements | Performance |
| `revert` | Reverting a change | Reverts |
| `deps` | Dependency updates | Dependencies |
| `refactor`, `docs`, `test`, `ci`, `chore` | Everything else | Hidden |

Versions follow FreePBX, so every release raises only the last number, including breaking changes. To move to a new
FreePBX major version, add a `Release-As: 18.0.1` footer to a commit.

## Pre-commit checks

The hook checks staged changes for whitespace errors, then lints staged PHP files and runs the tests. Fix failures
rather than bypassing with `--no-verify`; CI runs the same checks.

## Releases

release-please keeps a release pull request open with the next version and changelog. Merging it drafts the release,
attaches the module archive, then publishes it.

release-please runs as a GitHub App, so that its pull requests trigger CI. The app needs write access to contents,
issues and pull requests, and the repository needs the `RELEASE_PLEASE_APP_CLIENT_ID` variable and the
`RELEASE_PLEASE_APP_PRIVATE_KEY` secret.

## Security

Do not report vulnerabilities in public issues. See [SECURITY.md](SECURITY.md).

## Conduct

By participating you agree to follow the [Code of Conduct](CODE_OF_CONDUCT.md).
