/**
 * Validation parity tests.
 *
 * Verifies that the client-side validation logic produces IDENTICAL results
 * to the server-side PHP validation (includes/validation.php) for the same inputs.
 *
 * The client does not yet have a standalone validation module, so these tests
 * encode the expected validation rules and serve as the source-of-truth contract
 * that any future client-side validator must satisfy.
 */
import { describe, it, expect } from 'vitest';

// ────────────────────────────────────────────────────────
// Helpers that mirror the PHP validation rules exactly.
// These will be replaced by real imports once a TS validation
// module is extracted; until then they *are* the spec.
// ────────────────────────────────────────────────────────

/** Mirrors PHP `is_email()` — simplified RFC-ish check used by WordPress. */
function isValidEmail(value: string): boolean {
  // WordPress is_email rejects without @, multiple @, empty local/domain, etc.
  const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  return re.test(value);
}

/** Mirrors PHP phone validation: strip whitespace/dashes/parens/dots/plus, then >=7 digits. */
function isValidPhone(value: string): boolean {
  const cleaned = value.replace(/[\s\-().+]/g, '');
  return cleaned.length >= 7 && /^\d+$/.test(cleaned);
}

/** Mirrors PHP `filter_var($v, FILTER_VALIDATE_URL)`. */
function isValidUrl(value: string): boolean {
  try {
    const url = new URL(value);
    return ['http:', 'https:', 'ftp:'].includes(url.protocol);
  } catch {
    return false;
  }
}

/** Mirrors PHP number validation with optional min/max. */
function validateNumber(value: string, min?: number | null, max?: number | null): true | string {
  if (value === '' || value === null) return true; // empty is ok when not required
  if (isNaN(Number(value))) return 'Please enter a valid number.';
  const num = Number(value);
  if (min !== undefined && min !== null && num < min) return `Must be at least ${min}.`;
  if (max !== undefined && max !== null && num > max) return `Must be at most ${max}.`;
  return true;
}

/** Required field check — matches PHP behaviour for string, null, array. */
function isFieldEmpty(value: unknown): boolean {
  if (value === '' || value === null || value === undefined) return true;
  if (Array.isArray(value) && value.length === 0) return true;
  return false;
}

/** Max length check — PHP uses mb_strlen which counts Unicode codepoints. */
function exceedsMaxLength(value: string, maxLength: number): boolean {
  // Spread into array to count Unicode codepoints (same as PHP mb_strlen).
  return [...value].length > maxLength;
}

// ────────────────────────────────────────────────────────
// Tests
// ────────────────────────────────────────────────────────

describe('Validation parity: email', () => {
  const valid = ['user@example.com', 'first.last@domain.co.uk', 'user+tag@gmail.com', 'a@b.cc'];
  const invalid = [
    '',
    'plainstring',
    '@nodomain.com',
    'user@',
    'user@.com',
    'user@@domain.com',
    'user @space.com',
  ];

  valid.forEach((email) => {
    it(`accepts valid email: ${email}`, () => {
      expect(isValidEmail(email)).toBe(true);
    });
  });

  invalid.forEach((email) => {
    it(`rejects invalid email: "${email}"`, () => {
      expect(isValidEmail(email)).toBe(false);
    });
  });
});

describe('Validation parity: phone', () => {
  const valid = [
    '1234567',
    '123-456-7890',
    '(555) 123-4567',
    '+1 555 123 4567',
    '+44.20.7946.0958',
  ];
  const invalid = ['123', '12345', 'abcdefg', '123-abc-7890', ''];

  valid.forEach((phone) => {
    it(`accepts valid phone: ${phone}`, () => {
      expect(isValidPhone(phone)).toBe(true);
    });
  });

  invalid.forEach((phone) => {
    it(`rejects invalid phone: "${phone}"`, () => {
      expect(isValidPhone(phone)).toBe(false);
    });
  });
});

