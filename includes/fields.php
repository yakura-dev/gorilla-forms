<?php
/**
 * Fields — field type registry.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get all registered field types.
 *
 * @return array<string, array<string, mixed>> Field type definitions keyed by type slug.
 */
function gorilla_forms_get_field_types(): array {
    $types = [
        // ── Standard Fields ──
        'text'        => [
            'type'     => 'text',
            'label'    => __('Single Line Text', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'text',
            'defaults' => [
                'label'       => __('Text', 'yakura-gorilla-forms'),
                'placeholder' => '',
                'maxLength'   => null,
                'required'    => false,
            ],
        ],
        'textarea'    => [
            'type'     => 'textarea',
            'label'    => __('Paragraph Text', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'paragraph',
            'defaults' => [
                'label'       => __('Paragraph', 'yakura-gorilla-forms'),
                'placeholder' => '',
                'rows'        => 4,
                'maxLength'   => null,
                'required'    => false,
            ],
        ],
        'number'      => [
            'type'     => 'number',
            'label'    => __('Number', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'number',
            'defaults' => [
                'label'       => __('Number', 'yakura-gorilla-forms'),
                'placeholder' => '',
                'min'         => null,
                'max'         => null,
                'step'        => null,
                'required'    => false,
            ],
        ],
        'email'       => [
            'type'     => 'email',
            'label'    => __('Email', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'email',
            'defaults' => [
                'label'       => __('Email', 'yakura-gorilla-forms'),
                'placeholder' => '',
                'required'    => false,
            ],
        ],
        'select'      => [
            'type'     => 'select',
            'label'    => __('Drop Down', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'select',
            'defaults' => [
                'label'       => __('Drop Down', 'yakura-gorilla-forms'),
                'placeholder' => '',
                'options'     => [
                    ['label' => __('Option 1', 'yakura-gorilla-forms'), 'value' => 'option-1'],
                    ['label' => __('Option 2', 'yakura-gorilla-forms'), 'value' => 'option-2'],
                    ['label' => __('Option 3', 'yakura-gorilla-forms'), 'value' => 'option-3'],
                ],
                'required'    => false,
            ],
        ],
        'radio'       => [
            'type'     => 'radio',
            'label'    => __('Radio Buttons', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'radio',
            'defaults' => [
                'label'    => __('Radio Buttons', 'yakura-gorilla-forms'),
                'options'  => [
                    ['label' => __('Option 1', 'yakura-gorilla-forms'), 'value' => 'option-1'],
                    ['label' => __('Option 2', 'yakura-gorilla-forms'), 'value' => 'option-2'],
                    ['label' => __('Option 3', 'yakura-gorilla-forms'), 'value' => 'option-3'],
                ],
                'required' => false,
            ],
        ],
        'checkbox'    => [
            'type'     => 'checkbox',
            'label'    => __('Checkboxes', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'checkbox',
            'defaults' => [
                'label'    => __('Checkboxes', 'yakura-gorilla-forms'),
                'options'  => [
                    ['label' => __('Option 1', 'yakura-gorilla-forms'), 'value' => 'option-1'],
                    ['label' => __('Option 2', 'yakura-gorilla-forms'), 'value' => 'option-2'],
                    ['label' => __('Option 3', 'yakura-gorilla-forms'), 'value' => 'option-3'],
                ],
                'required' => false,
            ],
        ],
        'hidden'      => [
            'type'     => 'hidden',
            'label'    => __('Hidden', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'hidden',
            'defaults' => [
                'label'        => __('Hidden', 'yakura-gorilla-forms'),
                'defaultValue' => '',
            ],
        ],
        'phone'       => [
            'type'     => 'phone',
            'label'    => __('Phone', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'phone',
            'defaults' => [
                'label'       => __('Phone', 'yakura-gorilla-forms'),
                'placeholder' => '',
                'required'    => false,
            ],
        ],
        'url'         => [
            'type'     => 'url',
            'label'    => __('Website', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'url',
            'defaults' => [
                'label'       => __('Website', 'yakura-gorilla-forms'),
                'placeholder' => 'https://',
                'required'    => false,
            ],
        ],
        'toggle'      => [
            'type'     => 'toggle',
            'label'    => __('Toggle', 'yakura-gorilla-forms'),
            'category' => 'standard',
            'icon'     => 'toggle',
            'defaults' => [
                'label'        => __('Toggle', 'yakura-gorilla-forms'),
                'description'  => '',
                'defaultValue' => false,
            ],
        ],

        // ── Advanced Fields ──
        'name'        => [
            'type'     => 'name',
            'label'    => __('Name', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'name',
            'defaults' => [
                'label'    => __('Name', 'yakura-gorilla-forms'),
                'parts'    => ['first', 'last'],
                'required' => false,
            ],
        ],
        'address'     => [
            'type'     => 'address',
            'label'    => __('Address', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'address',
            'defaults' => [
                'label'    => __('Address', 'yakura-gorilla-forms'),
                'parts'    => ['street', 'street2', 'city', 'state', 'zip', 'country'],
                'required' => false,
            ],
        ],
        'date'        => [
            'type'     => 'date',
            'label'    => __('Date', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'date',
            'defaults' => [
                'label'    => __('Date', 'yakura-gorilla-forms'),
                'format'   => 'Y-m-d',
                'required' => false,
            ],
        ],
        'time'        => [
            'type'     => 'time',
            'label'    => __('Time', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'time',
            'defaults' => [
                'label'    => __('Time', 'yakura-gorilla-forms'),
                'format'   => '12', // 12 or 24
                'required' => false,
            ],
        ],
        'file_upload' => [
            'type'     => 'file_upload',
            'label'    => __('File Upload', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'upload',
            'defaults' => [
                'label'             => __('File Upload', 'yakura-gorilla-forms'),
                'allowedExtensions' => '',
                'maxFileSize'       => 10,
                'maxFiles'          => 1,
                'required'          => false,
            ],
        ],

        // ── Advanced Fields (Phase 2) ──
        'rating'      => [
            'type'     => 'rating',
            'label'    => __('Rating', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'star',
            'defaults' => [
                'label'     => __('Rating', 'yakura-gorilla-forms'),
                'count'     => 5,
                'iconType'  => 'star',
                'allowHalf' => false,
                'required'  => false,
            ],
        ],
        'nps'         => [
            'type'     => 'nps',
            'label'    => __('Net Promoter Score', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'gauge',
            'defaults' => [
                'label'    => __('How likely are you to recommend us?', 'yakura-gorilla-forms'),
                'required' => false,
            ],
        ],
        'slider'      => [
            'type'     => 'slider',
            'label'    => __('Slider', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'slider',
            'defaults' => [
                'label'     => __('Slider', 'yakura-gorilla-forms'),
                'min'       => 0,
                'max'       => 100,
                'step'      => 1,
                'showValue' => true,
                'required'  => false,
            ],
        ],
        'signature'   => [
            'type'     => 'signature',
            'label'    => __('Signature', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'pen-tool',
            'defaults' => [
                'label'        => __('Signature', 'yakura-gorilla-forms'),
                'penColor'     => '#000000',
                'canvasWidth'  => 500,
                'canvasHeight' => 200,
                'required'     => false,
            ],
        ],
        'rich_text'   => [
            'type'     => 'rich_text',
            'label'    => __('Rich Text', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'file-text',
            'defaults' => [
                'label'    => __('Rich Text', 'yakura-gorilla-forms'),
                'toolbar'  => ['bold', 'italic', 'bulletList', 'orderedList', 'link'],
                'required' => false,
            ],
        ],
        'matrix'      => [
            'type'     => 'matrix',
            'label'    => __('Matrix / Likert', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'grid',
            'defaults' => [
                'label'         => __('Matrix', 'yakura-gorilla-forms'),
                'matrixRows'    => [
                    ['label' => __('Row 1', 'yakura-gorilla-forms'), 'value' => 'row_1'],
                    ['label' => __('Row 2', 'yakura-gorilla-forms'), 'value' => 'row_2'],
                ],
                'matrixColumns' => [
                    ['label' => __('Agree', 'yakura-gorilla-forms'), 'value' => 'agree'],
                    ['label' => __('Neutral', 'yakura-gorilla-forms'), 'value' => 'neutral'],
                    ['label' => __('Disagree', 'yakura-gorilla-forms'), 'value' => 'disagree'],
                ],
                'inputType'     => 'radio',
                'required'      => false,
            ],
        ],
        'ranking'     => [
            'type'     => 'ranking',
            'label'    => __('Ranking', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'list-ordered',
            'defaults' => [
                'label'    => __('Ranking', 'yakura-gorilla-forms'),
                'items'    => [
                    ['label' => __('Item 1', 'yakura-gorilla-forms'), 'value' => 'item_1'],
                    ['label' => __('Item 2', 'yakura-gorilla-forms'), 'value' => 'item_2'],
                    ['label' => __('Item 3', 'yakura-gorilla-forms'), 'value' => 'item_3'],
                ],
                'required' => false,
            ],
        ],
        'repeater'    => [
            'type'     => 'repeater',
            'label'    => __('Repeater', 'yakura-gorilla-forms'),
            'category' => 'advanced',
            'icon'     => 'copy-plus',
            'defaults' => [
                'label'    => __('Repeater', 'yakura-gorilla-forms'),
                'fields'   => [],
                'minRows'  => 1,
                'maxRows'  => 10,
                'addLabel' => __('Add Row', 'yakura-gorilla-forms'),
                'required' => false,
            ],
        ],

        // ── Commerce Fields ──
        'product'     => [
            'type'     => 'product',
            'label'    => __('Product', 'yakura-gorilla-forms'),
            'category' => 'commerce',
            'icon'     => 'shopping-bag',
            'defaults' => [
                'label'       => __('Product', 'yakura-gorilla-forms'),
                'price'       => 0,
                'description' => '',
                'image'       => '',
                'variants'    => [],
                'required'    => false,
            ],
        ],
        'quantity'    => [
            'type'     => 'quantity',
            'label'    => __('Quantity', 'yakura-gorilla-forms'),
            'category' => 'commerce',
            'icon'     => 'hash',
            'defaults' => [
                'label'         => __('Quantity', 'yakura-gorilla-forms'),
                'min'           => 1,
                'max'           => 99,
                'step'          => 1,
                'linkedProduct' => '',
                'defaultValue'  => 1,
            ],
        ],
        'coupon'      => [
            'type'     => 'coupon',
            'label'    => __('Coupon', 'yakura-gorilla-forms'),
            'category' => 'commerce',
            'icon'     => 'ticket',
            'defaults' => [
                'label'       => __('Coupon Code', 'yakura-gorilla-forms'),
                'placeholder' => __('Enter coupon code', 'yakura-gorilla-forms'),
            ],
        ],
        'total'       => [
            'type'     => 'total',
            'label'    => __('Total', 'yakura-gorilla-forms'),
            'category' => 'commerce',
            'icon'     => 'calculator',
            'defaults' => [
                'label'         => __('Total', 'yakura-gorilla-forms'),
                'showBreakdown' => true,
                'taxRate'       => 0,
                'taxLabel'      => __('Tax', 'yakura-gorilla-forms'),
            ],
        ],

        // ── Layout Fields ──
        'section'     => [
            'type'     => 'section',
            'label'    => __('Section', 'yakura-gorilla-forms'),
            'category' => 'layout',
            'icon'     => 'section',
            'defaults' => [
                'label'       => __('Section Title', 'yakura-gorilla-forms'),
                'description' => '',
            ],
        ],
        'page_break'  => [
            'type'     => 'page_break',
            'label'    => __('Page Break', 'yakura-gorilla-forms'),
            'category' => 'layout',
            'icon'     => 'page',
            'defaults' => [
                'label'     => __('Page', 'yakura-gorilla-forms'),
                'nextLabel' => __('Next', 'yakura-gorilla-forms'),
                'prevLabel' => __('Previous', 'yakura-gorilla-forms'),
            ],
        ],
        'html'        => [
            'type'     => 'html',
            'label'    => __('HTML', 'yakura-gorilla-forms'),
            'category' => 'layout',
            'icon'     => 'html',
            'defaults' => [
                'label'   => __('HTML Block', 'yakura-gorilla-forms'),
                'content' => '',
            ],
        ],
        'spacer'      => [
            'type'     => 'spacer',
            'label'    => __('Spacer', 'yakura-gorilla-forms'),
            'category' => 'layout',
            'icon'     => 'spacer',
            'defaults' => [
                'label'  => __('Spacer', 'yakura-gorilla-forms'),
                'height' => 20,
            ],
        ],
    ];

    /**
     * Filter the registered field types.
     *
     * @param array $types Field type definitions.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    return apply_filters('gorilla_forms/fields/types', $types);
}

/**
 * Get a single field type definition.
 *
 * @param string $type Field type slug.
 * @return array<string, mixed>|null Field type definition or null.
 */
function gorilla_forms_get_field_type(string $type) {
    $types = gorilla_forms_get_field_types();
    return isset($types[$type]) ? $types[$type] : null;
}

/**
 * Get field types grouped by category.
 *
 * @return array<string, array<int, array<string, mixed>>> Category => field types.
 */
function gorilla_forms_get_field_types_by_category(): array {
    $types   = gorilla_forms_get_field_types();
    $grouped = [
        'standard' => [],
        'advanced' => [],
        'commerce' => [],
        'layout'   => [],
    ];

    foreach ($types as $type) {
        $cat = $type['category'];
        if (!isset($grouped[$cat])) {
            $grouped[$cat] = [];
        }
        $grouped[$cat][] = $type;
    }

    return $grouped;
}

/**
 * Get the category labels.
 *
 * @return array<string, string> Category slug => label.
 */
function gorilla_forms_get_field_categories(): array {
    return [
        'standard' => __('Standard Fields', 'yakura-gorilla-forms'),
        'advanced' => __('Advanced Fields', 'yakura-gorilla-forms'),
        'commerce' => __('Commerce Fields', 'yakura-gorilla-forms'),
        'layout'   => __('Layout Fields', 'yakura-gorilla-forms'),
    ];
}
