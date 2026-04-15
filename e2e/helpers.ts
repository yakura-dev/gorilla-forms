import type { APIRequestContext, Page } from '@playwright/test';
import { expect } from '@playwright/test';

const ADMIN_BASE = '/wp-admin/admin.php?page=yakura-gorilla-forms';

/**
 * Navigate to the Yakura Gorilla Forms admin page and wait for the app to mount.
 */
export async function goToSettingsPage(page: Page): Promise<void> {
  await page.goto(`${ADMIN_BASE}#/settings`);
  await page.waitForLoadState('networkidle');
  await expect(page.locator('#yakura-gorilla-forms-app')).toBeVisible();
}

/**
 * Wait for the admin SPA to be ready.
 */
async function waitForAdminReady(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle');
  await expect(page.locator('#yakura-gorilla-forms-app')).toBeVisible();
}

/**
 * Wait for the settings page controls to be ready.
 */
export async function waitForSettingsPageReady(page: Page): Promise<void> {
  await waitForAdminReady(page);
  await expect(page.getByRole('heading', { name: 'Settings' })).toBeVisible();
  await expect(page.locator('#site-title')).toBeVisible();
}

/**
 * Get a valid WP REST nonce from an admin page.
 * Playwright's request context already has the auth cookies from the setup project.
 */
async function getRestNonce(request: APIRequestContext): Promise<string> {
  // Fetch a page that outputs the nonce — we use wp_rest nonce from admin
  const resp = await request.get('/wp-admin/admin-ajax.php?action=rest-nonce');
  if (resp.ok()) {
    const text = await resp.text();
    if (text && !text.includes('<') && text.length < 20) {
      return text.trim();
    }
  }

  // Fallback: fetch from the plugin page and extract from localized script
  const pageResp = await request.get('/wp-admin/admin.php?page=yakura-gorilla-forms');
  const html = await pageResp.text();
  const match = html.match(/"nonce"\s*:\s*"([^"]+)"/);
  if (match) return match[1];

  return '';
}

/**
 * Make an authenticated REST API request.
 */
export async function apiRequest(
  request: APIRequestContext,
  method: string,
  endpoint: string,
  data?: unknown,
): Promise<{ status: number; data: unknown }> {
  const nonce = await getRestNonce(request);
  const cleanEndpoint = endpoint.replace(/^\//, '');
  const url = `/wp-json/yakura-gorilla-forms/v1/${cleanEndpoint}`;

  const opts: Record<string, unknown> = {
    headers: {
      'Content-Type': 'application/json',
      'X-WP-Nonce': nonce,
    },
  };

  if (data !== undefined) {
    opts.data = data;
  }

  let resp;
  switch (method.toUpperCase()) {
    case 'GET':
      resp = await request.get(url, opts);
      break;
    case 'POST':
      resp = await request.post(url, opts);
      break;
    case 'PUT':
      resp = await request.put(url, opts);
      break;
    case 'DELETE':
      resp = await request.delete(url, opts);
      break;
    default:
      throw new Error(`Unknown method: ${method}`);
  }

  let respData: unknown;
  try {
    respData = await resp.json();
  } catch {
    respData = await resp.text();
  }

  return { status: resp.status(), data: respData };
}
