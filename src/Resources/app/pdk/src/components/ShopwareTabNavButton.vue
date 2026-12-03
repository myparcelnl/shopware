<template>
  <button
    v-test="AdminComponent.TabNavButton"
    :aria-selected="active ? 'true' : 'false'"
    class="mypa-tab"
    type="button"
    @click="$emit('click')">
    <slot />
  </button>
</template>

<script lang="ts" setup>
/**
 * The PDK tab button as a tab of the Shopware admin. TabNavigation of the PDK puts role="tablist" on
 * the wrapper and role="tab" on this button, so the active tab has aria-selected, which also draws
 * the brand line below it.
 */
import {AdminComponent, type TabNavButtonEmits, type TabNavButtonProps} from '@myparcel-dev/pdk-admin';

defineProps<TabNavButtonProps>();
defineEmits<TabNavButtonEmits>();
</script>
