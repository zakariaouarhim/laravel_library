<?php

return [
    'site_name'           => env('SEO_SITE_NAME', 'مكتبة الفقراء'),
    // Homepage title and description (also the fallback for pages without their own).
    'default_title'       => env('SEO_DEFAULT_TITLE', 'مكتبة الفقراء - كتب عربية، إنجليزية وفرنسية بأسعار مناسبة في المغرب'),
    'default_description' => env('SEO_DEFAULT_DESCRIPTION', 'متجر كتب إلكتروني: روايات، تطوير الذات، كتب دينية وأدب عالمي، بالعربية والإنجليزية والفرنسية، بأسعار مناسبة مع التوصيل داخل المغرب.'),
    // The store's name in Latin script, for English and French titles and descriptions.
    'site_name_latin'     => env('SEO_SITE_NAME_LATIN', 'alfokara.com'),
    // Share card for pages without their own image (1200x630 JPEG: Facebook,
    // WhatsApp and X do not show SVG). nginx caches images for a year, so give
    // a new version a new file name rather than overwriting this one.
    'default_image'       => env('SEO_DEFAULT_IMAGE', 'images/og-default.jpg'),
    'locale'              => 'ar_AR',
    'twitter_card'        => 'summary_large_image',
    'twitter_handle'      => env('SEO_TWITTER_HANDLE'),

    // Google Search Console verification token (raw value, not full meta tag)
    'gsc_token'           => env('GOOGLE_SITE_VERIFICATION'),
    // GA4 measurement id; analytics partial is only emitted in production when set
    'ga4_id'              => env('GA4_MEASUREMENT_ID'),

    'meta_title_max'       => 70,
    'meta_description_max' => 160,

    // Sitewide Organization schema (emitted on every public page via layouts/public.blade.php).
    // sameAs links help Google connect the brand to its social profiles for Knowledge Panel eligibility.
    'organization' => [
        'name'   => env('SEO_ORG_NAME', 'مكتبة الفقراء'),
        // Square PNG: logo.svg is white on transparent, invisible on Google's white background.
        'logo'   => env('SEO_ORG_LOGO', 'images/logo-512.png'),
        'social' => array_values(array_filter([
            'https://www.facebook.com/maktabatalfokara',
            'https://www.instagram.com/maktabat_lfokara',
            'https://www.tiktok.com/@maktabatalfokara',
            'https://wa.me/212691218840',
        ])),
    ],
];
