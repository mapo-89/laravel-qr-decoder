# Commit and release standard

Use `<emoji> <Type>: <concise imperative English summary>` for new commits. This
standard is shared with Core-Panel and OneHub. Choose the primary purpose of the
whole change; do not call maintenance or refactoring a feature.

| Prefix | Release-note category |
| --- | --- |
| `💥 Breaking:` | Breaking Changes |
| `✨ Feature:` | Features |
| `🐛 Fix:`, `🚑 Hotfix:` | Fixes |
| `♻️ Refactoring:` | Refactoring |
| `🎨 Styling:`, `💄 UI:` | UI & Styling |
| `📝 Docs:`, `📚 Docs:` | Documentation |
| `🔒 Security:`, `🛡️ Security:` | Security |
| `⚡ Performance:` | Performance |
| `⚠️ Deprecated:` | Deprecated |
| `🔥 Remove:` | Removed |
| `📦 Deps:`, `⬆️ Deps:`, `⬇️ Deps:` | Dependencies |
| `🔧 Chore:`, `🧪 Test:` | Chores |
| `🚀 Deploy:` | Deployment |

Dependency updates use **📦 Dependencies** (or **📦 Abhängigkeiten** in German), immediately before Chores. Explicit Security commits remain in Security. Published changelog entries are preserved.

Historical aliases remain readable. Other historical messages are retained under
Other Changes. Merge subjects and generated version/release commits are excluded.
Only nonempty sections are emitted, in the order above and with chronological
bullets. Release notes omit the "Changes since ..." / "Änderungen seit ..." line.
German repositories use translated headings. Summaries are not rewritten
or automatically translated.

## Release branches

The release flow is `main → feature/* → release/X.Y.Z → main`. Start feature and
fix branches from the current `main`. Squash each completed feature into the
release branch using an ordinary categorized commit. Keep unrelated unfinished
features outside that branch. Merge the entire release into `main` with a real
`--no-ff` merge commit named `🚀 Release: X.Y.Z`. Do not squash or fast-forward a
release into main. The immutable release tag identifies that merge commit.

Existing release tags and published history stay unchanged. Changes already on
main before adoption remain there; only future release work uses this structure.
Do not reset or rewrite main to retroactively group old commits. Existing dev,
staging, feature and hotfix branches must be reconciled explicitly without
losing work. This tooling change does not create branches, commits or releases.

Feature branches are optional. You may create ordinary categorized commits
straight on `release/X.Y.Z`, including multiple implementation or fix commits.
Those direct commits remain separate; they do not have to be squashed. Mixing
direct commits with squashed feature branches is supported. Ordinary work commits
leave version metadata and CHANGELOG.md unchanged. Collect the release scope
first, validate the exact implementation SHA through a draft release PR, then
apply `release-ready` once after its complete CI is green. The workflow runs
`prepare`; manual preparation is not the release approval path.
Do not run it after every commit or just to keep a working branch prepared.
The entire release still reaches main through one --no-ff merge commit.

### CI before version preparation

Application CI and release policy run for pull requests and pushes to main.
Release-branch pushes do not start a second copy of the PR checks. CI for a
branch without a pull request can be started with workflow_dispatch. Exact
release PR checks and main push checks remain required by the release gates.
Application CI cancels superseded runs for the same workflow and Git ref.
Different pull requests and branches keep independent check groups. Preparation
runs are serialized per PR and are not cancelled during a metadata write.

Keep the release PR in draft while collecting changes. Run all application,
quality and release-policy checks on its exact implementation SHA first. Only
when the final scope and those checks are green, apply `release-ready` once. The
workflow pushes the prepared metadata commit. Mark the PR ready and require
fresh checks plus review before the authorized merge. Do not prepare after each
failed CI attempt.

`branch_workflow.prepare_ci.workflows` lists every required workflow for this
repository: `main.yml`. `prepare` checks each latest PR run for the current SHA and
release branch before changing files or creating a version commit. Missing,
pending, failed, cancelled or skipped CI blocks preparation; an older success
cannot hide a newer failure. Run selection uses the highest workflow run number,
including when multiple runs started in the same second. An unchanged prepared tip remains an idempotent
no-op. Late fixes require new green draft CI before another final preparation;
no pushed history is rewritten automatically.

GitHub checks use an authenticated GitHub CLI (`gh`) with Actions read access.

The `branch_workflow.prepare_label` configuration binds `release-ready` to
the exact repository label ID. A label with the same name but a different ID
does not approve preparation; update the configuration if the label is
intentionally recreated. A user with write or admin access must apply it.
`release-prepare.yml` validates permissions, label identity, source and CI,
then pushes the generated preparation commit to the existing release branch.
Fork PRs and users without write access cannot authorize preparation.

