<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * The December 2026 Help Centre copy, word for word from the content document. The migration
 * and HelpSeeder both read it, matched by article slug. The article text keeps to what the
 * product does today: orders are paid in cash to the seller on delivery.
 */
final class HelpCopy
{
    /** The help article added from the Help Centre FAQ. */
    public const string FAQ_SLUG = 'frequently-asked-questions';

    public const string FAQ_CATEGORY = 'getting-started';

    /** Before every other article of its category. */
    public const int FAQ_ORDER = 0;

    /** @var array<string, array{title: array<string, string>, body: array<string, string>, excerpt: array<string, string>}> */
    public const array FAQ = [
        'title' => ['ar' => 'الأسئلة الشائعة', 'en' => 'Frequently Asked Questions'],
        'body' => [
            'ar' => '<p>أهلا بك في مركز مساعدة كيو بازار. ستجد هنا إجابات واضحة عن إنشاء الحساب والبحث ونشر الإعلانات والتواصل مع المعلنين. اختر الموضوع الذي تحتاجه، أو تواصل مع الدعم واشرح سؤالك إذا احتجت إلى مساعدة إضافية.</p><h3>ما الفرق بين طلب الشراء والدفع؟</h3><p>يرسل طلب الشراء طلبا إلى المعلن لمراجعته، ولا ينفذ عملية دفع. في هذا المسار، يجري السداد نقدا مباشرة إلى البائع عند التسليم. راجع تفاصيل الاتفاق والمعاينة قبل المتابعة؛ حالة الطلب وحدها لا تثبت التسليم أو سداد المبلغ.</p><h3>من ينشر الإعلانات؟</h3><p>ينشر الأفراد والجهات التجارية إعلاناتهم عبر حساباتهم في كيو بازار. اختر نوع الحساب المناسب لك، ثم استخدم «أضف إعلانا» لعرض سلعة أو خدمة ضمن القسم المناسب. قدم معلومات وصورا دقيقة، وراجع قواعد النشر والشروط التي تظهر لك قبل تأكيد الإعلان.</p><h3>ما دور كيو بازار؟</h3><p>يجمع الموقع الإعلانات ويساعدك على العثور على ما تحتاجه والتواصل مع صاحبه. يقدم المعلن تفاصيل عرضه، وتتفق معه على السعر والمعاينة والتسليم. اقرأ الإعلان واسأل عن النقاط المهمة قبل اتخاذ قرارك، وراجع شروط استخدام الموقع لمعرفة دور كل طرف.</p><h3>كيف أتواصل مع الدعم؟</h3><p>افتح طلب دعم، واكتب وصفا واضحا للمشكلة مع رابط الصفحة ورسالة الخطأ إن ظهرت. اذكر ما حاولت فعله وما حدث بعده؛ فهذا يساعد على فهم سؤالك. احتفظ بمرجع الطلب إن ظهر لك، واحم كلمة المرور ورموز التحقق من المشاركة.</p>',
            'en' => '<p>Welcome to the Q Bazaar Help Centre. Find clear answers about creating an account, searching, posting listings and contacting advertisers. Choose the topic you need, or contact support and explain your question if you require further assistance.</p><h3>What Is the Difference Between a Purchase Request and Payment?</h3><p>A purchase request sends the advertiser a request to review; it does not process a payment. In this process, payment is made in cash directly to the seller upon delivery. Review the agreement and inspection details before proceeding. A request status alone does not prove delivery or payment.</p><h3>Who Posts Listings?</h3><p>Individuals and businesses publish listings through their Q Bazaar accounts. Choose the right account type, then use “Post a Listing” to offer a product or service in the appropriate category. Provide accurate information and photos, and review the posting rules and conditions shown before confirming your listing.</p><h3>What Is Q Bazaar\'s Role?</h3><p>The website brings listings together, helping you find what you need and contact the advertiser. The advertiser provides the offer details, and you agree on the price, inspection and delivery directly with them. Read the listing and ask important questions before deciding. Consult the Terms of Use to understand each party\'s role.</p><h3>How Do I Contact Support?</h3><p>Open a support request and clearly describe the problem, including the page link and any error message. Explain what you tried to do and what happened next; this helps us understand your question. Keep the request reference if one appears, and never share your password or verification codes.</p>',
        ],
        'excerpt' => ['ar' => 'ستجد هنا إجابات واضحة عن إنشاء الحساب والبحث ونشر الإعلانات والتواصل مع المعلنين.', 'en' => 'Find clear answers about creating an account, searching, posting listings and contacting advertisers.'],
    ];

