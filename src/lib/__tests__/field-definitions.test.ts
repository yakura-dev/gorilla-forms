/**
 * Field definitions registry tests.
 *
 * Verifies that every known field type has a complete definition
 * with the required shape: type, label, category, icon, defaults.
 */
import { describe, it, expect } from 'vitest';
import {
  FIELD_TYPES,
  FIELD_CATEGORIES,
  getFieldDefinition,
  getFieldsByCategory,
  type FieldTypeDefinition,
} from '../field-definitions';

// All field types the system supports
const KNOWN_TYPES = [
  // Standard
  'text',
  'textarea',
  'select',
  'number',
  'checkbox',
  'radio',
  'hidden',
  'email',
  'phone',
  'url',
  'toggle',
  // Advanced
  'name',
  'address',
  'date',
  'time',
  'file_upload',
  'rating',
  'nps',
  'slider',
  'signature',
  'rich_text',
  'matrix',
  'ranking',
  'repeater',
  // Commerce
  'product',
  'quantity',
  'coupon',
  'total',
  // Layout
  'section',
  'page_break',
  'html',
  'spacer',
];

const VALID_CATEGORIES = ['standard', 'advanced', 'commerce', 'layout'] as const;

describe('FIELD_TYPES registry', () => {
  it('contains all known field types', () => {
    const registeredTypes = FIELD_TYPES.map((f) => f.type);
    for (const type of KNOWN_TYPES) {
      expect(registeredTypes).toContain(type);
    }
  });

  it('has no duplicate types', () => {
    const types = FIELD_TYPES.map((f) => f.type);
    const unique = new Set(types);
    expect(types.length).toBe(unique.size);
  });

  it('total count matches known types', () => {
    expect(FIELD_TYPES.length).toBe(KNOWN_TYPES.length);
  });
});

describe('Each field definition has required shape', () => {
  FIELD_TYPES.forEach((def: FieldTypeDefinition) => {
    describe(`field type: ${def.type}`, () => {
      it('has a non-empty type string', () => {
        expect(typeof def.type).toBe('string');
        expect(def.type.length).toBeGreaterThan(0);
      });

      it('has a non-empty label string', () => {
        expect(typeof def.label).toBe('string');
        expect(def.label.length).toBeGreaterThan(0);
      });

      it('has a valid category', () => {
        expect(VALID_CATEGORIES).toContain(def.category);
      });

      it('has a non-empty icon string', () => {
        expect(typeof def.icon).toBe('string');
        expect(def.icon.length).toBeGreaterThan(0);
      });

      it('has a defaults object', () => {
        expect(typeof def.defaults).toBe('object');
        expect(def.defaults).not.toBeNull();
      });

      it('defaults has a label property of type string', () => {
        expect(typeof def.defaults.label).toBe('string');
      });
    });
  });
});

