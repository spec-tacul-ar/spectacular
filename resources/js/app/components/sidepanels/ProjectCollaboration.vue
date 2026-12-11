<template>
    <SidepanelLayout help="/docs/team">
        <template #toolbar>
            <Tooltip v-if="can_leave" text="Leave project">
                <button type="button" class="p-2" @click="leave">
                    <IconSet name="leave" class="text-red-400 dark:text-red-300 size-6" />
                </button>
            </Tooltip>
        </template>

        <h2 class="text-4xl font-light mb-4">Collaboration</h2>

        <dl class="bg-gray-50 p-4 -mx-4 grid grid-cols-[max-content_1fr] gap-4 mb-4 dark:bg-gray-900">
            <dt class="font-semibold">Owners</dt>
            <dd>Can do everything, including invite others and delete the project.</dd>

            <dt class="font-semibold">Editors</dt>
            <dd>Can view and edit projects.</dd>

            <dt class="font-semibold">Reviewers</dt>
            <dd>Can only view projects.</dd>
        </dl>

        <div class="divide-y divide-gray-200 mb-4 dark:divide-gray-800">
            <div v-for="collaboration in collaborations" :key="collaboration.id">
                <CollaborationItem :collaboration="collaboration" />
            </div>
        </div>

        <section v-if="project.can_manage">
            <h3 class="text-3xl font-light mb-4">Invitations</h3>

            <form class="mb-4" @submit.prevent="submit()">
                <p class="mb-4">Share this project with other people so they can view it.</p>

                <div class="mb-4">
                    <FormInput
                        type="email"
                        :id="elementId('email')"
                        label="Email address"
                        rows="3"
                        :error="errors.email"
                        v-model="form.email"
                        required />
                </div>

                <div class="mb-4">
                    <FormOptions
                        type="radio"
                        :options="roles"
                        :id="elementId('role')"
                        label="Role"
                        :error="errors.role"
                        v-model="form.role"
                        required />
                </div>

                <button type="submit" class="btn btn-primary mt-2">Invite</button>
            </form>

            <LoadingSpinner v-if="is_loading" label="Loading invitations" />

            <p v-else-if="has_loaded_invitations && invitations.isEmpty()" class="text-center text-gray-400 dark:text-gray-500">No pending invitations.</p>

            <div class="divide-y divide-gray-200 dark:divide-gray-800">
                <div v-for="invitation in invitations" :key="invitation.id" class="flex items-center gap-2 py-4">
                    <div class="mr-auto">
                        <div class="flex gap-4 items-baseline">
                            <p class="font-semibold mr-auto">{{ invitation.email }}</p>
                            <span class="border bg-gray-200 text-sm rounded leading-none px-2 py-1 dark:border-gray-700 dark:bg-gray-800">{{ invitation.role_name }}</span>
                        </div>

                        <p v-if="invitation.account_name" class="text-sm text-gray-400 dark:text-gray-500">Invited by {{ invitation.account_name }}</p>
                    </div>

                    <button type="button" class="btn btn-sm btn-danger-outline" @click="removeInvitation(invitation)"><IconSet name="x-lg" class="size-4" /></button>
                </div>
            </div>
        </section>
        <section v-if="project.can_manage" class="mt-8">
            <h3 class="text-3xl font-light mb-4">Publishing</h3>
            <p class="mb-4">Publish your specification so anyone with the link can view it.</p>
            <form v-if="!project.is_public" @submit.prevent="publish()">
                <FormInput
                    type="text"
                    :id="elementId('slug')"
                    label="Public URL slug"
                    :error="publishing_errors.slug"
                    v-model="publishing_slug"
                    required />
                <p class="text-sm text-gray-500 mt-1 mb-4 dark:text-gray-400">Suggested: <a href="#" class="underline" @click.prevent="publishing_slug = suggested_slug">{{ suggested_slug }}</a></p>
                <SpinnerButton type="submit" class="btn btn-primary-outline" :loading="is_publishing">Publish</SpinnerButton>
            </form>
            <div v-else>
                <p class="mb-4 rounded-lg bg-gray-100 p-4 dark:bg-gray-800">
                    <a :href="preview_url" class="text-blue-600 underline break-all" target="_blank" rel="noopener">{{ preview_url }}</a>
                </p>
                <button type="button" class="btn btn-danger-outline" :disabled="is_publishing" @click="unpublish()">Unpublish</button>
            </div>
        </section>
    </SidepanelLayout>
</template>

<script>
import CollaborationItem from '@/components/items/CollaborationItem.vue';
import Collaboration from '@/stores/models/Collaboration';
import Invitation from '@/stores/models/Invitation';
import Project from '@/stores/models/Project';
import FormInput from '@/components/forms/FormInput.vue';
import FormOptions from '@/components/forms/FormOptions.vue';
import IconSet from '@/components/IconSet.vue';
import KeyboardShortcuts from '@/mixins/KeyboardShortcuts';
import LoadingSpinner from '@/components/LoadingSpinner.vue';
import Model from '@/stores/Model.js';
import SidepanelLayout from '@/components/layouts/SidepanelLayout.vue';
import SpinnerButton from '@/components/SpinnerButton.vue';
import Tooltip from '@/components/Tooltip.vue';
import TrackDirty from '@/mixins/TrackDirty';
import UniqueId from '@/mixins/UniqueId';
import { useAlertsStore, useAuthStore } from '@/stores';

