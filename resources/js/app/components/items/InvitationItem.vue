<template>
    <div class="flex gap-4 p-4">
        <div>
            <div class="text-sm uppercase text-gray-500 dark:text-gray-400">Invitation</div>

            <div class="flex flex-wrap items-center gap-y-2 gap-x-4">
                <div class="text-2xl font-semibold">{{ invitation.project_name }}</div>

                <div class="flex gap-2">
                    <button @click="accept" type="button" class="btn btn-sm btn-primary">Accept</button>
                    <button @click="decline" type="button" class="btn btn-sm btn-danger">Decline</button>
                </div>
            </div>
        </div>

        <div class="ml-auto text-right">
            <div class="flex justify-end gap-1">
                <span class="inline-flex gap-2 leading-none p-1 px-2 text-sm rounded-full items-center bg-gray-200 text-gray-500 dark:bg-gray-800 dark:text-gray-300">
                    {{ invitation.role_name }}
                </span>
            </div>

            <p class="text-sm text-gray-500 mt-2 dark:text-gray-400"><template v-if="invitation.account_name">Invited by {{ invitation.account_name }}</template><template v-else>Invited</template> {{ created_at }} ago</p>
        </div>
    </div>
</template>

<script>
import Invitation from '@/stores/models/Invitation';
import Project from '@/stores/models/Project';
import { formatDistance } from 'date-fns';
import { useAlertsStore } from '@/stores';

export default {
    computed: {
        created_at() {
            return formatDistance(this.invitation.created_at, new Date());
        },
    },
    data() {
        return {
            is_accepting: false,
            is_deleting: false,
        };
    },
    inject: [
        'api',
    ],
    methods: {
        accept() {
            this.is_accepting = true;

            this.api.post('invitations/' + this.invitation.id + '/accept')
                .then(() => {
                    useAlertsStore().push('Invitation accepted.');
                    
                    const project = Project.repository().find(this.invitation.project_id);
                    
                    if (project) {
                        project.is_hydrated = false;
                    }

                    Invitation.repository().delete(this.invitation.id);

                    this.$router.push({ name: 'projects.show', params: { project_id: this.invitation.project_id }});
                })
                .finally(() => this.is_accepting = false);
        },
        decline() {
            this.is_deleting = true;

            this.api.post('invitations/' + this.invitation.id + '/delete')
                .then(() => {
                    useAlertsStore().push('Invitation declined.');
                    
                    Invitation.repository().delete(this.invitation.id);
                })
                .finally(() => this.is_deleting = false);
        },
    },
    props: [
        'invitation'
    ],
};
</script>
