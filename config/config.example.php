<?php
/* Copy to config/config.php for production (or use public/install.php).
   Without config.php the app runs in labelled SQLite DEMO mode. */
return [
    'app_name' => 'LinkPulse',          // placeholder brand — rename
    'driver' => 'mysql',
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'linkpulse',
    'db_user' => 'linkpulse_user',
    'db_pass' => 'CHANGE_ME',
    'demo_mode' => false,
    'base_url' => 'https://your-domain.example/', // short links are base_url + ?r=go&s=slug
    'app_salt' => 'CHANGE_ME_LONG_RANDOM_STRING',  // salts hashed IPs/visitors
    'mail_from' => '',                  // email NOT connected in this build
    'block_private_destinations' => true, // block localhost/private-IP destinations
    'report_interstitial_threshold' => 3, // reports before safety interstitial shows
];
