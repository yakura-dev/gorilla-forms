/**
 * Tests for sanitizeHtml utility.
 *
 * Verifies that dangerous HTML elements and attributes are stripped
 * while safe markup is preserved.
 */
import { describe, it, expect } from 'vitest';
import { sanitizeHtml } from '../utils/sanitize-html';

// ─── DANGEROUS ELEMENT REMOVAL ─────────────────────────────

describe('sanitizeHtml – dangerous elements', () => {
  it('strips <script> tags entirely', () => {
    expect(sanitizeHtml('<script>alert(1)</script>')).toBe('');
  });

  it('strips <script> tags with attributes', () => {
    expect(sanitizeHtml('<script type="text/javascript" src="evil.js"></script>')).toBe('');
  });

  it('removes <iframe> elements', () => {
    expect(sanitizeHtml('<iframe src="https://evil.com"></iframe>')).toBe('');
  });

  it('removes <object> elements', () => {
    expect(sanitizeHtml('<object data="evil.swf"></object>')).toBe('');
  });

  it('removes <embed> elements', () => {
    expect(sanitizeHtml('<embed src="evil.swf">')).toBe('');
  });

  it('removes <style> elements', () => {
    expect(sanitizeHtml('<style>body{display:none}</style>')).toBe('');
  });

  it('removes <link> elements', () => {
    expect(sanitizeHtml('<link rel="stylesheet" href="evil.css">')).toBe('');
  });

  it('removes <meta> elements', () => {
    expect(sanitizeHtml('<meta http-equiv="refresh" content="0;url=evil">')).toBe('');
  });

  it('removes <base> elements', () => {
    expect(sanitizeHtml('<base href="https://evil.com">')).toBe('');
  });

  it('removes <noscript> elements', () => {
    expect(sanitizeHtml('<noscript><img src="evil.png"></noscript>')).toBe('');
  });

  it('removes <form> elements', () => {
    expect(sanitizeHtml('<form action="https://evil.com"><input></form>')).toBe('');
  });
});

// ─── EVENT HANDLER STRIPPING ───────────────────────────────

describe('sanitizeHtml – event handlers', () => {
  it('strips onerror handler from <img>', () => {
    const result = sanitizeHtml('<img onerror=alert(1) src="x">');
    expect(result).not.toContain('onerror');
    expect(result).toContain('src');
  });

  it('strips onclick handler', () => {
    const result = sanitizeHtml('<div onclick="alert(1)">text</div>');
    expect(result).not.toContain('onclick');
    expect(result).toContain('text');
  });

  it('strips onmouseover handler', () => {
    const result = sanitizeHtml('<span onmouseover="alert(1)">hover</span>');
    expect(result).not.toContain('onmouseover');
    expect(result).toContain('hover');
  });

  it('strips multiple event handlers from same element', () => {
    const result = sanitizeHtml('<div onclick="x" onmouseover="y" onfocus="z">safe</div>');
    expect(result).not.toContain('onclick');
    expect(result).not.toContain('onmouseover');
    expect(result).not.toContain('onfocus');
    expect(result).toContain('safe');
  });
});

// ─── JAVASCRIPT PROTOCOL STRIPPING ─────────────────────────

describe('sanitizeHtml – javascript: protocol', () => {
  it('strips javascript: from href', () => {
    const result = sanitizeHtml('<a href="javascript:alert(1)">link</a>');
    expect(result).not.toContain('javascript:');
    expect(result).toContain('link');
  });

  it('strips javascript: from src', () => {
    const result = sanitizeHtml('<img src="javascript:alert(1)">');
    expect(result).not.toContain('javascript:');
  });

  it('strips javascript: with leading whitespace', () => {
    const result = sanitizeHtml('<a href="  javascript:alert(1)">link</a>');
    expect(result).not.toContain('javascript:');
  });
});

// ─── XLINK:HREF AND EXOTIC ATTRIBUTES ─────────────────────

describe('sanitizeHtml – xlink:href and exotic URIs', () => {
  it('strips javascript: from xlink:href (SVG XSS vector)', () => {
    const result = sanitizeHtml(
      '<svg><a xlink:href="javascript:alert(1)"><text>Click me</text></a></svg>',
    );
    expect(result).not.toContain('javascript:');
    expect(result).not.toContain('xlink:href');
  });

  it('strips vbscript: from href', () => {
    const result = sanitizeHtml('<a href="vbscript:MsgBox(1)">link</a>');
    expect(result).not.toContain('vbscript:');
  });

  it('strips javascript: from formaction', () => {
    const result = sanitizeHtml('<button formaction="javascript:alert(1)">Submit</button>');
    expect(result).not.toContain('javascript:');
  });

  it('strips data:text/html from href (XSS via data URI)', () => {
    const result = sanitizeHtml('<a href="data:text/html,<script>alert(1)</script>">click</a>');
    expect(result).not.toContain('data:text/html');
  });

  it('preserves safe xlink:href (non-javascript)', () => {
    const result = sanitizeHtml(
      '<svg><a xlink:href="https://example.com"><text>Safe</text></a></svg>',
    );
    // Safe URL should be preserved
    expect(result).toContain('example.com');
  });
});

