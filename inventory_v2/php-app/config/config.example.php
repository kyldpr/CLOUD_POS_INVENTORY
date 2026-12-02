<?php
/**
 * Storage Configuration Template (Zero-DB JSON by default)
 * Leave without config.php to use automatic local JSON file storage (data/store.json).
 * Copy this file to config.php and set 'driver' => 'mysql' when ready to use MySQL/InfinityFree DB.
 */

return [
    'driver'  => 'json', // Change to 'mysql' once your MySQL database is imported
    'host'    => getenv('DB_HOST') ?: 'sqlXXX.infinityfree.com',
    'port'    => getenv('DB_PORT') ?: '3306',
    'name'    => getenv('DB_NAME') ?: 'if0_XXXXXXXX_pos',
    'user'    => getenv('DB_USER') ?: 'if0_XXXXXXXX',
    'pass'    => getenv('DB_PASS') ?: '',
    'charset' => 'utf8mb4',
];
