import assert from 'node:assert/strict';
import { mkdtemp, readFile, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { pathToFileURL } from 'node:url';
import { build } from 'esbuild';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

const workspace = path.resolve(import.meta.dirname, '../..');
const temporary = await mkdtemp(path.join(tmpdir(), 'spectacular-live-updates-'));
const output = path.join(temporary, 'stores.mjs');

try {
    // Bundle the real application stores, including Vite's eager translation glob.
    await build({
        stdin: {
            contents: `export { default as Model } from './resources/js/app/stores/Model.js';
                export { default as pinia, useAuthStore } from './resources/js/app/stores/index.js';
                export { setActivePinia } from 'pinia';`,
            resolveDir: workspace,
        },
        outfile: output,
        bundle: true,
        platform: 'node',
        format: 'esm',
        alias: { '@': path.join(workspace, 'resources/js/app') },
        plugins: [{
            name: 'translations',
            setup(builder) {
                builder.onLoad({ filter: /\/translations\.js$/ }, async ({ path: file }) => {
                    const directory = path.join(workspace, 'lang/spectacular');
                    const files = {};
                    for (const name of await readdir(directory)) {
                        if (name.endsWith('.json')) {
                            files[`/lang/spectacular/${name}`] = JSON.parse(await readFile(path.join(directory, name), 'utf8'));
                        }
                    }
                    const source = await readFile(file, 'utf8');
                    return { contents: source.replace(/import\.meta\.glob\([\s\S]*?\);/, `${JSON.stringify(files)};`), loader: 'js' };
                });
            },
        }],
    });
    const { Model, pinia, setActivePinia, useAuthStore } = await import(pathToFileURL(output));
    setActivePinia(pinia);

    globalThis.localStorage = {
        getItem: () => null,
        setItem: () => {},
        removeItem: () => {},
    };

    function seed() {
        Model.resetRepositories();
        Model.repository('projects').save({ id: 'project', locale: 'en' });
        Model.repository('actors').save({ id: 'waiters', project_id: 'project', name: 'Waiters' });
        Model.repository('features').save({ id: 'orders', project_id: 'project', name: 'Orders' });
        Model.repository('requirements').save({ id: 'take-orders', feature_id: 'orders', name: 'take orders', blocked_reason: null, is_draft: false });
        Model.repository('assignments').save({ id: 'assignment', actor_id: 'waiters', requirement_id: 'take-orders' });
        Model.repository('criteria').save({ id: 'criterion', requirement_id: 'take-orders', name: 'Build the form' });
        Model.repository('unknowns').save({ id: 'unknown', requirement_id: 'take-orders', name: 'Which tables?' });
    }

    await test('following a project gives it a label without enabling collaboration, then an invitation upgrades it in place', () => {
        seed();
        useAuthStore().account = { id: 'account' };
        const projects = Model.repository('projects');
        const project = projects.save({ id: 'project', slug: null });
        assert.equal(project.is_public, false);
        assert.equal(project.can_follow, false);
        projects.save({ id: project.id, slug: 'shared-project' });
        assert.equal(project.is_public, true);
        assert.equal(project.can_follow, true);
        const follow = { id: 'follow', project_id: project.id, account_id: 'account', role: 'follower' };
        projects.save({ id: project.id, participants: [follow] });
        assert.equal(project.my_role_name, 'Follower');
        assert.equal(project.can_follow, false);
        assert.equal(project.can_collaborate, false);
        assert.equal(project.can_write, false);
        Model.repository('participants').delete(follow.id);
        assert.equal(project.can_follow, true);
        projects.save({ id: project.id, participants: [follow] });
        projects.save({ id: project.id, participants: [{ ...follow, role: 'viewer' }] });
        assert.equal(project.my_role_name, 'Viewer');
        assert.equal(project.can_collaborate, true);
        assert.equal(project.can_follow, false);
        assert.equal(project.participants.count(), 1);
    });

    await test('project changes are highlighted only after a visit and until the latest activity is read', () => {
        seed();
        const projects = Model.repository('projects');
        const first = '2026-12-14T10:00:00.000000Z';
        const latest = '2026-12-14T10:01:00.000000Z';
        const project = projects.save({ id: 'project', activity_at: first, read_at: null });
        assert.equal(project.has_new_changes, false);
        projects.save({ id: 'project', read_at: first });
        assert.equal(project.has_new_changes, false);
        projects.save({ id: 'project', activity_at: null });
        assert.equal(project.has_new_changes, false);
        projects.save({ id: 'project', activity_at: latest });
        assert.equal(project.has_new_changes, true);
        projects.save({ id: 'project', read_at: latest });
        assert.equal(project.has_new_changes, false);
    });

    await test('only collaborators with a hydrated, up-to-date project can reuse the cached data', () => {
        seed();
        useAuthStore().account = { id: 'account' };
        const projects = Model.repository('projects');
        const timestamp = '2026-12-14T10:00:00.000000Z';
        const viewer = { id: 'viewer', project_id: 'project', account_id: 'account', role: 'viewer' };
        const project = projects.save({ id: 'project', activity_at: timestamp, read_at: timestamp, participants: [viewer] });
        assert.equal(project.needs_refresh, true);
        projects.save({ id: project.id, is_hydrated: true });
        assert.equal(project.needs_refresh, false);

        for (const change of [{ activity_at: null }, { read_at: null }, { activity_at: '2026-12-14T10:01:00.000000Z' }]) {
            projects.save({ id: project.id, activity_at: timestamp, read_at: timestamp, ...change });
            assert.equal(project.needs_refresh, true);
        }

        projects.save({ id: project.id, activity_at: timestamp, participants: [{ ...viewer, role: 'follower' }] });
        assert.equal(project.needs_refresh, true);
    });

    await test('saved events insert new items, update existing items and move between parents', () => {
        seed();
        const project = Model.repository('projects').find('project');
        const requirement = Model.repository('requirements').find('take-orders');
        assert.equal(project.features.count(), 1);
        assert.equal(requirement.title, 'Waiters can take orders');
        Model.repository('features').save({ id: 'menu', project_id: 'project', name: 'Menu' });
        assert.equal(project.features.count(), 2);
        Model.repository('requirements').save({ id: 'take-orders', feature_id: 'menu' });
        assert.equal(Model.repository('features').find('orders').requirements.count(), 0);
        assert.equal(Model.repository('features').find('menu').requirements.count(), 1);
        Model.repository('requirements').save({ id: 'take-orders', name: 'review orders' });
        assert.equal(Model.repository('requirements').collection.count(), 1);
        assert.equal(requirement.title, 'Waiters can review orders');
    });

    await test('individual removal events update the visible specification', () => {
        seed();
        const requirement = Model.repository('requirements').find('take-orders');
        Model.repository('criteria').delete('criterion');
        Model.repository('unknowns').delete('unknown');
        Model.repository('assignments').delete('assignment');
        assert.equal(requirement.criteria.count(), 0);
        assert.equal(requirement.unknowns.count(), 0);
        assert.equal(requirement.title, 'Users can take orders');
        Model.repository('actors').delete('waiters');
        assert.equal(Model.repository('projects').find('project').actors.count(), 0);
    });

    await test('implemented follows the current criteria, including live updates', () => {
        seed();
        const requirement = Model.repository('requirements').find('take-orders');
        const criteria = Model.repository('criteria');
        assert.equal(requirement.is_implemented, false);
        criteria.save({ id: 'criterion', is_complete: true });
        assert.equal(requirement.is_implemented, true);
        Model.repository('requirements').save({ id: 'take-orders', is_draft: true });
        assert.equal(requirement.is_implemented, false);
        Model.repository('requirements').save({ id: 'take-orders', is_draft: false });
        criteria.save({ id: 'second', requirement_id: 'take-orders', is_complete: false });
        assert.equal(requirement.is_implemented, false);
        criteria.delete('second');
        assert.equal(requirement.is_implemented, true);
        Model.repository('requirements').save({ id: 'take-orders', is_verified: true });
        assert.equal(requirement.is_implemented, false);
        Model.repository('requirements').save({ id: 'take-orders', is_verified: false });
        assert.equal(requirement.is_implemented, true);
        criteria.delete('criterion');
        assert.equal(requirement.is_implemented, false);
    });

    await test('deleting a project clears its cached items before a fresh load', () => {
        seed();
        Model.repository('participants').save({ id: 'participant', project_id: 'project' });
        Model.repository('invitations').save({ id: 'invitation', project_id: 'project' });
        Model.repository('projects').delete('project');

        for (const repository of ['actors', 'assignments', 'criteria', 'features', 'invitations', 'participants', 'requirements', 'unknowns']) {
            assert.equal(Model.repository(repository).collection.count(), 0);
        }

        const project = Model.repository('projects').save({
            id: 'project',
            actors: [{ id: 'waiters', project_id: 'project', name: 'Waiters' }],
            features: [{
                id: 'orders',
                project_id: 'project',
                name: 'Orders',
                requirements: [{
                    id: 'take-orders',
                    feature_id: 'orders',
                    assignments: [{ id: 'assignment', actor_id: 'waiters', requirement_id: 'take-orders' }],
                    criteria: [{ id: 'criterion', requirement_id: 'take-orders' }],
                    unknowns: [{ id: 'unknown', requirement_id: 'take-orders' }],
                }],
            }],
            participants: [{ id: 'participant', project_id: 'project' }],
            invitations: [{ id: 'invitation', project_id: 'project' }],
        });

        assert.equal(project.features.count(), 1);
        assert.equal(project.actors.count(), 1);
        assert.equal(project.participants.count(), 1);
        assert.equal(project.invitations.count(), 1);
        assert.equal(Model.repository('requirements').collection.count(), 1);
    });

    await test('parent removal clears cached descendants and tolerates later child events', () => {
        seed();
        Model.repository('features').delete('orders');
        for (const repository of ['features', 'requirements', 'assignments', 'criteria', 'unknowns']) {
            assert.equal(Model.repository(repository).collection.count(), 0);
        }
        Model.repository('requirements').delete('take-orders');
        Model.repository('assignments').delete('assignment');
        Model.repository('criteria').delete('criterion');
        Model.repository('unknowns').delete('unknown');
        assert.equal(Model.repository('projects').find('project').features.count(), 0);
    });

    await test('feature visibility distinguishes empty features from filtered requirements and follows saved items', () => {
        seed();
        const project = Model.repository('projects').find('project');
        const feature = Model.repository('features').find('orders');
        Model.repository('features').save({ id: 'empty', project_id: 'project', name: 'Empty' });
        const empty_feature = Model.repository('features').find('empty');

        project.filters.setFilter('statuses', 'draft', true);
        assert.equal(feature.is_filtered, false);

        project.filters.hide_empty_features = true;
        assert.equal(feature.is_filtered, true);
        assert.equal(empty_feature.is_filtered, false);

        Model.repository('requirements').save({ id: 'take-orders', is_draft: true });
        assert.equal(feature.is_filtered, false);

        Model.repository('requirements').save({ id: 'take-orders', is_draft: false });
        assert.equal(feature.is_filtered, true);

        Model.repository('requirements').delete('take-orders');
        assert.equal(feature.is_filtered, false);
    });

    await test('feature selection filters reset along with requirement filters', () => {
        seed();
        const project = Model.repository('projects').find('project');
        const feature = Model.repository('features').find('orders');
        Model.repository('features').save({ id: 'menu', project_id: 'project', name: 'Menu' });
        const menu = Model.repository('features').find('menu');

        project.filters.toggleFeature('menu');
        assert.equal(feature.is_filtered, true);
        assert.equal(menu.is_filtered, false);

        project.filters.toggleFeatureMode();
        assert.equal(feature.is_filtered, false);
        assert.equal(menu.is_filtered, true);

        project.filters.setFilter('statuses', 'draft', true);
        project.filters.setFilter('actors', 'waiters', false);
        project.filters.hide_empty_features = true;
        assert.equal(feature.is_filtered, true);

        project.filters.clearAll();
        assert.equal(feature.is_filtered, false);
        assert.equal(menu.is_filtered, false);
        assert.equal(project.filters.has_filters, false);
        assert.equal(project.filters.hide_empty_features, false);
        assert.equal(Model.repository('requirements').find('take-orders').is_filtered, false);
    });

    await test('real MCP deletion events keep empty items and cascades removed', async () => {
        const fixture = path.join(temporary, 'deletion-events.json');
        await promisify(execFile)('php', [
            'vendor/bin/phpunit', '--filter', 'test_deletion_event_streams_do_not_reinsert_empty_items_or_cascades',
            'tests/Feature/Mcp/SpecificationWriteSafetyTest.php',
        ], { cwd: workspace, env: { ...process.env, SPECTACULAR_EVENT_FIXTURE: fixture } });
        const streams = JSON.parse(await readFile(fixture, 'utf8'));
        assert.equal(streams.length, 4);
        for (const { initial, messages } of streams) {
            Model.resetRepositories();
            for (const [repository, items] of Object.entries(initial)) {
                Model.repository(repository).saveMany(items);
            }
            for (const message of messages) {
                if (message.event === 'ProjectItemDeleted') {
                    Model.repository(message.repository).delete(message.id);
                } else {
                    Model.repository(message.repository).save(message.data);
                }
            }
            for (const message of messages.filter(item => item.event === 'ProjectItemDeleted')) {
                assert.equal(Model.repository(message.repository).find(message.id), undefined);
            }
            assert.ok(Model.repository('projects').find(initial.projects[0].id));
        }
    });
} finally {
    await rm(temporary, { recursive: true, force: true });
}