    /** @var array<string, array{title: array<string, string>, body: array<string, string>, excerpt: array<string, string>}> slug => text */
    public const array ARTICLES = [
        'creating-your-account' => [
            'title' => ['ar' => 'إنشاء حسابك', 'en' => 'Create Your Account'],
            'body' => [
                'ar' => '<p>ابدأ من إنشاء الحساب واختر النوع المناسب لاستخدامك، ثم أدخل بياناتك وتأكد من صحة البريد ورقم الهاتف. استخدم كلمة مرور خاصة بهذا الحساب، واقرأ الشروط قبل المتابعة. أكمل التحقق الذي يطلبه الموقع، واستخدم بياناتك المسجلة للدخول لاحقا. إذا تعذر إكمال التسجيل، تواصل مع الدعم واذكر الرسالة التي ظهرت لك.</p>',
                'en' => '<p>Begin by choosing Create Account and selecting the right type for your use. Enter your details and make sure your email and phone number are correct. Use a password unique to this account and read the terms before proceeding. Complete the verification requested by the website, then use your registered details to log in later. If registration fails, contact support and mention the message displayed.</p>',
            ],
            'excerpt' => ['ar' => 'ابدأ من إنشاء الحساب واختر النوع المناسب لاستخدامك، ثم أدخل بياناتك وتأكد من صحة البريد ورقم الهاتف.', 'en' => 'Begin by choosing Create Account and selecting the right type for your use.'],
        ],
        'verifying-your-phone' => [
            'title' => ['ar' => 'تأكيد رقم الهاتف', 'en' => 'Verify Your Phone Number'],
            'body' => [
                'ar' => '<p>راجع رقم هاتفك ورمز الدولة قبل طلب رمز التأكيد، ثم أدخل أحدث رمز وصلك واتبع التعليمات الظاهرة على الشاشة. إذا تأخر وصوله، تحقق من الرقم واتصال هاتفك، واستخدم إعادة الإرسال عندما يتاح الخيار. احتفظ بالرمز لنفسك. وإذا استمرت المشكلة، تواصل مع الدعم دون إرسال الرمز أو كلمة المرور.</p>',
                'en' => '<p>Check your phone number and country code before requesting a verification code, then enter the latest code received and follow the instructions on screen. If it is delayed, confirm the number and your phone\'s connectivity, and use Resend when available. Keep your code private. If the issue continues, contact support without sending your code or password.</p>',
            ],
            'excerpt' => ['ar' => 'راجع رقم هاتفك ورمز الدولة قبل طلب رمز التأكيد، ثم أدخل أحدث رمز وصلك واتبع التعليمات الظاهرة على الشاشة.', 'en' => 'Check your phone number and country code before requesting a verification code, then enter the latest code received and follow the instructions on screen.'],
        ],
        'tour-the-app' => [
            'title' => ['ar' => 'جولة في كيو بازار', 'en' => 'A Tour of Q Bazaar'],
            'body' => [
                'ar' => '<p>ابدأ من الأقسام أو ابحث عن سلعة أو خدمة، ثم افتح الإعلان لقراءة التفاصيل ومشاهدة الصور. اختر الإجراء المناسب من الخيارات الظاهرة: «أرسل رسالة»، أو «قدم عرض سعر»، أو «أرسل طلب شراء». اقرأ تفاصيل الإجراء قبل تأكيده. ولعرض ما لديك، اختر «أضف إعلانا» وجهز وصفا واضحا وصورا تعبر عنه.</p>',
                'en' => '<p>Start with a category or search for a product or service, then open a listing to read its details and view its photos. Choose an available action: “Send Message”, “Make an Offer” or “Send Purchase Request”. Read the action details before confirming. To offer something yourself, select “Post a Listing” and prepare a clear description and representative photos.</p>',
            ],
            'excerpt' => ['ar' => 'ابدأ من الأقسام أو ابحث عن سلعة أو خدمة، ثم افتح الإعلان لقراءة التفاصيل ومشاهدة الصور.', 'en' => 'Start with a category or search for a product or service, then open a listing to read its details and view its photos.'],
        ],
        'searching-for-items' => [
            'title' => ['ar' => 'البحث عن الإعلانات', 'en' => 'Search for Listings'],
            'body' => [
                'ar' => '<p>اكتب اسم ما تبحث عنه بوضوح، وحدد القسم المناسب. استخدم الفلاتر المتاحة للموقع والسعر والحالة لتقريب النتائج من احتياجك، ثم افتح الإعلانات وقارن تفاصيلها. إذا كانت النتائج قليلة، جرب عبارة أبسط أو خفف شروط البحث. ويمكنك اختيار «مسح الفلاتر» للبدء من جديد ومراجعة نطاق أوسع من العروض.</p>',
                'en' => '<p>Clearly enter the name of what you need and choose the appropriate category. Use available filters for location, price and condition to make the results more relevant, then open listings and compare their details. If there are few results, try a simpler phrase or relax your search conditions. You can also choose “Clear Filters” to start over and view a wider range of offers.</p>',
            ],
            'excerpt' => ['ar' => 'اكتب اسم ما تبحث عنه بوضوح، وحدد القسم المناسب.', 'en' => 'Clearly enter the name of what you need and choose the appropriate category.'],
        ],
        'contacting-sellers' => [
            'title' => ['ar' => 'التواصل مع المعلنين', 'en' => 'Contact Advertisers'],
            'body' => [
                'ar' => '<p>اقرأ الإعلان أولا، ثم اختر «أرسل رسالة» واسأل بوضوح عما تحتاج إلى معرفته، مثل الحالة أو المرفقات أو إمكانية المعاينة. أكمل تسجيل الدخول إذا طلب منك ذلك، ووضح السعر النهائي والتسليم قبل الاتفاق. احتفظ بتفاصيل التفاهم، وإذا تعذر إرسال رسالتك، تواصل مع الدعم وأرفق رابط الإعلان ووصف المشكلة.</p>',
                'en' => '<p>Read the listing first, then select “Send Message” and clearly ask what you need to know, such as condition, included accessories or viewing availability. Log in if prompted, and clarify the final price and handover arrangements before agreeing. Keep a record of your agreement. If you cannot send your message, contact support with the listing link and a description of the issue.</p>',
            ],
            'excerpt' => ['ar' => 'اقرأ الإعلان أولا، ثم اختر «أرسل رسالة» واسأل بوضوح عما تحتاج إلى معرفته، مثل الحالة أو المرفقات أو إمكانية المعاينة.', 'en' => 'Read the listing first, then select “Send Message” and clearly ask what you need to know, such as condition, included accessories or viewing availability.'],
        ],
        'making-an-offer' => [
            'title' => ['ar' => 'تقديم عرض سعر', 'en' => 'Make a Price Offer'],
            'body' => [
                'ar' => '<p>عندما يظهر خيار «قدم عرض سعر»، يمكنك استخدامه لاقتراح مبلغ على المعلن. أدخل القيمة بالعملة الموضحة، وأضف رسالة تشرح عرضك عند الحاجة. راجع المبلغ والشروط قبل الإرسال، ثم اتبع طريقة متابعة الرد التي يعرضها الموقع. وعند قبول عرض أو الرد عليه، تأكد من فهم السعر والتسليم وما يترتب على التأكيد.</p>',
                'en' => '<p>When “Make an Offer” is available, use it to propose an amount to the advertiser. Enter the amount in the currency displayed and, if helpful, add a message explaining your offer. Review the amount and conditions before submitting, then follow the response tracking method shown by the website. When accepting or responding to an offer, make sure you understand the price, delivery terms and consequences of confirmation.</p>',
            ],
            'excerpt' => ['ar' => 'عندما يظهر خيار «قدم عرض سعر»، يمكنك استخدامه لاقتراح مبلغ على المعلن.', 'en' => 'When “Make an Offer” is available, use it to propose an amount to the advertiser.'],
        ],
        'posting-your-first-ad' => [
            'title' => ['ar' => 'نشر إعلانك الأول', 'en' => 'Publish Your First Listing'],
            'body' => [
                'ar' => '<p>اختر «أضف إعلانا» وحدد القسم المناسب، ثم اكتب عنوانا مباشرا ووصفا يوضح ما تعرضه وحالته. أكمل السعر والموقع والحقول المطلوبة، وأضف صورا حديثة للعرض نفسه. راجع التفاصيل وأي رسوم أو شروط تظهر قبل التأكيد. بعد الإرسال، اقرأ رسالة النتيجة واتبع ما يطلبه الموقع لإكمال النشر أو تصحيح البيانات.</p>',
                'en' => '<p>Select “Post a Listing” and choose the right category, then write a direct title and a description explaining what you are offering and its condition. Enter the price, location and required fields, and add current photos of the actual item. Review all details and any fees or conditions shown before confirming. After submission, read the result message and follow the website\'s instructions to publish or correct the information.</p>',
            ],
            'excerpt' => ['ar' => 'اختر «أضف إعلانا» وحدد القسم المناسب، ثم اكتب عنوانا مباشرا ووصفا يوضح ما تعرضه وحالته.', 'en' => 'Select “Post a Listing” and choose the right category, then write a direct title and a description explaining what you are offering and its condition.'],
        ],
        'taking-great-photos' => [
            'title' => ['ar' => 'التقاط صور واضحة لإعلانك', 'en' => 'Take Clear Photos for Your Listing'],
            'body' => [
                'ar' => '<p>اختر إضاءة جيدة وخلفية بسيطة، والتقط صورا حديثة للعنصر من زوايا توضح شكله وحالته. أظهر التفاصيل المهمة وآثار الاستخدام والعيوب حتى يعرف المهتم ما سيعاينه. راجع الصور قبل رفعها، واحرص على خلو الخلفية من بياناتك الخاصة. اتبع حدود الصور التي يعرضها الموقع، واختر اللقطات المفيدة دون تكرار.</p>',
                'en' => '<p>Choose good lighting and a simple background. Take recent photos of the item from angles that show its appearance and condition. Include important details, signs of use and defects so interested people know what they will inspect. Review photos before uploading and make sure no private information appears in the background. Follow the website\'s photo limits and select useful images without unnecessary repetition.</p>',
            ],
            'excerpt' => ['ar' => 'اختر إضاءة جيدة وخلفية بسيطة، والتقط صورا حديثة للعنصر من زوايا توضح شكله وحالته.', 'en' => 'Choose good lighting and a simple background.'],
        ],
        'managing-your-ads' => [
            'title' => ['ar' => 'إدارة إعلاناتك', 'en' => 'Manage Your Listings'],
            'body' => [
                'ar' => '<p>حافظ على معلومات إعلانك محدثة كلما تغير السعر أو الحالة أو توفر العرض. ادخل بالحساب الذي نشر الإعلان، واستخدم أدوات الإدارة المتاحة لتعديل ما يلزم، ثم راجع النتيجة. وعندما ينتهي العرض، اختر الإجراء المناسب من الخيارات الظاهرة واقرأ أثره قبل التأكيد. إذا تعذر التحديث أو الإغلاق، اطلب المساعدة مع رابط الإعلان.</p>',
                'en' => '<p>Keep your listing up to date whenever the price, condition or availability changes. Sign in with the account used to publish it, use the available management tools to make edits and review the result. When the offer ends, choose the appropriate option and read its effect before confirming. If you cannot update or close the listing, request help and include the listing link.</p>',
            ],
            'excerpt' => ['ar' => 'حافظ على معلومات إعلانك محدثة كلما تغير السعر أو الحالة أو توفر العرض.', 'en' => 'Keep your listing up to date whenever the price, condition or availability changes.'],
        ],
        'safe-meetups' => [
            'title' => ['ar' => 'ترتيب لقاء مناسب للمعاينة', 'en' => 'Arrange a Safe Viewing'],
            'body' => [
                'ar' => '<p>اتفق مسبقا على مكان المعاينة وموعدها، واختر مكانا عاما مناسبا عندما تسمح طبيعة العرض بذلك. أخبر شخصا تثق به بترتيبات اللقاء، واصطحب من يساعدك عند الحاجة. افحص العنصر ومرفقاته، وقارن حالته بما ورد في الإعلان قبل السداد. إذا تغيرت الترتيبات بما يقلقك، خذ وقتك وأجل اللقاء أو أنهه.</p>',
                'en' => '<p>Agree in advance on where and when to view the item. Choose a suitable public place when the nature of the offer allows it. Tell someone you trust about the meeting and bring a companion if needed. Inspect the item and accessories, and compare its condition with the listing before paying. If the arrangements change in a way that concerns you, take time to postpone or end the meeting.</p>',
            ],
            'excerpt' => ['ar' => 'اتفق مسبقا على مكان المعاينة وموعدها، واختر مكانا عاما مناسبا عندما تسمح طبيعة العرض بذلك.', 'en' => 'Agree in advance on where and when to view the item.'],
        ],
        'avoiding-scams' => [
            'title' => ['ar' => 'الانتباه إلى محاولات الاحتيال', 'en' => 'Recognise Potential Scams'],
            'body' => [
                'ar' => '<p>تمهل عند طلب تحويل عاجل أو إرسال رمز تحقق أو فتح رابط غير متوقع. ادخل إلى كيو بازار من عنوانه المعروف، واحفظ كلمة المرور ورموز التأكيد لنفسك. راجع هوية الطرف والمبلغ وسبب الدفع قبل اتخاذ أي إجراء. إذا اشتبهت بمحاولة احتيال، أوقف التعامل واحتفظ بالرسائل وأبلغ الدعم بما حدث.</p>',
                'en' => '<p>Be cautious when asked to make an urgent transfer, send a verification code or open an unexpected link. Access Q Bazaar through its known website address, and keep passwords and verification codes to yourself. Check the other party\'s identity, the amount and the reason for payment before taking action. If you suspect fraud, stop the transaction, preserve the messages and report what happened to support.</p>',
            ],
            'excerpt' => ['ar' => 'تمهل عند طلب تحويل عاجل أو إرسال رمز تحقق أو فتح رابط غير متوقع.', 'en' => 'Be cautious when asked to make an urgent transfer, send a verification code or open an unexpected link.'],
        ],
        'reporting-issues' => [
            'title' => ['ar' => 'الإبلاغ عن مشكلة', 'en' => 'Report a Problem'],
            'body' => [
                'ar' => '<p>استخدم خيار الإبلاغ المتاح إذا كانت المشكلة في إعلان أو سلوك، واشرح ما لاحظته بوقائع واضحة. أضف رابط الإعلان والمعلومات التي تساعد على مراجعته، واحتفظ بمرجع البلاغ إن ظهر. وللمشكلات المتعلقة بالحساب أو استخدام الموقع، تواصل مع الدعم واذكر الخطوة التي تعثرت ورسالة الخطأ، مع تجنب مشاركة البيانات الحساسة.</p>',
                'en' => '<p>Use the available reporting option for problems with a listing or someone\'s conduct, and describe what you observed using clear facts. Include the listing link and any information that helps with review, and keep the report reference if one is provided. For account or website problems, contact support with the step that failed and any error message, without sharing sensitive details.</p>',
            ],
            'excerpt' => ['ar' => 'استخدم خيار الإبلاغ المتاح إذا كانت المشكلة في إعلان أو سلوك، واشرح ما لاحظته بوقائع واضحة.', 'en' => 'Use the available reporting option for problems with a listing or someone\'s conduct, and describe what you observed using clear facts.'],
        ],
        'changing-your-password' => [
            'title' => ['ar' => 'تغيير كلمة المرور', 'en' => 'Change Your Password'],
            'body' => [
                'ar' => '<p>اختر كلمة مرور خاصة بحسابك في كيو بازار، وغيرها إذا اعتقدت أن شخصا آخر عرفها. استخدم خيارات الحساب المتاحة واتبع متطلبات التحقق والتأكيد الظاهرة. إذا تعذر الدخول، راجع خيارات استعادة الوصول في صفحة الدخول. وعند تعذر إكمال التغيير أو الاستعادة، تواصل مع الدعم دون إرسال كلمة مرورك أو رموز التحقق.</p>',
                'en' => '<p>Choose a password unique to your Q Bazaar account and change it if you believe someone else knows it. Use the available account options and follow the verification and confirmation requirements displayed. If you cannot log in, review the recovery options on the login page. If you cannot complete the change or recovery, contact support without sharing your password or verification codes.</p>',
            ],
            'excerpt' => ['ar' => 'اختر كلمة مرور خاصة بحسابك في كيو بازار، وغيرها إذا اعتقدت أن شخصا آخر عرفها.', 'en' => 'Choose a password unique to your Q Bazaar account and change it if you believe someone else knows it.'],
        ],
        'managing-sessions' => [
            'title' => ['ar' => 'إدارة جلسات تسجيل الدخول', 'en' => 'Manage Login Sessions'],
            'body' => [
                'ar' => '<p>سجل الخروج بعد استخدام جهاز مشترك، وتأكد من أن الموقع عاد إلى وضع الزائر. إذا عرض حسابك خيارات للجلسات أو الأجهزة المتصلة، راجعها وأنه الوصول الذي لا تعرفه وفق التعليمات الظاهرة. وعند الشك في استخدام حسابك من شخص آخر، غير كلمة المرور وتواصل مع الدعم للمساعدة في حماية الوصول إليه.</p>',
                'en' => '<p>Log out after using a shared device and confirm that the website has returned to visitor mode. If your account offers session or connected-device controls, review them and end any access you do not recognise by following the displayed instructions. If you suspect someone else is using your account, change your password and contact support for help securing access.</p>',
            ],
            'excerpt' => ['ar' => 'سجل الخروج بعد استخدام جهاز مشترك، وتأكد من أن الموقع عاد إلى وضع الزائر.', 'en' => 'Log out after using a shared device and confirm that the website has returned to visitor mode.'],
        ],
        'deleting-your-account' => [
            'title' => ['ar' => 'حذف حسابك', 'en' => 'Delete Your Account'],
            'body' => [
                'ar' => '<p>قبل طلب حذف حسابك، راجع الإعلانات والمحادثات والطلبات التي تحتاج إلى متابعتها، واحفظ المعلومات المهمة لك. اقرأ بيان الحذف لمعرفة أثره على الحساب والبيانات، ثم اتبع التعليمات المتاحة وأكمل التحقق المطلوب. إذا لم تجد طريقة واضحة لتقديم الطلب أو احتجت إلى توضيح، تواصل مع الدعم قبل تأكيد أي إجراء.</p>',
                'en' => '<p>Before requesting account deletion, review any listings, conversations or requests you still need to follow up and save important information. Read the deletion notice to understand the effect on your account and data, then follow the available instructions and complete any required verification. If there is no clear way to submit the request, or you need clarification, contact support before confirming anything.</p>',
            ],
            'excerpt' => ['ar' => 'قبل طلب حذف حسابك، راجع الإعلانات والمحادثات والطلبات التي تحتاج إلى متابعتها، واحفظ المعلومات المهمة لك.', 'en' => 'Before requesting account deletion, review any listings, conversations or requests you still need to follow up and save important information.'],
        ],
    ];
}
