import { SvelteSet } from 'svelte/reactivity';
import type { FormSchema, FormField } from '../../lib/types';

export class FormState {
  values = $state<Record<string, unknown>>({});
  errors = $state<Record<string, string>>({});
  touched = $state<Set<string>>(new SvelteSet());
  isSubmitting = $state(false);
  isSubmitted = $state(false);
  confirmationHtml = $state('');
  submitError = $state<string | null>(null);
  loadedAt = $state(Date.now());

  constructor(schema: FormSchema) {
    // Initialize values from field defaults
    for (const field of schema.fields) {
      if (this.isLayoutField(field.type)) continue;
      this.values[field.id] = field.defaultValue ?? this.getDefaultForType(field.type);
    }
  }

  private isLayoutField(type: string): boolean {
    return ['section', 'page_break', 'group', 'columns', 'html', 'spacer'].includes(type);
  }

  private getDefaultForType(type: string): unknown {
    switch (type) {
      case 'checkbox':
      case 'ranking':
        return [];
      case 'toggle':
        return false;
      case 'number':
      case 'rating':
      case 'slider':
        return '';
      case 'nps':
        return '';
      case 'matrix':
        return {};
      case 'repeater':
        return [];
      case 'quantity':
        return 1;
      case 'product':
      case 'coupon':
      case 'total':
        return {};
      case 'name':
      case 'address':
        return {};
      case 'user_registration':
        return { username: '', email: '', password: '', firstName: '', lastName: '' };
      default:
        return '';
    }
  }

  setValue(fieldId: string, value: unknown) {
    this.values = { ...this.values, [fieldId]: value };
    this.touched.add(fieldId);

    // Clear error when user edits
    if (this.errors[fieldId]) {
      const next = { ...this.errors };
      delete next[fieldId];
      this.errors = next;
    }
  }

  setError(fieldId: string, message: string) {
    this.errors = { ...this.errors, [fieldId]: message };
  }

  clearErrors() {
    this.errors = {};
  }

  get hasErrors(): boolean {
    return Object.keys(this.errors).length > 0;
  }

  validate(fields: FormField[]): boolean {
    const errors: Record<string, string> = {};

    for (const field of fields) {
      if (this.isLayoutField(field.type)) continue;

      const value = this.values[field.id];
      const result = this.validateField(field, value);
      if (result !== true) {
        errors[field.id] = result;
      }
    }

    this.errors = errors;
    return Object.keys(errors).length === 0;
  }

  validateField(field: FormField, value: unknown): string | true {
    // Required check
    if (field.required) {
      if (value === '' || value === null || value === undefined) {
        return `${field.label} is required.`;
      }
      if (Array.isArray(value) && value.length === 0) {
        return `${field.label} is required.`;
      }
    }

    // Skip further validation if empty and not required
    if (value === '' || value === null || value === undefined) return true;

    // Type-specific validation
    switch (field.type) {
      case 'email': {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(String(value))) {
          return 'Please enter a valid email address.';
        }
        break;
      }
      case 'url': {
        try {
          new URL(String(value));
        } catch {
          return 'Please enter a valid URL.';
        }
        break;
      }
      case 'number': {
        const num = Number(value);
        if (isNaN(num)) return 'Please enter a valid number.';
        if (field.min !== null && field.min !== undefined && num < Number(field.min)) {
          return `Must be at least ${field.min}.`;
        }
        if (field.max !== null && field.max !== undefined && num > Number(field.max)) {
          return `Must be at most ${field.max}.`;
        }
        break;
      }
      case 'phone': {
        const cleaned = String(value).replace(/[\s\-().+]/g, '');
        if (cleaned.length < 7 || !/^\d+$/.test(cleaned)) {
          return 'Please enter a valid phone number.';
        }
        break;
      }
      case 'rating': {
        const num = Number(value);
        const count = (field.count as number) ?? 5;
        if (isNaN(num) || num < 0 || num > count) {
          return 'Please select a valid rating.';
        }
        break;
      }
      case 'nps': {
        const num = Number(value);
        if (isNaN(num) || num < 0 || num > 10) {
          return 'Please select a score between 0 and 10.';
        }
        break;
      }
      case 'slider': {
        const num = Number(value);
        const min = (field.min as number) ?? 0;
        const max = (field.max as number) ?? 100;
        if (isNaN(num) || num < min || num > max) {
          return `Value must be between ${min} and ${max}.`;
        }
        break;
      }
      case 'quantity': {
        const num = Number(value);
        const min = (field.min as number) ?? 1;
        const max = (field.max as number) ?? 99;
        if (isNaN(num) || num < min || num > max) {
          return `Quantity must be between ${min} and ${max}.`;
        }
        break;
      }
    }

    // Max length
    if (field.maxLength && String(value).length > Number(field.maxLength)) {
      return `Must be ${field.maxLength} characters or fewer.`;
    }

    return true;
  }
}
