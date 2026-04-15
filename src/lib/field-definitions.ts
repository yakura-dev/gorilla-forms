/**
 * Client-side field type definitions.
 * Mirrors includes/fields.php — used for the editor field library.
 * Icon values are Lucide icon component names.
 */

export interface FieldTypeDefinition {
  type: string;
  label: string;
  category: 'standard' | 'advanced' | 'commerce' | 'layout';
  icon: string;
  defaults: Record<string, unknown>;
}

export const FIELD_TYPES: FieldTypeDefinition[] = [
  // ── Standard ──
  {
    type: 'text',
    label: 'Single Line Text',
    category: 'standard',
    icon: 'Type',
    defaults: { label: 'Text', placeholder: '', required: false },
  },
  {
    type: 'textarea',
    label: 'Paragraph Text',
    category: 'standard',
    icon: 'AlignLeft',
    defaults: { label: 'Paragraph', placeholder: '', rows: 4, required: false },
  },
  {
    type: 'select',
    label: 'Drop Down',
    category: 'standard',
    icon: 'ChevronDown',
    defaults: {
      label: 'Drop Down',
      placeholder: '',
      options: [
        { label: 'Option 1', value: 'option-1' },
        { label: 'Option 2', value: 'option-2' },
        { label: 'Option 3', value: 'option-3' },
      ],
      required: false,
    },
  },
  {
    type: 'number',
    label: 'Number',
    category: 'standard',
    icon: 'Hash',
    defaults: { label: 'Number', placeholder: '', required: false },
  },
  {
    type: 'checkbox',
    label: 'Checkboxes',
    category: 'standard',
    icon: 'CheckSquare',
    defaults: {
      label: 'Checkboxes',
      options: [
        { label: 'Option 1', value: 'option-1' },
        { label: 'Option 2', value: 'option-2' },
        { label: 'Option 3', value: 'option-3' },
      ],
      required: false,
    },
  },
  {
    type: 'radio',
    label: 'Radio Buttons',
    category: 'standard',
    icon: 'Circle',
    defaults: {
      label: 'Radio Buttons',
      options: [
        { label: 'Option 1', value: 'option-1' },
        { label: 'Option 2', value: 'option-2' },
        { label: 'Option 3', value: 'option-3' },
      ],
      required: false,
    },
  },
  {
    type: 'hidden',
    label: 'Hidden',
    category: 'standard',
    icon: 'EyeOff',
    defaults: { label: 'Hidden', defaultValue: '' },
  },
  {
    type: 'email',
    label: 'Email',
    category: 'standard',
    icon: 'Mail',
    defaults: { label: 'Email', placeholder: '', required: false },
  },
  {
    type: 'phone',
    label: 'Phone',
    category: 'standard',
    icon: 'Phone',
    defaults: { label: 'Phone', placeholder: '', required: false },
  },
  {
    type: 'url',
    label: 'Website',
    category: 'standard',
    icon: 'Link',
    defaults: { label: 'Website', placeholder: 'https://', required: false },
  },
  {
    type: 'toggle',
    label: 'Toggle',
    category: 'standard',
    icon: 'ToggleLeft',
    defaults: { label: 'Toggle', description: '', defaultValue: false },
  },

  // ── Advanced ──
  {
    type: 'name',
    label: 'Name',
    category: 'advanced',
    icon: 'User',
    defaults: { label: 'Name', parts: ['first', 'last'], required: false },
  },
  {
    type: 'address',
    label: 'Address',
    category: 'advanced',
    icon: 'MapPin',
    defaults: {
      label: 'Address',
      parts: ['street', 'street2', 'city', 'state', 'zip', 'country'],
      required: false,
    },
  },
  {
    type: 'date',
    label: 'Date',
    category: 'advanced',
    icon: 'Calendar',
    defaults: { label: 'Date', format: 'Y-m-d', required: false },
  },
  {
    type: 'time',
    label: 'Time',
    category: 'advanced',
    icon: 'Clock',
    defaults: { label: 'Time', format: '12', required: false },
  },
  {
    type: 'file_upload',
    label: 'File Upload',
    category: 'advanced',
    icon: 'Upload',
    defaults: {
      label: 'File Upload',
      allowedExtensions: '',
      maxFileSize: 10,
      maxFiles: 1,
      required: false,
    },
  },
  {
    type: 'rating',
    label: 'Rating',
    category: 'advanced',
    icon: 'Star',
    defaults: { label: 'Rating', count: 5, iconType: 'star', allowHalf: false, required: false },
  },
  {
    type: 'nps',
    label: 'Net Promoter Score',
    category: 'advanced',
    icon: 'Gauge',
    defaults: { label: 'How likely are you to recommend us?', required: false },
  },
  {
    type: 'slider',
    label: 'Slider',
    category: 'advanced',
    icon: 'SlidersHorizontal',
    defaults: { label: 'Slider', min: 0, max: 100, step: 1, showValue: true, required: false },
  },
  {
    type: 'signature',
    label: 'Signature',
    category: 'advanced',
    icon: 'PenTool',
    defaults: {
      label: 'Signature',
      penColor: '#000000',
      canvasWidth: 500,
      canvasHeight: 200,
      required: false,
    },
  },
  {
    type: 'rich_text',
    label: 'Rich Text',
    category: 'advanced',
    icon: 'FileText',
    defaults: {
      label: 'Rich Text',
      toolbar: ['bold', 'italic', 'bulletList', 'orderedList', 'link'],
      required: false,
    },
  },
  {
    type: 'matrix',
    label: 'Matrix / Likert',
    category: 'advanced',
    icon: 'Grid3x3',
    defaults: {
      label: 'Matrix',
      matrixRows: [
        { label: 'Row 1', value: 'row_1' },
        { label: 'Row 2', value: 'row_2' },
      ],
      matrixColumns: [
        { label: 'Agree', value: 'agree' },
        { label: 'Neutral', value: 'neutral' },
        { label: 'Disagree', value: 'disagree' },
      ],
      inputType: 'radio',
      required: false,
    },
  },
  {
    type: 'ranking',
    label: 'Ranking',
    category: 'advanced',
    icon: 'ListOrdered',
    defaults: {
      label: 'Ranking',
      items: [
        { label: 'Item 1', value: 'item_1' },
        { label: 'Item 2', value: 'item_2' },
        { label: 'Item 3', value: 'item_3' },
      ],
      required: false,
    },
  },
  {
    type: 'repeater',
    label: 'Repeater',
    category: 'advanced',
    icon: 'CopyPlus',
    defaults: {
      label: 'Repeater',
      fields: [],
      minRows: 1,
      maxRows: 10,
      addLabel: 'Add Row',
      required: false,
    },
  },

  // ── Commerce ──
  {
    type: 'product',
    label: 'Product',
    category: 'commerce',
    icon: 'ShoppingBag',
    defaults: {
      label: 'Product',
      price: 0,
      description: '',
      image: '',
      variants: [],
      required: false,
    },
  },
  {
    type: 'quantity',
    label: 'Quantity',
    category: 'commerce',
    icon: 'Plus',
    defaults: { label: 'Quantity', min: 1, max: 99, step: 1, linkedProduct: '', defaultValue: 1 },
  },
  {
    type: 'coupon',
    label: 'Coupon',
    category: 'commerce',
    icon: 'Ticket',
    defaults: { label: 'Coupon Code', placeholder: 'Enter coupon code' },
  },
  {
    type: 'total',
    label: 'Total',
    category: 'commerce',
    icon: 'Calculator',
    defaults: { label: 'Total', showBreakdown: true, taxRate: 0, taxLabel: 'Tax' },
  },

  // ── Layout ──
  {
    type: 'section',
    label: 'Section',
    category: 'layout',
    icon: 'Minus',
    defaults: { label: 'Section Title', description: '' },
  },
  {
    type: 'page_break',
    label: 'Page',
    category: 'layout',
    icon: 'FileStack',
    defaults: { label: 'Page', nextLabel: 'Next', prevLabel: 'Previous' },
  },
  {
    type: 'html',
    label: 'HTML',
    category: 'layout',
    icon: 'Code',
    defaults: { label: 'HTML Block', content: '' },
  },
  {
    type: 'spacer',
    label: 'Spacer',
    category: 'layout',
    icon: 'MoveVertical',
    defaults: { label: 'Spacer', height: 20 },
  },
];

export const FIELD_CATEGORIES = [
  { key: 'standard', label: 'Standard Fields' },
  { key: 'advanced', label: 'Advanced Fields' },
  { key: 'commerce', label: 'Commerce Fields' },
  { key: 'layout', label: 'Layout Fields' },
] as const;

export function getFieldDefinition(type: string): FieldTypeDefinition | undefined {
  return FIELD_TYPES.find((f) => f.type === type);
}

export function getFieldsByCategory(category: string): FieldTypeDefinition[] {
  return FIELD_TYPES.filter((f) => f.category === category);
}
