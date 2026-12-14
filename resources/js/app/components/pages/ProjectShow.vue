<template>
    <DefaultLayout expanded>
        <template #toggles="{ openSidebar, closeSidebar, show_sidebar }">
            <SidebarSwitches :project :sidebar :open="show_sidebar" @change="changeSidebar($event, show_sidebar, openSidebar, closeSidebar)" />
        </template>

        <template #menu>
            <ProjectShowMenu :project />
        </template>

        <template #sidebar="{ navigate }">
            <ProjectOutline v-if="sidebar === 'outline'" :project="project" class="project-outline" @navigation="navigate" />
            <ProjectFilters v-if="sidebar === 'filters'" :project />
        </template>

        <div v-if="project.archived_at" class="flex items-center gap-3 border border-gray-300 bg-gray-100 text-gray-700 rounded-lg p-4 mb-8 print:hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
            <IconSet name="warning" class="size-5 shrink-0" />
            <p class="font-semibold mr-auto">This project is archived and cannot be edited.</p>

            <SpinnerButton
                v-if="project.can_restore"
                type="button"
                class="btn btn-primary-outline"
                :loading="is_restoring"
                icon="archive"
                @click="restore">
                
                Restore
            </SpinnerButton>

            <button v-if="project.my_role === 'owner'" type="button" class="btn btn-danger-outline" @click="openProjectDeleteModal">
                <IconSet name="trash" />
            </button>
        </div>

        <div v-else-if="!project.can_write" class="flex items-center gap-3 border border-gray-300 bg-gray-100 text-gray-700 rounded-lg p-4 mb-8 print:hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
            <IconSet name="info" class="size-5 shrink-0" />
            <p>You have view-only access to this project.</p>
        </div>
        
        <section id="introduction" class="mb-8">
            <div class="flex flex-wrap md:flex-nowrap items-center mb-8 sm:pl-8 print:pl-0">
                <h1 class="font-display font-semibold text-4xl mr-auto">{{ project.name }}</h1>

                <SpinnerButton
                    v-if="project.can_follow || project.my_role === 'follower'"
                    type="button"
                    class="btn btn-primary-outline print:hidden"
                    :loading="is_updating_follow"
                    @click="toggleFollow">

                    {{ project.my_role === 'follower' ? 'Unfollow' : 'Follow project' }}
                </SpinnerButton>

                <RouterLink v-if="project.can_write" :to="{ name: 'projects.edit' }" class="btn btn-primary"><IconSet name="edit" /> Edit project</RouterLink>
            </div>

            <div v-if="project.description" class="bg-white p-8 shadow rounded-3xl print:p-0 print:shadow-none dark:bg-gray-900">
                <RichText v-if="project.description" :markup="project.description" />
            </div>
        </section>

        <section id="users" class="mb-8">
            <div class="flex justify-between flex-wrap md:flex-nowrap items-center mb-4 ml-8 print:mx-0">
                <h2 class="text-3xl"><a href="#users">{{ $t('Users', project.locale) }}</a></h2>

                <RouterLink v-if="project.can_write" :to="{ name: 'projects.actors.create' }" class="btn btn-primary print:hidden" replace><IconSet name="plus-lg" /> Add user</RouterLink>
            </div>

            <div class="bg-white p-8 shadow rounded-3xl print:p-0 print:shadow-none space-y-4 dark:bg-gray-900">
                <p v-if="actors.isEmpty()" class="italic text-gray-400 dark:text-gray-500">{{ $t('No user roles defined', project.locale) }}</p>
                <ActorItem :actor="actor" v-for="actor in actors" :key="actor.id" />
            </div>
        </section>

        <section id="features" class="mb-4">
            <div class="flex justify-between flex-wrap md:flex-nowrap items-center mb-4 ml-8 print:mx-0">
                <h2 class="text-3xl"><a href="#features">{{ $t('Features', project.locale) }}</a></h2>

                <RouterLink v-if="project.can_write" :to="{ name: 'projects.features.create' }" class="btn btn-primary"><IconSet name="plus-lg" /> Add feature</RouterLink>
            </div>

            <div v-if="features.isEmpty()" class="bg-white p-8 shadow rounded-3xl print:p-0 print:shadow-none dark:bg-gray-900">
                <p class="italic text-gray-400 dark:text-gray-500">{{ $t('No features yet', project.locale) }}</p>
                <p v-if="project.can_write" class="mt-2 text-gray-500 print:hidden dark:text-gray-400">Add a feature to start grouping your requirements.</p>
            </div>

            <div v-else-if="visible_features.isEmpty()" class="bg-white p-8 shadow rounded-3xl print:hidden dark:bg-gray-900" role="status">
                <p class="text-gray-500 mb-4 dark:text-gray-400">{{ $t('No features or requirements match your filters.', project.locale) }}</p>
                <button type="button" class="btn btn-primary-outline" @click="project.filters.clearAll()">Clear filters</button>
            </div>

            <FeatureItem :feature="feature" v-for="feature in visible_features" :key="feature.id" />
        </section>
    </DefaultLayout>
</template>

