<?php

return [

  'contact_num' => env('CONTACT_NUM', ''),

  'en_app_url' => rtrim(env('EN_APP_URL', 'https://www.catchaguide.com'), '/'),
  'de_app_url' => rtrim(env('DE_APP_URL', 'https://www.catchaguide.de'), '/'),

  'site_storage' => env('SITE_STORAGE', 'local'),
  'site_key' => env('SITE_KEY', ''),

];
