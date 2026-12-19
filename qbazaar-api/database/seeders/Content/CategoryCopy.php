<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Names and descriptions of the ten root categories, word for word from the "Ten Categories"
 * section of the December 2026 content document. The migration and CategorySeeder both read it.
 */
final class CategoryCopy
{
    /** @var array<string, array{name: array<string, string>, description: array<string, string>}> root category slug => text */
    public const array ROOTS = [
        'vehicles' => [
            'name' => ['ar' => 'المركبات', 'en' => 'Vehicles'],
            'description' => [
                'ar' => 'قارن المركبات المعروضة بحسب الطراز والمواصفات والحالة، وتواصل مع المعلن لترتيب المعاينة.',
                'en' => 'Compare listed vehicles by model, specifications and condition, and contact the advertiser to arrange a viewing.',
            ],
        ],
        'real-estate' => [
            'name' => ['ar' => 'العقارات', 'en' => 'Property'],
            'description' => [
                'ar' => 'ابحث عن عقار يناسب احتياجك. راجع الموقع والمساحة والسعر وتفاصيل البيع أو الإيجار قبل التواصل.',
                'en' => 'Find property that meets your needs. Review location, size, price and sale or rental details before getting in touch.',
            ],
        ],
        'electronics' => [
            'name' => ['ar' => 'الإلكترونيات', 'en' => 'Electronics'],
            'description' => [
                'ar' => 'اكتشف الأجهزة والملحقات، وقارن المواصفات والحالة وما يشمله كل عرض.',
                'en' => 'Discover devices and accessories; compare specifications, condition and what is included in each offer.',
            ],
        ],
        'home-and-garden' => [
            'name' => ['ar' => 'المنزل والحديقة', 'en' => 'Home & Garden'],
            'description' => [
                'ar' => 'أثاث ومستلزمات لمساحتك اليومية. راجع المقاسات والحالة وترتيبات النقل قبل الاتفاق.',
                'en' => 'Furniture and essentials for everyday spaces. Check dimensions, condition and transport arrangements before agreeing.',
            ],
        ],
        'fashion' => [
            'name' => ['ar' => 'الموضة', 'en' => 'Fashion'],
            'description' => [
                'ar' => 'تصفح الملابس والإكسسوارات، واختر ما يناسب ذوقك بعد مراجعة المقاس والخامة والحالة.',
                'en' => 'Browse clothing and accessories, and find items that suit your style after reviewing size, material and condition.',
            ],
        ],
        'jobs' => [
            'name' => ['ar' => 'الوظائف', 'en' => 'Jobs'],
            'description' => [
                'ar' => 'تعرف إلى فرص العمل المنشورة، وراجع المسؤوليات والمتطلبات وطريقة التقديم لدى الجهة المعلنة.',
                'en' => 'Discover advertised opportunities and review responsibilities, requirements and how to apply to the hiring organisation.',
            ],
        ],
        'services' => [
            'name' => ['ar' => 'الخدمات', 'en' => 'Services'],
            'description' => [
                'ar' => 'استكشف مقدمي الخدمات، وقارن نطاق العمل والتغطية وطريقة التسعير قبل طلب التنفيذ.',
                'en' => 'Explore service providers and compare scope of work, coverage areas and pricing arrangements before booking work.',
            ],
        ],
        'pets' => [
            'name' => ['ar' => 'الحيوانات الأليفة', 'en' => 'Pets'],
            'description' => [
                'ar' => 'استكشف الإعلانات والمستلزمات المتعلقة بالحيوانات الأليفة، وراجع تفاصيل الرعاية والحالة وشروط التسليم.',
                'en' => 'Browse pet-related listings and supplies, checking care details, condition and handover requirements.',
            ],
        ],
        'hobbies-and-sports' => [
            'name' => ['ar' => 'الهوايات والرياضة', 'en' => 'Hobbies & Sports'],
            'description' => [
                'ar' => 'معدات وقطع لاهتماماتك. قارن المقاس والمواصفات والحالة قبل اختيار العرض المناسب.',
                'en' => 'Equipment and accessories for your interests. Compare sizes, specifications and condition to choose the right offer.',
            ],
        ],
        'business-and-industrial' => [
            'name' => ['ar' => 'الأعمال والصناعة', 'en' => 'Business & Industry'],
            'description' => [
                'ar' => 'تصفح المعدات ومستلزمات الأعمال، وراجع المواصفات الفنية وشروط المعاينة والنقل.',
                'en' => 'Browse equipment and business supplies, reviewing technical specifications and viewing and transport arrangements.',
            ],
        ],
    ];
}
