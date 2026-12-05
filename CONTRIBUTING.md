# Contributing

Contributions are **welcome** and will be fully **credited**.

Please read and understand the contribution guide before creating an issue or pull request.

## Etiquette

This project is open source, and as such, the maintainers give their free time to build and maintain the source code
held within. They make the code freely available in the hope that it will be of use to other developers. It would be
extremely unfair for them to suffer abuse or anger for their hard work.

Please be considerate towards maintainers when raising issues or presenting pull requests. Let's show the
world that developers are civilized and selfless people.

It's the duty of the maintainer to ensure that all submissions to the project are of sufficient
quality to benefit the project. Many developers have different skillsets, strengths, and weaknesses. Respect the maintainer's decision, and do not be upset or abusive if your submission is not used.

## Viability

When requesting or submitting new features, first consider whether it might be useful to others. Open
source projects are used by many developers, who may have entirely different needs to your own. Think about
whether or not your feature is likely to be used by other users of the project.

## Procedure

Before filing an issue:

- Attempt to replicate the problem, to ensure that it wasn't a coincidental incident.
- Check to make sure your feature suggestion isn't already present within the project.
- Check the pull requests tab to ensure that the bug doesn't have a fix in progress.
- Check the pull requests tab to ensure that the feature isn't already in progress.

Before submitting a pull request:

- Check the codebase to ensure that your feature doesn't already exist.
- Check the pull requests to ensure that another person hasn't already submitted the feature or fix.

## Requirements

If the project maintainer has any additional requirements, you will find them listed here.

- **Coding style** - Use Laravel Pint with the committed Laravel preset (`composer format`). CI checks formatting without changing files.

- **Add tests!** - Your patch won't be accepted if it doesn't have tests.

- **Document any change in behaviour** - Make sure the `README.md` and any other relevant documentation are kept up-to-date.

