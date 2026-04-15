/**
 * Sanitize HTML to prevent stored XSS.
 *
 * Uses the browser's DOMParser to strip dangerous elements and attributes
 * before content is rendered via {@html}.
 */
export function sanitizeHtml(html: string): string {
  if (!html) return '';

  const doc = new DOMParser().parseFromString(html, 'text/html');

  // Remove dangerous elements entirely.
  const dangerous = doc.querySelectorAll(
    'script,iframe,object,embed,form,style,link,meta,base,noscript',
  );
  dangerous.forEach((el) => el.remove());

  // Strip event-handler attributes and javascript: URIs from every remaining element.
  const all = doc.body.querySelectorAll('*');
  all.forEach((el) => {
    for (const attr of Array.from(el.attributes)) {
      const name = attr.name.toLowerCase();
      const value = attr.value.trim().toLowerCase();

      if (
        // Event handlers: onclick, onerror, onload, etc.
        name.startsWith('on') ||
        // javascript: URIs in any attribute that can navigate/load
        // Covers href, src, action, xlink:href, formaction, data, poster, etc.
        ((name.endsWith('href') ||
          name === 'src' ||
          name === 'action' ||
          name === 'formaction' ||
          name === 'data' ||
          name === 'poster' ||
          name === 'background' ||
          name === 'dynsrc' ||
          name === 'lowsrc') &&
          (value.startsWith('javascript:') ||
            value.startsWith('vbscript:') ||
            value.startsWith('data:text/html')))
      ) {
        el.removeAttribute(attr.name);
      }
    }
  });

  return doc.body.innerHTML;
}
