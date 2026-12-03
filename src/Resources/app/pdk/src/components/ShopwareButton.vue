<template>
  <button
    v-test="AdminComponent.Button"
    :class="classes"
    :aria-busy="loading || undefined"
    :disabled="disabled || loading"
    type="button"
    @click="$emit('click')">
    <!-- While its action runs, the button shows the small loader in place of its icon. -->
    <PdkLoader
      v-if="loading"
      :size="Size.ExtraSmall"
      tag="span" />
    <PdkIcon
      v-else-if="icon"
      :icon="icon" />
    <slot>
      <template v-if="label">{{ translate(label) }}</template>
    </slot>
  </button>
</template>

<script lang="ts" setup>
/**
 * The PDK button with the secondary look of the Shopware admin. Only an error action has its own (critical) look.
 */
import {computed} from 'vue';
import {
  AdminComponent,
  type ButtonEmits,
  type ButtonProps,
  type ButtonSlots,
  Size,
  useLanguage,
  Variant,
} from '@myparcel-dev/pdk-admin';

// ActionButton and ResetButton also pass a variant, and ActionButton passes loading. ButtonProps has
// neither.
// There is no default label, as in WooCommerce: the toggle of a dropdown has only an icon.
const props = withDefaults(defineProps<ButtonProps & {variant?: Variant; loading?: boolean}>(), {
  label: undefined,
  loading: false,
  size: Size.Medium,
  variant: undefined,
});

defineEmits<ButtonEmits>();
defineSlots<ButtonSlots>();

const {translate} = useLanguage();

const classes = computed(() => ({
  'mypa-button': true,
  'mypa-button--critical': props.variant === Variant.Error,
  'mypa-button--sm': props.size === Size.ExtraSmall || props.size === Size.Small,
}));
</script>
