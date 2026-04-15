/**
 * Embed security tests.
 *
 * Tests that the form data encoding/decoding used by the frontend embed
 * (src/frontend/main.ts) is safe and handles edge cases correctly.
 *
 * The frontend reads `data-gf-schema` and `data-gf-settings` attributes
 * which contain base64-encoded JSON. These tests verify the roundtrip
 * is reliable for various payloads.
 */
import { describe, it, expect } from 'vitest';

// ────────────────────────────────────────────────────────
// Encode/decode helpers — mirror what the PHP shortcode and
// the frontend main.ts do.
// ────────────────────────────────────────────────────────

/**
 * Encode like PHP: json_encode then base64_encode.
 * PHP's base64_encode works on raw bytes, so we need to handle
 * UTF-8 properly — btoa() only accepts Latin1.
 */
function encodeForEmbed(data: unknown): string {
  const jsonStr = JSON.stringify(data);
  // Encode UTF-8 string to bytes, then to base64 (mirrors PHP behaviour)
  const bytes = new TextEncoder().encode(jsonStr);
  let binary = '';
  for (const byte of bytes) {
    binary += String.fromCharCode(byte);
  }
  return btoa(binary);
}

/**
 * Decode like frontend main.ts: atob then JSON.parse.
 * Must handle UTF-8 multi-byte sequences that btoa/atob loses.
 */
function decodeFromEmbed(encoded: string): unknown {
  const binary = atob(encoded);
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) {
    bytes[i] = binary.charCodeAt(i);
  }
  const jsonStr = new TextDecoder().decode(bytes);
  return JSON.parse(jsonStr);
}

// ────────────────────────────────────────────────────────
// Basic roundtrip
// ────────────────────────────────────────────────────────

describe('Base64 encode/decode roundtrip', () => {
  it('simple object survives roundtrip', () => {
    const data = { version: 1, title: 'Test', fields: [] };
    const encoded = encodeForEmbed(data);
    const decoded = decodeFromEmbed(encoded);
    expect(decoded).toEqual(data);
  });

  it('empty object survives roundtrip', () => {
    const data = {};
    expect(decodeFromEmbed(encodeForEmbed(data))).toEqual(data);
  });

  it('array survives roundtrip', () => {
    const data = [1, 'two', null, true];
    expect(decodeFromEmbed(encodeForEmbed(data))).toEqual(data);
  });

  it('nested objects survive roundtrip', () => {
    const data = {
      schema: {
        fields: [{ id: 'f1', type: 'text', nested: { deep: { value: 42 } } }],
      },
    };
    expect(decodeFromEmbed(encodeForEmbed(data))).toEqual(data);
  });
});

// ────────────────────────────────────────────────────────
// Special characters
// ────────────────────────────────────────────────────────

describe('Special characters survive encoding', () => {
  it('HTML entities in field labels', () => {
    const data = { label: '<script>alert("xss")</script>' };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.label).toBe('<script>alert("xss")</script>');
  });

  it('unicode characters', () => {
    const data = { label: '日本語テスト 🎉 émojis' };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.label).toBe('日本語テスト 🎉 émojis');
  });

  it('quotes and backslashes', () => {
    const data = { value: 'He said "hello" and she said \'goodbye\' with a \\path' };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.value).toBe(data.value);
  });

  it('newlines and tabs', () => {
    const data = { content: 'line1\nline2\ttabbed' };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.content).toBe('line1\nline2\ttabbed');
  });

  it('null bytes and control characters', () => {
    const data = { value: 'before\x00after' };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.value).toBe('before\x00after');
  });

  it('ampersands and HTML attribute characters', () => {
    const data = { url: 'https://example.com?a=1&b=2&c=<3>' };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.url).toBe('https://example.com?a=1&b=2&c=<3>');
  });

  it('equals signs (base64 padding characters)', () => {
    const data = { equation: 'x = y == z' };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.equation).toBe('x = y == z');
  });

  it('plus signs (potential URL encoding issue)', () => {
    const data = { phone: '+1-555-123-4567' };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.phone).toBe('+1-555-123-4567');
  });
});

// ────────────────────────────────────────────────────────
// Large schemas
// ────────────────────────────────────────────────────────

describe('Large schemas', () => {
  it('schema with 100 fields survives roundtrip', () => {
    const fields = Array.from({ length: 100 }, (_, i) => ({
      id: `field_${i}`,
      type: 'text',
      label: `Field ${i}`,
      placeholder: `Enter value ${i}`,
      required: i % 2 === 0,
      description: `This is field number ${i} with a somewhat long description to bulk up the payload.`,
    }));
    const data = {
      version: 1,
      title: 'Large Form',
      fields,
      pages: [],
      conditionalLogic: [],
      notifications: [],
      confirmations: [],
    };

    const encoded = encodeForEmbed(data);
    const decoded = decodeFromEmbed(encoded);
    expect(decoded).toEqual(data);
  });

  it('schema with deeply nested conditional logic', () => {
    const data = {
      conditionalLogic: [
        {
          type: 'all',
          rules: [
            {
              type: 'any',
              rules: [
                { field: 'f1', operator: 'is', value: 'a' },
                {
                  type: 'all',
                  rules: [
                    { field: 'f2', operator: 'is', value: 'b' },
                    { field: 'f3', operator: 'greater_than', value: '5' },
                  ],
                },
              ],
            },
          ],
        },
      ],
    };

    expect(decodeFromEmbed(encodeForEmbed(data))).toEqual(data);
  });

  it('encoded string is valid base64', () => {
    const data = { test: 'value' };
    const encoded = encodeForEmbed(data);
    // Base64 alphabet: A-Z, a-z, 0-9, +, /, =
    expect(encoded).toMatch(/^[A-Za-z0-9+/=]+$/);
  });

  it('schema with long string values (10KB text)', () => {
    const longText = 'x'.repeat(10000);
    const data = { content: longText };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.content.length).toBe(10000);
    expect(result.content).toBe(longText);
  });
});

// ────────────────────────────────────────────────────────
// Error cases
// ────────────────────────────────────────────────────────

describe('Decode error handling', () => {
  it('invalid base64 throws', () => {
    expect(() => decodeFromEmbed('not-valid-base64!!!')).toThrow();
  });

  it('valid base64 but invalid JSON throws', () => {
    const encoded = btoa('this is not json');
    expect(() => decodeFromEmbed(encoded)).toThrow();
  });

  it('empty string throws', () => {
    expect(() => decodeFromEmbed('')).toThrow();
  });
});

// ────────────────────────────────────────────────────────
// Type preservation
// ────────────────────────────────────────────────────────

describe('Type preservation across encode/decode', () => {
  it('preserves number types', () => {
    const data = { int: 42, float: 3.14, negative: -7, zero: 0 };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.int).toBe(42);
    expect(result.float).toBe(3.14);
    expect(result.negative).toBe(-7);
    expect(result.zero).toBe(0);
  });

  it('preserves boolean types', () => {
    const data = { yes: true, no: false };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.yes).toBe(true);
    expect(result.no).toBe(false);
  });

  it('preserves null', () => {
    const data = { nothing: null };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.nothing).toBeNull();
  });

  it('preserves array order', () => {
    const data = { items: ['c', 'a', 'b'] };
    const result = decodeFromEmbed(encodeForEmbed(data)) as typeof data;
    expect(result.items).toEqual(['c', 'a', 'b']);
  });
});
