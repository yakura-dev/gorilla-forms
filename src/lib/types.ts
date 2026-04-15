// ─── Settings ────────────────────────────────────────────

export interface Settings {
  site_title: string;
  enable_feature: boolean;
  theme: 'light' | 'dark' | 'auto';
  spam_provider?: 'none' | 'turnstile' | 'recaptcha';
  allow_remote_spam_providers?: boolean;
  turnstile_site_key?: string;
  turnstile_secret_key?: string;
  recaptcha_site_key?: string;
  recaptcha_secret_key?: string;
  recaptcha_threshold?: string | number;
  enable_frontend_analytics?: boolean;

  // SMTP
  smtp_provider?: string;
  smtp_sendgrid_api_key?: string;
  smtp_mailgun_username?: string;
  smtp_mailgun_password?: string;
  smtp_postmark_token?: string;
  smtp_ses_host?: string;
  smtp_ses_username?: string;
  smtp_ses_password?: string;
  smtp_custom_host?: string;
  smtp_custom_port?: string | number;
  smtp_custom_username?: string;
  smtp_custom_password?: string;
  smtp_custom_encryption?: string;

  [key: string]: unknown;
}

export interface WPContext {
  restUrl: string;
  nonce: string;
  siteName: string;
  adminUrl: string;
  version: string;
  currentPage: string;
}

export interface SaveResponse {
  success: boolean;
  message: string;
  settings: Settings;
}

// ─── Forms ───────────────────────────────────────────────

export type FormStatus = 'draft' | 'published' | 'archived';

export interface FormField {
  id: string;
  type: string;
  label: string;
  required?: boolean;
  description?: string;
  placeholder?: string;
  cssClass?: string;
  defaultValue?: unknown;
  layout?: {
    column?: number;
    width?: string;
  };
  conditionalLogic?: ConditionalLogicGroup | null;
  [key: string]: unknown;
}

export interface FormPage {
  id: string;
  title?: string;
  fields: string[];
}

export interface FormNotification {
  id: string;
  name: string;
  channel: string;
  to: string;
  from?: string;
  replyTo?: string;
  subject: string;
  body: string;
  isActive: boolean;
  conditionalLogic?: ConditionalLogicGroup | null;
}

export interface FormConfirmation {
  id: string;
  name: string;
  type: 'message' | 'redirect' | 'page';
  message?: string;
  url?: string;
  pageId?: number;
  isDefault: boolean;
  conditionalLogic?: ConditionalLogicGroup | null;
}

export interface FormSchema {
  version: number;
  title: string;
  fields: FormField[];
  pages: FormPage[];
  conditionalLogic: ConditionalLogicGroup[];
  notifications: FormNotification[];
  confirmations: FormConfirmation[];
}

export interface FormSettings {
  theme?: 'light' | 'dark' | 'auto';
  mode?: 'standard' | 'conversational';
  embedMode?: 'inline' | 'popup' | 'slider' | 'fullpage';
  submitButtonText?: string;
  saveAndContinue?: boolean;
  saveInterval?: number;
  [key: string]: unknown;
}

export interface FormRevision {
  id: number;
  form_id: number;
  version: number;
  schema: FormSchema;
  settings: FormSettings;
  created_by: number;
  created_at: string;
}

export interface Form {
  id: number;
  title: string;
  slug: string;
  schema: FormSchema;
  settings: FormSettings;
  status: FormStatus;
  version: number;
  entry_count: number;
  created_by: number;
  created_at: string;
  updated_at: string;
}

// ─── Conditional Logic ──────────────────────────────────

export interface ConditionalLogicRule {
  field: string;
  operator: string;
  value: unknown;
  valueSource?: 'static' | 'field';
}

export interface ConditionalLogicGroup {
  type: 'all' | 'any';
  rules: (ConditionalLogicRule | ConditionalLogicGroup)[];
  actions?: ConditionalLogicAction[];
}

export interface ConditionalLogicAction {
  type: 'show' | 'hide' | 'enable' | 'disable' | 'set_value';
  target: string;
  value?: unknown;
}

// ─── API Responses ──────────────────────────────────────

export interface PaginatedResponse<T> {
  items: T[];
  total: number;
  total_pages: number;
  page: number;
  per_page: number;
}

export interface FormCounts {
  all: number;
  draft: number;
  published: number;
  archived: number;
}

export interface DeleteResponse {
  deleted: boolean;
  id: number;
}
