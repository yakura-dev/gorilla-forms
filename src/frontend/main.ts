/**
 * Frontend entry point.
 * Discovers [data-gf-form] elements and mounts Svelte form components.
 */
import { mount } from 'svelte';
import FormRoot from './FormRoot.svelte';
import { AnalyticsTracker } from './analytics';
import './frontend.scss';

function decodeBase64Utf8(base64: string): string {
  const binString = atob(base64);
  const bytes = Uint8Array.from(binString, (c) => c.charCodeAt(0));
  return new TextDecoder().decode(bytes);
}

function init() {
  const formElements = document.querySelectorAll<HTMLElement>('[data-gf-form]');

  formElements.forEach((el) => {
    const schemaAttr = el.getAttribute('data-gf-schema');
    const settingsAttr = el.getAttribute('data-gf-settings');
    const formId = el.getAttribute('data-gf-form');
    const nonceAttr = el.getAttribute('data-gf-nonce');
    const restUrl = el.getAttribute('data-gf-rest-url');
    const draftAttr = el.getAttribute('data-gf-draft');
    const editEntryId = el.getAttribute('data-gf-edit-entry');
    const initialValuesAttr = el.getAttribute('data-gf-initial-values');
    const analyticsEnabledAttr = el.getAttribute('data-gf-analytics-enabled');

    if (!schemaAttr || !formId) return;

    try {
      const schema = JSON.parse(decodeBase64Utf8(schemaAttr));
      const settings = settingsAttr ? JSON.parse(decodeBase64Utf8(settingsAttr)) : {};
      const draftData = draftAttr ? JSON.parse(decodeBase64Utf8(draftAttr)) : undefined;

      mount(FormRoot, {
        target: el,
        props: {
          schema,
          formId: Number(formId),
          nonce: nonceAttr ?? '',
          restUrl: restUrl ?? '',
          settings,
          draftData,
          editEntryId: editEntryId ? Number(editEntryId) : undefined,
          initialValues: initialValuesAttr
            ? JSON.parse(decodeBase64Utf8(initialValuesAttr))
            : undefined,
        },
      });

      if (restUrl && analyticsEnabledAttr === '1') {
        const tracker = new AnalyticsTracker(Number(formId), restUrl);
        tracker.trackImpression();
      }
    } catch (e) {
      console.error('Yakura Gorilla Forms: Failed to initialize form', formId, e);
    }
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