export default {
    components: {
        CollaborationItem,
        FormInput,
        FormOptions,
        IconSet,
        LoadingSpinner,
        SidepanelLayout,
        SpinnerButton,
        Tooltip,
    },
    computed: {
        active_invitations() {
            return this.project.invitations.whereNotNull('account').sortByDesc('created_at');
        },
        can_leave() {
            const me = this.project.collaborations.firstWhere('account_id', useAuthStore().account.id);

            if (!me) {
                return false;
            }

            if (me.role === 'owner') {
                return this.project.collaborations.where('role', 'owner').count() > 1;
            }

            return true;
        },
        suggested_slug() {
            return this.project.export_slug.slice(0, 100).replace(/-+$/, '') || 'project';
        },
        preview_url() {
            return window.location.origin + '/specifications/' + this.project.slug;
        },
        pending_invitations() {
            return this.project.invitations.whereNull('account').sortByDesc('created_at');
        },
        collaborations() {
            const order = { owner: 1, editor: 2, reviewer: 3 };

            return this.project.collaborations
                .sortBy('created_at')
                .sortBy(collaboration => order[collaboration.role.value]);
        },
        invitations() {
            return this.project.invitations
                .sortBy('email');
        },
    },
    data() {
        return {
            errors: {},
            form: {
                email: null,
                role: null,
            },
            has_loaded_invitations: false,
            is_loading: false,
            is_saving: false,
            is_publishing: false,
            publishing_errors: {},
            publishing_slug: this.project.slug ?? '',
            is_removing: false,
            roles: [
                {
                    id: 'owner',
                    name: 'Owner',
                }, {
                    id: 'editor',
                    name: 'Editor',
                }, {
                    id: 'reviewer',
                    name: 'Reviewer',
                },
            ],
        };
    },
    inject: [
        'api',
    ],
    methods: {
        leave() {
            if (!confirm('Are you sure you wish to leave this project entirely?')) {
                return;
            }

            const me = this.project.collaborations.firstWhere('account_id', useAuthStore().account.id);

            this.api.post('collaborations/' + me.id + '/delete')
                .then(() => {
                    // TODO Is is even possible to do this without an error?
                    Model.resetRepositories();

                    this.$router.push({ name: 'projects.index' });

                    useAlertsStore().push('You have left the project.');
                })
                .catch(error => this.errors = error.body.errors ?? {});
        },
        removeInvitation(invitation) {
            if (!confirm('Are you sure?')) {
                return;
            }

            this.is_removing = true;

            this.api.post('invitations/' + invitation.id + '/delete')
                .then(() => {
                    Invitation.repository().delete(invitation.id);
                })
                .finally(() => this.is_removing = false);
        },
        publish() {
            this.publishing_errors = {};
            this.is_publishing = true;
            this.api.post('projects/' + this.project.id + '/publish', { slug: this.publishing_slug })
                .then((result) => {
                    Project.repository().save(result.data);
                    useAlertsStore().push('Project published.');
                })
                .catch(error => this.publishing_errors = error.body?.errors ?? {})
                .finally(() => this.is_publishing = false);
        },
        unpublish() {
            this.is_publishing = true;
            this.api.post('projects/' + this.project.id + '/unpublish')
                .then((result) => {
                    Project.repository().save(result.data);
                    this.publishing_slug = '';
                    useAlertsStore().push('Project unpublished.');
                })
                .finally(() => this.is_publishing = false);
        },
        submit() {
            this.errors = {};
            this.is_saving = true;

            this.api.post('invitations', {...this.form, 'project_id': this.project_id})
                .then((result) => {
                    const invitation = result.data;
                    
                    Invitation.repository().save(invitation);

                    useAlertsStore().push('Invitation sent.');

                    this.form.email = '';

                    this.setCleanForm();
                })
                .catch(error => this.errors = error.body.errors ?? {})
                .finally(() => this.is_saving = false);
        }
    },
    mixins: [
        KeyboardShortcuts,
        TrackDirty,
        UniqueId
    ],
    mounted() {
        if (this.project.my_role) {
            this.api.get('collaborations', { query: { project_id: this.project_id } })
                .then((result) => Collaboration.repository().saveMany(result.data));
        }

        if (this.project.can_manage) {
            this.is_loading = true;

            this.api.get('invitations', { query: { project_id: this.project_id } })
                .then((result) => {
                    Invitation.repository().saveMany(result.data);
                    this.has_loaded_invitations = true;
                })
                .finally(() => this.is_loading = false);
        }
    },
    props: {
        'project_id': {
            'type': String,
            'required': true
        }
    },
    async setup(props) {
        return {
            project: Project.repository().find(props.project_id),
        };
    },
};
</script>
