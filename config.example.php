<?php
// Copy this file to config.php and fill in your own database settings.
// Never commit config.php to Git and never share it publicly.

return [
    'db' => [
        'host' => '127.0.0.1',      // XAMPP default. On shared hosting this is often 'localhost'.
        'port' => 3306,
        'name' => 'cybersafe',      // Database you created and imported schema.sql into.
        'user' => 'cybersafe_user', // Database username.
        'pass' => 'CHANGE_ME',      // Database password.
    ],
    'timezone' => 'Africa/Algiers',
    // Set to true ONLY if your site sits behind a trusted reverse proxy / load
    // balancer that sets X-Forwarded-Proto. Leave false on normal hosting.
    'trust_proxy' => false,
];
