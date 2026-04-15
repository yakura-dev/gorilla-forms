<?php
/**
 * Templates — starter form templates.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get all available form templates.
 *
 * @return array<int, array<string, mixed>> Array of template definitions.
 */
function gorilla_forms_get_templates(): array {
    $templates = [
        [
            'id'          => 'contact-simple',
            'name'        => __('Simple Contact Form', 'yakura-gorilla-forms'),
            'description' => __('A basic contact form with name, email, and message.', 'yakura-gorilla-forms'),
            'category'    => 'contact',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'name', 'label' => 'Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_message', 'type' => 'textarea', 'label' => 'Message', 'required' => true, 'rows' => 5],
                ],
            ],
        ],
        [
            'id'          => 'contact-advanced',
            'name'        => __('Advanced Contact Form', 'yakura-gorilla-forms'),
            'description' => __('Contact form with subject dropdown and phone number.', 'yakura-gorilla-forms'),
            'category'    => 'contact',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'name', 'label' => 'Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_phone', 'type' => 'phone', 'label' => 'Phone'],
                    [
                        'id'       => 'field_subject',
                        'type'     => 'select',
                        'label'    => 'Subject',
                        'required' => true,
                        'options'  => [
                            ['label' => 'General Inquiry', 'value' => 'general'],
                            ['label' => 'Support', 'value' => 'support'],
                            ['label' => 'Sales', 'value' => 'sales'],
                            ['label' => 'Other', 'value' => 'other'],
                        ],
                    ],
                    ['id' => 'field_message', 'type' => 'textarea', 'label' => 'Message', 'required' => true, 'rows' => 5],
                ],
            ],
        ],
        [
            'id'          => 'newsletter',
            'name'        => __('Newsletter Signup', 'yakura-gorilla-forms'),
            'description' => __('Simple email signup form.', 'yakura-gorilla-forms'),
            'category'    => 'marketing',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email Address', 'required' => true],
                ],
            ],
        ],
        [
            'id'          => 'event-registration',
            'name'        => __('Event Registration', 'yakura-gorilla-forms'),
            'description' => __('Collect attendee information for events.', 'yakura-gorilla-forms'),
            'category'    => 'registration',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'name', 'label' => 'Full Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_phone', 'type' => 'phone', 'label' => 'Phone Number'],
                    ['id' => 'field_attendees', 'type' => 'number', 'label' => 'Number of Attendees', 'required' => true, 'min' => 1, 'max' => 10],
                    [
                        'id'      => 'field_dietary',
                        'type'    => 'checkbox',
                        'label'   => 'Dietary Requirements',
                        'options' => [
                            ['label' => 'Vegetarian', 'value' => 'vegetarian'],
                            ['label' => 'Vegan', 'value' => 'vegan'],
                            ['label' => 'Gluten-free', 'value' => 'gluten-free'],
                            ['label' => 'None', 'value' => 'none'],
                        ],
                    ],
                    ['id' => 'field_notes', 'type' => 'textarea', 'label' => 'Additional Notes', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'job-application',
            'name'        => __('Job Application', 'yakura-gorilla-forms'),
            'description' => __('Collect resumes and applicant information.', 'yakura-gorilla-forms'),
            'category'    => 'hr',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'name', 'label' => 'Full Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_phone', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    ['id' => 'field_position', 'type' => 'text', 'label' => 'Position Applied For', 'required' => true],
                    [
                        'id'       => 'field_experience',
                        'type'     => 'select',
                        'label'    => 'Years of Experience',
                        'required' => true,
                        'options'  => [
                            ['label' => '0-1 years', 'value' => '0-1'],
                            ['label' => '2-4 years', 'value' => '2-4'],
                            ['label' => '5-9 years', 'value' => '5-9'],
                            ['label' => '10+ years', 'value' => '10+'],
                        ],
                    ],
                    ['id' => 'field_resume', 'type' => 'file_upload', 'label' => 'Resume / CV', 'required' => true, 'allowedExtensions' => 'pdf,doc,docx', 'maxFileSize' => 5],
                    ['id' => 'field_cover', 'type' => 'textarea', 'label' => 'Cover Letter', 'rows' => 6],
                ],
            ],
        ],
        [
            'id'          => 'feedback',
            'name'        => __('Feedback Survey', 'yakura-gorilla-forms'),
            'description' => __('Collect customer feedback and ratings.', 'yakura-gorilla-forms'),
            'category'    => 'survey',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'text', 'label' => 'Your Name'],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email'],
                    [
                        'id'       => 'field_rating',
                        'type'     => 'radio',
                        'label'    => 'How would you rate your experience?',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Excellent', 'value' => '5'],
                            ['label' => 'Good', 'value' => '4'],
                            ['label' => 'Average', 'value' => '3'],
                            ['label' => 'Poor', 'value' => '2'],
                            ['label' => 'Very Poor', 'value' => '1'],
                        ],
                    ],
                    [
                        'id'       => 'field_recommend',
                        'type'     => 'radio',
                        'label'    => 'Would you recommend us?',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Yes', 'value' => 'yes'],
                            ['label' => 'No', 'value' => 'no'],
                            ['label' => 'Maybe', 'value' => 'maybe'],
                        ],
                    ],
                    ['id' => 'field_comments', 'type' => 'textarea', 'label' => 'Additional Comments', 'rows' => 4],
                ],
            ],
        ],
        [
            'id'          => 'support-request',
            'name'        => __('Support Request', 'yakura-gorilla-forms'),
            'description' => __('Technical support ticket form.', 'yakura-gorilla-forms'),
            'category'    => 'support',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    [
                        'id'       => 'field_priority',
                        'type'     => 'select',
                        'label'    => 'Priority',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Low', 'value' => 'low'],
                            ['label' => 'Medium', 'value' => 'medium'],
                            ['label' => 'High', 'value' => 'high'],
                            ['label' => 'Critical', 'value' => 'critical'],
                        ],
                    ],
                    ['id' => 'field_subject', 'type' => 'text', 'label' => 'Subject', 'required' => true],
                    ['id' => 'field_description', 'type' => 'textarea', 'label' => 'Describe the issue', 'required' => true, 'rows' => 6],
                    ['id' => 'field_attachment', 'type' => 'file_upload', 'label' => 'Screenshot / Attachment', 'allowedExtensions' => 'jpg,png,gif,pdf,zip', 'maxFileSize' => 10],
                ],
            ],
        ],
        [
            'id'          => 'order-form',
            'name'        => __('Order Form', 'yakura-gorilla-forms'),
            'description' => __('Simple product order form.', 'yakura-gorilla-forms'),
            'category'    => 'commerce',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'name', 'label' => 'Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_phone', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    [
                        'id'       => 'field_product',
                        'type'     => 'select',
                        'label'    => 'Product',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Product A', 'value' => 'product-a'],
                            ['label' => 'Product B', 'value' => 'product-b'],
                            ['label' => 'Product C', 'value' => 'product-c'],
                        ],
                    ],
                    ['id' => 'field_quantity', 'type' => 'number', 'label' => 'Quantity', 'required' => true, 'min' => 1],
                    ['id' => 'field_notes', 'type' => 'textarea', 'label' => 'Order Notes', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'appointment',
            'name'        => __('Appointment Booking', 'yakura-gorilla-forms'),
            'description' => __('Schedule appointments with date and time selection.', 'yakura-gorilla-forms'),
            'category'    => 'booking',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_name', 'type' => 'name', 'label' => 'Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_phone', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    ['id' => 'field_date', 'type' => 'date', 'label' => 'Preferred Date', 'required' => true],
                    ['id' => 'field_time', 'type' => 'time', 'label' => 'Preferred Time', 'required' => true],
                    [
                        'id'       => 'field_service',
                        'type'     => 'select',
                        'label'    => 'Service',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Consultation', 'value' => 'consultation'],
                            ['label' => 'Follow-up', 'value' => 'follow-up'],
                            ['label' => 'General', 'value' => 'general'],
                        ],
                    ],
                    ['id' => 'field_notes', 'type' => 'textarea', 'label' => 'Notes', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'bug-report',
            'name'        => __('Bug Report', 'yakura-gorilla-forms'),
            'description' => __('Collect detailed bug reports from users.', 'yakura-gorilla-forms'),
            'category'    => 'support',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_reporter', 'type' => 'text', 'label' => 'Your Name', 'required' => true],
                    ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_title', 'type' => 'text', 'label' => 'Bug Title', 'required' => true],
                    [
                        'id'       => 'field_severity',
                        'type'     => 'radio',
                        'label'    => 'Severity',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Critical', 'value' => 'critical'],
                            ['label' => 'Major', 'value' => 'major'],
                            ['label' => 'Minor', 'value' => 'minor'],
                            ['label' => 'Cosmetic', 'value' => 'cosmetic'],
                        ],
                    ],
                    ['id' => 'field_steps', 'type' => 'textarea', 'label' => 'Steps to Reproduce', 'required' => true, 'rows' => 5],
                    ['id' => 'field_expected', 'type' => 'textarea', 'label' => 'Expected Behavior', 'rows' => 3],
                    ['id' => 'field_actual', 'type' => 'textarea', 'label' => 'Actual Behavior', 'required' => true, 'rows' => 3],
                    ['id' => 'field_screenshot', 'type' => 'file_upload', 'label' => 'Screenshot', 'allowedExtensions' => 'jpg,png,gif', 'maxFileSize' => 5],
                ],
            ],
        ],
        [
            'id'          => 'donation-simple',
            'name'        => __('Simple Donation Form', 'yakura-gorilla-forms'),
            'description' => __('Accept donations with amount and donor info.', 'yakura-gorilla-forms'),
            'category'    => 'donation',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_a1b2c301', 'type' => 'name', 'label' => 'Your Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_a1b2c302', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_a1b2c303', 'type' => 'number', 'label' => 'Donation Amount ($)', 'required' => true, 'min' => 1],
                    [
                        'id'      => 'field_a1b2c304',
                        'type'    => 'radio',
                        'label'   => 'Frequency',
                        'options' => [
                            ['label' => 'One-time', 'value' => 'one-time'],
                            ['label' => 'Monthly', 'value' => 'monthly'],
                            ['label' => 'Annually', 'value' => 'annually'],
                        ],
                    ],
                    ['id' => 'field_a1b2c305', 'type' => 'textarea', 'label' => 'Message (optional)', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'donation-recurring',
            'name'        => __('Recurring Donation Pledge', 'yakura-gorilla-forms'),
            'description' => __('Monthly pledge form with suggested amounts.', 'yakura-gorilla-forms'),
            'category'    => 'donation',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_b2c3d401', 'type' => 'name', 'label' => 'Donor Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_b2c3d402', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    [
                        'id'       => 'field_b2c3d403',
                        'type'     => 'select',
                        'label'    => 'Monthly Pledge Amount',
                        'required' => true,
                        'options'  => [
                            ['label' => '$10', 'value' => '10'],
                            ['label' => '$25', 'value' => '25'],
                            ['label' => '$50', 'value' => '50'],
                            ['label' => '$100', 'value' => '100'],
                            ['label' => 'Other', 'value' => 'other'],
                        ],
                    ],
                    ['id' => 'field_b2c3d404', 'type' => 'phone', 'label' => 'Phone'],
                ],
            ],
        ],
        [
            'id'          => 'volunteer-signup',
            'name'        => __('Volunteer Signup', 'yakura-gorilla-forms'),
            'description' => __('Recruit volunteers with availability and skills.', 'yakura-gorilla-forms'),
            'category'    => 'volunteer',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_c3d4e501', 'type' => 'name', 'label' => 'Full Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_c3d4e502', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_c3d4e503', 'type' => 'phone', 'label' => 'Phone Number', 'required' => true],
                    [
                        'id'      => 'field_c3d4e504',
                        'type'    => 'checkbox',
                        'label'   => 'Available Days',
                        'options' => [
                            ['label' => 'Monday', 'value' => 'mon'],
                            ['label' => 'Tuesday', 'value' => 'tue'],
                            ['label' => 'Wednesday', 'value' => 'wed'],
                            ['label' => 'Thursday', 'value' => 'thu'],
                            ['label' => 'Friday', 'value' => 'fri'],
                            ['label' => 'Saturday', 'value' => 'sat'],
                            ['label' => 'Sunday', 'value' => 'sun'],
                        ],
                    ],
                    ['id' => 'field_c3d4e505', 'type' => 'textarea', 'label' => 'Skills & Interests', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'volunteer-event',
            'name'        => __('Event Volunteer Application', 'yakura-gorilla-forms'),
            'description' => __('Sign up volunteers for a specific event.', 'yakura-gorilla-forms'),
            'category'    => 'volunteer',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_d4e5f601', 'type' => 'name', 'label' => 'Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_d4e5f602', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    [
                        'id'       => 'field_d4e5f603',
                        'type'     => 'select',
                        'label'    => 'Role Preference',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Setup / Teardown', 'value' => 'setup'],
                            ['label' => 'Registration Desk', 'value' => 'registration'],
                            ['label' => 'Hospitality', 'value' => 'hospitality'],
                            ['label' => 'Any', 'value' => 'any'],
                        ],
                    ],
                    ['id' => 'field_d4e5f604', 'type' => 'toggle', 'label' => 'I have a valid driver\'s license'],
                ],
            ],
        ],
        [
            'id'          => 'course-registration',
            'name'        => __('Course Registration', 'yakura-gorilla-forms'),
            'description' => __('Student course enrollment form.', 'yakura-gorilla-forms'),
            'category'    => 'registration',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_e5f6a701', 'type' => 'name', 'label' => 'Student Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_e5f6a702', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    [
                        'id'       => 'field_e5f6a703',
                        'type'     => 'select',
                        'label'    => 'Course',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Introduction to Programming', 'value' => 'intro-prog'],
                            ['label' => 'Web Development', 'value' => 'web-dev'],
                            ['label' => 'Data Science', 'value' => 'data-sci'],
                            ['label' => 'Digital Marketing', 'value' => 'digi-mkt'],
                        ],
                    ],
                    [
                        'id'       => 'field_e5f6a704',
                        'type'     => 'select',
                        'label'    => 'Session',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Morning (9am - 12pm)', 'value' => 'morning'],
                            ['label' => 'Afternoon (1pm - 4pm)', 'value' => 'afternoon'],
                            ['label' => 'Evening (6pm - 9pm)', 'value' => 'evening'],
                        ],
                    ],
                    ['id' => 'field_e5f6a705', 'type' => 'textarea', 'label' => 'Special Requirements', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'membership-registration',
            'name'        => __('Membership Registration', 'yakura-gorilla-forms'),
            'description' => __('New member signup with tier selection.', 'yakura-gorilla-forms'),
            'category'    => 'registration',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_f6a7b801', 'type' => 'name', 'label' => 'Full Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_f6a7b802', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_f6a7b803', 'type' => 'phone', 'label' => 'Phone'],
                    [
                        'id'       => 'field_f6a7b804',
                        'type'     => 'radio',
                        'label'    => 'Membership Tier',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Basic — Free', 'value' => 'basic'],
                            ['label' => 'Standard — $49/yr', 'value' => 'standard'],
                            ['label' => 'Premium — $99/yr', 'value' => 'premium'],
                        ],
                    ],
                    ['id' => 'field_f6a7b805', 'type' => 'toggle', 'label' => 'I agree to the terms and conditions'],
                ],
            ],
        ],
        [
            'id'          => 'customer-feedback',
            'name'        => __('Customer Satisfaction Survey', 'yakura-gorilla-forms'),
            'description' => __('Measure customer satisfaction with rating scales.', 'yakura-gorilla-forms'),
            'category'    => 'feedback',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_a7b8c901', 'type' => 'text', 'label' => 'Name (optional)'],
                    [
                        'id'       => 'field_a7b8c902',
                        'type'     => 'radio',
                        'label'    => 'Overall Satisfaction',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Very Satisfied', 'value' => '5'],
                            ['label' => 'Satisfied', 'value' => '4'],
                            ['label' => 'Neutral', 'value' => '3'],
                            ['label' => 'Dissatisfied', 'value' => '2'],
                            ['label' => 'Very Dissatisfied', 'value' => '1'],
                        ],
                    ],
                    [
                        'id'       => 'field_a7b8c903',
                        'type'     => 'radio',
                        'label'    => 'Would you use our service again?',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Definitely', 'value' => 'definitely'],
                            ['label' => 'Probably', 'value' => 'probably'],
                            ['label' => 'Not sure', 'value' => 'not-sure'],
                            ['label' => 'Probably not', 'value' => 'probably-not'],
                        ],
                    ],
                    ['id' => 'field_a7b8c904', 'type' => 'textarea', 'label' => 'How can we improve?', 'rows' => 4],
                ],
            ],
        ],
        [
            'id'          => 'product-feedback',
            'name'        => __('Product Feedback', 'yakura-gorilla-forms'),
            'description' => __('Collect feedback about a specific product.', 'yakura-gorilla-forms'),
            'category'    => 'feedback',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_b8c9d001', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_b8c9d002', 'type' => 'text', 'label' => 'Product Name', 'required' => true],
                    [
                        'id'       => 'field_b8c9d003',
                        'type'     => 'radio',
                        'label'    => 'Quality Rating',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Excellent', 'value' => '5'],
                            ['label' => 'Good', 'value' => '4'],
                            ['label' => 'Average', 'value' => '3'],
                            ['label' => 'Below Average', 'value' => '2'],
                            ['label' => 'Poor', 'value' => '1'],
                        ],
                    ],
                    ['id' => 'field_b8c9d004', 'type' => 'textarea', 'label' => 'What did you like or dislike?', 'rows' => 4],
                ],
            ],
        ],
        [
            'id'          => 'room-booking',
            'name'        => __('Room Booking', 'yakura-gorilla-forms'),
            'description' => __('Reserve a meeting or conference room.', 'yakura-gorilla-forms'),
            'category'    => 'booking',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_c9d0e101', 'type' => 'name', 'label' => 'Contact Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_c9d0e102', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    [
                        'id'       => 'field_c9d0e103',
                        'type'     => 'select',
                        'label'    => 'Room',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Conference Room A (10 seats)', 'value' => 'room-a'],
                            ['label' => 'Conference Room B (20 seats)', 'value' => 'room-b'],
                            ['label' => 'Board Room (8 seats)', 'value' => 'board'],
                        ],
                    ],
                    ['id' => 'field_c9d0e104', 'type' => 'date', 'label' => 'Date', 'required' => true],
                    ['id' => 'field_c9d0e105', 'type' => 'time', 'label' => 'Start Time', 'required' => true],
                    ['id' => 'field_c9d0e106', 'type' => 'number', 'label' => 'Number of Attendees', 'required' => true, 'min' => 1, 'max' => 50],
                ],
            ],
        ],
        [
            'id'          => 'service-booking',
            'name'        => __('Service Appointment', 'yakura-gorilla-forms'),
            'description' => __('Book a service appointment with provider selection.', 'yakura-gorilla-forms'),
            'category'    => 'booking',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_d0e1f201', 'type' => 'name', 'label' => 'Client Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_d0e1f202', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_d0e1f203', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    [
                        'id'       => 'field_d0e1f204',
                        'type'     => 'select',
                        'label'    => 'Service Type',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Haircut', 'value' => 'haircut'],
                            ['label' => 'Coloring', 'value' => 'coloring'],
                            ['label' => 'Styling', 'value' => 'styling'],
                            ['label' => 'Treatment', 'value' => 'treatment'],
                        ],
                    ],
                    ['id' => 'field_d0e1f205', 'type' => 'date', 'label' => 'Preferred Date', 'required' => true],
                    ['id' => 'field_d0e1f206', 'type' => 'time', 'label' => 'Preferred Time', 'required' => true],
                ],
            ],
        ],
        [
            'id'          => 'scholarship-application',
            'name'        => __('Scholarship Application', 'yakura-gorilla-forms'),
            'description' => __('Collect scholarship applications from students.', 'yakura-gorilla-forms'),
            'category'    => 'application',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_e1f2a301', 'type' => 'name', 'label' => 'Applicant Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_e1f2a302', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_e1f2a303', 'type' => 'number', 'label' => 'GPA', 'required' => true, 'min' => 0, 'max' => 4],
                    ['id' => 'field_e1f2a304', 'type' => 'textarea', 'label' => 'Personal Statement', 'required' => true, 'rows' => 6],
                    ['id' => 'field_e1f2a305', 'type' => 'file_upload', 'label' => 'Transcript', 'required' => true, 'allowedExtensions' => 'pdf', 'maxFileSize' => 5],
                ],
            ],
        ],
        [
            'id'          => 'grant-application',
            'name'        => __('Grant Application', 'yakura-gorilla-forms'),
            'description' => __('Non-profit or research grant application form.', 'yakura-gorilla-forms'),
            'category'    => 'application',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_f2a3b401', 'type' => 'text', 'label' => 'Organization Name', 'required' => true],
                    ['id' => 'field_f2a3b402', 'type' => 'name', 'label' => 'Contact Person', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_f2a3b403', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_f2a3b404', 'type' => 'number', 'label' => 'Requested Amount ($)', 'required' => true, 'min' => 1],
                    ['id' => 'field_f2a3b405', 'type' => 'textarea', 'label' => 'Project Description', 'required' => true, 'rows' => 5],
                    ['id' => 'field_f2a3b406', 'type' => 'file_upload', 'label' => 'Budget Document', 'allowedExtensions' => 'pdf,xlsx,csv', 'maxFileSize' => 10],
                ],
            ],
        ],
        [
            'id'          => 'employee-onboarding',
            'name'        => __('Employee Onboarding', 'yakura-gorilla-forms'),
            'description' => __('Collect new hire information and documents.', 'yakura-gorilla-forms'),
            'category'    => 'hr',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_a3b4c501', 'type' => 'name', 'label' => 'Full Legal Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_a3b4c502', 'type' => 'email', 'label' => 'Personal Email', 'required' => true],
                    ['id' => 'field_a3b4c503', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    ['id' => 'field_a3b4c504', 'type' => 'date', 'label' => 'Start Date', 'required' => true],
                    ['id' => 'field_a3b4c505', 'type' => 'address', 'label' => 'Home Address', 'required' => true],
                    ['id' => 'field_a3b4c506', 'type' => 'file_upload', 'label' => 'ID Document', 'required' => true, 'allowedExtensions' => 'pdf,jpg,png', 'maxFileSize' => 5],
                ],
            ],
        ],
        [
            'id'          => 'leave-request',
            'name'        => __('Leave Request', 'yakura-gorilla-forms'),
            'description' => __('Employee time-off request form.', 'yakura-gorilla-forms'),
            'category'    => 'hr',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_b4c5d601', 'type' => 'text', 'label' => 'Employee Name', 'required' => true],
                    ['id' => 'field_b4c5d602', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    [
                        'id'       => 'field_b4c5d603',
                        'type'     => 'select',
                        'label'    => 'Leave Type',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Vacation', 'value' => 'vacation'],
                            ['label' => 'Sick Leave', 'value' => 'sick'],
                            ['label' => 'Personal', 'value' => 'personal'],
                            ['label' => 'Bereavement', 'value' => 'bereavement'],
                        ],
                    ],
                    ['id' => 'field_b4c5d604', 'type' => 'date', 'label' => 'Start Date', 'required' => true],
                    ['id' => 'field_b4c5d605', 'type' => 'date', 'label' => 'End Date', 'required' => true],
                    ['id' => 'field_b4c5d606', 'type' => 'textarea', 'label' => 'Reason', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'patient-intake',
            'name'        => __('Patient Intake Form', 'yakura-gorilla-forms'),
            'description' => __('New patient registration for medical offices.', 'yakura-gorilla-forms'),
            'category'    => 'medical',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_c5d6e701', 'type' => 'name', 'label' => 'Patient Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_c5d6e702', 'type' => 'date', 'label' => 'Date of Birth', 'required' => true],
                    ['id' => 'field_c5d6e703', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    ['id' => 'field_c5d6e704', 'type' => 'email', 'label' => 'Email'],
                    ['id' => 'field_c5d6e705', 'type' => 'textarea', 'label' => 'Current Medications', 'rows' => 3],
                    ['id' => 'field_c5d6e706', 'type' => 'textarea', 'label' => 'Allergies', 'rows' => 2],
                ],
            ],
        ],
        [
            'id'          => 'medical-consent',
            'name'        => __('Medical Consent Form', 'yakura-gorilla-forms'),
            'description' => __('Obtain patient consent for procedures.', 'yakura-gorilla-forms'),
            'category'    => 'medical',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_d6e7f801', 'type' => 'name', 'label' => 'Patient Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_d6e7f802', 'type' => 'date', 'label' => 'Date of Birth', 'required' => true],
                    ['id' => 'field_d6e7f803', 'type' => 'text', 'label' => 'Procedure Name', 'required' => true],
                    ['id' => 'field_d6e7f804', 'type' => 'toggle', 'label' => 'I understand the risks and consent to the procedure'],
                    ['id' => 'field_d6e7f805', 'type' => 'date', 'label' => 'Date Signed', 'required' => true],
                ],
            ],
        ],
        [
            'id'          => 'property-inquiry',
            'name'        => __('Property Inquiry', 'yakura-gorilla-forms'),
            'description' => __('Prospective buyer or renter inquiry form.', 'yakura-gorilla-forms'),
            'category'    => 'real-estate',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_e7f8a901', 'type' => 'name', 'label' => 'Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_e7f8a902', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_e7f8a903', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    ['id' => 'field_e7f8a904', 'type' => 'text', 'label' => 'Property Address / Listing ID', 'required' => true],
                    [
                        'id'       => 'field_e7f8a905',
                        'type'     => 'radio',
                        'label'    => 'I am interested in',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Buying', 'value' => 'buying'],
                            ['label' => 'Renting', 'value' => 'renting'],
                            ['label' => 'Information only', 'value' => 'info'],
                        ],
                    ],
                    ['id' => 'field_e7f8a906', 'type' => 'textarea', 'label' => 'Questions or Comments', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'maintenance-request',
            'name'        => __('Maintenance Request', 'yakura-gorilla-forms'),
            'description' => __('Tenant maintenance or repair request form.', 'yakura-gorilla-forms'),
            'category'    => 'real-estate',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_f8a9b001', 'type' => 'text', 'label' => 'Tenant Name', 'required' => true],
                    ['id' => 'field_f8a9b002', 'type' => 'text', 'label' => 'Unit / Apartment Number', 'required' => true],
                    ['id' => 'field_f8a9b003', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    [
                        'id'       => 'field_f8a9b004',
                        'type'     => 'select',
                        'label'    => 'Issue Category',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Plumbing', 'value' => 'plumbing'],
                            ['label' => 'Electrical', 'value' => 'electrical'],
                            ['label' => 'HVAC', 'value' => 'hvac'],
                            ['label' => 'Appliance', 'value' => 'appliance'],
                            ['label' => 'Other', 'value' => 'other'],
                        ],
                    ],
                    ['id' => 'field_f8a9b005', 'type' => 'textarea', 'label' => 'Description of Issue', 'required' => true, 'rows' => 4],
                    ['id' => 'field_f8a9b006', 'type' => 'file_upload', 'label' => 'Photo of Issue', 'allowedExtensions' => 'jpg,png', 'maxFileSize' => 5],
                ],
            ],
        ],
        [
            'id'          => 'it-support-ticket',
            'name'        => __('IT Support Ticket', 'yakura-gorilla-forms'),
            'description' => __('Internal IT help desk request form.', 'yakura-gorilla-forms'),
            'category'    => 'support',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_a9b0c101', 'type' => 'text', 'label' => 'Your Name', 'required' => true],
                    ['id' => 'field_a9b0c102', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_a9b0c103', 'type' => 'text', 'label' => 'Department'],
                    [
                        'id'       => 'field_a9b0c104',
                        'type'     => 'select',
                        'label'    => 'Category',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Hardware', 'value' => 'hardware'],
                            ['label' => 'Software', 'value' => 'software'],
                            ['label' => 'Network', 'value' => 'network'],
                            ['label' => 'Account / Access', 'value' => 'account'],
                        ],
                    ],
                    ['id' => 'field_a9b0c105', 'type' => 'textarea', 'label' => 'Describe the issue', 'required' => true, 'rows' => 5],
                ],
            ],
        ],
        [
            'id'          => 'nda-agreement',
            'name'        => __('NDA / Confidentiality Agreement', 'yakura-gorilla-forms'),
            'description' => __('Non-disclosure agreement signature form.', 'yakura-gorilla-forms'),
            'category'    => 'legal',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_b0c1d201', 'type' => 'name', 'label' => 'Full Legal Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_b0c1d202', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_b0c1d203', 'type' => 'text', 'label' => 'Company / Organization', 'required' => true],
                    ['id' => 'field_b0c1d204', 'type' => 'toggle', 'label' => 'I have read and agree to the NDA terms'],
                    ['id' => 'field_b0c1d205', 'type' => 'date', 'label' => 'Date Signed', 'required' => true],
                ],
            ],
        ],
        [
            'id'          => 'liability-waiver',
            'name'        => __('Liability Waiver', 'yakura-gorilla-forms'),
            'description' => __('Participant liability waiver and release form.', 'yakura-gorilla-forms'),
            'category'    => 'legal',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_c1d2e301', 'type' => 'name', 'label' => 'Participant Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_c1d2e302', 'type' => 'date', 'label' => 'Date of Birth', 'required' => true],
                    ['id' => 'field_c1d2e303', 'type' => 'phone', 'label' => 'Emergency Contact Phone', 'required' => true],
                    ['id' => 'field_c1d2e304', 'type' => 'toggle', 'label' => 'I voluntarily assume all risks and waive liability'],
                    ['id' => 'field_c1d2e305', 'type' => 'date', 'label' => 'Date Signed', 'required' => true],
                ],
            ],
        ],
        [
            'id'          => 'conference-registration',
            'name'        => __('Conference Registration', 'yakura-gorilla-forms'),
            'description' => __('Multi-day conference attendee sign-up.', 'yakura-gorilla-forms'),
            'category'    => 'events',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_d2e3f401', 'type' => 'name', 'label' => 'Attendee Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_d2e3f402', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_d2e3f403', 'type' => 'text', 'label' => 'Organization'],
                    [
                        'id'       => 'field_d2e3f404',
                        'type'     => 'select',
                        'label'    => 'Pass Type',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Full Conference', 'value' => 'full'],
                            ['label' => 'Single Day', 'value' => 'single'],
                            ['label' => 'Virtual Only', 'value' => 'virtual'],
                        ],
                    ],
                    [
                        'id'      => 'field_d2e3f405',
                        'type'    => 'checkbox',
                        'label'   => 'Workshops',
                        'options' => [
                            ['label' => 'Leadership', 'value' => 'leadership'],
                            ['label' => 'Innovation', 'value' => 'innovation'],
                            ['label' => 'Networking', 'value' => 'networking'],
                        ],
                    ],
                ],
            ],
        ],
        [
            'id'          => 'workshop-rsvp',
            'name'        => __('Workshop RSVP', 'yakura-gorilla-forms'),
            'description' => __('RSVP form for workshops and seminars.', 'yakura-gorilla-forms'),
            'category'    => 'events',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_e3f4a501', 'type' => 'name', 'label' => 'Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_e3f4a502', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    [
                        'id'       => 'field_e3f4a503',
                        'type'     => 'radio',
                        'label'    => 'Will you attend?',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Yes', 'value' => 'yes'],
                            ['label' => 'No', 'value' => 'no'],
                            ['label' => 'Maybe', 'value' => 'maybe'],
                        ],
                    ],
                    ['id' => 'field_e3f4a504', 'type' => 'number', 'label' => 'Number of Guests', 'min' => 0, 'max' => 5],
                ],
            ],
        ],
        [
            'id'          => 'rental-application',
            'name'        => __('Rental Application', 'yakura-gorilla-forms'),
            'description' => __('Tenant rental application with references.', 'yakura-gorilla-forms'),
            'category'    => 'real-estate',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    ['id' => 'field_f4a5b601', 'type' => 'name', 'label' => 'Applicant Name', 'required' => true, 'parts' => ['first', 'last']],
                    ['id' => 'field_f4a5b602', 'type' => 'email', 'label' => 'Email', 'required' => true],
                    ['id' => 'field_f4a5b603', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
                    ['id' => 'field_f4a5b604', 'type' => 'text', 'label' => 'Current Employer', 'required' => true],
                    ['id' => 'field_f4a5b605', 'type' => 'number', 'label' => 'Monthly Income ($)', 'required' => true, 'min' => 0],
                    ['id' => 'field_f4a5b606', 'type' => 'textarea', 'label' => 'Previous Landlord Reference', 'rows' => 3],
                ],
            ],
        ],
        [
            'id'          => 'employee-satisfaction',
            'name'        => __('Employee Satisfaction Survey', 'yakura-gorilla-forms'),
            'description' => __('Anonymous employee engagement and satisfaction survey.', 'yakura-gorilla-forms'),
            'category'    => 'hr',
            'schema'      => [
                'version' => 1,
                'fields'  => [
                    [
                        'id'       => 'field_a5b6c701',
                        'type'     => 'select',
                        'label'    => 'Department',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Engineering', 'value' => 'engineering'],
                            ['label' => 'Marketing', 'value' => 'marketing'],
                            ['label' => 'Sales', 'value' => 'sales'],
                            ['label' => 'Operations', 'value' => 'operations'],
                            ['label' => 'Other', 'value' => 'other'],
                        ],
                    ],
                    [
                        'id'       => 'field_a5b6c702',
                        'type'     => 'radio',
                        'label'    => 'Overall Job Satisfaction',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Very Satisfied', 'value' => '5'],
                            ['label' => 'Satisfied', 'value' => '4'],
                            ['label' => 'Neutral', 'value' => '3'],
                            ['label' => 'Dissatisfied', 'value' => '2'],
                            ['label' => 'Very Dissatisfied', 'value' => '1'],
                        ],
                    ],
                    [
                        'id'       => 'field_a5b6c703',
                        'type'     => 'radio',
                        'label'    => 'Work-Life Balance',
                        'required' => true,
                        'options'  => [
                            ['label' => 'Excellent', 'value' => '5'],
                            ['label' => 'Good', 'value' => '4'],
                            ['label' => 'Fair', 'value' => '3'],
                            ['label' => 'Poor', 'value' => '2'],
                        ],
                    ],
                    ['id' => 'field_a5b6c704', 'type' => 'textarea', 'label' => 'Suggestions for Improvement', 'rows' => 4],
                ],
            ],
        ],
    ];

    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    return apply_filters('gorilla_forms/templates', $templates);
}