describe('Default value types are correct', () => {
  it('text defaults: label is string, placeholder is string, required is boolean', () => {
    const def = getFieldDefinition('text')!;
    expect(typeof def.defaults.label).toBe('string');
    expect(typeof def.defaults.placeholder).toBe('string');
    expect(typeof def.defaults.required).toBe('boolean');
  });

  it('textarea defaults: rows is number', () => {
    const def = getFieldDefinition('textarea')!;
    expect(typeof def.defaults.rows).toBe('number');
  });

  it('select defaults: options is an array', () => {
    const def = getFieldDefinition('select')!;
    expect(Array.isArray(def.defaults.options)).toBe(true);
    const options = def.defaults.options as Array<{ label: string; value: string }>;
    expect(options.length).toBeGreaterThan(0);
    expect(typeof options[0].label).toBe('string');
    expect(typeof options[0].value).toBe('string');
  });

  it('number defaults: required is boolean', () => {
    const def = getFieldDefinition('number')!;
    expect(typeof def.defaults.required).toBe('boolean');
  });

  it('rating defaults: count is number, allowHalf is boolean', () => {
    const def = getFieldDefinition('rating')!;
    expect(typeof def.defaults.count).toBe('number');
    expect(def.defaults.count).toBe(5);
    expect(typeof def.defaults.allowHalf).toBe('boolean');
  });

  it('slider defaults: min, max, step are numbers', () => {
    const def = getFieldDefinition('slider')!;
    expect(typeof def.defaults.min).toBe('number');
    expect(typeof def.defaults.max).toBe('number');
    expect(typeof def.defaults.step).toBe('number');
  });

  it('file_upload defaults: maxFileSize and maxFiles are numbers', () => {
    const def = getFieldDefinition('file_upload')!;
    expect(typeof def.defaults.maxFileSize).toBe('number');
    expect(typeof def.defaults.maxFiles).toBe('number');
  });

  it('signature defaults: canvas dimensions are numbers', () => {
    const def = getFieldDefinition('signature')!;
    expect(typeof def.defaults.canvasWidth).toBe('number');
    expect(typeof def.defaults.canvasHeight).toBe('number');
    expect(typeof def.defaults.penColor).toBe('string');
  });

  it('product defaults: price is number', () => {
    const def = getFieldDefinition('product')!;
    expect(typeof def.defaults.price).toBe('number');
  });

  it('quantity defaults: min, max, step, defaultValue are numbers', () => {
    const def = getFieldDefinition('quantity')!;
    expect(typeof def.defaults.min).toBe('number');
    expect(typeof def.defaults.max).toBe('number');
    expect(typeof def.defaults.step).toBe('number');
    expect(typeof def.defaults.defaultValue).toBe('number');
  });

  it('total defaults: showBreakdown is boolean, taxRate is number', () => {
    const def = getFieldDefinition('total')!;
    expect(typeof def.defaults.showBreakdown).toBe('boolean');
    expect(typeof def.defaults.taxRate).toBe('number');
  });

  it('spacer defaults: height is number', () => {
    const def = getFieldDefinition('spacer')!;
    expect(typeof def.defaults.height).toBe('number');
  });

  it('repeater defaults: fields is array, minRows/maxRows are numbers', () => {
    const def = getFieldDefinition('repeater')!;
    expect(Array.isArray(def.defaults.fields)).toBe(true);
    expect(typeof def.defaults.minRows).toBe('number');
    expect(typeof def.defaults.maxRows).toBe('number');
  });

  it('toggle defaults: defaultValue is boolean', () => {
    const def = getFieldDefinition('toggle')!;
    expect(typeof def.defaults.defaultValue).toBe('boolean');
  });

  it('matrix defaults: matrixRows and matrixColumns are arrays', () => {
    const def = getFieldDefinition('matrix')!;
    expect(Array.isArray(def.defaults.matrixRows)).toBe(true);
    expect(Array.isArray(def.defaults.matrixColumns)).toBe(true);
  });
});

describe('getFieldDefinition', () => {
  it('returns definition for known type', () => {
    const def = getFieldDefinition('text');
    expect(def).toBeDefined();
    expect(def!.type).toBe('text');
    expect(def!.label).toBe('Single Line Text');
  });

  it('returns undefined for unknown type', () => {
    expect(getFieldDefinition('nonexistent')).toBeUndefined();
  });

  it('returns correct category for each type', () => {
    expect(getFieldDefinition('text')!.category).toBe('standard');
    expect(getFieldDefinition('name')!.category).toBe('advanced');
    expect(getFieldDefinition('product')!.category).toBe('commerce');
    expect(getFieldDefinition('section')!.category).toBe('layout');
  });
});

describe('getFieldsByCategory', () => {
  it('returns standard fields', () => {
    const fields = getFieldsByCategory('standard');
    expect(fields.length).toBeGreaterThan(0);
    expect(fields.every((f) => f.category === 'standard')).toBe(true);
  });

  it('returns advanced fields', () => {
    const fields = getFieldsByCategory('advanced');
    expect(fields.length).toBeGreaterThan(0);
    expect(fields.every((f) => f.category === 'advanced')).toBe(true);
  });

  it('returns commerce fields', () => {
    const fields = getFieldsByCategory('commerce');
    expect(fields.length).toBeGreaterThan(0);
    expect(fields.every((f) => f.category === 'commerce')).toBe(true);
  });

  it('returns layout fields', () => {
    const fields = getFieldsByCategory('layout');
    expect(fields.length).toBeGreaterThan(0);
    expect(fields.every((f) => f.category === 'layout')).toBe(true);
  });

  it('returns empty array for unknown category', () => {
    expect(getFieldsByCategory('nonexistent')).toEqual([]);
  });
});

describe('FIELD_CATEGORIES', () => {
  it('has four categories', () => {
    expect(FIELD_CATEGORIES.length).toBe(4);
  });

  it('has correct keys', () => {
    const keys = FIELD_CATEGORIES.map((c) => c.key);
    expect(keys).toEqual(['standard', 'advanced', 'commerce', 'layout']);
  });

  it('every category has fields', () => {
    for (const cat of FIELD_CATEGORIES) {
      const fields = getFieldsByCategory(cat.key);
      expect(fields.length).toBeGreaterThan(0);
    }
  });
});
