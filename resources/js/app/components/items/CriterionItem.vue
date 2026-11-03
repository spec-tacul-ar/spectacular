<template>
    <li class="flex gap-4 items-center bg-white px-4 py-2 dark:bg-gray-900">
        <div class="mr-auto">
            {{ criterion.name }}
        </div>

        <span v-if="criterion.is_complete" class="flex items-center gap-1 text-green-400 text-nowrap dark:text-green-500">
            <IconSet name="check" />
            {{ $t('Complete', project.locale) }}
        </span>

        <DropdownMenu v-if="project.can_write" ref="dropdown">
            <DropdownMenuItem
                :icon="!criterion.is_complete ? 'check-lg' : 'x-lg'"
                :loading="is_waiting_for_complete"
                @click.stop="toggleComplete()">

                Mark as {{ criterion.is_complete ? 'incomplete' : 'complete' }}
            </DropdownMenuItem>

            <DropdownMenuItem
                icon="trash"
                :loading="is_waiting_for_remove"
                @click.stop="remove()"
                danger>

                Delete
            </DropdownMenuItem>
        </DropdownMenu>
    </li>
</template>

<script>
import DropdownMenu from '@/components/DropdownMenu.vue';
import DropdownMenuItem from '@/components/DropdownMenuItem.vue';
import { useAlertsStore } from '@/stores';
import IconSet from '@/components/IconSet.vue';
import Requirement from '@/stores/models/Requirement';
import Criterion from '@/stores/models/Criterion';

export default {
    inject: ['api', 'project'],
    components: {
        IconSet,
        DropdownMenu,
        DropdownMenuItem,
    },
    data() {
        return {
            'is_waiting_for_complete': false,
            'is_waiting_for_remove': false
        };
    },
    methods: {
        toggleComplete() {
            this.is_waiting_for_complete = true;

            this.api.post('criteria/' + this.criterion.id + '/toggle', {
                'is_complete': !this.criterion.is_complete
            })
                .then(async (result) => {
                    Criterion.repository().save(result.data);

                    // Criterion activity can make the requirement incomplete, so reload its timestamps.
                    const requirement = await this.api.get('requirements/' + this.criterion.requirement_id);

                    Requirement.repository().save(requirement.data);

                    useAlertsStore().push('Acceptance criterion updated.');

                    this.$refs.dropdown.close();
                })
                .finally(() => this.is_waiting_for_complete = false);
        },
        remove() {
            this.is_waiting_for_remove = true;

            this.api.post('criteria/' + this.criterion.id + '/delete')
                .then(async () => {
                    const result = await this.api.get('requirements/' + this.criterion.requirement_id);

                    Requirement.repository().save(result.data);
                })
                .then(() => {
                    this.$nextTick(function () {
                        Criterion.repository().delete(this.criterion.id);
                    });

                    useAlertsStore().push('Acceptance criterion deleted.');
                })
                .finally(() => this.is_waiting_for_remove = false);
        },
    },
    props: [
        'criterion'
    ]
};
</script>
