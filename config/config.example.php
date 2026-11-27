<?php
// Vorlage. Die echte config/config.php erzeugt "php bin/install.php" (mit zufälligem app_key).
return [
    'app_name' => 'Meridian HR',
    // 32 Byte, Base64 – verschlüsselt IBAN, Steuer-ID, Gehalt usw. NIE ändern oder verlieren.
    'app_key' => 'BITTE-DURCH-INSTALL-ERZEUGEN',
    'default_locale' => 'de',
    'db' => [
        'driver' => 'mysql',          // 'mysql' (MariaDB) oder 'sqlite'
        'host' => 'rdbms.strato.de',
        'port' => 3306,
        'name' => 'DB0000000',
        'user' => 'U0000000',
        'pass' => '',
        // 'path' => __DIR__ . '/../storage/meridian.sqlite',  // nur sqlite
    ],
];
