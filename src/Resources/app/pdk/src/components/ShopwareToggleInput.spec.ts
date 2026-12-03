import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {type App, createApp, h, nextTick, ref} from 'vue';
import ShopwareToggleInput from './ShopwareToggleInput.vue';

// The real useToggleInputContext reads the model as a boolean and saves 1 or 0 (booleanToTriState).
// This one does the same, so a boolean in the model fails the test.
vi.mock('@myparcel-dev/pdk-admin', async () => {
  const {computed} = await import('vue');

  return {
    AdminComponent: {ToggleInput: 'ToggleInput'},
    useLanguage: () => ({translate: (key: string) => `t:${key}`}),
    useToggleInputContext: (
      props: {modelValue: unknown; element: {name: string}},
      emit: (event: 'update:modelValue', value: unknown) => void,
    ) => {
      const model = computed({get: () => props.modelValue, set: (value) => emit('update:modelValue', value)});

      return {
        id: `field-${props.element.name}`,
        toggleId: `field-${props.element.name}-toggle`,
        model,
        toggleModel: computed({get: () => model.value === 1, set: (value) => (model.value = value ? 1 : 0)}),
      };
    },
  };
});

let app: App | undefined;
let container: HTMLElement;
const value = ref<unknown>(0);

const mount = (element: Record<string, unknown> = {}, props: Record<string, unknown> = {}) => {
  app = createApp({
    render: () =>
      h(ShopwareToggleInput, {
        element: {name: 'enabled', ...element},
        modelValue: value.value,
        'onUpdate:modelValue': (newValue: unknown) => (value.value = newValue),
        ...props,
      }),
  });
  app.directive('test', {});
  app.mount(container);
};

const toggle = (): HTMLInputElement => container.querySelector('input[type="checkbox"]') as HTMLInputElement;
const hidden = (): HTMLInputElement => container.querySelector('input[type="hidden"]') as HTMLInputElement;
const text = (): string => container.querySelector(`label[for="${toggle().id}"]`)?.textContent?.trim() ?? '';

describe('ShopwareToggleInput', () => {
  beforeEach(() => {
    value.value = 0;
    container = document.createElement('div');
    document.body.append(container);
  });

  afterEach(() => {
    app?.unmount();
    app = undefined;
    container.remove();
  });

  it('is a switch with the switch class', () => {
    mount();

    expect(toggle().getAttribute('role')).toBe('switch');
    expect(toggle().classList.contains('mypa-switch')).toBe(true);
    expect(toggle().id).toBe('field-enabled-toggle');
  });

  it('keeps the hidden input with the id and the name of the field', () => {
    mount();

    expect(hidden().id).toBe('field-enabled');
    expect(hidden().name).toBe('field-enabled');
  });

  // The settings save 1 or 0, as the real context writes them.
  it('writes 1 or 0 to the model', async () => {
    mount();
    toggle().click();
    await nextTick();

    expect(value.value).toBe(1);
    expect(toggle().checked).toBe(true);

    toggle().click();
    await nextTick();

    expect(value.value).toBe(0);
    expect(toggle().checked).toBe(false);
  });

  it('shows toggle_yes when on and toggle_no when off', async () => {
    mount();

    expect(text()).toBe('t:toggle_no');

    toggle().click();
    await nextTick();

    expect(text()).toBe('t:toggle_yes');
  });

  it.each([{isDisabled: true}, {isSuspended: true}, {isReadOnly: true}])('is disabled with %o', (element) => {
    mount(element);

    expect(toggle().disabled).toBe(true);
  });

  // The label of the form group points to the hidden input, so the switch needs a name of its own.
  it('names the switch with the label of the element', () => {
    mount({label: 'Concept shipments'});

    expect(toggle().getAttribute('aria-label')).toBe('Concept shipments');
  });

  it('names the switch with the accessible label before the label of the element', () => {
    mount({label: 'Toggle'}, {accessibleLabel: 'Signature'});

    expect(toggle().getAttribute('aria-label')).toBe('Signature');
  });

  it('has no aria-label without a label', () => {
    mount();

    expect(toggle().hasAttribute('aria-label')).toBe(false);
  });
});
