import type {
  Settings,
  WPContext,
  SaveResponse,
  Form,
  PaginatedResponse,
  FormCounts,
  DeleteResponse,
} from './types';

// ─── WordPress context (injected by wp_localize_script) ──

declare global {
  interface Window {
    yakuraGorillaFormsData: {
      restUrl: string;
      nonce: string;
      siteName: string;
      adminUrl: string;
      version: string;
      currentPage: string;
    };
  }
}

export function parseWPContext(): WPContext {
  const raw = window.yakuraGorillaFormsData ?? {};
  return {
    restUrl: (raw as Record<string, string>).restUrl ?? '',
    nonce: (raw as Record<string, string>).nonce ?? '',
    siteName: (raw as Record<string, string>).siteName ?? '',
    adminUrl: (raw as Record<string, string>).adminUrl ?? '',
    version: (raw as Record<string, string>).version ?? '',
    currentPage: (raw as Record<string, string>).currentPage ?? '',
  };
}

export const wp: WPContext = parseWPContext();

// ─── Error class ──────────────────────────────────────────

export class APIError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly code: string = 'api_error',
  ) {
    super(message);
    this.name = 'APIError';
  }
}

// ─── Core fetch with retry ────────────────────────────────

interface FetchOptions extends RequestInit {
  retries?: number;
  retryDelay?: number;
  timeout?: number;
}

async function apiFetch<T = unknown>(endpoint: string, opts: FetchOptions = {}): Promise<T> {
  const { retries = 2, retryDelay = 1000, timeout = 30_000, ...fetchOpts } = opts;

  const url = `${wp.restUrl}${endpoint}`;
  const headers: Record<string, string> = {
    'Content-Type': 'application/json',
    'X-WP-Nonce': wp.nonce,
    ...((fetchOpts.headers as Record<string, string>) ?? {}),
  };

  let lastError: Error | null = null;

  for (let attempt = 0; attempt <= retries; attempt++) {
    try {
      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), timeout);

      const res = await fetch(url, {
        ...fetchOpts,
        headers,
        signal: controller.signal,
      });

      clearTimeout(timer);

      let body: unknown;
      const ct = res.headers.get('content-type') ?? '';
      if (ct.includes('application/json')) {
        body = await res.json();
      } else {
        const text = await res.text();
        if (!res.ok) {
          throw new APIError(
            `Server returned non-JSON response (HTTP ${res.status})`,
            res.status,
            'non_json_response',
          );
        }
        body = text;
      }

      if (!res.ok) {
        const err = body as Record<string, unknown>;
        throw new APIError(
          (err?.message as string) ?? `HTTP ${res.status}`,
          res.status,
          (err?.code as string) ?? 'http_error',
        );
      }

      return body as T;
    } catch (err: unknown) {
      lastError = err as Error;

      if (err instanceof APIError && err.status >= 400 && err.status < 500) {
        throw err;
      }

      if (attempt >= retries) break;

      await new Promise((r) => setTimeout(r, retryDelay * Math.pow(2, attempt)));
    }
  }

  throw lastError ?? new APIError('Request failed', 0, 'unknown');
}

// ─── Settings API ─────────────────────────────────────────

export async function fetchSettings(): Promise<Settings> {
  return apiFetch<Settings>('settings');
}

export async function saveSettings(settings: Settings): Promise<SaveResponse> {
  return apiFetch<SaveResponse>('settings', {
    method: 'POST',
    body: JSON.stringify(settings),
  });
}

// ─── Forms API ────────────────────────────────────────────

export interface FetchFormsParams {
  status?: string;
  search?: string;
  per_page?: number;
  page?: number;
  orderby?: string;
  order?: string;
}

export async function fetchForms(params: FetchFormsParams = {}): Promise<PaginatedResponse<Form>> {
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') {
      query.set(key, String(value));
    }
  }
  const qs = query.toString();
  return apiFetch<PaginatedResponse<Form>>(`forms${qs ? '?' + qs : ''}`);
}

export async function fetchForm(id: number): Promise<Form> {
  return apiFetch<Form>(`forms/${id}`);
}

export async function createForm(data: Partial<Form> = {}): Promise<Form> {
  return apiFetch<Form>('forms', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

export async function updateForm(id: number, data: Partial<Form>): Promise<Form> {
  return apiFetch<Form>(`forms/${id}`, {
    method: 'PUT',
    body: JSON.stringify(data),
  });
}

export async function deleteForm(id: number, force = false): Promise<DeleteResponse> {
  const query = force ? '?force=1' : '';
  return apiFetch<DeleteResponse>(`forms/${id}${query}`, {
    method: 'DELETE',
  });
}

export async function duplicateForm(id: number): Promise<Form> {
  return apiFetch<Form>(`forms/${id}/duplicate`, {
    method: 'POST',
  });
}

export async function fetchFormCounts(): Promise<FormCounts> {
  return apiFetch<FormCounts>('forms/counts');
}

// ─── Revisions API ────────────────────────────────────────

import type { FormRevision } from './types';

export async function fetchRevisions(formId: number): Promise<FormRevision[]> {
  return apiFetch<FormRevision[]>(`forms/${formId}/revisions`);
}

export async function restoreRevision(formId: number, revisionId: number): Promise<Form> {
  return apiFetch<Form>(`forms/${formId}/revisions/${revisionId}/restore`, {
    method: 'POST',
  });
}

// ─── Templates API ───────────────────────────────────────

export interface FormTemplate {
  id: string;
  name: string;
  description: string;
  category: string;
  schema: Record<string, unknown>;
}

export async function fetchTemplates(): Promise<FormTemplate[]> {
  return apiFetch<FormTemplate[]>('templates');
}

// ─── Export/Import API ───────────────────────────────────

export async function exportFormJson(id: number): Promise<Record<string, unknown>> {
  return apiFetch<Record<string, unknown>>(`forms/${id}/export`);
}

export async function importFormJson(data: Record<string, unknown>): Promise<Form> {
  return apiFetch<Form>('forms/import', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

// ─── Entries API ──────────────────────────────────────────

export interface FetchEntriesParams {
  status?: string;
  per_page?: number;
  page?: number;
  orderby?: string;
  order?: string;
}

export interface Entry {
  id: number;
  form_id: number;
  status: string;
  is_read: boolean;
  is_starred: boolean;
  ip_address: string;
  user_agent: string;
  user_id: number;
  source_url: string;
  created_at: string;
  updated_at: string;
  fields: Record<string, unknown>;
}

export async function fetchEntries(
  formId: number,
  params: FetchEntriesParams = {},
): Promise<PaginatedResponse<Entry>> {
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') {
      query.set(key, String(value));
    }
  }
  const qs = query.toString();
  return apiFetch<PaginatedResponse<Entry>>(`forms/${formId}/entries${qs ? '?' + qs : ''}`);
}

export async function updateEntry(
  formId: number,
  entryId: number,
  data: Partial<Entry>,
): Promise<Entry> {
  return apiFetch<Entry>(`forms/${formId}/entries/${entryId}`, {
    method: 'PUT',
    body: JSON.stringify(data),
  });
}

export async function deleteEntry(
  formId: number,
  entryId: number,
  force = false,
): Promise<DeleteResponse> {
  const query = force ? '?force=1' : '';
  return apiFetch<DeleteResponse>(`forms/${formId}/entries/${entryId}${query}`, {
    method: 'DELETE',
  });
}