<script>
import DefaultLayout from '@/components/layouts/DefaultLayout.vue';
import FeatureItem from '@/components/items/FeatureItem.vue';
import IconSet from '@/components/IconSet.vue';
import RichText from '@/components/RichText.vue';
import ProjectFilters from '@/components/sidebars/ProjectFilters.vue';
import ProjectDelete from '@/components/modals/ProjectDelete.vue';
import ProjectOutline from '@/components/sidebars/ProjectOutline.vue';
import ProjectShowMenu from "@/components/navigation/ProjectShowMenu.vue";
import Project from '@/stores/models/Project';
import SidebarSwitches from "@/components/navigation/SidebarSwitches.vue";
import SpinnerButton from '@/components/SpinnerButton.vue';
import ActorItem from '@/components/items/ActorItem.vue';
import { inject } from 'vue';
import { useAlertsStore, useModalStore } from '@/stores';
import Model from '@/stores/Model';

export default {
    components: {
        DefaultLayout,
        FeatureItem,
        IconSet,
        ProjectFilters,
        ProjectOutline,
        ProjectShowMenu,
        RichText,
        SidebarSwitches,
        SpinnerButton,
        ActorItem,
    },
    inject: ['api', 'echo'],
    computed: {
        features() {
            return this.project.features.sortBy('id').sortBy('weight');
        },
        project() {
            return Project.repository().find(this.project_id);
        },
        actors() {
            return this.project.actors.sortBy('id').sortBy('weight');
        },
        visible_features() {
            return this.features.filter(feature => !feature.is_filtered);
        },
    },
    data() {
        return {
            is_restoring: false,
            is_updating_follow: false,
            sidebar: 'outline',
        };
    },
    methods: {
        changeSidebar(next, is_open, openSidebar, closeSidebar) {
            if (next === this.sidebar && is_open) {
                closeSidebar();
                return;
            }

            if (!is_open) {
                openSidebar();
            }

            this.sidebar = next;
        },
        async markAsRead() {
            const project = this.project;

            if (!project.my_role || (project.read_at && !project.has_new_changes)) {
                return;
            }

            const activity_at = project.activity_at ?? project.updated_at;

            await this.api.post('projects/' + project.id + '/read', { activity_at });

            if (!project.read_at || Date.parse(activity_at) > Date.parse(project.read_at)) {
                project.read_at = activity_at;
            }
        },
        openProjectDeleteModal() {
            useModalStore().open(ProjectDelete, {project: this.project});
        },
        restore() {
            this.is_restoring = true;

            this.api.post('projects/' + this.project.id + '/restore')
                .then((result) => {
                    Project.repository().save(result.data);

                    useAlertsStore().push('Project restored.');
                })
                .finally(() => this.is_restoring = false);
        },
        checkScrollPosition() {
            this.is_scrolled_to_top = window.scrollY === 0;
        },
        scrollToBottom() {
            window.scrollTo({ top: document.body.scrollHeight });
        },
        scrollToTop() {
            window.scrollTo({ top: 0 });
        },
        async toggleFollow() {
            const project = this.project;
            const participant = project.my_participant;

            this.is_updating_follow = true;

            try {
                if (participant?.role === 'follower') {
                    await this.api.post('projects/' + project.id + '/unfollow');
                    
                    Model.repository('participants').delete(participant.id);
                    
                    project.read_at = null;
                    
                    useAlertsStore().push('Project unfollowed.');
                } else {
                    const result = await this.api.post('projects/' + project.id + '/follow');
                    
                    Project.repository().save(result.data);
                    
                    useAlertsStore().push('Project added to your Projects list.');
                }
            } finally {
                this.is_updating_follow = false;
            }
        },
    },
    mounted() {
        this.checkScrollPosition();
        
        window.addEventListener('scroll', this.checkScrollPosition);

        this.markAsRead();

        if (!this.project.can_collaborate) {
            return;
        }

        this.echo.private('projects.' + this.project_id)
            .listen('ProjectItemSaved', (message) => {
                Model.repository(message.repository).save(message.data);
            })
            .listen('ProjectItemDeleted', (message) => {
                Model.repository(message.repository).delete(message.id);
            });
    },
    props: {
        'project_id': {
            'type': String,
            'required': true
        }
    },
    provide() {
        return {
            project: this.project,
        };
    },
    async setup(props) {
        const api = inject('api');
        const store = Project.repository();
        const project = store.find(props.project_id);
        const is_hydrated = project?.is_hydrated;

        if (!is_hydrated || !project.can_collaborate || project.has_new_changes) {
            const result = await api.get('projects/' + props.project_id, {query: {'hydrate': true}});
            
            if (project) {
                store.delete(project.id);
            }
            
            store.save({...result.data, is_hydrated: true});
        }
    },
    unmounted() {
        window.removeEventListener('scroll', this.checkScrollPosition);

        if (this.project?.can_collaborate) {
            this.echo.leave('projects.' + this.project_id);
        }
    },
    watch: {
        '$route': {
            immediate: true,
            handler(route) {
                if (!route.meta.title) {
                    document.title = this.project.name;
                }
            },
        },
        is_loading(new_value) {
            if (!new_value) {
                const hash = this.$route.hash.substring(1);
                
                this.$nextTick(() => {
                    const element = document.getElementById(hash);

                    if (element) {
                        element.scrollIntoView();
                    }
                });
            }
        },
    },
};
</script>
