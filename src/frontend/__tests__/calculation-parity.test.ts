/**
 * Calculation engine parity tests.
 *
 * Runs the SAME formula test cases through the TypeScript engine
 * that are also tested in PHP's CalculationTest, ensuring both
 * produce identical results.
 */
import { describe, it, expect } from 'vitest';
import { parseFormula, evaluateFormula, calculate, extractFieldRefs } from '../calculation-engine';

// ────────────────────────────────────────────────────────
// Arithmetic operators
// ────────────────────────────────────────────────────────

describe('Arithmetic operators', () => {
  it('addition', () => {
    expect(calculate('2 + 3', {})).toBe(5);
  });

  it('subtraction', () => {
    expect(calculate('10 - 4', {})).toBe(6);
  });

  it('multiplication', () => {
    expect(calculate('3 * 7', {})).toBe(21);
  });

  it('division', () => {
    expect(calculate('20 / 4', {})).toBe(5);
  });

  it('modulo', () => {
    expect(calculate('10 % 3', {})).toBe(1);
  });

  it('exponent', () => {
    expect(calculate('2 ^ 3', {})).toBe(8);
  });

  it('operator precedence: multiplication before addition', () => {
    expect(calculate('2 + 3 * 4', {})).toBe(14);
  });

  it('operator precedence: parentheses override', () => {
    expect(calculate('(2 + 3) * 4', {})).toBe(20);
  });

  it('unary minus', () => {
    expect(calculate('-5', {})).toBe(-5);
  });

  it('unary minus in expression', () => {
    expect(calculate('10 + -3', {})).toBe(7);
  });

  it('nested parentheses', () => {
    expect(calculate('((2 + 3) * (4 - 1))', {})).toBe(15);
  });

  it('decimal arithmetic', () => {
    expect(calculate('0.1 + 0.2', {})).toBeCloseTo(0.3);
  });

  it('chained operations', () => {
    expect(calculate('1 + 2 + 3 + 4', {})).toBe(10);
  });

  it('exponent is right-associative: 2^3^2 = 2^(3^2) = 2^9 = 512', () => {
    expect(calculate('2 ^ 3 ^ 2', {})).toBe(512);
  });
});

// ────────────────────────────────────────────────────────
// Comparison operators
// ────────────────────────────────────────────────────────

describe('Comparison operators', () => {
  it('greater than: true', () => {
    expect(calculate('5 > 3', {})).toBe(1);
  });

  it('greater than: false', () => {
    expect(calculate('3 > 5', {})).toBe(0);
  });

  it('less than', () => {
    expect(calculate('3 < 5', {})).toBe(1);
  });

  it('greater than or equal', () => {
    expect(calculate('5 >= 5', {})).toBe(1);
  });

  it('less than or equal', () => {
    expect(calculate('5 <= 4', {})).toBe(0);
  });

  it('equal', () => {
    expect(calculate('5 == 5', {})).toBe(1);
  });

  it('not equal', () => {
    expect(calculate('5 != 3', {})).toBe(1);
  });

  it('comparison with null returns 0', () => {
    expect(calculate('{x} > 5', {})).toBe(0);
  });
});

// ────────────────────────────────────────────────────────
// Functions
// ────────────────────────────────────────────────────────

