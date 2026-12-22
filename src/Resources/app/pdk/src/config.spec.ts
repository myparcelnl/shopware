import {describe, expect, it} from 'vitest';
import {DefaultButtonGroup} from '@myparcel-dev/pdk-admin-preset-default';
import {createConfig} from './config';

describe('createConfig', () => {
  it('keeps the tabs out of the location hash, which the Shopware admin router owns', () => {
    expect(createConfig(() => ({})).useLocationHash).toBe(false);
  });

  it('passes the request headers provider on', () => {
    const getRequestHeaders = () => ({Authorization: 'Bearer x'});

    expect(createConfig(getRequestHeaders).getRequestHeaders).toBe(getRequestHeaders);
  });

  // The status icons of the PDK take these classes. They are the Meteor tokens, not Tailwind colours.
  it('colours a success and an error with the Meteor status classes', () => {
    const {cssUtilities} = createConfig(() => ({}));

    expect(cssUtilities?.textColorSuccess).toBe('mypa-text-positive');
    expect(cssUtilities?.textColorError).toBe('mypa-text-critical');
  });

  // Without it, the PDK leaves out the street and the postal code of a pickup location in the order list.
  it('hides text for screen readers with its own class', () => {
    expect(createConfig(() => ({})).cssUtilities?.visuallyHidden).toBe('mypa-sr-only');
  });

  // Without them, the buttons of a group touch, and the content of a tab sits against its buttons.
  it('gives the button group and the content of a tab their own wrapper', () => {
    const {components} = createConfig(() => ({}));

    expect(components?.ButtonGroup).not.toBe(DefaultButtonGroup);
    expect(components?.TabNavContentWrapper).toBeDefined();
  });
});