- **Consider our release cycle** - We try to follow [SemVer v2.0.0](https://semver.org/). Randomly breaking public APIs is not an option.

- **One pull request per feature** - If you want to do more than one thing, send multiple pull requests.

- **Send coherent history** - Make sure each individual commit in your pull request is meaningful. If you had to make multiple intermediate commits while developing, please [squash them](https://www.git-scm.com/book/en/v2/Git-Tools-Rewriting-History#Changing-Multiple-Commit-Messages) before submitting.

## Quality checks

### Local UI playground

The `playground/` directory contains a development-only Laravel application that
uses the actual package service provider and decoder from this checkout. No
database, Node.js build or extra Composer project is required.

```bash
composer install
python3 -m venv python/venv
python/venv/bin/python -m pip install -r python/requirements.txt
composer playground
```

On Windows, use `python` and `python/venv/Scripts/python.exe` instead. Open
http://127.0.0.1:8765 in your browser. Upload a PNG, JPEG or WebP image (up to
5 MB), inspect the decoded text and processing time, or run the environment
diagnostics. Choose a bundled sample or drag an image onto the upload area.
The interface detects English or German, remembers a manual language selection
and supports system, light and dark color schemes. Copy or download the exact
decoder result; switching languages or running diagnostics keeps the current image
and result in the browser.
The upload is decoded directly from PHP's temporary file; no persistent image
copy is created.

To reuse an existing Python environment, set `QR_DECODER_PYTHON_PATH` before
starting the playground. Use `composer playground -- 8766` for another port.
The server creates `playground/.env` if necessary and reuses its local app key
so the language cookie survives restarts. The server listens only on loopback. For a remote development host, use an SSH
local port forward (`ssh -L 8765:127.0.0.1:8765 user@dev-host`). Stop the server
with Ctrl+C. Generated Laravel storage and caches are ignored by Git.
This playground is intended for local development only.

For Valet, run `composer playground:setup` to create `playground/.env` from the
example with a unique application key. Existing configuration is retained. Adjust
`QR_DECODER_PYTHON_PATH` if needed, then run `valet link qr-decoder` from
`playground/` and `valet secure qr-decoder`. Open https://qr-decoder.test.
The local `.env` is ignored by Git; never commit its key or machine-specific paths.
The standalone server sets PHP upload limits automatically. For Valet, set
`client_max_body_size 8m;` in the site's HTTPS server block and
`fastcgi_param PHP_ADMIN_VALUE "upload_max_filesize=5M\npost_max_size=8M";`
in its PHP location, then validate and reload Nginx. Reapply these site-specific
settings if Valet regenerates its configuration.

### Playground browser tests

Browser tests are optional development tooling. The playground itself does not
require Node.js. After installing the PHP and Python dependencies above, run:

```bash
npm --prefix playground ci
npm --prefix playground audit --audit-level=low
cd playground
npx playwright install chromium
npm test
```

On Linux, use `npx playwright install --with-deps chromium` if the system browser
libraries are missing. The tests start their own loopback server on port 8766
(override via `QR_PLAYGROUND_TEST_PORT`) and use one Chromium worker. Set
`QR_DECODER_PYTHON_PATH` before testing to reuse another Python environment.
The suite exercises language persistence, concurrent requests, the theme icons,
sample selection, real decoding, diagnostics, file limits, drag-and-drop, and
copy/download, invalid images, failed retries, blank and ambiguous images. CI runs it in the existing PHP 8.5 Ubuntu integration job.
Browser dependencies are maintained in the playground's own npm lockfile. CI
requires the npm audit to pass, including low-severity advisories.

Use PHP >= 8.3 for development quality tools (Pint requires it). Install development
dependencies with `composer install`, then run `composer qa`
before submitting a pull request. It validates Composer metadata and PSR-4
loading, checks Pint formatting, runs PHPStan with Larastan at level 6 over `src/`,
runs the PHP tests, and audits installed dependencies for security advisories.
Static analysis targets PHP 8.3; CI also tests the supported PHP/Laravel versions.
PHP 8.3 is the minimum supported runtime and is tested with Laravel 12 and 13.
Fix findings in code or precise type annotations rather than adding a baseline.

Run individual checks with `composer check-style`, `composer analyse`,
`composer test`, or `composer audit`. Apply PHP formatting with `composer format`.
The Composer and Python dependency audits require network access.
`composer audit-python` runs `pip-audit` against the exact runtime requirements
without resolving dependencies or changing installed packages. The quality CI
job runs this audit too; findings or service errors fail the check. Install
`python/requirements-dev.txt` to obtain the audit tool. Generated tool caches and
the package's local Composer lock file are not committed.

Python checks and real-image tests are part of `composer qa` too. On Linux/macOS,
set up the development environment with Python >= 3.12:

```bash
python3 -m venv python/venv
python/venv/bin/python -m pip install -r python/requirements-dev.txt
composer qa
```

On Windows, create the environment with `python -m venv python/venv`, then install
the tools with `python/venv/Scripts/python.exe -m pip install -r python/requirements-dev.txt`.
Composer invokes the environment's interpreter and Ruff directly; activation and
a global Ruff installation are not required. Set `QR_DECODER_TEST_VENV` to use a
different virtual environment. Without a local environment, Composer uses Python
from PATH, as in CI; install the development requirements with that interpreter.
Runtime installations only need `python/requirements.txt`.
Run `composer test-install` to exercise the real installer twice in an isolated
temporary environment and decode the bundled QR fixture. Set
`QR_DECODER_TEST_PYTHON` to select the base interpreter. The network-dependent
test runs separately from the normal PHP suite and in CI on Linux and Windows.
Use `composer check-python` to check Python and `composer format-python` to apply
formatting and safe lint fixes. Run real decoder tests alone with
`composer test-python`; PHP integration tests
use `python/venv` (or `QR_DECODER_TEST_VENV`). CI runs the real-image tests on
Python 3.12 and 3.14, on Linux and Windows.

## Commit messages and release notes

Use the same commit format as `core-panel-monorepo`:

```text
<emoji> <Type>: <concise imperative summary>
```

Write summaries in English so they can be used directly as release-note bullets.
Choose the type by the primary intent of the entire change. For example, the
Package Tools migration is `♻️ Refactoring: Register the package with Spatie Package Tools`.
Reserve `✨ Feature:` for an independently meaningful new capability.

| Prefix | Release-note section |
| --- | --- |
| `✨ Feature:` | Features |
| `🐛 Fix:`, `🚑 Hotfix:` | Fixes |
| `♻️ Refactoring:` | Refactoring |
| `🎨 Styling:`, `💄 UI:` | UI & Styling |
| `📝 Docs:` | Documentation |
| `🔒 Security:` | Security |
| `⚡ Performance:` | Performance |
| `⚠️ Deprecated:` | Deprecated |
| `🔥 Remove:` | Removed |
| `🔧 Chore:`, `📦 Deps:`, `⬆️ Deps:`, `⬇️ Deps:`, `🧪 Test:` | Chores |
| `🚀 Deploy:` | Deployment |

CI checks new commits in each push or pull request. Historical commits are not
rewritten. For compatibility with older history, the notes generator also
recognizes Core-Panel's plain prefixes such as `Feature:`, `Fix:`, and `Refactor:`.
Unrecognized messages appear under **Other Changes** rather than being omitted.
Merge subjects, generated `⚙️ Chore: set version to ...` messages, and release
trigger messages are excluded from the notes. Only nonempty sections are shown,
in the table's order; changes within a section follow commit order.

## Dependency updates

[Dependabot](.github/dependabot.yml) checks Composer, Python requirements and
GitHub Actions every Monday. Patch and minor version updates are grouped per
ecosystem; major version updates are proposed individually. Composer updates
use `widen` to retain existing supported versions where possible. Review changes
to PHP, Python and Laravel compatibility explicitly, including wheel availability
for the supported Python versions and platforms.

Dependabot commits use `📦 Deps:` to pass the existing commit convention checks.
Merge update pull requests after reviewing the changes and successful CI,
including the real-image integration tests. Publication follows the explicit
release process below.

In the GitHub repository's security settings, enable the dependency graph,
Dependabot alerts and Dependabot security updates. These repository
settings are separate from `dependabot.yml`. The weekly schedule and update
groups above apply to version updates; security updates are handled separately.
See the [Dependabot configuration reference](https://docs.github.com/en/code-security/reference/supply-chain-security/dependabot-options-reference).

## Creating a release

Use the [release branch workflow](.release/README.md#release-branches): start
features from main, squash reviewed feature branches into release/X.Y.Z or
commit directly there without squashing. Leave version metadata and CHANGELOG.md
unchanged during ordinary development. Keep a draft PR targeting main. Once the
scope is complete and
full CI succeeds on that exact head, a repository writer applies `release-ready`.
The workflow generates categorized release notes from commits since the
previous release and creates the final version/changelog commit. Do not run `prepare`
manually as a replacement. Mark the PR ready and wait for fresh CI. Additional
implementation commits require new CI and approval at finalization; do not
regenerate the changelog after every commit.
Merge only through that reviewed PR, using a merge commit titled `🚀 Release: X.Y.Z`.
Direct main pushes/local release merges and administrator bypasses are forbidden.
The tag identifies the tested main merge. After successful publication and
verification, delete the integrated release branch; use a fresh branch per version.
Manual publication retries that prepared merge; it cannot choose another version.
Dependabot PRs must be retargeted to the active release branch before merging.

The `main` GitHub ruleset requires all PHP/Python matrix checks, code quality
and release tooling, with an up-to-date base, PR merge commits only and no bypass
actors. The solo-maintainer policy requires zero additional approving reviewers.
Keep required check names synchronized when changing the CI matrix; retain the
full matrix and policy gates. Feature/dependency PRs targeting a release branch
continue to use squash merges.

**Happy coding**!