describe('Functions', () => {
  describe('round', () => {
    it('rounds to integer by default', () => {
      expect(calculate('round(3.7)', {})).toBe(4);
    });

    it('rounds to 2 decimal places', () => {
      expect(calculate('round(3.456, 2)', {})).toBe(3.46);
    });

    it('rounds down', () => {
      expect(calculate('round(3.2)', {})).toBe(3);
    });

    it('null propagation', () => {
      expect(calculate('round({x})', {})).toBeNull();
    });
  });

  describe('ceil', () => {
    it('rounds up', () => {
      expect(calculate('ceil(3.1)', {})).toBe(4);
    });

    it('already integer', () => {
      expect(calculate('ceil(3)', {})).toBe(3);
    });

    it('null propagation', () => {
      expect(calculate('ceil({x})', {})).toBeNull();
    });
  });

  describe('floor', () => {
    it('rounds down', () => {
      expect(calculate('floor(3.9)', {})).toBe(3);
    });

    it('already integer', () => {
      expect(calculate('floor(3)', {})).toBe(3);
    });

    it('null propagation', () => {
      expect(calculate('floor({x})', {})).toBeNull();
    });
  });

  describe('abs', () => {
    it('positive stays positive', () => {
      expect(calculate('abs(5)', {})).toBe(5);
    });

    it('negative becomes positive', () => {
      expect(calculate('abs(-5)', {})).toBe(5);
    });

    it('null propagation', () => {
      expect(calculate('abs({x})', {})).toBeNull();
    });
  });

  describe('sqrt', () => {
    it('square root', () => {
      expect(calculate('sqrt(9)', {})).toBe(3);
    });

    it('returns null for negative', () => {
      expect(calculate('sqrt(-1)', {})).toBeNull();
    });

    it('null propagation', () => {
      expect(calculate('sqrt({x})', {})).toBeNull();
    });
  });

  describe('min', () => {
    it('minimum of values', () => {
      expect(calculate('min(3, 1, 2)', {})).toBe(1);
    });

    it('skips null values', () => {
      expect(calculate('min(3, {x}, 1)', {})).toBe(1);
    });

    it('all null returns null', () => {
      expect(calculate('min({x}, {y})', {})).toBeNull();
    });
  });

  describe('max', () => {
    it('maximum of values', () => {
      expect(calculate('max(3, 1, 2)', {})).toBe(3);
    });

    it('skips null values', () => {
      expect(calculate('max(3, {x}, 1)', {})).toBe(3);
    });

    it('all null returns null', () => {
      expect(calculate('max({x}, {y})', {})).toBeNull();
    });
  });

  describe('sum', () => {
    it('sum of values', () => {
      expect(calculate('sum(1, 2, 3)', {})).toBe(6);
    });

    it('skips null values', () => {
      expect(calculate('sum(1, {x}, 3)', {})).toBe(4);
    });

    it('all null returns null', () => {
      expect(calculate('sum({x}, {y})', {})).toBeNull();
    });
  });

  describe('avg', () => {
    it('average of values', () => {
      expect(calculate('avg(2, 4, 6)', {})).toBe(4);
    });

    it('skips null in average calculation', () => {
      expect(calculate('avg(2, {x}, 4)', {})).toBe(3);
    });

    it('all null returns null', () => {
      expect(calculate('avg({x}, {y})', {})).toBeNull();
    });
  });

  describe('count', () => {
    it('counts non-null values', () => {
      expect(calculate('count(1, 2, 3)', {})).toBe(3);
    });

    it('excludes null from count', () => {
      expect(calculate('count(1, {x}, 3)', {})).toBe(2);
    });

    it('all null returns 0', () => {
      expect(calculate('count({x}, {y})', {})).toBe(0);
    });
  });

  describe('if', () => {
    it('returns then-value when condition is true (non-zero)', () => {
      expect(calculate('if(1, 10, 20)', {})).toBe(10);
    });

    it('returns else-value when condition is false (zero)', () => {
      expect(calculate('if(0, 10, 20)', {})).toBe(20);
    });

    it('works with comparison as condition', () => {
      expect(calculate('if(5 > 3, 100, 200)', {})).toBe(100);
    });

    it('returns null when condition is null', () => {
      expect(calculate('if({x}, 10, 20)', {})).toBeNull();
    });

    it('nested if', () => {
      expect(calculate('if(1, if(0, 10, 20), 30)', {})).toBe(20);
    });
  });

  describe('datediff', () => {
    it('days between two dates', () => {
      const ast = parseFormula('datediff({d1}, {d2}, "days")');
      const result = evaluateFormula(ast, {
        d1: '2024-01-01',
        d2: '2024-01-31',
      });
      expect(result).toBe(30);
    });

    it('months between two dates', () => {
      const ast = parseFormula('datediff({d1}, {d2}, "months")');
      const result = evaluateFormula(ast, {
        d1: '2024-01-15',
        d2: '2024-06-15',
      });
      expect(result).toBe(5);
    });

    it('years between two dates', () => {
      const ast = parseFormula('datediff({d1}, {d2}, "years")');
      const result = evaluateFormula(ast, {
        d1: '2020-03-01',
        d2: '2024-03-01',
      });
      expect(result).toBe(4);
    });

    it('returns null when date is missing', () => {
      const ast = parseFormula('datediff({d1}, {d2}, "days")');
      const result = evaluateFormula(ast, { d1: '2024-01-01' });
      expect(result).toBeNull();
    });

    it('returns null for invalid date', () => {
      const ast = parseFormula('datediff({d1}, {d2}, "days")');
      const result = evaluateFormula(ast, {
        d1: 'not-a-date',
        d2: '2024-01-01',
      });
      expect(result).toBeNull();
    });
  });
});