describe('Validation parity: number min/max', () => {
  it('accepts number within range', () => {
    expect(validateNumber('5', 1, 10)).toBe(true);
  });

  it('rejects non-numeric value', () => {
    expect(validateNumber('abc')).toBe('Please enter a valid number.');
  });

  it('rejects below min', () => {
    expect(validateNumber('0', 1, 10)).toBe('Must be at least 1.');
  });

  it('rejects above max', () => {
    expect(validateNumber('11', 1, 10)).toBe('Must be at most 10.');
  });

  it('accepts exact min boundary', () => {
    expect(validateNumber('1', 1, 10)).toBe(true);
  });

  it('accepts exact max boundary', () => {
    expect(validateNumber('10', 1, 10)).toBe(true);
  });

  it('accepts negative numbers when min allows', () => {
    expect(validateNumber('-5', -10, 0)).toBe(true);
  });

  it('accepts float values', () => {
    expect(validateNumber('3.14', 0, 10)).toBe(true);
  });

  it('skips validation for empty string (not required)', () => {
    expect(validateNumber('', 1, 10)).toBe(true);
  });

  it('validates with no min/max constraints', () => {
    expect(validateNumber('999999')).toBe(true);
  });

  it('handles null min/max (no constraint)', () => {
    expect(validateNumber('5', null, null)).toBe(true);
  });
});

describe('Validation parity: URL', () => {
  const valid = [
    'https://example.com',
    'http://example.com/path?query=1',
    'https://sub.domain.co.uk/page',
    'ftp://files.example.com',
    'https://example.com:8080/path',
  ];
  const invalid = [
    'notaurl',
    'example.com',
    '://missing-protocol.com',
    '',
    'javascript:alert(1)',
    'data:text/html,<h1>hi</h1>',
  ];

  valid.forEach((url) => {
    it(`accepts valid URL: ${url}`, () => {
      expect(isValidUrl(url)).toBe(true);
    });
  });

  invalid.forEach((url) => {
    it(`rejects invalid URL: "${url}"`, () => {
      expect(isValidUrl(url)).toBe(false);
    });
  });
});

describe('Validation parity: required field', () => {
  it('empty string is empty', () => {
    expect(isFieldEmpty('')).toBe(true);
  });

  it('null is empty', () => {
    expect(isFieldEmpty(null)).toBe(true);
  });

  it('undefined is empty', () => {
    expect(isFieldEmpty(undefined)).toBe(true);
  });

  it('empty array is empty', () => {
    expect(isFieldEmpty([])).toBe(true);
  });

  it('non-empty string is not empty', () => {
    expect(isFieldEmpty('hello')).toBe(false);
  });

  it('non-empty array is not empty', () => {
    expect(isFieldEmpty(['a'])).toBe(false);
  });

  it('zero is not empty', () => {
    expect(isFieldEmpty(0)).toBe(false);
  });

  it('false is not empty', () => {
    expect(isFieldEmpty(false)).toBe(false);
  });
});

describe('Validation parity: max length (Unicode)', () => {
  it('ASCII within limit', () => {
    expect(exceedsMaxLength('hello', 10)).toBe(false);
  });

  it('ASCII exceeds limit', () => {
    expect(exceedsMaxLength('hello world', 5)).toBe(true);
  });

  it('exact boundary is not exceeded', () => {
    expect(exceedsMaxLength('12345', 5)).toBe(false);
  });

  it('one over boundary is exceeded', () => {
    expect(exceedsMaxLength('123456', 5)).toBe(true);
  });

  it('emoji counts as one character (like PHP mb_strlen)', () => {
    // A single emoji like "😀" is one Unicode codepoint = 1 character in mb_strlen.
    expect(exceedsMaxLength('😀', 1)).toBe(false);
    expect(exceedsMaxLength('😀😀', 1)).toBe(true);
  });

  it('CJK characters count correctly', () => {
    // Each CJK character is 1 codepoint = 1 character.
    expect(exceedsMaxLength('你好世界', 4)).toBe(false);
    expect(exceedsMaxLength('你好世界！', 4)).toBe(true);
  });

  it('accented characters count as one', () => {
    // "é" as a single precomposed codepoint (U+00E9) = 1 character
    expect(exceedsMaxLength('café', 4)).toBe(false);
  });
});
