<?php

/** نصوص شاشات الإعدادات والموقع الإلكتروني (المنشئ). */
return [
    // Shared
    'settings_saved' => 'تم حفظ الإعدادات.',
    'draft' => 'مسودة',
    'all_statuses' => 'كل الحالات',
    'all_types' => 'كل الأنواع',
    'all_menus' => 'كل القوائم',
    'title' => 'العنوان',
    'subtitle' => 'العنوان الفرعي',
    'username' => 'اسم المستخدم',
    'password' => 'كلمة المرور',
    'secret' => 'السر',
    'saved' => 'محفوظ',
    'missing' => 'ناقص',
    'from' => 'من',
    'to' => 'إلى',
    'yes' => 'نعم',
    'no' => 'لا',
    'days' => 'الأيام',
    'code' => 'الرمز',
    'symbol' => 'العلامة',

    // General
    'school_identity' => 'المدرسة',
    'school_identity_hint' => 'يُطبع على الإيصالات وكشوف الدرجات والشهادات ويظهر في الشريط الجانبي.',
    'currency_hint' => 'يُستخدم أينما طُبع مبلغ مالي.',
    'currency_code' => 'رمز العملة',
    'currency_code_hint' => 'ثلاثة أحرف، مثل BDT وUSD.',
    'currency_code_format' => 'يجب أن يتكوّن رمز العملة من ثلاثة أحرف بالضبط، مثل BDT.',
    'phone_format' => 'أدخل رقم هاتف صحيحًا (أرقام ومسافات و + - ( ) فقط).',

    // Localization
    'weekend_hint' => 'حدّد الأيام التي تُغلق فيها المدرسة كل أسبوع.',
    'weekend_range' => 'اختر من يوم واحد إلى ستة أيام عطلة أسبوعية.',

    // Email / SMS
    'smtp_server' => 'خادم SMTP',
    'smtp_hint' => 'اترك المضيف فارغًا للإبقاء على إعداد البريد الخاص بالخادم.',
    'smtp_host' => 'مضيف SMTP',
    'port' => 'المنفذ',
    'encryption' => 'التشفير',
    'none' => 'بدون',
    'sender' => 'المُرسِل',
    'from_address' => 'عنوان المُرسِل',
    'from_name' => 'اسم المُرسِل',
    'provider' => 'المزوّد',
    'sender_id' => 'معرّف المُرسِل',
    'api_key' => 'مفتاح API',
    'secret_saved' => 'توجد قيمة محفوظة. اتركه فارغًا للإبقاء عليها.',
    'clear_password' => 'إزالة كلمة المرور المحفوظة',
    'clear_api_key' => 'إزالة مفتاح API المحفوظ',
    'host_format' => 'أدخل اسم المضيف أو عنوان IP فقط، مثل smtp.example.com.',
    'port_range' => 'يجب أن يكون المنفذ رقمًا بين 1 و65535.',

    // Appearance
    'primary_colour' => 'اللون الأساسي',
    'theme' => 'المظهر',
    'theme_light' => 'فاتح',
    'theme_dark' => 'داكن',
    'hex_colour' => 'أدخل لونًا مثل #4f46e5.',

    // Holidays
    'holiday_saved' => 'تم حفظ العطلة.',
    'holiday_max_hint' => 'حتى :max يومًا.',
    'holiday_too_long' => 'لا تزيد مدة العطلة عن :max يومًا.',
    'holiday_overlaps' => 'هذه التواريخ تتداخل مع عطلة ":title" (:from – :to).',

    // Payment methods
    'method_saved' => 'تم حفظ طريقة الدفع.',
    'method_name_taken' => 'توجد طريقة دفع بهذا الاسم بالفعل (راجع تبويب سلة المحذوفات أيضًا).',
    'method_active_hint' => 'لا تُعرض الطرق غير النشطة عند الدفع.',
    'offline' => 'غير متصل',
    'credentials' => 'بيانات البوابة',
    'credentials_hint' => 'أدخل بيانات البوابة الحقيقية قبل التشغيل. لا تُعرض الأسرار المحفوظة مرة أخرى؛ اترك السر فارغًا للإبقاء عليه.',
    'manual_no_config' => 'لا حاجة لأي إعداد: يسجّل الموظفون أو أولياء الأمور مرجع العملية يدويًا.',
    'publishable_key' => 'المفتاح العام',
    'app_key' => 'مفتاح التطبيق',
    'app_secret' => 'سر التطبيق',
    'merchant_id' => 'معرّف التاجر',
    'merchant_private_key' => 'المفتاح الخاص للتاجر',
    'pg_public_key' => 'المفتاح العام للبوابة',
    'stripe_currency_hint' => 'لا تدعم Stripe عملة BDT في معظم الحسابات. استخدم العملة التي يسوّي بها حساب Stripe.',
    'gateway_key_required' => 'مطلوب لتفعيل :gateway. املأه أو ألغِ تحديد «نشط».',

    // Sidebar manager
    'sidebar_hint' => 'اسحب قائمة فرعية إلى قسم آخر لنقلها (يُحفظ فورًا)، أو استخدم الأسهم لإعادة الترتيب. إعادة الترتيب داخل القسم تحتاج زر الحفظ الخاص بها.',
    'add_custom_section' => 'إضافة قسم مخصص',
    'icon' => 'الأيقونة',
    'delete_section_confirm' => 'حذف هذا القسم؟ ستعود عناصره إلى أقسامها الافتراضية.',

    // Website: pages
    'page_created' => 'تم إنشاء الصفحة. أضف كتل المحتوى.',
    'page_updated' => 'تم تحديث الصفحة.',
    'home_set' => 'تم تعيين الصفحة الرئيسية.',
    'meta_description' => 'الوصف التعريفي',
    'slug_keep_hint' => 'اتركه فارغًا للإبقاء على الرابط الحالي.',
    'slug_auto_hint' => 'اتركه فارغًا لإنشائه من العنوان.',
    'published_hint' => 'لا تظهر الصفحات غير المنشورة في الموقع.',
    'remove_section_confirm' => 'إزالة قسم :name من هذه الصفحة؟',

    // Website: menus
    'menus_hint' => 'روابط ترويسة الموقع وتذييله.',
    'menu' => 'القائمة',
    'new_tab' => 'تبويب جديد',
    'not_shown' => 'لا يظهر في الموقع',
    'where_to' => 'وجهة الرابط',
    'page_or_url' => 'اختر صفحة أو أدخل رابطًا (عنوان ويب أو mailto: أو tel: أو /مسار أو #مرساة)، وليس كليهما.',
    'use_url' => 'أدخل رابطًا أدناه',
    'parent' => 'العنصر الأب',
    'top_level' => 'المستوى الأعلى',
    'parent_hint' => 'اختر عنصرًا من المستوى الأعلى لجعل هذا العنصر قائمة منسدلة.',
    'has_sub_items' => 'لهذا العنصر عناصر فرعية، لذلك يبقى في المستوى الأعلى.',
    'item_added' => 'تمت إضافة عنصر القائمة.',
    'item_updated' => 'تم تحديث عنصر القائمة.',
    'menu_page_or_url' => 'اختر صفحة أو رابطًا، وليس كليهما.',
    'restore_parent_first' => 'استعد العنصر الأب أولًا.',

    // Website: sliders, testimonials
    'slider_created' => 'تم إنشاء الشريحة.',
    'slider_updated' => 'تم تحديث الشريحة.',
    'testimonial_created' => 'تم إنشاء الشهادة.',
    'testimonial_updated' => 'تم تحديث الشهادة.',
    'link_url' => 'رابط الوجهة',
    'link_label' => 'نص الرابط',
    'image_hint' => 'PNG أو JPG أو GIF أو WebP، حتى 4 ميغابايت.',
    'remove_image' => 'إزالة الصورة الحالية',
    'remove_photo' => 'إزالة الصورة الحالية',
    'slider_active_hint' => 'لا تظهر الشرائح غير النشطة في الموقع.',
    'designation' => 'المسمّى الوظيفي',
    'organization' => 'الجهة',
    'photo' => 'الصورة',
    'quote' => 'الاقتباس',
    'quote_hint' => 'حتى 2000 حرف.',

    // Website: messages
    'contact_message' => 'رسالة تواصل',
    'subscription' => 'اشتراك في النشرة',
    'message' => 'الرسالة',

    // Website: site settings
    'tagline' => 'الشعار اللفظي',
    'favicon' => 'أيقونة الموقع',
    'favicon_hint' => 'الأيقونة الصغيرة في تبويب المتصفح. PNG أو ICO، حتى 512 كيلوبايت.',
    'remove_logo' => 'إزالة الشعار الحالي',
    'remove_favicon' => 'إزالة الأيقونة الحالية',
    'footer_text' => 'نص التذييل',
    'footer_text_hint' => 'حتى 255 حرفًا.',
    'colours' => 'الألوان',
    'contact' => 'التواصل',
];
