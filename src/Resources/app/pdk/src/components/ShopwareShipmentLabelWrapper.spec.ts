import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {type App, createApp, defineComponent, h} from 'vue';
import ShopwareShipmentLabelWrapper from './ShopwareShipmentLabelWrapper.vue';

vi.mock('@myparcel-dev/pdk-admin', () => ({
  AdminComponent: {ShipmentLabelWrapper: 'ShipmentLabelWrapper'},
  Size: {Small: 'sm'},
}));

let app: App | undefined;
let container: HTMLElement;
const onClick = vi.fn();

const mount = (props: Record<string, unknown> = {}) => {
  app = createApp({
    render: () =>
      h(ShopwareShipmentLabelWrapper, {class: 'cursor', onClick, ...props}, {
        default: () => h('p', {class: 'shipment'}, 'Shipment'),
      }),
  });
  app.directive('test', {});
  app.component('PdkLoader', defineComponent({props: ['size'], setup: (p) => () => h('i', {class: 'loader', 'data-size': p.size})}));
  app.mount(container);
};

const find = (selector: string): HTMLElement | null => container.querySelector(selector);

describe('ShopwareShipmentLabelWrapper', () => {
  beforeEach(() => {
    onClick.mockReset();
    container = document.createElement('div');
    document.body.append(container);
  });

  afterEach(() => {
    app?.unmount();
    app = undefined;
    container.remove();
  });

  it('renders the shipment in a plain block, not in a card', () => {
    mount();

    expect(find('.shipment')).not.toBeNull();
    expect(find('.mypa-card')).toBeNull();
    expect(find('.mypa-loading-overlay')).toBeNull();
  });

  // As WcShipmentLabelWrapper in WooCommerce: the shipment stays under an overlay, so the cell does not jump.
  // The button of the action shows the spinner, so the overlay has none.
  it('keeps the shipment under an overlay while loading', () => {
    mount({loading: true});

    const root = container.firstElementChild as HTMLElement;

    expect(find('.shipment')).not.toBeNull();
    expect(root.getAttribute('aria-busy')).toBe('true');
    expect(root.querySelector(':scope > .mypa-loading-overlay')).not.toBeNull();
    expect(find('.loader')).toBeNull();
  });

  // The PDK gives the wrapper a class and a click handler that stops the click on the row.
  it('keeps the class and the click handler of the PDK on its root', () => {
    mount({loading: true});

    const root = container.firstElementChild as HTMLElement;

    root.click();

    expect(root.classList.contains('cursor')).toBe(true);
    expect(onClick).toHaveBeenCalledOnce();
  });

  // As in WooCommerce: each shipment is a small box, so the shipments of an order are apart.
  it('shows the shipment in a small box, also while it loads', () => {
    mount();

    expect((container.firstElementChild as HTMLElement).classList.contains('mypa-shipment-label')).toBe(true);

    app?.unmount();
    mount({loading: true});

    const root = container.firstElementChild as HTMLElement;

    expect(root.classList.contains('mypa-shipment-label')).toBe(true);
    expect(root.querySelector('.mypa-loading-overlay')).not.toBeNull();
  });
});
