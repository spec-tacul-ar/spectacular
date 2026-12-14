<template>
    <template v-if="['radio', 'checkbox'].includes(this.type)">
        <div class="flex">
            <div class="flex items-center mr-auto">
                <input
                    :type="input_type"
                    :id="id"
                    class="form-choice"
                    :class="{ 'is-invalid border-red-400 focus:ring-red-400 dark:border-red-800 dark:focus:ring-red-800': error, 'rounded-sm': input_type.toLowerCase() === 'checkbox' }"
                    v-bind="$attrs"
                    v-model="checked" />

                <label :for="id" class="pl-2">{{ label }}&nbsp;<span class="text-red-400" v-if="required">*</span></label>
            </div>

            <slot name="other"></slot>

            <InfoPopover v-if="has_help_slot">
                <slot name="help"></slot>
            </InfoPopover>
        </div>
    </template>
    <template v-else>
        <!-- TODO Think about allowing before and after slots. This might make the component too complicated. -->

        <div v-if="label || has_help_slot" class="w-full flex">
            <FormLabel :for="id" v-if="label" :required="required">{{ label }}</FormLabel>

            <slot name="other"></slot>

            <InfoPopover v-if="has_help_slot">
                <slot name="help"></slot>
            </InfoPopover>
        </div>
        
        <div class="relative grow">
            <slot name="prepend"></slot>

            <component :is="element"
                :type="input_type"
                :id="id"
                :list="options ? id + '_options' : null"
                class="form-control"
                :class="error ? 'border-red-400 focus:border-red-400 focus:ring-red-400 dark:border-red-800 dark:focus:border-red-800 dark:focus:ring-red-800' : ''"
                :required="required"
                v-bind="$attrs"
                v-bind:value="modelValue"
                @input="$emit('update:modelValue', $event.target.value)" />

            <slot name="append"></slot>
        </div>
    </template>

    <datalist v-if="options" :id="id + '_options'">
        <option v-for="option in options" :key="option" :value="option"></option>
    </datalist>

    <div v-if="error" class="text-red-400">{{ error[0] }}</div>
</template>

<script>
import InfoPopover from '@/components/InfoPopover.vue';
import FormLabel from '@/components/forms/FormLabel.vue';

export default {
    components: {
        FormLabel,
        InfoPopover,
    },
    computed: {
        checked: {
            get() {
                if (typeof this.modelValue === 'string') {
                    return ['1', 'true', 'on'].includes(this.modelValue);
                }

                return this.modelValue === 1 || this.modelValue === true;
            },
            set(value) {
                this.$emit('update:modelValue', value);
            }
        },
        element() {
            if (['textarea'].includes(this.type)) {
                return this.type;
            }

            return 'input';
        },
        has_help_slot() {
            return this.$slots.help;
        },
        input_type() {
            return ['textarea'].includes(this.type) ? null : this.type;
        }
    },
    emits: ['update:modelValue'],
    inheritAttrs: false,
    props: {
        'error': Array,
        'id': String,
        'label': String,
        'modelValue': {
            'validator': (value) => {
                return ['boolean', 'string', 'number'].includes(typeof value);
            }
        },
        'options': Array,
        'required': Boolean,
        'type': String
    }
};
</script>
