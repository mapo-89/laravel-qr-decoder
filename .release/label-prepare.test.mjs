import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync, writeFileSync } from 'node:fs'
import { fixture } from './fixture.mjs'
import { prepareRelease } from './branches.mjs'
import { preparedNotes } from './release.mjs'
import { releaseTarget, hasReleaseLabel, canApprove, approvalStatus, metadataOnly, prepareFromLabel, hostAdapter } from './label-prepare.mjs'

const gate = { organization: 'postler-it', name: 'release-ready', id: 1 }
function setup(context, hosting = 'gitea', changelog = true) {
    const f = fixture(context)
    const local = { hosting, tag_prefix: '', version_files: [{ path: 'version.json', keys: ['version'] }],
        branch_workflow: { main: 'main', release_prefix: 'release/', prepare_label: gate } }
    f.configure(local)
    writeFileSync('version.json', '{"version":"1.0.0"}\n')
    if (changelog) writeFileSync('CHANGELOG.md', '# Änderungsprotokoll\n\n## 1.0.0\n\n- Vorherige Version.\n')
    f.git('add', '.'); f.commit('🔧 Chore: Configure release'); f.git('tag', '1.0.0')
    f.git('switch', '-c', 'release/1.1.0')
    writeFileSync('feature.txt', 'A new feature\n')
    f.git('add', '.'); f.commit('✨ Feature: Add example')
    const settings = { ...local, branch_workflow: { ...local.branch_workflow,
        prepare_ci: { repository: 'postler-it/example', workflows: ['ci.yml', 'release-policy.yml'] } } }
    const repo = { full_name: 'postler-it/example' }
    const pr = { state: 'open', merged: false, draft: true, html_url: 'https://git.example.test/pr/3',
        head: { repo, ref: 'release/1.1.0', sha: f.git('rev-parse', 'HEAD') }, base: { repo, ref: 'main' }, labels: [gate] }
    const source = pr.head.sha, writes = [], statuses = new Map()
    const state = { permission: 'write', ci: 'success', prepares: 0, pushes: 0 }
    const api = async (path, method = 'GET', body) => {
        if (method !== 'GET') writes.push({ path, method, body })
        if (path === '/pulls/3') return structuredClone(pr)
        if (path.includes('/permission')) return { permission: state.permission }
        if (path === '/assignees') return state.permission === 'read' ? [] : [{ login: 'maintainer' }]
        if (path.startsWith('/statuses/') || path.startsWith('/commits/')) {
            const sha = path.startsWith('/commits/') ? path.split('/')[2] : path.split('/').at(-1)
            if (method === 'POST') statuses.set(sha, [{ ...body, status: body.state }])
            return statuses.get(sha) || []
        }
        if (method === 'DELETE') { pr.labels = []; return null }
        throw Error('Unexpected API call: ' + path)
    }
    const execute = (command, args) => {
        if (args[0]?.endsWith('/ci.mjs') || (command === 'gh' && args[0] === 'run')) return JSON.stringify([{ number: 1, headSha: pr.head.sha, headBranch: pr.head.ref,
            event: 'pull_request', status: state.ci === 'success' ? 'completed' : 'in_progress', conclusion: state.ci }])
        if (command === process.execPath) {
            state.prepares++; assert.deepEqual(args, ['.release/branches.mjs', 'prepare'])
            prepareRelease()
            if (state.projectMetadata) {
                const document = JSON.parse(readFileSync('version.json', 'utf8'))
                document.display_version = 'generated project metadata'
                writeFileSync('version.json', JSON.stringify(document))
                f.git('add', 'version.json'); f.git('commit', '--amend', '--no-edit')
            }
            return ''
        }
        if (command === 'git' && args[0] === 'push') { state.pushes++; pr.head.sha = f.git('rev-parse', 'HEAD'); return '' }
        if (command === 'git' && args[0] === 'config') return ''
        throw Error('Unexpected execution')
    }
    const run = (event = { action: 'label_updated', pull_request: { head: { sha: pr.head.sha } } }) => prepareFromLabel({ settings, event,
        eventName: 'pull_request', actor: 'maintainer', number: 3, api, execute })
    return { f, pr, source, writes, state, run, settings, statuses }
}