If the label is applied too early, no version commit is created. After successful
CI, reapply the label or dispatch the Prepare workflow on the **release branch**
with the `pr_number` input. Do not use manual preparation as a substitute for a
failed workflow. Further implementation commits revoke approval until fresh CI
and label approval; the generated metadata commit retains approval only with
proof of its direct source, unchanged file modes and exact generated metadata.
After preparation, mark the PR ready, approve any required workflow runs and
wait for successful checks on the prepared commit. Applying the label never
authorizes a merge, publication or deployment; those require separate approval.

### Preparing an explicitly requested release

Work from a clean checkout. Fetch the relevant remotes and fast-forward local
main before starting; the helpers never fetch, push, publish or discard work.
The examples use version 2.0.1; choose the version requested by the user.

```bash
git switch main
# Fetch and fast-forward the configured remote main first.
node .release/branches.mjs start --version 2.0.1
# Or choose the next version: start --bump patch|minor|major
# Commit direct work here, or integrate a reviewed feature branch based on main:
git merge --squash feature/example
git commit -m '✨ Feature: Add example capability'
# Continue normal work commits without regenerating the changelog.
# Preview the automatically generated notes if desired:
node .release/release.mjs notes --version 2.0.1
# After authorized push and successful full CI on the exact draft release PR head:
# A repository writer applies the configured release-ready label in GitHub.
# The workflow runs prepare; do not invoke it manually as a replacement.
```

`prepare` synchronizes the declared project version files and writes CHANGELOG.md
using the shared release-note categories, then creates a metadata commit on the
release branch. Run the project-specific checks on that prepared branch. If late
fixes are needed, commit them normally and collect any further changes first.
When the release is ready again, renew label approval and checks once before
merging; do not regenerate metadata after each intermediate fix. This refreshes
only the untagged version. Existing published changelog entries remain immutable.
Release notes are generated from categorized commits since the last release.
No manual notes file or preparation override is supported. The configured
language controls the category headings; commit summaries remain unchanged.

Push the release branch only when authorized. Open a PR targeting main, wait
for review and all required checks, and merge it on GitHub using a **merge commit**
titled `🚀 Release: X.Y.Z`. Squash/rebase release merges are not allowed.
All changes to main must go through a PR. Never merge a release locally and push
main directly, and never use administrator bypasses or override required checks.
The former `branches.mjs merge` command is disabled. Local merge fixtures in the
release-tooling tests are isolated test repositories, not a publication path.

If main advances, integrate it into the release branch, resolve conflicts there,
wait for full CI, renew label approval and rerun CI. Require an up-to-date base
through branch protection
so a later main update invalidates stale checks. The release tag identifies the
successfully tested merge, regardless of whether the source branch still exists.
Inspect releases with `git log --first-parent main` and individual release work
with `git log main^1..main^2` at the relevant release merge.

### Publication and CI

Publication remains project-specific: GitHub/Gitea, container builds, package
splits, ZIP assets, environment approvals and manual publishers keep their
existing responsibilities. Version and changelog commits happen before the
main merge. Publishers must use the exact merge SHA and never add a version
commit on main after testing it. Normal commits/pushes do not authorize a release.
Legacy bare/patch/minor/major release requests choose the next explicit version
when preparing a release branch; they no longer publish a direct marker commit.

Manual workflow dispatch publishes/retries the prepared release merge already on
main; an exact input version must match it. A manual dispatch cannot bypass the
release-merge checks or synthesize another release. For the QR package, successful
`run-tests` push CI remains required for the exact merge commit.

PRs targeting main must come from `release/X.Y.Z`. Draft release PRs may run full
CI before preparation; ready PRs still require a prepared release tip.
The policy job fetches the current remote main tip and passes it explicitly to
`check-pr --base-ref`; it does not rely on a potentially stale local main branch.
If that fetched tip is missing from the release branch, CI fails before merging.
The active main ruleset requires all 15 application, quality and policy checks,
an up-to-date base and merge commits only, without bypass actors. Zero required
approving reviews supports the solo maintainer while retaining PRs and CI.
Update the hosted required-check names alongside any intentional matrix changes.
The strict base requirement covers main advancing after a policy check finishes.
Feature and Dependabot PRs belong on the active release branch and are
squash-merged there.
Retarget automatically opened dependency PRs from main before merging them;
there is no fixed versioned release target in Dependabot configuration.
These hosted settings are maintained separately from the workflow files; a
workflow change alone does not update GitHub protection.

### Cleanup after a successful release

Use a fresh release/X.Y.Z branch for each version; never reuse a released branch.
After CI, stable publication and changelog verification succeed, the final Release
workflow step runs `.release/cleanup.mjs`. It verifies the tag's merge SHA and
remote main ancestry, and deletes the source branch only if its tip is exactly
the merge's second parent and no open PRs still target the release branch. An
expected-tip lease prevents deleting work pushed after inspection. Missing remote
branches are handled idempotently. Branches with extra work are preserved.

