import assert from 'node:assert/strict';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath, pathToFileURL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { build } from 'vite';

const temporary = await mkdtemp(path.join(tmpdir(), 'spectacular-requirement-clone-'));

try {
    const bundle = await build({
        configFile: false,
        logLevel: 'error',
        resolve: { alias: { '@': fileURLToPath(new URL('../../resources/js/app', import.meta.url)) } },
        plugins: [vue(), {
            name: 'requirement-clone-test',
            resolveId(id) {
                if (id === 'requirement-clone-test' || id.endsWith('/requirement-clone-test')) return 'virtual:requirement-clone-test';
            },
            load(id) {
                if (id === 'virtual:requirement-clone-test') {
                    return `export { default as Form } from '@/components/sidepanels/Requirement.vue';
                        export { default as Model } from '@/stores/Model';
                        export { default as pinia, useAuthStore } from '@/stores';
                        export { createSSRApp } from 'vue';
                        export { routerKey } from 'vue-router';
                        export { renderToString } from 'vue/server-renderer';`;
                }
            },
        }],
        build: { ssr: 'requirement-clone-test', write: false },
        ssr: { noExternal: true },
    });

    const output = path.join(temporary, 'form.mjs');
    await writeFile(output, bundle.output[0].code);
    const { Form, Model, createSSRApp, pinia, renderToString, routerKey, useAuthStore } = await import(pathToFileURL(output));

    globalThis.localStorage = { getItem: () => null, removeItem: () => {} };

    await test('adding a criterion scrolls the newly rendered row into view', t => {
        const criteria = [{ name: 'Existing criterion' }];
        const rows = new Map();
        const scrolls = [];
        globalThis.document = { getElementById: id => rows.get(id) };
        t.after(() => delete globalThis.document);

        Form.methods.addCriterion.call({
            form: { criteria },
            elementId: name => name,
            $nextTick(callback) {
                criteria.forEach((criterion, index) => rows.set('criterion_' + index, {
                    scrollIntoView: options => scrolls.push({ index, options }),
                }));
                callback();
            },
        });

        assert.deepEqual(scrolls, [{ index: 1, options: { block: 'nearest' } }]);
    });

    await test('unchecking blocked saves a null reason but keeps the text available when rechecked', async () => {
        const form = { is_blocked: true, blocked_reason: 'Waiting for approval', criteria: [], unknowns: [] };
        const checkbox = createSSRApp({
            ...Form.components.FormInput,
            created() {
                this.checked = false;
                assert.equal(form.is_blocked, false);
                this.checked = true;
                assert.equal(form.is_blocked, true);
                assert.equal(form.blocked_reason, 'Waiting for approval');
                this.checked = false;
            },
            ssrRender() {},
        }, {
            type: 'checkbox',
            modelValue: form.is_blocked,
            'onUpdate:modelValue': value => form.is_blocked = value,
        });
        await renderToString(checkbox);

        const requests = [];
        Form.methods.submit.call({
            form,
            requirement_id: 'original',
            api: {
                async post(endpoint, data) {
                    requests.push({ endpoint, data });
                    throw { body: { errors: { name: ['Name is required.'] } } };
                },
            },
        });

        assert.equal(requests[0].endpoint, 'requirements/original/edit');
        assert.equal(requests[0].data.blocked_reason, null);
        assert.equal(form.blocked_reason, 'Waiting for approval');
    });

    await test('cloning prefills editable fields and creates a separate requirement on save', async () => {
        const requests = [];
        const props = { project_id: 'project', source_requirement_id: 'original' };
        let state;
        const app = createSSRApp({
            ...Form,
            components: {
                ...Form.components,
                // These controls use template expressions that require the client render context.
                FormInput: { render: () => null },
                FormOptions: { render: () => null },
            },
            created() { state = this; },
        }, props).use(pinia);
        app.config.globalProperties.$t = text => text;
        app.provide('echo', null);
        app.provide(routerKey, {});
        app.provide('api', {
            async post(endpoint, data) {
                requests.push({ endpoint, data: JSON.parse(JSON.stringify(data)) });

                return { data: { id: 'copy', name: data.name, feature_id: data.feature_id } };
            },
        });
        useAuthStore().account = { id: 'account' };
        Model.repository('projects').save({
            id: 'project',
            participants: [{ id: 'participant', project_id: 'project', account_id: 'account', role: 'editor' }],
            actors: [{ id: 'actor', project_id: 'project', name: 'Editor' }],
            features: [{ id: 'feature', project_id: 'project', name: 'Feature' }],
        });
        const repository = Model.repository('requirements');
        const source = repository.save({
            id: 'original',
            feature_id: 'feature',
            blocked_reason: 'Waiting for approval',
            description: '<p>Original description</p>',
            is_draft: true,
            name: 'original title',
            source: 'Workshop',
            assignments: [{ id: 'assignment', requirement_id: 'original', actor_id: 'actor' }],
            criteria: [
                { id: 'second', requirement_id: 'original', name: 'Second criterion', is_complete: false, weight: 8 },
                { id: 'first', requirement_id: 'original', name: 'First criterion', is_complete: true, weight: 3 },
            ],
            unknowns: [{ id: 'unknown', requirement_id: 'original', name: 'Original question?' }],
        });

        const html = await renderToString(app);
        assert.match(html, /Create requirement/);
        assert.match(html, /value="original title"/);
        assert.deepEqual(requests, []);
        assert.equal(repository.collection.count(), 1);
        assert.equal(state.form.name, 'original title');
        assert.equal(state.form.criteria[0].name, 'First criterion');
        assert.equal(state.form.unknowns[0].name, 'Original question?');

        state.setCleanForm();
        assert.equal(state.is_dirty, false);
        state.form.name = 'cloned title';
        state.form.criteria[0].name = 'Edited criterion';
        state.form.unknowns[0].name = 'Edited question?';
        assert.equal(state.is_dirty, true);

        const navigation = await new Promise(resolve => {
            app.config.globalProperties.$router = { push: resolve };
            state.submit();
        });

        assert.deepEqual(requests, [{
            endpoint: 'requirements',
            data: {
                actor_ids: ['actor'],
                blocked_reason: 'Waiting for approval',
                criteria: [
                    { name: 'Edited criterion', is_complete: true, weight: 0 },
                    { name: 'Second criterion', is_complete: false, weight: 1 },
                ],
                description: '<p>Original description</p>',
                feature_id: 'feature',
                is_blocked: true,
                is_draft: true,
                name: 'cloned title',
                source: 'Workshop',
                unknowns: [{ name: 'Edited question?' }],
            },
        }]);
        assert.equal(navigation.hash, '#requirement_copy');
        assert.equal(repository.find('copy').name, 'cloned title');
        assert.equal(source.name, 'original title');
        assert.equal(source.criteria.firstWhere('id', 'first').name, 'First criterion');
        assert.equal(source.unknowns.first().name, 'Original question?');
    });

    await test('unavailable clone sources redirect to the project without rendering the form', async () => {
        Model.resetRepositories();
        useAuthStore().account = { id: 'account' };
        Model.repository('projects').saveMany([
            {
                id: 'source-project',
                participants: [{ id: 'participant', project_id: 'source-project', account_id: 'account', role: 'editor' }],
                features: [{ id: 'feature', project_id: 'source-project' }],
            },
            {
                id: 'other-project',
                participants: [{ id: 'editor', project_id: 'other-project', account_id: 'account', role: 'editor' }],
            },
        ]);
        Model.repository('requirements').save({ id: 'original', feature_id: 'feature' });

        async function assertRedirect(project_id, source_requirement_id) {
            const redirects = [];
            const app = createSSRApp(Form, { project_id, source_requirement_id }).use(pinia);
            app.provide('api', {});
            app.provide('echo', null);
            app.provide(routerKey, { replace: destination => redirects.push(destination) });

            const html = await renderToString(app);

            assert.doesNotMatch(html, /<form/);
            assert.deepEqual(redirects, [{ name: 'projects.show', params: { project_id } }]);
        }

        await assertRedirect('source-project', 'missing');
        await assertRedirect('other-project', 'original');
        Model.repository('participants').find('participant').role = 'viewer';
        await assertRedirect('source-project', 'original');
    });
} finally {
    await rm(temporary, { recursive: true, force: true });
}