test('organization label identity, same-repository target and writer permission are required', context => {
    const h = setup(context)
    assert.equal(releaseTarget(h.pr, h.settings).version, '1.1.0')
    assert.equal(hasReleaseLabel({ labels: [{ ...gate, id: 2 }] }, gate), false)
    assert.equal(canApprove([{ login: 'another-writer' }], 'maintainer'), false)
    assert.equal(canApprove([{ login: 'Maintainer' }], 'maintainer'), true)
    assert.equal(canApprove({}, 'maintainer'), false)
    assert.throws(() => releaseTarget({ ...h.pr, head: { ...h.pr.head, repo: { full_name: 'fork/example' } } }, h.settings))
    assert.equal(approvalStatus([{ context: 'release-ready/pr-3', status: 'failure' }, { context: 'release-ready/pr-3', status: 'success' }], 3), false)
})

test('green approved source produces exactly one version commit and retains approval on its generated successor', async context => {
    const h = setup(context)
    assert.match(await h.run(), /prepared; fresh CI/)
    assert.equal(h.state.prepares, 1); assert.equal(h.state.pushes, 1)
    assert.notEqual(h.pr.head.sha, h.source)
    assert.match(await h.run({ action: 'synchronize', pull_request: { head: { sha: h.pr.head.sha } } }), /Already prepared/)
    assert.equal(h.state.prepares, 1); assert.equal(h.pr.labels.length, 1)
    h.f.commit('🐛 Fix: Change approved scope'); h.pr.head.sha = h.f.git('rev-parse', 'HEAD')
    assert.match(await h.run({ action: 'synchronize' }), /approval removed/)
    assert.equal(h.pr.labels.length, 0); assert.equal(h.state.prepares, 1)
})

test('pending CI and read-only actors cannot create approval or version commits', async context => {
    const h = setup(context); h.state.ci = 'pending'
    await assert.rejects(h.run(), /Wait for successful/)
    assert.equal(h.writes.length, 0); assert.equal(h.f.git('rev-parse', 'HEAD'), h.source)
    h.state.ci = 'success'; h.state.permission = 'read'
    await assert.rejects(h.run(), /write permission/)
    assert.equal(h.state.prepares, 0); assert.equal(h.writes.length, 0)
})

test('changing a version file mode invalidates otherwise prepared metadata', async context => {
    const h = setup(context)
    await h.run()
    h.f.git('update-index', '--chmod=+x', 'version.json')
    h.f.git('commit', '--amend', '--no-edit')
    h.pr.head.sha = h.f.git('rev-parse', 'HEAD')
    assert.match(await h.run({ action: 'synchronize' }), /approval removed/)
    assert.equal(h.pr.labels.length, 0)
})

test('stale label events and unapproved new commits never prepare a moving target', async context => {
    const h = setup(context)
    assert.match(await h.run({ action: 'label_updated', pull_request: { head: { sha: 'a'.repeat(40) } } }), /Stale/)
    assert.match(await h.run({ action: 'synchronize' }), /approval removed/)
    assert.equal(h.state.prepares, 0)
})

