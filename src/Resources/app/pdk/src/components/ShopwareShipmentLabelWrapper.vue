<template>
  <div
    v-test="AdminComponent.ShipmentLabelWrapper"
    :aria-busy="loading || undefined"
    class="mypa-shipment-label">
    <slot />

    <!-- As WcShipmentLabelWrapper: the shipment stays under an overlay. The button of the
         action shows the spinner. -->
    <div
      v-if="loading"
      class="mypa-loading-overlay" />
  </div>
</template>

<script lang="ts" setup>
/**
 * The wrapper of a shipment in the order list. Without it, the PDK renders a shipment as a box,
 * which is a card. In the grid cell a shipment is a small box, as in WooCommerce. While it loads,
 * it stays under an overlay, so the cell does not jump.
 */
import {AdminComponent} from '@myparcel-dev/pdk-admin';

withDefaults(defineProps<{loading?: boolean}>(), {
  loading: false,
});
</script>
