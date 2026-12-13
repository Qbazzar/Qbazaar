<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * The privacy policy at /p/privacy, written from what the website and the apps really collect
 * (the App Store and Google Play link to it). The owner edits it in /admin/pages afterwards;
 * PageSeeder and the migration that replaced the first one-line placeholder both read it here.
 */
final class PrivacyPolicy
{
    /** The one-line placeholder the first PageSeeder stored. */
    public const array PLACEHOLDER_BODY = [
        'ar' => '<p>نحترم خصوصيتك. نجمع فقط البيانات الضرورية لتقديم الخدمة، ولا نشاركها مع أطراف ثالثة دون موافقتك.</p>',
        'en' => '<p>We respect your privacy. We collect only the data necessary to provide the service and never share it with third parties without your consent.</p>',
    ];

    public const array META_DESCRIPTION = [
        'ar' => 'ما يجمعه QBazaar على الموقع وفي التطبيقات، ولماذا، ومن يراه، وكيف تحذف حسابك.',
        'en' => 'What QBazaar collects on the website and in the apps, why, who sees it and how to delete your account.',
    ];

    /**
     * The policy as it was stored before payments were switched off: it describes sales
     * commissions, paid promotion, withdrawals and bank transfers. PaymentsOffContentRewriter
     * recognises this exact text so it only replaces what the staff never edited, and it is
     * the text to restore if the owner switches payments on.
     */
    public const array BODY_WITH_PAYMENTS = [
        'en' => '<p>This policy explains what QBazaar collects when you use the website (qbazaar.qa) and the QBazaar apps for iPhone and Android, why we collect it, who can see it and how you can delete it. QBazaar is a classifieds marketplace in Qatar: buyers and sellers meet through ads and chat, and orders are paid in cash when the item is handed over.</p>'
            . '<h2>What we collect</h2><ul>'
            . '<li><strong>Your account:</strong> your full name, email address and mobile number (we send a code to each to verify it), the account type (private or business), your language and, if you add them, a profile photo and a password. Business accounts also give their business name, legal name and commercial registration number.</li>'
            . '<li><strong>What you post:</strong> your ads (title, description, price, category details, the area you choose and the photos you pick), the messages you send in chats, offers, purchase requests, orders, reviews, reports and support requests.</li>'
            . '<li><strong>Delivery addresses</strong> you save for your orders.</li>'
            . '<li><strong>Payments and payouts:</strong> if you sell, the record of your sales, commissions, paid ad promotions and withdrawals, and the bank account you give us for withdrawals (account holder and IBAN). When you pay QBazaar by bank transfer, the transfer reference and the receipt photo you upload. We do not collect card details: QBazaar takes no card payments today.</li>'
            . '<li><strong>Activity in your account:</strong> your favourites, saved searches, the sellers you follow, the ads you viewed while signed in, and your notification, email and privacy settings.</li>'
            . '<li><strong>Device and security data:</strong> a random identifier the app creates to recognise your trusted devices, your device\'s push notification token if you allow notifications, and the IP address and device name of each signed-in session. When we send a verification code, a security check by Cloudflare Turnstile may examine your browser or device to stop automated abuse. Our servers report their own errors to an error-monitoring service so we can fix faults.</li>'
            . '</ul>'
            . '<p>We do not collect your precise location, your contacts, or your camera or microphone. The apps open your photo library only when you choose photos for an ad, your profile or a transfer receipt, and only the photos you pick are uploaded. QBazaar shows no third-party advertising, includes no third-party analytics or advertising tools, and does not track you across other companies\' apps or websites.</p>'
            . '<h2>How we use it</h2><ul>'
            . '<li>To run your account and the marketplace: publish your ads, deliver your messages, offers and orders, and show your reviews.</li>'
            . '<li>To keep QBazaar safe: verify your email and phone, recognise new devices, prevent fraud and spam, and review reported content.</li>'
            . '<li>To send you the notifications and emails you chose; you can change them in your settings at any time.</li>'
            . '<li>To check the bank transfers you send us, pay sellers their earnings and keep the accounting records the law requires.</li>'
            . '<li>To answer your support requests.</li>'
            . '</ul>'
            . '<h2>Who can see it</h2><ul>'
            . '<li><strong>Other users</strong> see your public profile (name, photo, account type, rating and the date you joined), your ads, and the messages you send them. Your phone number appears on your ads unless you hide it in your privacy settings; your email stays hidden unless you choose to show it.</li>'
            . '<li><strong>Service providers</strong> who run parts of QBazaar for us and use the data only for that: hosting and file storage, email and SMS delivery, push notifications (Apple and Google), and Cloudflare for security checks and content delivery.</li>'
            . '<li><strong>Authorities</strong>, when Qatari law requires it.</li>'
            . '</ul>'
            . '<p>We do not sell your personal data.</p>'
            . '<h2>Your choices</h2><ul>'
            . '<li>Edit your profile, phone, email, addresses and notification and privacy settings in your account settings.</li>'
            . '<li>Download a copy of your data from Data Protection in your account on the website.</li>'
            . '<li>Turn off push notifications at any time in your device settings.</li>'
            . '</ul>'
            . '<h2>Deleting your account</h2>'
            . '<p>You can delete your account in the app (Settings, then Delete Account) or on the website: sign in at <a href="https://qbazaar.qa/account/data">qbazaar.qa/account/data</a> and choose Delete My Account. You confirm with your password or a code we email you. You are signed out everywhere at once, and the account is permanently erased after 30 days, together with your ads, photos, messages, offers, reviews, addresses, saved searches and devices; signing in again during those 30 days cancels the deletion. An account cannot be deleted while an order is in progress, money is waiting in its wallet or commission is owed. Records the law requires us to keep, such as the accounting records of completed sales, are kept only for as long as the law requires.</p>'
            . '<h2>Children</h2>'
            . '<p>QBazaar is not meant for children. If you believe a child has given us personal data, contact us and we will delete it.</p>'
            . '<h2>Changes and contact</h2>'
            . '<p>When this policy changes we update the date on this page. For any privacy question or request, email <a href="mailto:support@qbazaar.qa">support@qbazaar.qa</a> or open a support request from your account.</p>',
        'ar' => '<p>توضّح هذه السياسة ما يجمعه QBazaar عند استخدامك الموقع (qbazaar.qa) وتطبيقَي QBazaar على iPhone وAndroid، ولماذا نجمعه، ومن يمكنه رؤيته، وكيف تحذفه. QBazaar سوق إعلانات مبوبة في قطر: يلتقي فيه البائع والمشتري عبر الإعلانات والمحادثات، ويُدفع ثمن الطلبات نقداً عند تسليم السلعة.</p>'
            . '<h2>ما نجمعه</h2><ul>'
            . '<li><strong>حسابك:</strong> اسمك الكامل وبريدك الإلكتروني ورقم جوالك (نرسل رمزاً إلى كلٍّ منهما للتحقق منه)، ونوع الحساب (شخصي أو تجاري)، ولغتك، وصورة ملفك الشخصي وكلمة المرور إن أضفتهما. وتقدّم الحسابات التجارية أيضاً الاسم التجاري والاسم القانوني ورقم السجل التجاري.</li>'
            . '<li><strong>ما تنشره:</strong> إعلاناتك (العنوان والوصف والسعر وتفاصيل الفئة والمنطقة التي تختارها والصور التي تنتقيها)، والرسائل التي ترسلها في المحادثات، والعروض وطلبات الشراء والطلبات والتقييمات والبلاغات وطلبات الدعم.</li>'
            . '<li><strong>عناوين التوصيل</strong> التي تحفظها لطلباتك.</li>'
            . '<li><strong>المدفوعات وتحويل الأرباح:</strong> إن كنت تبيع، فسجلّ مبيعاتك وعمولاتك وإعلاناتك المروّجة المدفوعة وسحوباتك، والحساب البنكي الذي تزوّدنا به للسحب (اسم صاحب الحساب ورقم IBAN). وعندما تدفع لـ QBazaar بتحويل بنكي، رقمَ مرجع التحويل وصورةَ الإيصال التي ترفعها. لا نجمع بيانات البطاقات، فلا دفع بالبطاقة في QBazaar حالياً.</li>'
            . '<li><strong>نشاطك في حسابك:</strong> مفضلتك، وعمليات البحث المحفوظة، والبائعون الذين تتابعهم، والإعلانات التي شاهدتها وأنت مسجّل الدخول، وإعدادات الإشعارات والبريد والخصوصية.</li>'
            . '<li><strong>بيانات الجهاز والأمان:</strong> معرّف عشوائي ينشئه التطبيق ليتعرّف على أجهزتك الموثوقة، ورمز الإشعارات لجهازك إن سمحت بالإشعارات، وعنوان IP واسم الجهاز لكل جلسة دخول. وعند إرسال رمز تحقق قد يفحص Cloudflare Turnstile متصفحك أو جهازك لمنع الاستخدام الآلي المسيء. كما ترسل خوادمنا تقارير أخطائها إلى خدمة لرصد الأعطال كي نصلحها.</li>'
            . '</ul>'
            . '<p>لا نجمع موقعك الدقيق ولا جهات اتصالك، ولا نستخدم الكاميرا أو الميكروفون. لا يفتح التطبيق مكتبة صورك إلا عندما تختار صوراً لإعلان أو لملفك الشخصي أو صورة إيصال تحويل، ولا يُرفع إلا ما تختاره منها. لا يعرض QBazaar إعلانات من جهات خارجية، ولا يتضمن أدوات تحليل أو إعلانات من جهات خارجية، ولا يتتبعك عبر تطبيقات الشركات الأخرى أو مواقعها.</p>'
            . '<h2>كيف نستخدمه</h2><ul>'
            . '<li>لتشغيل حسابك والسوق: نشر إعلاناتك وإيصال رسائلك وعروضك وطلباتك وعرض تقييماتك.</li>'
            . '<li>للحفاظ على أمان QBazaar: التحقق من بريدك وجوالك، والتعرف على الأجهزة الجديدة، ومنع الاحتيال والرسائل المزعجة، ومراجعة المحتوى المُبلّغ عنه.</li>'
            . '<li>لإرسال الإشعارات والرسائل التي اخترتها، ويمكنك تغييرها من إعداداتك في أي وقت.</li>'
            . '<li>للتحقق من التحويلات البنكية التي ترسلها إلينا، وتحويل أرباح البائعين، والاحتفاظ بالسجلات المحاسبية التي يفرضها القانون.</li>'
            . '<li>للرد على طلبات الدعم.</li>'
            . '</ul>'
            . '<h2>من يمكنه رؤيته</h2><ul>'
            . '<li><strong>المستخدمون الآخرون</strong> يرون ملفك العام (الاسم والصورة ونوع الحساب والتقييم وتاريخ الانضمام) وإعلاناتك والرسائل التي ترسلها إليهم. يظهر رقم جوالك على إعلاناتك ما لم تُخفِه من إعدادات الخصوصية، ويبقى بريدك مخفياً ما لم تختر إظهاره.</li>'
            . '<li><strong>مزوّدو الخدمات</strong> الذين يشغّلون أجزاء من QBazaar لصالحنا ولا يستخدمون البيانات إلا لذلك: الاستضافة وتخزين الملفات، وإرسال البريد والرسائل النصية، والإشعارات (Apple وGoogle)، وCloudflare لفحوص الأمان وتوصيل المحتوى.</li>'
            . '<li><strong>الجهات الرسمية</strong> عندما يفرض القانون القطري ذلك.</li>'
            . '</ul>'
            . '<p>لا نبيع بياناتك الشخصية.</p>'
            . '<h2>خياراتك</h2><ul>'
            . '<li>عدّل ملفك ورقم جوالك وبريدك وعناوينك وإعدادات الإشعارات والخصوصية من إعدادات حسابك.</li>'
            . '<li>نزّل نسخة من بياناتك من «حماية البيانات» في حسابك على الموقع.</li>'
            . '<li>أوقف الإشعارات متى شئت من إعدادات جهازك.</li>'
            . '</ul>'
            . '<h2>حذف حسابك</h2>'
            . '<p>يمكنك حذف حسابك من التطبيق (الإعدادات ثم حذف الحساب) أو من الموقع: سجّل الدخول في <a href="https://qbazaar.qa/account/data">qbazaar.qa/account/data</a> واختر «حذف حسابي»، ثم أكّد بكلمة المرور أو برمز نرسله إلى بريدك. يُسجَّل خروجك من كل الأجهزة فوراً، ويُمحى الحساب نهائياً بعد 30 يوماً مع إعلاناتك وصورك ورسائلك وعروضك وتقييماتك وعناوينك وعمليات بحثك المحفوظة وأجهزتك، وتسجيل الدخول مجدداً خلال هذه المدة يلغي الحذف. لا يمكن حذف الحساب ما دام لديه طلب قيد التنفيذ أو رصيد في محفظته أو عمولة مستحقة عليه. أما السجلات التي يلزمنا القانون بحفظها، كالسجلات المحاسبية للمبيعات المكتملة، فنحتفظ بها للمدة التي يفرضها القانون فقط.</p>'
            . '<h2>الأطفال</h2>'
            . '<p>QBazaar غير موجّه للأطفال. إن كنت تعتقد أن طفلاً زوّدنا ببيانات شخصية فتواصل معنا وسنحذفها.</p>'
            . '<h2>التعديلات والتواصل</h2>'
            . '<p>عند تعديل هذه السياسة نحدّث التاريخ في هذه الصفحة. لأي سؤال أو طلب يخص الخصوصية راسلنا على <a href="mailto:support@qbazaar.qa">support@qbazaar.qa</a> أو افتح طلب دعم من حسابك.</p>',
    ];

