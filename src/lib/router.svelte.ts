/**
 * Simple hash-based router for the admin SPA.
 *
 * Routes:
 *   #/forms              - Forms list
 *   #/forms/:id/edit     - Form editor
 *   #/entries            - Entries (all forms)
 *   #/entries/:formId    - Entries for a specific form
 *   #/settings           - Settings
 */

interface Route {
  page:
    | 'forms'
    | 'new'
    | 'form-edit'
    | 'form-settings'
    | 'entries'
    | 'entry-detail'
    | 'settings'
    | 'analytics';
  params: Record<string, string>;
}

const ROUTE_PATTERNS: { pattern: RegExp; page: Route['page']; paramNames: string[] }[] = [
  { pattern: /^#\/forms\/(\d+)\/settings$/, page: 'form-settings', paramNames: ['id'] },
  { pattern: /^#\/forms\/(\d+)\/edit$/, page: 'form-edit', paramNames: ['id'] },
  {
    pattern: /^#\/entries\/(\d+)\/(\d+)$/,
    page: 'entry-detail',
    paramNames: ['formId', 'entryId'],
  },
  { pattern: /^#\/entries\/(\d+)$/, page: 'entries', paramNames: ['formId'] },
  { pattern: /^#\/entries$/, page: 'entries', paramNames: [] },
  { pattern: /^#\/analytics\/(\d+)$/, page: 'analytics', paramNames: ['formId'] },
  { pattern: /^#\/analytics$/, page: 'analytics', paramNames: [] },
  { pattern: /^#\/settings$/, page: 'settings', paramNames: [] },
  { pattern: /^#\/new$/, page: 'new', paramNames: [] },
  { pattern: /^#\/forms$/, page: 'forms', paramNames: [] },
];

/**
 * Map WordPress admin page slugs to hash routes.
 * Used on initial load when there's no hash in the URL.
 */
const PAGE_SLUG_MAP: Record<string, string> = {
  'yakura-gorilla-forms': '#/forms',
  'yakura-gorilla-forms-new': '#/new',
  'yakura-gorilla-forms-entries': '#/entries',
  'yakura-gorilla-forms-settings': '#/settings',
};

/**
 * Parse a hash string into a Route.
 */
export function parseHash(hash: string): Route {
  if (!hash || hash === '#' || hash === '#/') {
    return { page: 'forms', params: {} };
  }

  for (const { pattern, page, paramNames } of ROUTE_PATTERNS) {
    const match = hash.match(pattern);
    if (match) {
      const params: Record<string, string> = {};
      paramNames.forEach((name, i) => {
        params[name] = match[i + 1];
      });
      return { page, params };
    }
  }

  // Default to forms list for unknown routes.
  return { page: 'forms', params: {} };
}

/**
 * Get the initial hash based on current URL hash or WP admin page slug.
 */
function getInitialHash(): string {
  // If there's already a hash in the URL, use it
  if (window.location.hash && window.location.hash !== '#') {
    return window.location.hash;
  }

  // Otherwise, check the WP admin page slug from localized data
  const wpData = (window as unknown as Record<string, unknown>).yakuraGorillaFormsData as
    | Record<string, string>
    | undefined;
  const currentPage = wpData?.currentPage ?? '';

  if (currentPage && PAGE_SLUG_MAP[currentPage]) {
    // Set the hash without triggering a hashchange event reload
    const hash = PAGE_SLUG_MAP[currentPage];
    history.replaceState(null, '', window.location.pathname + window.location.search + hash);
    return hash;
  }

  return '#/forms';
}

/**
 * Router store using Svelte 5 runes.
 */
class Router {
  route = $state<Route>(parseHash(getInitialHash()));

  constructor() {
    window.addEventListener('hashchange', () => {
      this.route = parseHash(window.location.hash);
    });
  }

  navigate(path: string) {
    window.location.hash = path;
  }

  get page() {
    return this.route.page;
  }

  get params() {
    return this.route.params;
  }
}

export const router = new Router();