test('label approval generates categorized notes from the exact approved commits and refreshes after a late fix', async context => {
    const h = setup(context)
    assert.match(await h.run(), /prepared; fresh CI/)
    assert.match(preparedNotes('HEAD', '1.1.0'), /### ✨ Features\n- Add example/)
    assert.doesNotMatch(preparedNotes('HEAD', '1.1.0'), /Configure release/)
    assert.equal(h.f.git('ls-files', '.release/notes.md'), '')
    h.f.commit('🐛 Fix: Correct late issue'); h.pr.head.sha = h.f.git('rev-parse', 'HEAD')
    assert.match(await h.run({ action: 'synchronize' }), /approval removed/)
    h.pr.labels = [gate]
    h.state.ci = 'pending'
    await assert.rejects(h.run(), /Wait for successful/)
    h.state.ci = 'success'
    assert.match(await h.run(), /prepared; fresh CI/)
    const notes = preparedNotes('HEAD', '1.1.0')
    assert.match(notes, /Add example/)
    assert.match(notes, /### 🐛 Fixes\n- Correct late issue/)
    assert.doesNotMatch(notes, /set version/)
    assert.equal(readFileSync('CHANGELOG.md', 'utf8').match(/^## 1\.1\.0/gm).length, 1)
    assert.match(readFileSync('CHANGELOG.md', 'utf8'), /Vorherige Version/)
})

test('metadata proof rejects hidden application edits, changed old notes, and extra JSON fields', () => {
    const settings = { version_files: [{ path: 'version.json', keys: ['version'] }], version_text_files: [] }
    assert.equal(metadataOnly({ 'app.js': 'old' }, { 'app.js': 'new' }, settings, '1.1.0'), false)
    assert.equal(metadataOnly({ 'version.json': '{"version":"1.0.0","secret":false}' }, { 'version.json': '{"version":"1.1.0","secret":true}' }, settings, '1.1.0'), false)
    assert.equal(metadataOnly({ 'CHANGELOG.md': '# Notes\n\n## 1.0.0\nOld' }, { 'CHANGELOG.md': '# Notes\n\n## 1.1.0\nNew\n\n## 1.0.0\nChanged' }, settings, '1.1.0'), false)
})

test('metadata proof recognizes v-prefixed changelog entries and protects published history', () => {
    const previous = '# Changelog\n\n## v1.0.0 - 2026-01-01\n\nPublished notes.\n'
    const prepared = '# Changelog\n\n## v1.1.0 - 2026-02-01\n\nNew notes.\n\n## v1.0.0 - 2026-01-01\n\nPublished notes.\n'
    assert.equal(metadataOnly({ 'CHANGELOG.md': previous }, { 'CHANGELOG.md': prepared }, {}, '1.1.0'), true)
    assert.equal(metadataOnly({ 'CHANGELOG.md': previous }, { 'CHANGELOG.md': prepared.replace('Published notes.', 'Changed notes.') }, {}, '1.1.0'), false)
})


test('GitHub repository labels use writer permissions, GitHub statuses and names when removing approval', async context => {
    const h = setup(context, 'github')
    const label = { scope: 'repository', name: 'release-ready', id: 55 }
    h.settings.branch_workflow.prepare_label = label; h.pr.labels = [label]
    assert.equal(releaseTarget(h.pr, h.settings).sha, h.source)
    assert.match(await h.run(), /prepared; fresh CI/)
    assert.match(await h.run({ action: 'synchronize' }), /Already prepared/)
    h.f.commit('🐛 Fix: Extend scope'); h.pr.head.sha = h.f.git('rev-parse', 'HEAD')
    assert.match(await h.run({ action: 'synchronize' }), /approval removed/)
    assert.equal(h.writes.at(-1).path, '/issues/3/labels/release-ready')
})

test('project-generated metadata retains approval only for the recorded exact preparation result', async context => {
    const h = setup(context)
    h.state.projectMetadata = true
    assert.match(await h.run(), /prepared; fresh CI/)
    assert.match(await h.run({ action: 'synchronize' }), /Already prepared/)
    const value = JSON.parse(readFileSync('version.json', 'utf8'))
    value.display_version = 'unapproved modification'
    writeFileSync('version.json', JSON.stringify(value))
    h.f.git('add', 'version.json'); h.f.git('commit', '--amend', '--no-edit')
    h.pr.head.sha = h.f.git('rev-parse', 'HEAD')
    assert.match(await h.run({ action: 'synchronize' }), /approval removed/)
})

test('host adapters reject unsupported hosts and GitHub readers', async () => {
    assert.throws(() => hostAdapter('unknown', () => {}), /Unsupported/)
    const host = hostAdapter('github', async () => ({ permission: 'read' }))
    assert.equal(await host.canApprove('reader'), false)
    assert.equal(approvalStatus([{ context: 'release-ready/pr-3', state: 'success', description: 'Prepared commit abc' }], 3, 'abc'), true)
    assert.equal(approvalStatus([{ context: 'release-ready/pr-3', state: 'success', description: 'Prepared commit abc' }], 3, 'def'), false)
})


test('the first generated changelog retains approval without permitting additional new files', async context => {
    const h = setup(context, 'gitea', false)
    assert.match(await h.run(), /prepared; fresh CI/)
    assert.match(await h.run({ action: 'synchronize' }), /Already prepared/)
    writeFileSync('unexpected.js', 'unapproved source')
    h.f.git('add', 'unexpected.js'); h.f.git('commit', '--amend', '--no-edit')
    h.pr.head.sha = h.f.git('rev-parse', 'HEAD')
    assert.match(await h.run({ action: 'synchronize' }), /approval removed/)
})
