import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {type App, createApp, defineComponent, h} from 'vue';
import ShopwareTriStateInput from './ShopwareTriStateInput.vue';

const toggleElement = {name: 'toggle'};
const inheritElement = {name: 'inherit'};

// The models of the last mount, so a test can see that the switch and the checkbox change them.
const models = vi.hoisted(() => ({toggle: undefined as {value: boolean} | undefined, inherit: undefined as {value: boolean} | undefined}));

// The real context derives the toggle and the inherit state from the model. This one starts from fixed values.
vi.mock('@myparcel-dev/pdk-admin', async () => {
  const {computed, ref} = await import('vue');

  return {
    AdminComponent: {TriStateInput: 'TriStateInput'},
    useTriStateInputContext: (props: {modelValue: number}) => {
      models.toggle = ref(true);
      models.inherit = ref(false);

      return {
        model: computed(() => props.modelValue),
        toggleModel: models.toggle,
        toggleElement,
        inheritModel: models.inherit,
        inheritElement,
      };
    },
  };
});

let app: App | undefined;
let container: HTMLElement;

const stub = (name: string) =>
  // A click turns the value over, as a change of the real switch or checkbox does.
  defineComponent({
    props: ['element', 'modelValue', 'accessibleLabel'],
    emits: ['update:modelValue'],
    setup: (p, {emit}) => () =>
      h('i', {
        'data-stub': name,
        'data-element': p.element.name,
        'data-value': String(p.modelValue),
        'data-accessible-label': p.accessibleLabel,
        onClick: () => emit('update:modelValue', !p.modelValue),
      }),
  });

const mount = () => {
  app = createApp({render: () => h(ShopwareTriStateInput, {element: {name: 'option', label: 'Signature'}, modelValue: 1})});
  app.directive('test', {});
  app.component('PdkToggleInput', stub('toggle'));
  app.component('PdkCheckboxInput', stub('checkbox'));
  app.mount(container);
};

describe('ShopwareTriStateInput', () => {
  beforeEach(() => {
    container = document.createElement('div');
    document.body.append(container);
  });

  afterEach(() => {
    app?.unmount();
    app = undefined;
    container.remove();
  });

  it('binds the hidden input to the model', () => {
    mount();

    const hidden = container.querySelector('.mypa-tri-state input[type="hidden"]') as HTMLInputElement;

    expect(hidden.value).toBe('1');
  });

  it('renders the toggle and the inherit checkbox with their elements and models', () => {
    mount();

    const toggle = container.querySelector('[data-stub="toggle"]');
    const checkbox = container.querySelector('[data-stub="checkbox"]');

    expect(toggle?.getAttribute('data-element')).toBe('toggle');
    expect(toggle?.getAttribute('data-value')).toBe('true');
    expect(checkbox?.getAttribute('data-element')).toBe('inherit');
    expect(checkbox?.getAttribute('data-value')).toBe('false');
  });

  // The toggle element of the context has no label, so the tri-state gives the switch its own.
  it('gives the label of the setting to the switch', () => {
    mount();

    expect(container.querySelector('[data-stub="toggle"]')?.getAttribute('data-accessible-label')).toBe('Signature');
  });

  // With :model-value in place of v-model, a change of the switch or the checkbox would not save.
  it('writes a change of the switch and of the checkbox to their models', () => {
    mount();

    (container.querySelector('[data-stub="toggle"]') as HTMLElement).click();
    (container.querySelector('[data-stub="checkbox"]') as HTMLElement).click();

    expect(models.toggle?.value).toBe(false);
    expect(models.inherit?.value).toBe(true);
  });
});
