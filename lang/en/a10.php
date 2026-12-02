<?php

/** Strings of the Settings and Builder (website) admin screens. */
return [
    // Shared
    'settings_saved' => 'Settings saved.',
    'draft' => 'Draft',
    'all_statuses' => 'All statuses',
    'all_types' => 'All types',
    'all_menus' => 'All menus',
    'title' => 'Title',
    'subtitle' => 'Subtitle',
    'username' => 'Username',
    'password' => 'Password',
    'secret' => 'Secret',
    'saved' => 'saved',
    'missing' => 'missing',
    'from' => 'From',
    'to' => 'To',
    'yes' => 'Yes',
    'no' => 'No',
    'days' => 'Days',
    'code' => 'Code',
    'symbol' => 'Symbol',

    // General
    'school_identity' => 'School',
    'school_identity_hint' => 'Printed on receipts, marksheets and certificates, and shown in the sidebar.',
    'currency_hint' => 'Used wherever an amount is printed.',
    'currency_code' => 'Currency code',
    'currency_code_hint' => 'Three letters, e.g. BDT, USD.',
    'currency_code_format' => 'The currency code must be exactly three letters, e.g. BDT.',
    'phone_format' => 'Enter a valid phone number (digits, spaces, + - ( ) only).',

    // Localization
    'weekend_hint' => 'Tick the days the school is closed every week.',
    'weekend_range' => 'Pick between one and six weekly days off.',

    // Email / SMS
    'smtp_server' => 'SMTP server',
    'smtp_hint' => 'Leave the host empty to keep the server\'s own mail setup.',
    'smtp_host' => 'SMTP host',
    'port' => 'Port',
    'encryption' => 'Encryption',
    'none' => 'None',
    'sender' => 'Sender',
    'from_address' => 'From address',
    'from_name' => 'From name',
    'provider' => 'Provider',
    'sender_id' => 'Sender ID',
    'api_key' => 'API key',
    'secret_saved' => 'A value is saved. Leave blank to keep it.',
    'clear_password' => 'Remove the saved password',
    'clear_api_key' => 'Remove the saved API key',
    'host_format' => 'Enter a host name or IP address only, e.g. smtp.example.com.',
    'port_range' => 'The port must be a number between 1 and 65535.',

    // Appearance
    'primary_colour' => 'Primary colour',
    'theme' => 'Theme',
    'theme_light' => 'Light',
    'theme_dark' => 'Dark',
    'hex_colour' => 'Enter a colour like #4f46e5.',

    // Holidays
    'holiday_saved' => 'Holiday saved.',
    'holiday_max_hint' => 'Up to :max days.',
    'holiday_too_long' => 'A holiday can run for at most :max days.',
    'holiday_overlaps' => 'These dates overlap the holiday ":title" (:from – :to).',

    // Payment methods
    'method_saved' => 'Payment method saved.',
    'method_name_taken' => 'A payment method with this name already exists (check the Trash tab too).',
    'method_active_hint' => 'Inactive methods are not offered when paying.',
    'offline' => 'Offline',
    'credentials' => 'Gateway credentials',
    'credentials_hint' => 'Enter your real gateway credentials before going live. Saved secrets are never shown again; leave a secret blank to keep it.',
    'manual_no_config' => 'No setup needed: staff or guardians record the transaction reference by hand.',
    'publishable_key' => 'Publishable key',
    'app_key' => 'App key',
    'app_secret' => 'App secret',
    'merchant_id' => 'Merchant ID',
    'merchant_private_key' => 'Merchant private key',
    'pg_public_key' => 'PG public key',
    'stripe_currency_hint' => 'Stripe does not support BDT on most accounts. Use the currency your Stripe account settles in.',
    'gateway_key_required' => 'Required to switch on :gateway. Fill it in, or untick Active.',

    // Sidebar manager
    'sidebar_hint' => 'Drag a sub-menu into a different section to move it there (this saves immediately), or use the arrows to reorder. Reordering within a section needs its own Save button.',
    'add_custom_section' => 'Add custom section',
    'icon' => 'Icon',
    'delete_section_confirm' => 'Delete this section? Any items in it will move back to their default section.',

    // Website: pages
    'page_created' => 'Page created. Add content blocks.',
    'page_updated' => 'Page updated.',
    'home_set' => 'Home page set.',
    'meta_description' => 'Meta description',
    'slug_keep_hint' => 'Leave blank to keep the current slug.',
    'slug_auto_hint' => 'Leave blank to build it from the title.',
    'published_hint' => 'Unpublished pages are not shown on the website.',
    'remove_section_confirm' => 'Remove the :name section from this page?',

    // Website: menus
    'menus_hint' => 'The links in the website\'s header and footer.',
    'menu' => 'Menu',
    'new_tab' => 'New tab',
    'not_shown' => 'not shown on the site',
    'where_to' => 'Where it links to',
    'page_or_url' => 'Pick a page OR enter a URL (a web address, mailto:, tel:, a /path or a #anchor), not both.',
    'use_url' => 'enter a URL below',
    'parent' => 'Parent',
    'top_level' => 'top level',
    'parent_hint' => 'Choose a top-level item to make this a dropdown entry.',
    'has_sub_items' => 'This item has sub-items, so it stays at the top level.',
    'item_added' => 'Menu item added.',
    'item_updated' => 'Menu item updated.',
    'menu_page_or_url' => 'Choose either a page or a URL, not both.',
    'restore_parent_first' => 'Restore the parent item first.',

    // Website: sliders, testimonials
    'slider_created' => 'Slider created.',
    'slider_updated' => 'Slider updated.',
    'testimonial_created' => 'Testimonial created.',
    'testimonial_updated' => 'Testimonial updated.',
    'link_url' => 'Link URL',
    'link_label' => 'Link label',
    'image_hint' => 'PNG, JPG, GIF or WebP, up to 4 MB.',
    'remove_image' => 'Remove the current image',
    'remove_photo' => 'Remove the current photo',
    'slider_active_hint' => 'Inactive slides are not shown on the website.',
    'designation' => 'Designation',
    'organization' => 'Organization',
    'photo' => 'Photo',
    'quote' => 'Quote',
    'quote_hint' => 'Up to 2000 characters.',

    // Website: messages
    'contact_message' => 'Contact message',
    'subscription' => 'Newsletter subscription',
    'message' => 'Message',

    // Website: site settings
    'tagline' => 'Tagline',
    'favicon' => 'Favicon',
    'favicon_hint' => 'The small icon in the browser tab. PNG or ICO, up to 512 KB.',
    'remove_logo' => 'Remove the current logo',
    'remove_favicon' => 'Remove the current favicon',
    'footer_text' => 'Footer text',
    'footer_text_hint' => 'Up to 255 characters.',
    'colours' => 'Colours',
    'contact' => 'Contact',
];
