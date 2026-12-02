<?php

/** সেটিংস ও ওয়েবসাইট (বিল্ডার) অ্যাডমিন স্ক্রিনের লেখা। */
return [
    // Shared
    'settings_saved' => 'সেটিংস সংরক্ষিত হয়েছে।',
    'draft' => 'খসড়া',
    'all_statuses' => 'সব অবস্থা',
    'all_types' => 'সব ধরন',
    'all_menus' => 'সব মেনু',
    'title' => 'শিরোনাম',
    'subtitle' => 'উপশিরোনাম',
    'username' => 'ইউজারনেম',
    'password' => 'পাসওয়ার্ড',
    'secret' => 'সিক্রেট',
    'saved' => 'সংরক্ষিত',
    'missing' => 'নেই',
    'from' => 'শুরু',
    'to' => 'শেষ',
    'yes' => 'হ্যাঁ',
    'no' => 'না',
    'days' => 'দিন',
    'code' => 'কোড',
    'symbol' => 'চিহ্ন',

    // General
    'school_identity' => 'স্কুল',
    'school_identity_hint' => 'রশিদ, মার্কশিট ও সনদে ছাপা হয় এবং সাইডবারে দেখা যায়।',
    'currency_hint' => 'যেখানেই টাকার অঙ্ক ছাপা হয় সেখানে ব্যবহৃত হবে।',
    'currency_code' => 'মুদ্রার কোড',
    'currency_code_hint' => 'তিন অক্ষরের, যেমন BDT, USD।',
    'currency_code_format' => 'মুদ্রার কোড ঠিক তিনটি অক্ষরের হতে হবে, যেমন BDT।',
    'phone_format' => 'সঠিক ফোন নম্বর দিন (শুধু অঙ্ক, স্পেস, + - ( ) চলবে)।',

    // Localization
    'weekend_hint' => 'প্রতি সপ্তাহে যে দিনগুলোতে স্কুল বন্ধ থাকে সেগুলো টিক দিন।',
    'weekend_range' => 'সপ্তাহে এক থেকে ছয়টি দিন সাপ্তাহিক ছুটি বেছে নিন।',

    // Email / SMS
    'smtp_server' => 'SMTP সার্ভার',
    'smtp_hint' => 'সার্ভারের নিজস্ব মেইল সেটিং রাখতে হোস্ট ফাঁকা রাখুন।',
    'smtp_host' => 'SMTP হোস্ট',
    'port' => 'পোর্ট',
    'encryption' => 'এনক্রিপশন',
    'none' => 'নেই',
    'sender' => 'প্রেরক',
    'from_address' => 'প্রেরকের ঠিকানা',
    'from_name' => 'প্রেরকের নাম',
    'provider' => 'প্রদানকারী',
    'sender_id' => 'সেন্ডার আইডি',
    'api_key' => 'API কী',
    'secret_saved' => 'একটি মান সংরক্ষিত আছে। রাখতে চাইলে ফাঁকা রাখুন।',
    'clear_password' => 'সংরক্ষিত পাসওয়ার্ড মুছে ফেলুন',
    'clear_api_key' => 'সংরক্ষিত API কী মুছে ফেলুন',
    'host_format' => 'শুধু হোস্টের নাম বা IP ঠিকানা দিন, যেমন smtp.example.com।',
    'port_range' => 'পোর্ট ১ থেকে ৬৫৫৩৫-এর মধ্যে একটি সংখ্যা হতে হবে।',

    // Appearance
    'primary_colour' => 'প্রধান রঙ',
    'theme' => 'থিম',
    'theme_light' => 'হালকা',
    'theme_dark' => 'গাঢ়',
    'hex_colour' => '#4f46e5 এর মতো একটি রঙ দিন।',

    // Holidays
    'holiday_saved' => 'ছুটি সংরক্ষিত হয়েছে।',
    'holiday_max_hint' => 'সর্বোচ্চ :max দিন।',
    'holiday_too_long' => 'একটি ছুটি সর্বোচ্চ :max দিনের হতে পারে।',
    'holiday_overlaps' => 'এই তারিখগুলো ":title" ছুটির (:from – :to) সাথে মিলে যায়।',

    // Payment methods
    'method_saved' => 'পেমেন্ট পদ্ধতি সংরক্ষিত হয়েছে।',
    'method_name_taken' => 'এই নামে একটি পেমেন্ট পদ্ধতি আগে থেকেই আছে (ট্র্যাশ ট্যাবও দেখুন)।',
    'method_active_hint' => 'নিষ্ক্রিয় পদ্ধতি পেমেন্টের সময় দেখানো হয় না।',
    'offline' => 'অফলাইন',
    'credentials' => 'গেটওয়ে তথ্য',
    'credentials_hint' => 'চালু করার আগে আপনার আসল গেটওয়ে তথ্য দিন। সংরক্ষিত সিক্রেট আর দেখানো হয় না; রাখতে চাইলে ফাঁকা রাখুন।',
    'manual_no_config' => 'কোনো সেটআপ লাগবে না: কর্মী বা অভিভাবক নিজে লেনদেনের রেফারেন্স লিখবেন।',
    'publishable_key' => 'পাবলিশেবল কী',
    'app_key' => 'অ্যাপ কী',
    'app_secret' => 'অ্যাপ সিক্রেট',
    'merchant_id' => 'মার্চেন্ট আইডি',
    'merchant_private_key' => 'মার্চেন্ট প্রাইভেট কী',
    'pg_public_key' => 'PG পাবলিক কী',
    'stripe_currency_hint' => 'অধিকাংশ অ্যাকাউন্টে Stripe BDT সমর্থন করে না। আপনার Stripe অ্যাকাউন্ট যে মুদ্রায় নিষ্পত্তি করে সেটি দিন।',
    'gateway_key_required' => ':gateway চালু করতে এটি আবশ্যক। এটি পূরণ করুন, অথবা সক্রিয় টিক তুলে দিন।',

    // Sidebar manager
    'sidebar_hint' => 'কোনো সাব-মেনু অন্য সেকশনে টেনে নিলে সেটি সাথে সাথে সংরক্ষিত হয়, অথবা তীর বোতামে ক্রম বদলান। একই সেকশনের ক্রম বদলে নিজস্ব Save বোতাম চাপতে হবে।',
    'add_custom_section' => 'নিজস্ব সেকশন যোগ করুন',
    'icon' => 'আইকন',
    'delete_section_confirm' => 'এই সেকশনটি মুছবেন? এর আইটেমগুলো নিজ নিজ ডিফল্ট সেকশনে ফিরে যাবে।',

    // Website: pages
    'page_created' => 'পেজ তৈরি হয়েছে। এবার কনটেন্ট ব্লক যোগ করুন।',
    'page_updated' => 'পেজ হালনাগাদ হয়েছে।',
    'home_set' => 'হোম পেজ ঠিক করা হয়েছে।',
    'meta_description' => 'মেটা বিবরণ',
    'slug_keep_hint' => 'বর্তমান স্লাগ রাখতে ফাঁকা রাখুন।',
    'slug_auto_hint' => 'শিরোনাম থেকে তৈরি করতে ফাঁকা রাখুন।',
    'published_hint' => 'অপ্রকাশিত পেজ ওয়েবসাইটে দেখানো হয় না।',
    'remove_section_confirm' => 'এই পেজ থেকে :name সেকশনটি সরাবেন?',

    // Website: menus
    'menus_hint' => 'ওয়েবসাইটের হেডার ও ফুটারের লিংকগুলো।',
    'menu' => 'মেনু',
    'new_tab' => 'নতুন ট্যাব',
    'not_shown' => 'সাইটে দেখানো হয় না',
    'where_to' => 'কোথায় লিংক হবে',
    'page_or_url' => 'একটি পেজ বাছুন অথবা URL দিন (ওয়েব ঠিকানা, mailto:, tel:, /path বা #anchor), দুটোই নয়।',
    'use_url' => 'নিচে URL দিন',
    'parent' => 'প্যারেন্ট',
    'top_level' => 'সর্বোচ্চ স্তর',
    'parent_hint' => 'ড্রপডাউন এন্ট্রি বানাতে একটি সর্বোচ্চ স্তরের আইটেম বাছুন।',
    'has_sub_items' => 'এই আইটেমের সাব-আইটেম আছে, তাই এটি সর্বোচ্চ স্তরেই থাকবে।',
    'item_added' => 'মেনু আইটেম যোগ হয়েছে।',
    'item_updated' => 'মেনু আইটেম হালনাগাদ হয়েছে।',
    'menu_page_or_url' => 'হয় একটি পেজ, নয়তো একটি URL বাছুন, দুটোই নয়।',
    'restore_parent_first' => 'আগে প্যারেন্ট আইটেমটি ফিরিয়ে আনুন।',

    // Website: sliders, testimonials
    'slider_created' => 'স্লাইডার তৈরি হয়েছে।',
    'slider_updated' => 'স্লাইডার হালনাগাদ হয়েছে।',
    'testimonial_created' => 'প্রশংসাপত্র তৈরি হয়েছে।',
    'testimonial_updated' => 'প্রশংসাপত্র হালনাগাদ হয়েছে।',
    'link_url' => 'লিংকের URL',
    'link_label' => 'লিংকের লেখা',
    'image_hint' => 'PNG, JPG, GIF বা WebP, সর্বোচ্চ ৪ MB।',
    'remove_image' => 'বর্তমান ছবিটি সরান',
    'remove_photo' => 'বর্তমান ছবিটি সরান',
    'slider_active_hint' => 'নিষ্ক্রিয় স্লাইড ওয়েবসাইটে দেখানো হয় না।',
    'designation' => 'পদবি',
    'organization' => 'প্রতিষ্ঠান',
    'photo' => 'ছবি',
    'quote' => 'উক্তি',
    'quote_hint' => 'সর্বোচ্চ ২০০০ অক্ষর।',

    // Website: messages
    'contact_message' => 'যোগাযোগের বার্তা',
    'subscription' => 'নিউজলেটার সাবস্ক্রিপশন',
    'message' => 'বার্তা',

    // Website: site settings
    'tagline' => 'ট্যাগলাইন',
    'favicon' => 'ফেভিকন',
    'favicon_hint' => 'ব্রাউজার ট্যাবের ছোট আইকন। PNG বা ICO, সর্বোচ্চ ৫১২ KB।',
    'remove_logo' => 'বর্তমান লোগো সরান',
    'remove_favicon' => 'বর্তমান ফেভিকন সরান',
    'footer_text' => 'ফুটারের লেখা',
    'footer_text_hint' => 'সর্বোচ্চ ২৫৫ অক্ষর।',
    'colours' => 'রঙ',
    'contact' => 'যোগাযোগ',
];
