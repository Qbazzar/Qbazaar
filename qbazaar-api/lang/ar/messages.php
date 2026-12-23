<?php

declare(strict_types=1);

return [
    'auth' => [
        'reset_link_sent' => 'إذا كان البريد الإلكتروني مسجلًا لدينا، فقد تم إرسال رابط إعادة تعيين كلمة المرور إليه.',
        'password_reset_success' => 'تم إعادة تعيين كلمة المرور بنجاح.',
        'email_verification_sent' => 'تم إرسال رابط التحقق إلى بريدك الإلكتروني.',
        'email_already_verified' => 'بريدك الإلكتروني مُتحقق منه بالفعل.',
        'email_verified' => 'تم التحقق من بريدك الإلكتروني بنجاح.',
    ],

    'account_change' => [
        'reauth' => [
            'subject' => 'رمز التأكيد من كيو بازار',
            'line_code' => 'استخدم هذا الرمز لتأكيد التغيير على حسابك: :code',
            'line_expires' => 'تنتهي صلاحية الرمز خلال :minutes دقيقة.',
            'line_ignore' => 'إذا لم تطلب ذلك، فقد يكون أحدهم يستخدم حسابك. سجّل الخروج من الأجهزة الأخرى وتواصل مع الدعم.',
        ],
        'confirm_email' => [
            'subject' => 'أكّد بريدك الإلكتروني الجديد',
            'line_intro' => 'افتح الرابط أدناه لاستخدام هذا البريد في حسابك على كيو بازار.',
            'action' => 'تأكيد البريد',
            'line_expires' => 'تنتهي صلاحية الرابط خلال :minutes دقيقة ويعمل مرة واحدة.',
            'line_ignore' => 'إذا لم تطلب ذلك، تجاهل هذه الرسالة ولن يتغير شيء.',
        ],
        'email_changed' => [
            'subject' => 'تم تغيير بريدك الإلكتروني على كيو بازار',
            'line_intro' => 'تم تغيير البريد الإلكتروني لحسابك على كيو بازار إلى :email.',
            'line_not_you' => 'إذا لم تقم بهذا التغيير، تواصل مع فريق الدعم فوراً.',
        ],
        'staff_email_changed' => [
            'subject' => 'تم تغيير بريدك الإلكتروني لحساب الإدارة على كيو بازار',
            'line_intro' => 'تم تغيير البريد الإلكتروني لحسابك في فريق كيو بازار بتاريخ :when (بتوقيت قطر).',
            'line_not_you' => 'إذا لم تكن أنت من أجرى التغيير، تواصل مع المسؤول فوراً.',
        ],
    ],

    'data_export' => [
        'queued' => 'تم استلام طلب تصدير بياناتك. سيصلك رابط التنزيل عبر البريد الإلكتروني قريبًا.',
        'mail' => [
            'subject' => 'تصدير بيانات كيو بازار الخاصة بك جاهز',
            'greeting' => 'مرحبًا،',
            'line_intro' => 'أصبح ملف تصدير بياناتك جاهزًا للتنزيل.',
            'action' => 'تنزيل البيانات',
            'line_expires' => 'يعمل هذا الرابط مرة واحدة وتنتهي صلاحيته خلال :hours ساعة.',
            'line_ignore' => 'إذا لم تطلب هذا التصدير، يُرجى التواصل مع فريق الدعم فورًا.',
        ],
    ],

    'support_notifications' => [
        'reply' => [
            'subject' => 'رد جديد على تذكرة الدعم',
            'greeting' => 'مرحباً،',
            'line_intro' => 'ردّ فريق الدعم على تذكرتك ":subject":',
            'action' => 'عرض التذكرة',
        ],
    ],

    'ad_notifications' => [
        'approved' => [
            'subject' => 'إعلانك أصبح نشطاً',
            'greeting' => 'مرحبًا،',
            'line_intro' => 'تمت الموافقة على إعلانك ":title" وأصبح نشطًا الآن على كيو بازار.',
            'action' => 'عرض الإعلان',
            'line_outro' => 'بإمكان المشترين الآن العثور على إعلانك ومراسلتك.',
        ],
        'rejected' => [
            'subject' => 'نحتاج مراجعة إعلانك',
            'greeting' => 'مرحبًا،',
            'line_intro' => 'يحتاج إعلانك ":title" إلى بعض التعديلات قبل نشره.',
            'line_reasons' => 'الأسباب: :reasons',
            'reasons' => [
                'banned_words' => 'يحتوي على كلمات لا تسمح بها سياستنا.',
                'phone' => 'يحتوي على رقم هاتف — يُرجى الإبقاء على وسائل التواصل ضمن المحادثة.',
                'external_link' => 'يحتوي على رابط خارجي.',
            ],
            'action' => 'تعديل الإعلان',
            'line_outro' => 'بعد التعديل، يمكنك إعادة تقديمه للمراجعة.',
        ],
        'expiring_soon' => [
            'subject' => 'إعلانك ينتهي قريبًا',
            'greeting' => 'مرحبًا،',
            'line_intro' => 'سينتهي إعلانك ":title" في :expires_at.',
            'action' => 'تجديد الإعلان',
            'line_outro' => 'التجديد يبقي إعلانك ظاهرًا لمدة :days يومًا إضافية.',
        ],
        'expired' => [
            'subject' => 'انتهت صلاحية إعلانك',
            'greeting' => 'مرحبًا،',
            'line_intro' => 'انتهت صلاحية إعلانك ":title" ولم يعد ظاهرًا في نتائج البحث.',
            'action' => 'تجديد الإعلان',
            'line_outro' => 'يمكنك إعادة تنشيطه بنقرة واحدة.',
        ],
    ],

    'notifications' => [
        'report_actioned' => [
            'title' => 'شكراً على بلاغك',
            'body' => 'راجعنا بلاغك واتخذنا الإجراء المناسب.',
        ],
        'report_dismissed' => [
            'title' => 'شكراً على بلاغك',
            'body' => 'راجعنا بلاغك ولم نجد فيه مخالفة لقواعدنا.',
        ],
        'ad_approved' => [
            'title' => 'إعلانك أصبح نشطاً',
            'body' => 'نشر إعلانك. يمكنك فتح صفحته ومتابعة تواصل المهتمين.',
        ],
        'ad_rejected' => [
            'title' => 'إعلانك يحتاج إلى تعديلات',
            'body' => 'يحتاج إعلانك إلى تعديل. راجع التفاصيل ثم أعد الإرسال.',
        ],
        'ad_expiring_soon' => [
            'title' => 'إعلانك ينتهي قريبًا',
            'body' => 'إعلانك ":title" سينتهي في :expires_at. جدّده ليبقى ظاهرًا.',
        ],
        'ad_expired' => [
            'title' => 'انتهت صلاحية إعلانك',
            'body' => 'انتهت صلاحية إعلانك ":title". جدّده بنقرة لإعادته للظهور.',
        ],
        'ad_renewed' => [
            'title' => 'تم تجديد إعلانك',
            'body' => 'إعلانك ":title" ظاهر حتى :expires_at.',
        ],
        'saved_search_match' => [
            'title' => 'إعلان جديد يطابق بحثك',
            'body' => 'إعلان جديد ":title" يطابق بحثك المحفوظ ":search".',
        ],
        'saved_search_digest' => [
            'title' => 'إعلانات جديدة تطابق بحوثاتك',
            'body' => '{1} إعلان جديد آخر يطابق بحوثاتك المحفوظة.|{2} إعلانان جديدان يطابقان بحوثاتك المحفوظة.|[3,10] :count إعلانات جديدة تطابق بحوثاتك المحفوظة.|[11,*] :count إعلاناً جديداً يطابق بحوثاتك المحفوظة.',
        ],
        'data_export_ready' => [
            'title' => 'تصدير بياناتك جاهز',
            'body' => 'اضغط لتنزيل ملف تصدير بياناتك الشخصية.',
        ],
        'account_deletion_on_hold' => [
            'title' => 'تم تعليق حذف حسابك',
            'body_debt' => 'لم نتمكن من حذف حسابك بعد لأن عليك عمولة مستحقة بقيمة :amount ر.ق. يبقى طلبك قائماً وسيُنفَّذ بعد تسديد المبلغ.',
            'body_wallet' => 'لم نتمكن من حذف حسابك بعد لأن في محفظتك :amount ر.ق. يبقى طلبك قائماً وسيُنفَّذ بعد سحب الرصيد.',
            'body_open_order' => 'لم نتمكن من حذف حسابك بعد لأن لديك طلباً قيد التنفيذ. يبقى طلبك قائماً وسيُنفَّذ بعد إكمال الطلب أو إلغائه.',
            'body_payout' => 'لم نتمكن من حذف حسابك بعد لأن طلب سحب أو تسوية خاصة بك بانتظار المراجعة. يبقى طلبك قائماً وسيُنفَّذ بعد مراجعته.',
        ],
        'support_reply' => [
            'title' => 'رد فريق الدعم على تذكرتك',
            'body' => 'ردّ فريق الدعم على ":subject".',
        ],
        'security_alert' => [
            'title' => 'تسجيل دخول جديد',
            'body' => 'تم تسجيل دخول جديد من :device. إذا لم يكن أنت، قم بتأمين حسابك.',
        ],
        'step_up_locked' => [
            'title' => 'أوقفنا تغييرات الحساب مؤقتاً',
            'body' => 'فشلت عدة محاولات لتأكيد تغيير على حسابك، لذلك أوقفنا تأكيد تغييرات الحساب لمدة :duration. لم يتغيّر شيء. إذا لم تكن أنت، سجّل الخروج من الأجهزة التي لا تعرفها.',
            'duration' => '{1} دقيقة واحدة|{2} دقيقتين|[3,10] :count دقائق|[11,*] :count دقيقة',
            'action' => 'مراجعة الجلسات النشطة',
        ],
        'message_new' => [
            'title' => 'رسالة جديدة من :name',
        ],
        'offer_created' => [
            'title' => 'عرض جديد',
            'body' => 'وصلك عرض بقيمة :amount :currency على ":title".',
        ],
        'offer_countered' => [
            'title' => 'عرض مقابل',
            'body' => 'وصلك عرض مقابل بقيمة :amount :currency على ":title".',
        ],
        'offer_accepted' => [
            'title' => 'تم قبول العرض',
            'body' => 'تم قبول عرضك بقيمة :amount :currency على ":title".',
        ],
        'offer_rejected' => [
            'title' => 'تم رفض العرض',
            'body' => 'تم رفض عرضك بقيمة :amount :currency على ":title".',
        ],
        'offer_withdrawn' => [
            'title' => 'تم سحب العرض',
            'body' => 'تم سحب العرض بقيمة :amount :currency على ":title".',
        ],
        'offer_expired' => [
            'title' => 'انتهت صلاحية العرض',
            'body' => 'انتهت صلاحية العرض بقيمة :amount :currency على ":title".',
        ],
        'purchase_request_created' => [
            'title' => 'طلب شراء جديد',
            'body' => 'مشترٍ يريد :quantity من ":title" بمبلغ :amount :currency.',
        ],
        'purchase_request_updated' => [
            'title' => 'تم تعديل طلب الشراء',
            'body' => 'أصبح طلب شراء ":title" :quantity بمبلغ :amount :currency.',
        ],
        'purchase_request_accepted' => [
            'title' => 'تم قبول طلب الشراء',
            'body' => 'تم قبول طلبك لشراء ":title". أكمل إتمام الطلب.',
        ],
        'purchase_request_rejected' => [
            'title' => 'تم رفض طلب الشراء',
            'body' => 'تم رفض طلبك لشراء ":title".',
        ],
        'purchase_request_cancelled' => [
            'title' => 'تم إلغاء طلب الشراء',
            'body' => 'تم إلغاء طلب شراء ":title".',
        ],
        'purchase_request_expired' => [
            'title' => 'انتهت مهلة طلب الشراء',
            'body' => 'لم يرد البائع على طلب شراء ":title" في الوقت المحدد، لذلك تم إغلاق الطلب.',
        ],
        'purchase_request_paid' => [
            'title' => 'تمت عملية الشراء',
            'body' => 'اكتملت عملية شراء ":title".',
        ],
        'system_announcement' => [
            'greeting' => 'مرحباً،',
            'footer' => 'شكراً لكونك جزءاً من كيوبازار.',
        ],
        'ad_price_changed' => [
            'title' => 'انخفض سعر إعلان في مفضلتك',
            'body' => 'صار سعر ":title" :price :currency (كان :previous).',
        ],
        'ad_new_from_followed' => [
            'title' => 'إعلان جديد من :name',
            'body' => 'نشر :name إعلاناً جديداً ":title".',
        ],
    ],

    'finance_notifications' => [
        'action' => 'افتح محفظتي',
        'settlement_submitted' => [
            'title' => 'استلمنا طلب التسوية',
            'body' => 'استلمنا دفعتك لتسديد العمولة بمبلغ :amount ر.ق، وسنؤكدها عند وصولها إلى حسابنا البنكي.',
        ],
        'settlement_approved' => [
            'title' => 'تم قبول التسوية',
            'body' => 'تم احتساب دفعتك لتسديد العمولة بمبلغ :amount ر.ق في رصيدك.',
        ],
        'settlement_rejected' => [
            'title' => 'تم رفض التسوية',
            'body' => 'تعذّر تأكيد دفعتك لتسديد العمولة بمبلغ :amount ر.ق: :reason',
        ],
        'withdrawal_requested' => [
            'title' => 'تم استلام طلب السحب',
            'body' => 'طلب سحب :amount ر.ق بانتظار المراجعة.',
        ],
        'withdrawal_paid' => [
            'title' => 'تم تحويل السحب',
            'body' => 'تم تحويل :amount ر.ق إلى حسابك البنكي (المرجع :reference).',
        ],
        'withdrawal_rejected' => [
            'title' => 'تم رفض طلب السحب',
            'body' => 'تم رفض سحب :amount ر.ق وأُعيد المبلغ إلى محفظتك: :reason',
        ],
        'payout_account_added' => [
            'title' => 'تمت إضافة حساب بنكي',
            'body' => 'تمت إضافة حساب بنكي ينتهي بـ :last4 لاستلام أرباحك. إذا لم تكن أنت، احذفه وغيّر كلمة المرور وسجّل الخروج من الأجهزة الأخرى.',
            'action' => 'مراجعة حساباتي البنكية',
        ],
    ],

    'activity_notifications' => [
        'greeting' => 'مرحبا :name،',
        'greeting_anonymous' => 'مرحبًا،',
        'action' => 'عرض التفاصيل',
        'not_recognised' => 'إذا لم تتعرف إلى هذا الإجراء، تواصل مع الدعم.',
    ],

    'order_notifications' => [
        'created' => [
            'title' => 'تم إنشاء طلبك',
            'body' => 'تم إنشاء طلب على ":title" (:total :currency). افتحه لمعرفة الخطوة التالية.',
        ],
        'awaiting_handover' => [
            'title' => 'الطلب جاهز للتسليم',
            'body' => 'أكمل المشتري الدفع لـ ":title" (:total :currency). رتّب موعد التسليم.',
        ],
        'handed_over' => [
            'title' => 'اكتمل الطلب',
            'body' => 'أكّد البائع تسليم ":title". هل هناك مشكلة؟ يمكنك الإبلاغ عنها خلال مدة محدودة.',
        ],
        'cancelled' => [
            'title' => 'تم إلغاء الطلب',
            'body' => 'تم إلغاء الطلب على ":title".',
        ],
        'cancelled_expired' => [
            'title' => 'انتهت مهلة الطلب',
            'body' => 'تم إلغاء طلب ":title" لأنه لم يكتمل في الوقت المحدد.',
        ],
        'cancelled_ad_sold' => [
            'title' => 'تم إلغاء الطلب: الإعلان مُباع',
            'body' => 'وضع البائع ":title" كمُباع، لذلك أُلغي طلبك.',
        ],
        'receipt_confirmed' => [
            'title' => 'أكّد المشتري الاستلام',
            'body' => 'أكّد المشتري أنه استلم ":title".',
        ],
        'commission_due' => [
            'title' => 'عمولة مستحقة',
            'body' => 'أُضيفت عمولة بقيمة :commission :currency عن ":title" إلى رصيدك المستحق.',
        ],
        'dispute_opened' => [
            'title' => 'بلاغ عن مشكلة في طلب',
            'body' => 'أبلغ المشتري عن مشكلة في ":title". سيراجعها فريقنا.',
        ],
        'dispute_resolved' => [
            'title' => 'تم البت في النزاع',
            'body' => 'أصدر فريقنا قراره بشأن المشكلة المبلّغ عنها في ":title". افتح الطلب لمعرفة النتيجة.',
        ],
        'review_received' => [
            'title' => 'تقييم جديد على عملية البيع',
            'body' => 'قيّمك المشتري :rating/5 على ":title".',
        ],
    ],

    'promotion_types' => [
        'highlight' => 'تمييز',
        'push_up' => 'رفع',
        'gallery' => 'معرض',
        'premium' => 'مميز',
    ],

    // Status only, never a call to buy or promote again: these also reach the
    // app, whose store builds hide paid promotion (Apple and Google billing rules).
    'promotion_notifications' => [
        'activated' => [
            'title' => 'ترويجك فعّال الآن',
            'body' => 'استلمنا تحويلك: ":title" مروَّج (:type) لمدة :days يوماً.',
        ],
        'expired' => [
            'title' => 'انتهى ترويجك',
            'body' => 'انتهى ترويج :type لـ ":title".',
        ],
        'cancelled' => [
            'title' => 'تم إلغاء ترويجك',
            'body' => 'ألغى فريقنا ترويج :type لإعلان ":title". السبب: :reason',
        ],
        'cancelled_refunded' => [
            'title' => 'تم إلغاء ترويجك وإعادة المبلغ',
            'body' => 'ألغى فريقنا ترويج :type لإعلان ":title" وأعاد :refunded :currency إلى محفظتك. السبب: :reason',
        ],
        'rejected' => [
            'title' => 'لم يتم تأكيد دفعة الترويج',
            'body' => 'لم نتمكن من تأكيد تحويلك بقيمة :price :currency لـ ":title". :reason',
        ],
    ],

    // Staff sanctions, told to the affected user (preset reason only, never the staff note).
    'moderation' => [
        'greeting' => 'مرحبًا،',
        'line_reason' => 'السبب: :reason',
        'action_help' => 'تواصل مع الدعم',
        'line_appeal' => 'إن كنت ترى أن القرار خاطئ، تواصل معنا وسنراجعه.',
        'reasons' => [
            'spam' => 'محتوى مزعج أو مكرر بشكل مقصود.',
            'prohibited_item' => 'سلعة أو خدمة لا تسمح بها سياسة كيو بازار.',
            'fraud' => 'اشتباه في احتيال أو محاولة نصب.',
            'misleading' => 'معلومات مضلِّلة أو غير صحيحة.',
            'offensive' => 'محتوى مسيء أو غير لائق.',
            'harassment' => 'إساءة أو مضايقة لمستخدمين آخرين.',
            'duplicate' => 'إعلان مكرر لإعلان آخر.',
            'wrong_category' => 'الإعلان في تصنيف غير صحيح.',
            'other' => 'مخالفة لشروط استخدام كيو بازار.',
        ],
        'ad_suspended' => [
            'subject' => 'تم إيقاف إعلانك',
            'title' => 'تم إيقاف إعلانك',
            'line_intro' => 'أوقف فريق كيو بازار إعلانك ":title"، ولم يعد ظاهرًا في الموقع.',
            'body' => 'أوقفنا إعلانك ":title". السبب: :reason',
        ],
        'ad_removed' => [
            'subject' => 'تم حذف إعلانك',
            'title' => 'تم حذف إعلانك',
            'line_intro' => 'حذف فريق كيو بازار إعلانك ":title" من الموقع.',
            'body' => 'حذفنا إعلانك ":title". السبب: :reason',
        ],
        'user_suspended' => [
            'subject' => 'تم إيقاف حسابك',
            'title' => 'تم إيقاف حسابك',
            'line_intro' => 'أوقف فريق كيو بازار حسابك، وتم تسجيل خروجك من جميع الأجهزة.',
            'body' => 'أوقفنا حسابك. السبب: :reason',
        ],
    ],
];