// ────────────────────────────────────────────────────────
// Null propagation
// ────────────────────────────────────────────────────────

describe('Null propagation', () => {
  it('missing field reference returns null', () => {
    expect(calculate('{missing}', {})).toBeNull();
  });

  it('empty string field returns null', () => {
    expect(calculate('{x}', { x: '' })).toBeNull();
  });

  it('null field returns null', () => {
    expect(calculate('{x}', { x: null })).toBeNull();
  });

  it('undefined field returns null', () => {
    expect(calculate('{x}', {})).toBeNull();
  });

  it('non-numeric field returns null', () => {
    expect(calculate('{x}', { x: 'hello' })).toBeNull();
  });

  it('null propagates through addition', () => {
    expect(calculate('{x} + 5', {})).toBeNull();
  });

  it('null propagates through multiplication', () => {
    expect(calculate('{x} * 5', {})).toBeNull();
  });

  it('null in comparison returns 0', () => {
    expect(calculate('{x} == 5', {})).toBe(0);
  });
});

// ────────────────────────────────────────────────────────
// Division by zero
// ────────────────────────────────────────────────────────

describe('Division by zero', () => {
  it('returns null for division by zero', () => {
    expect(calculate('10 / 0', {})).toBeNull();
  });

  it('returns null for modulo by zero', () => {
    expect(calculate('10 % 0', {})).toBeNull();
  });

  it('division by zero via field reference', () => {
    expect(calculate('10 / {x}', { x: 0 })).toBeNull();
  });
});

// ────────────────────────────────────────────────────────
// Field references
// ────────────────────────────────────────────────────────

describe('Field references', () => {
  it('resolves a single field', () => {
    expect(calculate('{price}', { price: 42 })).toBe(42);
  });

  it('resolves string-numeric field value', () => {
    expect(calculate('{qty}', { qty: '5' })).toBe(5);
  });

  it('computes with multiple field references', () => {
    expect(calculate('{price} * {qty}', { price: 10, qty: 3 })).toBe(30);
  });

  it('field in function argument', () => {
    expect(calculate('round({val}, 1)', { val: 3.456 })).toBe(3.5);
  });
});

// ────────────────────────────────────────────────────────
// extractFieldRefs
// ────────────────────────────────────────────────────────

describe('extractFieldRefs', () => {
  it('extracts single reference', () => {
    expect(extractFieldRefs('{price}')).toEqual(['price']);
  });

  it('extracts multiple references', () => {
    expect(extractFieldRefs('{price} * {qty}')).toEqual(['price', 'qty']);
  });

  it('returns empty for no references', () => {
    expect(extractFieldRefs('2 + 3')).toEqual([]);
  });

  it('handles function with field refs', () => {
    expect(extractFieldRefs('round({val}, 2)')).toEqual(['val']);
  });
});

// ────────────────────────────────────────────────────────
// Error handling
// ────────────────────────────────────────────────────────

describe('Error handling (via calculate)', () => {
  it('unknown identifier returns null', () => {
    expect(calculate('unknown()', {})).toBeNull();
  });

  it('unterminated field ref returns null', () => {
    expect(calculate('{unclosed', {})).toBeNull();
  });

  it('syntax error returns null', () => {
    expect(calculate('2 +', {})).toBeNull();
  });

  it('empty formula returns null', () => {
    expect(calculate('', {})).toBeNull();
  });
});

// ────────────────────────────────────────────────────────
// parseFormula + evaluateFormula (two-step API)
// ────────────────────────────────────────────────────────

describe('parseFormula + evaluateFormula', () => {
  it('parse then evaluate with different values', () => {
    const ast = parseFormula('{x} + {y}');
    expect(evaluateFormula(ast, { x: 1, y: 2 })).toBe(3);
    expect(evaluateFormula(ast, { x: 10, y: 20 })).toBe(30);
  });

  it('parse throws on syntax error', () => {
    expect(() => parseFormula('2 +')).toThrow();
  });
});
