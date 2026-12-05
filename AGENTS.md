# Package development

## Package-specific checks

Run relevant PHP and Laravel integration tests with `composer test`.
For installer changes, also run `composer test-install` with a supported Python
interpreter; this separate test creates a fresh environment and requires network
access. Audit playground dependencies with `npm --prefix playground audit --audit-level=low`.
For Python dependency or decoder changes, install `python/requirements.txt` in a
virtual environment and run `python -m unittest discover -s python -p 'test_*.py' -v`
with that environment's interpreter. Require Python 3.12 or newer; test the minimum supported version and Python 3.14.
The release workflow additionally requires successful `run-tests` push CI for the
exact release commit. Composer derives the package version from Git tags; do not
add a version field to `composer.json`.

Heavy dependency resolution must follow the inherited memory limits and execution
rules. Keep machine-specific paths and wrapper configuration out of package CI.

## Shared commit and release policy

Use `.release/README.md` and `.release/config.json`. The authorized workflow is
`main → feature/* → release/X.Y.Z → main`, without a develop branch. Squash each
reviewed feature into the release branch with a categorized English commit.
Direct categorized commits on release/X.Y.Z are equally allowed and do not need
to be squashed. Both kinds of work may be mixed. Ordinary work commits do not
update version metadata or CHANGELOG.md. Once the intended release scope is
complete, validate the exact implementation commit through a draft release PR.
Only after all configured CI workflows are green, apply the configured
`release-ready` label once; the workflow generates notes from categorized commits
since the preceding release and runs prepare. No manual notes file is maintained.
Do not substitute a manual prepare. Ready PRs still require a prepared tip
and fresh checks; do not create version commits during CI troubleshooting.
If more commits follow preparation, defer the refresh until the release scope is
complete again, then renew label approval and checks before merging the release PR.
Do not run prepare after every commit or merely to leave the branch prepared.
Merge the prepared release into main only
through a reviewed pull request, using a merge commit titled `🚀 Release: X.Y.Z`.
Never merge locally into main, push main directly, use admin bypasses or override
required checks, including during an authorized release. Tag/publish that SHA after
the required checks. Retarget dependency PRs to the active release branch.

After successful CI, publication and tag/changelog verification, delete the
versioned release branch remotely and locally when it still points to the merged
release tip and has no remaining open PRs. Preserve branches with additional work.
Never reuse a released branch; start the next release/X.Y.Z from updated main.
The immutable tag and merge parents preserve the released history after deletion.

Keep existing tags, history, publisher/build/deployment approvals and user work.
Never rewrite main to regroup commits from before the transition. Normal changes
and this workflow implementation do not authorize commits, pushes, releases or
deployments. A user-requested patch/minor/major release determines the explicit
version used for the release branch. Manual publication must validate the same
prepared merge; it cannot generate a version successor on main.

Use `<emoji> <Type>: <imperative English summary>`. Reserve `✨ Feature:` for an
independent new capability. Run the affected release-tooling tests and preview
notes before committing release-tooling changes. Published notes must match the
prepared changelog at the immutable tag. The changelog publisher verifies this
without adding another main commit. See `.release/README.md` for commands.

## Dependency update policy

Follow the dependency-update section in `.release/README.md`. Bots open weekly
update PRs on the default branch; select and retarget reviewed updates to the
explicitly authorized release branch, rerun CI, and squash through their PRs.
Never auto-merge dependency PRs or change supported runtime/framework versions
just to satisfy an update. Compatibility breaks require an explicit major release.
Collect dependency updates with the other work; grant label approval once when
the release scope and exact-head CI are complete, refreshing only at finalization
if later commits were added.
No bot commit authorizes a release.

## Label-gesteuerte Versionsvorbereitung

Bei eingerichtetem `branch_workflow.prepare_label` erfolgt die finale
Versionsvorbereitung über `release-ready` mit der konfigurierten exakten Label-ID.
Die Release-Notes werden automatisch aus den kategorisierten Commits seit dem
letzten Release erzeugt. Eine manuelle Notes-Datei ist nicht vorgesehen.
Erst nach grüner CI den endgültigen fachlichen Commit
freigeben; bei Workflowfehlern keine manuelle Vorbereitung als stillen Ersatz
verwenden. Weitere fachliche Commits benötigen eine erneute Freigabe. Nach dem
Versionscommit den PR zur Prüfung freigeben und frische CI abwarten. Merge,
Veröffentlichung und Deployment bleiben separat und ausdrücklich beauftragt.