The same helper removes a matching, inactive local branch if present. For other
local checkouts, fetch/prune and delete the integrated branch with `git branch -d`
after verifying the published tag. Keep the immutable tag and main merge; these
retain the complete release history. Do not enable immediate head-branch deletion
on PR merge as a substitute: a merged PR may still fail CI or publication.

### Version files and build identity

Preparation stores the semantic release version in application version files.
Existing display/image fields contain that version without a source SHA; commit
and commit-date fields are empty. This avoids claiming a pre-merge commit as the
identity of the later release merge. Package/ZIP releases keep this stable
version-only metadata in Git.

The OneHub and Finly container jobs check out the exact release merge and run
`.release/build-metadata.mjs --version X.Y.Z --ref MERGE_SHA` before Docker builds.
This fills display/image version, commit and date in the disposable build
checkout using that merge. The image tag and the embedded metadata therefore
agree. It creates no commit or tag and never changes the release source tree.
The helper rejects another version, a non-release commit or a different checkout.

### Changelog verification

The release notes are the prepared changelog entry from the immutable release
commit. `.release/publish-changelog.mjs` verifies that published notes match it;
it never appends a post-release documentation commit in the new workflow.
Legacy repositories without `branch_workflow` retain the old publisher behavior
for compatibility. Preserve historical tags and old version entries.

### Checks

```bash
node --test .release/release.test.mjs .release/changelog.test.mjs .release/branches.test.mjs .release/ci.test.mjs .release/label-prepare.test.mjs .release/release-check.test.mjs
node .release/release.mjs notes --version 2.0.1
```

The release engine requires Node.js 24+ and Git; no npm dependencies are needed.
Read-only note generation and planning never create a tag or publish a release.
Composer libraries derive package versions from tags unless their existing
project-specific version metadata explicitly requires otherwise.

## Repository adapter

Hosting: **github**. Tag prefix: **v**. Publisher: **existing**.

## Dependency updates

Dependency bots propose changes; they never approve, merge or publish releases.
Keep weekly Monday updates, group minor/patch changes by ecosystem, and review
major updates separately. Use `📦 Deps: <imperative English summary>` for squash
commits; a compatibility-breaking change uses `💥 Breaking:` and a major release.
Never drop supported PHP, Laravel, Python, Node or Home Assistant versions merely
to make a dependency update pass. Test the supported minimum and relevant
platforms; if necessary, keep the compatible dependency or defer the update.

Bots initially target the repository default branch so the target never points
at a deleted release branch. Do not hard-code `release/X.Y.Z` in bot configuration.
At release preparation, inspect open bot PRs and explicitly select the intended
release branch. Retarget each selected PR to that branch, update its head with
the release baseline when needed, and wait for fresh policy and integration CI.
Do not pick a release automatically when multiple releases are open. If no release
is authorized, leave the PR open; do not create a version or release on its behalf.
Security PRs also require review and testing, but must not be postponed merely
because the weekly version-update window is closed.

Squash each reviewed dependency PR through its hosted PR into the active release
branch with a meaningful categorized commit. Direct pushes to main and bot
auto-merges are not part of this process. Collect dependency PRs with the other
release work, then grant label approval once at finalization after exact-head CI.
If later commits follow, refresh it at the next finalization, not after each PR.
Merge the release itself through a PR with a merge commit,
then retain its immutable tag and retire the released branch after successful
publication. Keep open dependency PRs off branches scheduled for deletion.

GitHub uses `.github/dependabot.yml`. After this configuration reaches the
repository default branch, enable Dependabot/version updates in repository settings
if disabled. Private registries need dedicated Dependabot secrets and registry
configuration; do not copy local Composer/npm or CLI credentials into the repository.

## Metadata-only release CI

The public package runs entirely self-contained CI. The existing required
"Commit conventions and release tooling" job verifies the exact tested source
with `.release/release-check.mjs`, using only the read-only built-in GitHub token.
No private CI repository or additional secret is needed.

A prepared release PR targeting main can use the short path only when its
direct parent passed exact release PR CI, the current main is included, and
only the generated changelog changed with its file mode preserved. A release
merge on main must have exactly the verified prepared tree and successful
CI on that prepared commit and its source. Each required matrix job retains
its GitHub check name. On the short path it reports the verified source evidence
and skips its application steps. Application checks run in full for ordinary
changes, forks, Dependabot, manual CI,
or whenever the metadata or source CI evidence cannot be verified. The
required release-policy check always runs; the shortcut does not authorize
version preparation, merging or publication.
