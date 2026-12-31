<?php

return [
    'default_image' => env('SHARE_DEFAULT_IMAGE', '/images/sources/banner-chuyen-tau-van-hoc-1.jpg'),
    'public_origin' => env('SHARE_PUBLIC_ORIGIN', 'https://chuyentauvanhoc.edu.vn'),
    'quality' => 82,
    'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('SHARE_ALLOWED_HOSTS', ''))))),
];
