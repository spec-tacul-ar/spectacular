<template>
    <div class="flex items-center gap-2 py-4">
        <p class="font-semibold mr-auto">{{ participant.account_name }}</p>

        <p v-if="!can_edit">{{ participant.role_name }}</p>

        <DropdownMenu v-else ref="dropdown">
            <template #trigger="{ toggle }">
                <button type="button" class="flex items-end gap-1 border rounded-full bg-gray-200 leading-none px-2 py-1 dark:border-gray-700 dark:bg-gray-800" @click="toggle">
                    {{ participant.role_name }}

                    <IconSet name="caret-down" class="size-3" />
                </button>
            </template>

            <DropdownMenuItem
                @click="change('owner')"
                :icon="waiting_for === null && participant.role === 'owner' ? 'check-lg' : 'none'"
                :disabled="waiting_for !== null || participant.role === 'owner'"
                :loading="waiting_for === 'owner'">

                Owner
            </DropdownMenuItem>
            
            <DropdownMenuItem
                @click="change('editor')"
                :icon="waiting_for === null && participant.role === 'editor' ? 'check-lg' : 'none'"
                :disabled="waiting_for !== null || participant.role === 'editor'"
                :loading="waiting_for === 'editor'">

                Editor
            </DropdownMenuItem>
            
            <DropdownMenuItem
                @click="change('viewer')"
                :icon="waiting_for === null && participant.role === 'viewer' ? 'check-lg' : 'none'"
                :disabled="waiting_for !== null || participant.role === 'viewer'"
                :loading="waiting_for === 'viewer'">

                Viewer
            </DropdownMenuItem>

            <div class="h-px w-full bg-gray-200 my-2 dark:bg-gray-800"></div>

            <DropdownMenuItem
                @click="remove"
                icon="x-lg"
                :disabled="waiting_for !== null"
                :loading="waiting_for === 'remove'"
                danger>

                Remove
            </DropdownMenuItem>
        </DropdownMenu>
    </div>
</template>

<script>
import Participant from '@/stores/models/Participant';
import DropdownMenu from '@/components/DropdownMenu.vue';
import DropdownMenuItem from '@/components/DropdownMenuItem.vue';
import IconSet from '@/components/IconSet.vue';
import Model from '@/stores/Model.js';
import { isBefore, isEqual } from "date-fns";
import { useAlertsStore } from '@/stores';
        
export default {
    components: {
        DropdownMenu,
        DropdownMenuItem,
        IconSet,
    },
    computed: {
        can_edit() {
            if (!this.participant.project.can_manage) {
                return false;
            }

            if (this.participant.role === 'owner') {
                if (this.project_has_one_owner) {
                    return false;
                }

                if (isBefore(this.participant.updated_at, this.me.updated_at)) {
                    return false;
                }

                if (isEqual(this.participant.updated_at, this.me.updated_at) && !this.is_me) {
                    return false;
                }
            }

            return true;
        },
        me() {
            return this.participant.project.my_participant;
        },
        is_me() {
            return this.me.is(this.participant);
        },
        project_has_one_owner() {
            return this.participant.project.participants.where('role', 'owner').count() === 1;
        },
    },
    data() {
        return {
            waiting_for: null,
        };
    },
    inject: [
        'api',
    ],
    methods: {
        change(role) {
            if (!this.project_has_one_owner && this.is_me) {
                if (!confirm('Are you sure you wish to give up ownership of this project?')) {
                    this.$refs.dropdown.close();

                    return;
                }
            }

            this.waiting_for = role;

            this.api.post('participants/' + this.participant.id + '/edit', {role})
                .then((result) => {
                    const participant = result.data;
                    
                    Participant.repository().save(participant);

                    this.$refs.dropdown.close();

                    useAlertsStore().push('Role changed.');
                })
                .catch(error => this.errors = error.body.errors ?? {})
                .finally(() => this.waiting_for = null);
        },
        remove() {
            if (!this.project_has_one_owner && this.is_me) {
                if (!confirm('Are you sure you wish to leave this project entirely?')) {
                    this.$refs.dropdown.close();

                    return;
                }
            }

            const was_me = this.is_me;

            this.waiting_for = 'remove';

            this.api.post('participants/' + this.participant.id + '/delete')
                .then(() => {
                    useAlertsStore().push('Participant removed.');
                    
                    Participant.repository().delete(this.participant.id);

                    this.$refs.dropdown.close();

                    if (was_me) {
                        Model.resetRepositories();

                        this.$router.push({ name: 'projects.index' });
                    }
                })
                .catch(error => this.errors = error.body.errors ?? {})
                .finally(() => this.waiting_for = null);
        },
    },
    props: [
        'participant'
    ],
};
</script>