    /** The policy for the stage without online payments (the live text). */
    public const array BODY = [
        'en' => '<p>This policy explains what QBazaar collects when you use the website (qbazaar.qa) and the QBazaar apps for iPhone and Android, why we collect it, who can see it and how you can delete it. QBazaar is a classifieds marketplace in Qatar: buyers and sellers meet through ads and chat, and orders are paid in cash when the item is handed over.</p>'
            . '<h2>What we collect</h2><ul>'
            . '<li><strong>Your account:</strong> your full name, email address and mobile number (we send a code to each to verify it), the account type (private or business), your language and, if you add them, a profile photo and a password. Business accounts also give their business name, legal name and commercial registration number.</li>'
            . '<li><strong>What you post:</strong> your ads (title, description, price, category details, the area you choose and the photos you pick), the messages you send in chats, offers, purchase requests, orders, reviews, reports and support requests.</li>'
            . '<li><strong>Delivery addresses</strong> you save for your orders.</li>'
            . '<li><strong>Orders and cash handover:</strong> if you sell, the record of your orders and the handovers you confirmed. QBazaar takes no online payments for now: the buyer pays the seller in cash at the handover, so we do not collect card or bank details.</li>'
            . '<li><strong>Activity in your account:</strong> your favourites, saved searches, the sellers you follow, the ads you viewed while signed in, and your notification, email and privacy settings.</li>'
            . '<li><strong>Device and security data:</strong> a random identifier the app creates to recognise your trusted devices, your device\'s push notification token if you allow notifications, and the IP address and device name of each signed-in session. When we send a verification code, a security check by Cloudflare Turnstile may examine your browser or device to stop automated abuse. Our servers report their own errors to an error-monitoring service so we can fix faults.</li>'
            . '</ul>'
            . '<p>We do not collect your precise location, your contacts, or your camera or microphone. The apps open your photo library only when you choose photos for an ad or your profile, and only the photos you pick are uploaded. QBazaar shows no third-party advertising, includes no third-party analytics or advertising tools, and does not track you across other companies\' apps or websites.</p>'
            . '<h2>How we use it</h2><ul>'
            . '<li>To run your account and the marketplace: publish your ads, deliver your messages, offers and orders, and show your reviews.</li>'
            . '<li>To keep QBazaar safe: verify your email and phone, recognise new devices, prevent fraud and spam, and review reported content.</li>'
            . '<li>To send you the notifications and emails you chose; you can change them in your settings at any time.</li>'
            . '<li>To keep the records the law requires.</li>'
            . '<li>To answer your support requests.</li>'
            . '</ul>'
            . '<h2>Who can see it</h2><ul>'
            . '<li><strong>Other users</strong> see your public profile (name, photo, account type, rating and the date you joined), your ads, and the messages you send them. Your phone number appears on your ads unless you hide it in your privacy settings; your email stays hidden unless you choose to show it.</li>'
            . '<li><strong>Service providers</strong> who run parts of QBazaar for us and use the data only for that: hosting and file storage, email and SMS delivery, push notifications (Apple and Google), and Cloudflare for security checks and content delivery.</li>'
            . '<li><strong>Authorities</strong>, when Qatari law requires it.</li>'
            . '</ul>'
            . '<p>We do not sell your personal data.</p>'
            . '<h2>Your choices</h2><ul>'
            . '<li>Edit your profile, phone, email, addresses and notification and privacy settings in your account settings.</li>'
            . '<li>Download a copy of your data from Data Protection in your account on the website.</li>'
            . '<li>Turn off push notifications at any time in your device settings.</li>'
            . '</ul>'
            . '<h2>Deleting your account</h2>'
            . '<p>You can delete your account in the app (Settings, then Delete Account) or on the website: sign in at <a href="https://qbazaar.qa/account/data">qbazaar.qa/account/data</a> and choose Delete My Account. You confirm with your password or a code we email you. You are signed out everywhere at once, and the account is permanently erased after 30 days, together with your ads, photos, messages, offers, reviews, addresses, saved searches and devices; signing in again during those 30 days cancels the deletion. An account cannot be deleted while an order is in progress or a balance from an earlier payment is still open. Records the law requires us to keep, such as the accounting records of completed sales, are kept only for as long as the law requires.</p>'
            . '<h2>Children</h2>'
            . '<p>QBazaar is not meant for children. If you believe a child has given us personal data, contact us and we will delete it.</p>'
            . '<h2>Changes and contact</h2>'
            . '<p>When this policy changes we update the date on this page. For any privacy question or request, email <a href="mailto:support@qbazaar.qa">support@qbazaar.qa</a> or open a support request from your account.</p>',
        'ar' => '<p>توضّح هذه السياسة ما يجمعه QBazaar عند استخدامك الموقع (qbazaar.qa) وتطبيقَي QBazaar على iPhone وAndroid، ولماذا نجمعه، ومن يمكنه رؤيته، وكيف تحذفه. QBazaar سوق إعلانات مبوبة في قطر: يلتقي فيه البائع والمشتري عبر الإعلانات والمحادثات، ويُدفع ثمن الطلبات نقداً عند تسليم السلعة.</p>'
            . '<h2>ما نجمعه</h2><ul>'
            . '<li><strong>حسابك:</strong> اسمك الكامل وبريدك الإلكتروني ورقم جوالك (نرسل رمزاً إلى كلٍّ منهما للتحقق منه)، ونوع الحساب (شخصي أو تجاري)، ولغتك، وصورة ملفك الشخصي وكلمة المرور إن أضفتهما. وتقدّم الحسابات التجارية أيضاً الاسم التجاري والاسم القانوني ورقم السجل التجاري.</li>'
            . '<li><strong>ما تنشره:</strong> إعلاناتك (العنوان والوصف والسعر وتفاصيل الفئة والمنطقة التي تختارها والصور التي تنتقيها)، والرسائل التي ترسلها في المحادثات، والعروض وطلبات الشراء والطلبات والتقييمات والبلاغات وطلبات الدعم.</li>'
            . '<li><strong>عناوين التوصيل</strong> التي تحفظها لطلباتك.</li>'
            . '<li><strong>الطلبات والتسليم النقدي:</strong> إن كنت تبيع، فسجلّ طلباتك وعمليات التسليم التي أكّدتها. لا يوفّر QBazaar دفعاً إلكترونياً في الوقت الحالي: يدفع المشتري للبائع نقداً عند التسليم، لذلك لا نجمع بيانات البطاقات ولا البيانات المصرفية.</li>'
            . '<li><strong>نشاطك في حسابك:</strong> مفضلتك، وعمليات البحث المحفوظة، والبائعون الذين تتابعهم، والإعلانات التي شاهدتها وأنت مسجّل الدخول، وإعدادات الإشعارات والبريد والخصوصية.</li>'
            . '<li><strong>بيانات الجهاز والأمان:</strong> معرّف عشوائي ينشئه التطبيق ليتعرّف على أجهزتك الموثوقة، ورمز الإشعارات لجهازك إن سمحت بالإشعارات، وعنوان IP واسم الجهاز لكل جلسة دخول. وعند إرسال رمز تحقق قد يفحص Cloudflare Turnstile متصفحك أو جهازك لمنع الاستخدام الآلي المسيء. كما ترسل خوادمنا تقارير أخطائها إلى خدمة لرصد الأعطال كي نصلحها.</li>'
            . '</ul>'
            . '<p>لا نجمع موقعك الدقيق ولا جهات اتصالك، ولا نستخدم الكاميرا أو الميكروفون. لا يفتح التطبيق مكتبة صورك إلا عندما تختار صوراً لإعلان أو لملفك الشخصي، ولا يُرفع إلا ما تختاره منها. لا يعرض QBazaar إعلانات من جهات خارجية، ولا يتضمن أدوات تحليل أو إعلانات من جهات خارجية، ولا يتتبعك عبر تطبيقات الشركات الأخرى أو مواقعها.</p>'
            . '<h2>كيف نستخدمه</h2><ul>'
            . '<li>لتشغيل حسابك والسوق: نشر إعلاناتك وإيصال رسائلك وعروضك وطلباتك وعرض تقييماتك.</li>'
            . '<li>للحفاظ على أمان QBazaar: التحقق من بريدك وجوالك، والتعرف على الأجهزة الجديدة، ومنع الاحتيال والرسائل المزعجة، ومراجعة المحتوى المُبلّغ عنه.</li>'
            . '<li>لإرسال الإشعارات والرسائل التي اخترتها، ويمكنك تغييرها من إعداداتك في أي وقت.</li>'
            . '<li>للاحتفاظ بالسجلات التي يفرضها القانون.</li>'
            . '<li>للرد على طلبات الدعم.</li>'
            . '</ul>'
            . '<h2>من يمكنه رؤيته</h2><ul>'
            . '<li><strong>المستخدمون الآخرون</strong> يرون ملفك العام (الاسم والصورة ونوع الحساب والتقييم وتاريخ الانضمام) وإعلاناتك والرسائل التي ترسلها إليهم. يظهر رقم جوالك على إعلاناتك ما لم تُخفِه من إعدادات الخصوصية، ويبقى بريدك مخفياً ما لم تختر إظهاره.</li>'
            . '<li><strong>مزوّدو الخدمات</strong> الذين يشغّلون أجزاء من QBazaar لصالحنا ولا يستخدمون البيانات إلا لذلك: الاستضافة وتخزين الملفات، وإرسال البريد والرسائل النصية، والإشعارات (Apple وGoogle)، وCloudflare لفحوص الأمان وتوصيل المحتوى.</li>'
            . '<li><strong>الجهات الرسمية</strong> عندما يفرض القانون القطري ذلك.</li>'
            . '</ul>'
            . '<p>لا نبيع بياناتك الشخصية.</p>'
            . '<h2>خياراتك</h2><ul>'
            . '<li>عدّل ملفك ورقم جوالك وبريدك وعناوينك وإعدادات الإشعارات والخصوصية من إعدادات حسابك.</li>'
            . '<li>نزّل نسخة من بياناتك من «حماية البيانات» في حسابك على الموقع.</li>'
            . '<li>أوقف الإشعارات متى شئت من إعدادات جهازك.</li>'
            . '</ul>'
            . '<h2>حذف حسابك</h2>'
            . '<p>يمكنك حذف حسابك من التطبيق (الإعدادات ثم حذف الحساب) أو من الموقع: سجّل الدخول في <a href="https://qbazaar.qa/account/data">qbazaar.qa/account/data</a> واختر «حذف حسابي»، ثم أكّد بكلمة المرور أو برمز نرسله إلى بريدك. يُسجَّل خروجك من كل الأجهزة فوراً، ويُمحى الحساب نهائياً بعد 30 يوماً مع إعلاناتك وصورك ورسائلك وعروضك وتقييماتك وعناوينك وعمليات بحثك المحفوظة وأجهزتك، وتسجيل الدخول مجدداً خلال هذه المدة يلغي الحذف. لا يمكن حذف الحساب ما دام لديه طلب قيد التنفيذ أو رصيد قديم من دفعة سابقة لم يُغلق بعد. أما السجلات التي يلزمنا القانون بحفظها، كالسجلات المحاسبية للمبيعات المكتملة، فنحتفظ بها للمدة التي يفرضها القانون فقط.</p>'
            . '<h2>الأطفال</h2>'
            . '<p>QBazaar غير موجّه للأطفال. إن كنت تعتقد أن طفلاً زوّدنا ببيانات شخصية فتواصل معنا وسنحذفها.</p>'
            . '<h2>التعديلات والتواصل</h2>'
            . '<p>عند تعديل هذه السياسة نحدّث التاريخ في هذه الصفحة. لأي سؤال أو طلب يخص الخصوصية راسلنا على <a href="mailto:support@qbazaar.qa">support@qbazaar.qa</a> أو افتح طلب دعم من حسابك.</p>',
    ];
}