// ─── CONFIRMATION MESSAGE XSS (end-to-end path) ──────────

describe('sanitizeHtml – confirmation message XSS vectors', () => {
  it('strips XSS from a typical confirmation message', () => {
    // Simulates what would come from the server as confirmation HTML
    const malicious =
      '<p>Thank you!</p><script>document.cookie</script><img onerror=alert(1) src=x>';
    const result = sanitizeHtml(malicious);
    expect(result).toContain('Thank you!');
    expect(result).not.toContain('<script>');
    expect(result).not.toContain('onerror');
  });

  it('strips SVG xlink:href XSS from confirmation', () => {
    const result = sanitizeHtml(
      '<p>Confirmed</p><svg><a xlink:href="javascript:window.__pwned=1"><text>click</text></a></svg>',
    );
    expect(result).toContain('Confirmed');
    expect(result).not.toContain('javascript:');
  });
});

// ─── DATA URI STRIPPING ────────────────────────────────────

describe('sanitizeHtml – data: URI', () => {
  it('strips data:text/html URIs from src (XSS vector)', () => {
    const result = sanitizeHtml('<img src="data:text/html,<script>alert(1)</script>">');
    expect(result).not.toContain('data:text/html');
  });

  it('preserves safe data: URIs like data:image/png', () => {
    const result = sanitizeHtml('<img src="data:image/png;base64,iVBOR">');
    expect(result).toContain('src');
    expect(result).toContain('data:image/png');
  });
});

// ─── SVG WITH EVENT HANDLERS ───────────────────────────────

describe('sanitizeHtml – SVG elements', () => {
  it('strips event handlers from SVG elements', () => {
    const result = sanitizeHtml('<svg onload="alert(1)"><circle r="10"></circle></svg>');
    expect(result).not.toContain('onload');
  });
});

// ─── SAFE HTML PRESERVED ───────────────────────────────────

describe('sanitizeHtml – safe HTML preservation', () => {
  it('preserves <p> tags', () => {
    expect(sanitizeHtml('<p>Hello</p>')).toBe('<p>Hello</p>');
  });

  it('preserves <strong> and <em>', () => {
    expect(sanitizeHtml('<strong>bold</strong> <em>italic</em>')).toBe(
      '<strong>bold</strong> <em>italic</em>',
    );
  });

  it('preserves <a> with safe href', () => {
    const result = sanitizeHtml('<a href="https://example.com">link</a>');
    expect(result).toContain('href="https://example.com"');
    expect(result).toContain('link');
  });

  it('preserves <ul> and <li>', () => {
    expect(sanitizeHtml('<ul><li>one</li><li>two</li></ul>')).toBe(
      '<ul><li>one</li><li>two</li></ul>',
    );
  });

  it('preserves heading tags <h1> through <h6>', () => {
    for (let i = 1; i <= 6; i++) {
      const tag = `h${i}`;
      expect(sanitizeHtml(`<${tag}>Heading</${tag}>`)).toBe(`<${tag}>Heading</${tag}>`);
    }
  });
});

// ─── NESTED DANGEROUS ELEMENTS ─────────────────────────────

describe('sanitizeHtml – nested dangerous elements', () => {
  it('removes script inside div but preserves safe children', () => {
    const result = sanitizeHtml('<div><script>x</script><p>safe</p></div>');
    expect(result).not.toContain('script');
    expect(result).toContain('<p>safe</p>');
    expect(result).toContain('<div>');
  });

  it('removes deeply nested dangerous elements', () => {
    const result = sanitizeHtml('<div><p><iframe src="evil"></iframe>text</p></div>');
    expect(result).not.toContain('iframe');
    expect(result).toContain('text');
  });
});

// ─── EDGE CASES ────────────────────────────────────────────

describe('sanitizeHtml – edge cases', () => {
  it('returns empty string for empty input', () => {
    expect(sanitizeHtml('')).toBe('');
  });

  it('returns empty string for null-ish input', () => {
    expect(sanitizeHtml(null as unknown as string)).toBe('');
    expect(sanitizeHtml(undefined as unknown as string)).toBe('');
  });

  it('passes plain text through unchanged', () => {
    expect(sanitizeHtml('Hello, world!')).toBe('Hello, world!');
  });

  it('passes text with special characters unchanged', () => {
    expect(sanitizeHtml('Tom &amp; Jerry')).toBe('Tom &amp; Jerry');
  });
});
